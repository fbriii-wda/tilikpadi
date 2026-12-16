<?php

declare(strict_types=1);

use Kreait\Firebase\Exception\Auth\FailedToVerifyToken;
use Kreait\Firebase\Exception\Auth\RevokedIdToken;

require_once __DIR__ . '/firebase_auth.php';

function api_auth_respond(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit;
}

function api_auth_request_body(): array
{
    $contentType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
    if ($contentType !== 'application/json') {
        api_auth_respond(415, ['error' => 'Kirim data dengan Content-Type: application/json.']);
    }

    $rawBody = file_get_contents('php://input', false, null, 0, 8193);
    if (!is_string($rawBody) || strlen($rawBody) > 8192) {
        api_auth_respond(413, ['error' => 'Ukuran permintaan melebihi batas 8 KB.']);
    }

    try {
        $payload = json_decode($rawBody, true, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        api_auth_respond(400, ['error' => 'Body permintaan harus berupa JSON yang valid.']);
    }

    if (!is_array($payload)) {
        api_auth_respond(400, ['error' => 'Body permintaan harus berupa objek JSON.']);
    }

    return $payload;
}

function api_auth_authorization_header(): string
{
    $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (is_string($authorization) && trim($authorization) !== '') {
        return $authorization;
    }

    foreach (function_exists('getallheaders') ? (getallheaders() ?: []) : [] as $name => $value) {
        if (strcasecmp((string) $name, 'Authorization') === 0 && is_string($value)) {
            return $value;
        }
    }

    return '';
}

function api_auth_bearer_token(): string
{
    $authorization = api_auth_authorization_header();
    if (
        !is_string($authorization)
        || preg_match('/^Bearer\s+([A-Za-z0-9._-]{1,8192})$/i', trim($authorization), $matches) !== 1
    ) {
        header('WWW-Authenticate: Bearer');
        api_auth_respond(401, ['error' => 'Firebase ID token wajib dikirim pada header Authorization: Bearer.']);
    }

    return $matches[1];
}

function api_auth_require_detection_user(): array
{
    try {
        $verifiedToken = firebase_auth_verify_id_token(api_auth_bearer_token());
    } catch (FailedToVerifyToken | RevokedIdToken) {
        header('WWW-Authenticate: Bearer');
        api_auth_respond(401, ['error' => 'Firebase ID token tidak valid atau telah kedaluwarsa.']);
    } catch (Throwable $exception) {
        error_log('Firebase token verification failed: ' . $exception->getMessage());
        api_auth_respond(503, ['error' => 'Verifikasi Firebase sedang tidak tersedia.']);
    }

    $claims = $verifiedToken->claims();
    $uid = $claims->get('sub');
    $email = $claims->get('email');
    if (
        !is_string($uid)
        || $uid === ''
        || !is_string($email)
        || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || $claims->get('email_verified', false) !== true
    ) {
        api_auth_respond(403, ['error' => 'Akun Firebase harus memiliki email terverifikasi.']);
    }

    try {
        $authUser = firebase_auth_admin()->getUser($uid);
        if ($authUser->disabled || !$authUser->emailVerified) {
            api_auth_respond(403, ['error' => 'Akun Firebase tidak aktif atau belum terverifikasi.']);
        }

        $profileDocument = firebase_firestore_document('user/' . $uid);
        if ($profileDocument === null) {
            $displayName = $authUser->displayName ?: strstr($email, '@', true);
            $name = is_string($displayName) && trim($displayName) !== ''
                ? mb_substr(trim($displayName), 0, 80, 'UTF-8')
                : 'Pengguna Tilik Padi';
            $profile = [
                'uid' => $uid,
                'nama' => $name,
                'email' => $email,
                'role' => 'Petani',
                'created_at' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
            ];
            firebase_firestore_set_document('user/' . $uid, $profile, false);
        } else {
            $profile = $profileDocument['data'];
        }
    } catch (Throwable $exception) {
        error_log('Firebase user profile lookup failed: ' . $exception->getMessage());
        api_auth_respond(503, ['error' => 'Profil pengguna Firebase tidak dapat dimuat.']);
    }

    if (($profile['role'] ?? 'Petani') !== 'Petani') {
        api_auth_respond(403, ['error' => 'Akun ini tidak memiliki peran pengguna aplikasi yang diizinkan.']);
    }

    return [
        'uid' => $uid,
        'name' => is_string($profile['nama'] ?? null) ? $profile['nama'] : '',
        'email' => $email,
    ];
}

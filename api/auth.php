<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/api_auth.php';
require_once __DIR__ . '/../includes/firebase_auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    api_auth_respond(405, ['error' => 'Metode HTTP tidak didukung.']);
}

$payload = api_auth_request_body();
$action = $payload['action'] ?? null;
if (!is_string($action) || !in_array($action, ['register', 'login', 'logout'], true)) {
    api_auth_respond(400, ['error' => 'Aksi harus berupa register, login, atau logout.']);
}

try {
    if ($action === 'logout') {
        if (array_diff(array_keys($payload), ['action']) !== []) {
            api_auth_respond(400, ['error' => 'Body logout hanya boleh berisi action.']);
        }
        $verifiedToken = firebase_auth_verify_id_token(api_auth_bearer_token());
        $uid = $verifiedToken->claims()->get('sub');
        if (!is_string($uid) || $uid === '') {
            api_auth_respond(401, ['error' => 'Firebase ID token tidak memiliki UID yang valid.']);
        }

        firebase_auth_admin()->revokeRefreshTokens($uid);
        api_auth_respond(200, ['message' => 'Logout berhasil.']);
    }

    $email = $payload['email'] ?? null;
    $password = $payload['password'] ?? null;
    if (
        !is_string($email)
        || strlen(trim($email)) > 254
        || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)
        || !is_string($password)
        || strlen($password) < 8
        || strlen($password) > 1024
    ) {
        api_auth_respond(422, ['error' => 'Email atau kata sandi tidak valid.']);
    }
    $email = trim($email);

    if ($action === 'register') {
        if (array_diff(array_keys($payload), ['action', 'name', 'email', 'password']) !== []) {
            api_auth_respond(400, ['error' => 'Body registrasi memuat field yang tidak didukung.']);
        }
        $name = $payload['name'] ?? null;
        if (!is_string($name) || trim($name) === '' || mb_strlen(trim($name), 'UTF-8') > 80) {
            api_auth_respond(422, ['error' => 'Nama wajib diisi dan maksimal 80 karakter.']);
        }
        $name = trim($name);
        $user = firebase_auth_register($name, $email, $password);
        firebase_firestore_set_document('user/' . $user['uid'], [
            'uid' => $user['uid'],
            'nama' => $name,
            'email' => $user['email'],
            'telepon' => '',
            'role' => 'Petani',
            'created_at' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
        ], false);

        api_auth_respond(201, [
            'token' => $user['id_token'],
            'token_type' => 'Bearer',
            'expires_in' => 3600,
            'user' => ['id' => $user['uid'], 'name' => $name, 'email' => $user['email']],
            'email_verification_required' => true,
        ]);
    }

    if (array_diff(array_keys($payload), ['action', 'email', 'password']) !== []) {
        api_auth_respond(400, ['error' => 'Body login memuat field yang tidak didukung.']);
    }
    $user = firebase_auth_sign_in($email, $password);
    api_auth_respond(200, [
        'token' => $user['idToken'],
        'token_type' => 'Bearer',
        'expires_in' => (int) ($user['expiresIn'] ?? 3600),
        'user' => [
            'id' => $user['localId'],
            'name' => is_string($user['displayName'] ?? null) ? $user['displayName'] : '',
            'email' => (string) ($user['email'] ?? $email),
        ],
    ]);
} catch (Throwable $exception) {
    $message = $exception->getMessage();
    if (
        str_contains($message, 'EMAIL_EXISTS')
        || str_contains($message, 'EMAIL_NOT_FOUND')
        || str_contains($message, 'INVALID_PASSWORD')
        || str_contains($message, 'INVALID_LOGIN_CREDENTIALS')
        || str_contains($message, 'USER_DISABLED')
    ) {
        api_auth_respond(
            $action === 'register' && str_contains($message, 'EMAIL_EXISTS') ? 409 : 401,
            ['error' => $action === 'register' && str_contains($message, 'EMAIL_EXISTS')
                ? 'Alamat email tersebut sudah terdaftar.'
                : 'Email atau kata sandi salah.']
        );
    }
    error_log('Firebase API authentication failed: ' . $message);
    api_auth_respond(503, ['error' => 'Autentikasi Firebase tidak tersedia. Periksa konfigurasi Firebase.']);
}

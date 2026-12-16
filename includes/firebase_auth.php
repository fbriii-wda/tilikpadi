<?php

declare(strict_types=1);

use Kreait\Firebase\Factory;

require_once __DIR__ . '/firebase.php';

function firebase_auth_admin(): \Kreait\Firebase\Contract\Auth
{
    static $auth = null;
    if ($auth instanceof \Kreait\Firebase\Contract\Auth) {
        return $auth;
    }

    $credentialsPath = getenv('FIREBASE_CREDENTIALS') ?: __DIR__ . '/../config/firebase_key.json';
    if (!is_file($credentialsPath) || !is_readable($credentialsPath)) {
        throw new RuntimeException('Kredensial Firebase tidak ditemukan atau tidak dapat dibaca.');
    }
    $serviceAccount = json_decode(
        (string) file_get_contents($credentialsPath),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
    if (!is_array($serviceAccount) || empty($serviceAccount['project_id'])) {
        throw new RuntimeException('Kredensial Firebase tidak memiliki project_id yang valid.');
    }

    $auth = (new Factory())
        ->withServiceAccount($serviceAccount)
        ->createAuth();

    return $auth;
}

function firebase_auth_api_key(): string
{
    $apiKey = getenv('FIREBASE_WEB_API_KEY');
    if (!is_string($apiKey) || trim($apiKey) === '') {
        throw new RuntimeException('FIREBASE_WEB_API_KEY belum dikonfigurasi.');
    }

    return trim($apiKey);
}

function firebase_auth_setup_error_message(Throwable $exception): ?string
{
    $message = $exception->getMessage();
    if (str_contains($message, 'FIREBASE_WEB_API_KEY')) {
        return 'Kunci Web API Firebase belum tersedia pada konfigurasi server hosting.';
    }
    if (
        str_contains($message, 'Kredensial Firebase')
        || str_contains($message, 'project_id yang valid')
        || str_contains($message, 'Token akses Firebase')
    ) {
        return 'Kredensial service account Firebase di hosting tidak ditemukan atau tidak valid.';
    }
    if (
        str_contains($message, 'API_KEY_INVALID')
        || str_contains($message, 'API_KEY_HTTP_REFERRER_BLOCKED')
        || str_contains($message, 'API_KEY_SERVICE_BLOCKED')
    ) {
        return 'Kunci Web API ditolak. Pastikan kunci berasal dari proyek Firebase yang benar dan Identity Toolkit API diizinkan.';
    }
    if (str_contains($message, 'OPERATION_NOT_ALLOWED')) {
        return 'Metode Email/Password belum diaktifkan di Firebase Authentication.';
    }

    return null;
}

function firebase_auth_identity_toolkit(string $action, array $payload): array
{
    if (!in_array($action, ['signUp', 'signInWithPassword', 'update', 'sendOobCode'], true)) {
        throw new InvalidArgumentException('Aksi Firebase Authentication tidak diizinkan.');
    }

    $client = new \GuzzleHttp\Client(['timeout' => 15]);
    $response = $client->post(
        'https://identitytoolkit.googleapis.com/v1/accounts:' . $action,
        [
            'query' => ['key' => firebase_auth_api_key()],
            'json' => $payload,
            'http_errors' => false,
        ]
    );
    $result = json_decode((string) $response->getBody(), true);
    if (!is_array($result)) {
        throw new RuntimeException('Respons Firebase Authentication tidak valid.');
    }
    if ($response->getStatusCode() >= 400) {
        $errorCode = $result['error']['message'] ?? 'AUTHENTICATION_ERROR';
        throw new RuntimeException('Firebase Authentication: ' . (string) $errorCode);
    }

    return $result;
}

function firebase_auth_register(string $name, string $email, string $password): array
{
    $result = firebase_auth_identity_toolkit('signUp', [
        'email' => $email,
        'password' => $password,
        'returnSecureToken' => true,
    ]);
    $idToken = $result['idToken'] ?? null;
    $uid = $result['localId'] ?? null;
    if (!is_string($idToken) || !is_string($uid) || $uid === '') {
        throw new RuntimeException('Firebase tidak mengembalikan identitas pengguna yang valid.');
    }

    $profileResult = firebase_auth_identity_toolkit('update', [
        'idToken' => $idToken,
        'displayName' => $name,
        'returnSecureToken' => true,
    ]);
    firebase_auth_send_email_verification((string) ($profileResult['idToken'] ?? $idToken));

    return [
        'uid' => $uid,
        'id_token' => (string) ($profileResult['idToken'] ?? $idToken),
        'email' => (string) ($result['email'] ?? $email),
    ];
}

function firebase_auth_sign_in(string $email, string $password): array
{
    $result = firebase_auth_identity_toolkit('signInWithPassword', [
        'email' => $email,
        'password' => $password,
        'returnSecureToken' => true,
    ]);
    if (!is_string($result['localId'] ?? null) || !is_string($result['idToken'] ?? null)) {
        throw new RuntimeException('Firebase tidak mengembalikan token autentikasi yang valid.');
    }

    return $result;
}

function firebase_auth_send_email_verification(string $idToken): void
{
    firebase_auth_identity_toolkit('sendOobCode', [
        'requestType' => 'VERIFY_EMAIL',
        'idToken' => $idToken,
    ]);
}

function firebase_auth_verify_id_token(string $idToken): \Lcobucci\JWT\UnencryptedToken
{
    return firebase_auth_admin()->verifyIdToken($idToken);
}

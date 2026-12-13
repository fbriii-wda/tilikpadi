<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/api_auth.php';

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

$transactionStarted = false;
try {
    $connection = database();

    if ($action === 'logout') {
        if (array_diff(array_keys($payload), ['action']) !== []) {
            api_auth_respond(400, ['error' => 'Body logout hanya boleh berisi action.']);
        }

        $user = api_auth_require_user($connection);
        api_auth_revoke_token($connection, $user['id_api_token']);
        api_auth_respond(200, ['message' => 'Logout berhasil.']);
    }

    if ($action === 'register') {
        if (array_diff(array_keys($payload), ['action', 'name', 'email', 'password']) !== []) {
            api_auth_respond(400, ['error' => 'Body registrasi memuat field yang tidak didukung.']);
        }

        $name = $payload['name'] ?? null;
        $email = $payload['email'] ?? null;
        $password = $payload['password'] ?? null;
        if (!is_string($name) || trim($name) === '' || mb_strlen(trim($name), 'UTF-8') > 100) {
            api_auth_respond(422, ['error' => 'Nama wajib diisi dan maksimal 100 karakter.']);
        }
        $name = trim($name);
        if (!is_string($email)) {
            api_auth_respond(422, ['error' => 'Alamat email tidak valid.']);
        }
        $email = trim($email);
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            api_auth_respond(422, ['error' => 'Alamat email tidak valid.']);
        }
        if (!is_string($password) || strlen($password) < 8 || strlen($password) > 72) {
            api_auth_respond(422, ['error' => 'Kata sandi harus memiliki panjang 8 sampai 72 byte.']);
        }

        $connection->begin_transaction();
        $transactionStarted = true;
        $lastLoginAt = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))
            ->format('Y-m-d H:i:s');
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $insert = $connection->prepare(
            'INSERT INTO `user` (nama, email, password, last_login_at)
             VALUES (?, ?, ?, ?)'
        );
        $insert->bind_param('ssss', $name, $email, $passwordHash, $lastLoginAt);
        $insert->execute();
        $userId = (int) $insert->insert_id;
        $token = api_auth_issue_token($connection, $userId);
        $connection->commit();
        $transactionStarted = false;

        api_auth_respond(201, [
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => 2592000,
            'user' => ['id' => $userId, 'name' => $name, 'email' => $email],
        ]);
    }

    if (array_diff(array_keys($payload), ['action', 'email', 'password']) !== []) {
        api_auth_respond(400, ['error' => 'Body login memuat field yang tidak didukung.']);
    }

    $email = $payload['email'] ?? null;
    $password = $payload['password'] ?? null;
    if (
        !is_string($email)
        || strlen(trim($email)) > 254
        || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)
        || !is_string($password)
        || $password === ''
    ) {
        api_auth_respond(401, ['error' => 'Email atau kata sandi salah.']);
    }
    $email = trim($email);

    $find = $connection->prepare(
        'SELECT id_user, nama, email, password
         FROM `user`
         WHERE email = ?
         LIMIT 1'
    );
    $find->bind_param('s', $email);
    $find->execute();
    $user = $find->get_result()->fetch_assoc();
    if (!is_array($user) || !password_verify($password, (string) $user['password'])) {
        api_auth_respond(401, ['error' => 'Email atau kata sandi salah.']);
    }

    $userId = (int) $user['id_user'];
    $lastLoginAt = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))
        ->format('Y-m-d H:i:s');
    $update = $connection->prepare('UPDATE `user` SET last_login_at = ? WHERE id_user = ?');
    $update->bind_param('si', $lastLoginAt, $userId);
    $update->execute();
    $token = api_auth_issue_token($connection, $userId);

    api_auth_respond(200, [
        'token' => $token,
        'token_type' => 'Bearer',
        'expires_in' => 2592000,
        'user' => [
            'id' => $userId,
            'name' => (string) $user['nama'],
            'email' => (string) $user['email'],
        ],
    ]);
} catch (mysqli_sql_exception $exception) {
    if ($transactionStarted) {
        $connection->rollback();
        $transactionStarted = false;
    }
    if ($action === 'register' && $exception->getCode() === 1062) {
        api_auth_respond(409, ['error' => 'Alamat email tersebut sudah terdaftar.']);
    }
    error_log('Application API authentication failed: ' . $exception->getMessage());
    api_auth_respond(500, ['error' => 'Autentikasi gagal diproses. Pastikan migrasi API token sudah dijalankan.']);
} catch (Throwable $exception) {
    if ($transactionStarted) {
        $connection->rollback();
        $transactionStarted = false;
    }
    error_log('Application API authentication failed: ' . $exception->getMessage());
    api_auth_respond(500, ['error' => 'Autentikasi gagal diproses. Periksa log PHP.']);
}

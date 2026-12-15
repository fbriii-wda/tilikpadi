<?php

declare(strict_types=1);

use Kreait\Firebase\Exception\Auth\FailedToVerifyToken;
use Kreait\Firebase\Factory;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../vendor/autoload.php';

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
    if (!is_string($authorization) || preg_match('/^Bearer\s+([a-f0-9]{64})$/i', trim($authorization), $matches) !== 1) {
        header('WWW-Authenticate: Bearer');
        api_auth_respond(401, ['error' => 'Token API wajib dikirim pada header Authorization: Bearer.']);
    }

    return strtolower($matches[1]);
}

function api_auth_require_user(mysqli $connection): array
{
    $tokenHash = hash('sha256', api_auth_bearer_token());
    $statement = $connection->prepare(
        'SELECT api_token.id_api_token, api_token.id_user, user.nama, user.email
         FROM api_token
         INNER JOIN `user` AS user ON user.id_user = api_token.id_user
         WHERE api_token.token_hash = ?
            AND api_token.revoked_at IS NULL
            AND api_token.expires_at > UTC_TIMESTAMP()
         LIMIT 1'
    );
    $statement->bind_param('s', $tokenHash);
    $statement->execute();
    $user = $statement->get_result()->fetch_assoc();

    if (!is_array($user)) {
        header('WWW-Authenticate: Bearer');
        api_auth_respond(401, ['error' => 'Token API tidak valid atau telah kedaluwarsa.']);
    }

    $user['id_api_token'] = (int) $user['id_api_token'];
    $user['id_user'] = (int) $user['id_user'];

    return $user;
}

function api_auth_require_detection_user(mysqli $connection): array
{
    $authorization = api_auth_authorization_header();
    if (!is_string($authorization) || preg_match('/^Bearer\s+(\S+)$/i', trim($authorization), $matches) !== 1) {
        header('WWW-Authenticate: Bearer');
        api_auth_respond(401, ['error' => 'Bearer token wajib dikirim pada header Authorization.']);
    }

    $token = $matches[1];
    if (preg_match('/^[a-f0-9]{64}$/i', $token) === 1) {
        return api_auth_require_user($connection);
    }

    if (strlen($token) > 8192) {
        header('WWW-Authenticate: Bearer');
        api_auth_respond(401, ['error' => 'Firebase ID token tidak valid.']);
    }

    try {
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
            ->withVerifierCache(new FilesystemAdapter(
                'tilikpadi_firebase_verifier',
                0,
                sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tilikpadi-firebase-cache'
            ))
            ->createAuth();
        $verifiedToken = $auth->verifyIdToken($token);
    } catch (FailedToVerifyToken) {
        header('WWW-Authenticate: Bearer');
        api_auth_respond(401, ['error' => 'Firebase ID token tidak valid atau telah kedaluwarsa.']);
    } catch (Throwable $exception) {
        error_log('Detection API Firebase token verification failed: ' . $exception->getMessage());
        api_auth_respond(503, ['error' => 'Verifikasi Firebase sedang tidak tersedia.']);
    }

    $firebaseUid = $verifiedToken->claims()->get('sub');
    if (!is_string($firebaseUid) || $firebaseUid === '') {
        header('WWW-Authenticate: Bearer');
        api_auth_respond(401, ['error' => 'Firebase ID token tidak memiliki UID yang valid.']);
    }

    $claims = $verifiedToken->claims();
    $firebaseUid = $claims->get('sub');
    $email = $claims->get('email');
    $emailVerified = $claims->get('email_verified', false);
    if (
        !is_string($firebaseUid)
        || $firebaseUid === ''
        || !is_string($email)
        || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || mb_strlen($email, 'UTF-8') > 100
        || $emailVerified !== true
    ) {
        api_auth_respond(403, ['error' => 'Akun Firebase harus memiliki email terverifikasi.']);
    }

    $statement = $connection->prepare(
        'SELECT id_user, nama, email
         FROM `user`
         WHERE firebase_uid = ?
         LIMIT 1'
    );
    $statement->bind_param('s', $firebaseUid);
    $statement->execute();
    $user = $statement->get_result()->fetch_assoc();
    if (is_array($user)) {
        $user['id_user'] = (int) $user['id_user'];

        return $user;
    }

    $connection->begin_transaction();
    try {
        $findByEmail = $connection->prepare(
            'SELECT user.id_user, user.nama, user.email, user.firebase_uid, role.nama_role
             FROM `user` AS user
             LEFT JOIN role ON role.id_role = user.id_role
             WHERE user.email = ?
             LIMIT 1
             FOR UPDATE'
        );
        $findByEmail->bind_param('s', $email);
        $findByEmail->execute();
        $emailUser = $findByEmail->get_result()->fetch_assoc();

        if (is_array($emailUser)) {
            if (strcasecmp((string) $emailUser['nama_role'], 'Petani') !== 0) {
                $connection->rollback();
                api_auth_respond(403, ['error' => 'Email Firebase cocok dengan akun non-Petani. Minta Administrator menyiapkan akun Petani terpisah.']);
            }
            if (
                $emailUser['firebase_uid'] !== null
                && !hash_equals((string) $emailUser['firebase_uid'], $firebaseUid)
            ) {
                $connection->rollback();
                api_auth_respond(409, ['error' => 'Email MySQL sudah tertaut ke akun Firebase lain.']);
            }

            $userId = (int) $emailUser['id_user'];
            $link = $connection->prepare(
                'UPDATE `user` SET firebase_uid = ?, last_login_at = ? WHERE id_user = ?'
            );
            $lastLoginAt = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))
                ->format('Y-m-d H:i:s');
            $link->bind_param('ssi', $firebaseUid, $lastLoginAt, $userId);
            $link->execute();
            $user = [
                'id_user' => $userId,
                'nama' => (string) $emailUser['nama'],
                'email' => (string) $emailUser['email'],
            ];
        } else {
            $roleStatement = $connection->prepare(
                "SELECT id_role FROM role WHERE nama_role = 'Petani' LIMIT 1"
            );
            $roleStatement->execute();
            $role = $roleStatement->get_result()->fetch_assoc();
            if (!is_array($role)) {
                $connection->rollback();
                error_log('Firebase account provisioning failed: Petani role is missing.');
                api_auth_respond(500, ['error' => 'Peran Petani belum tersedia di database MySQL.']);
            }

            $displayName = $claims->get('name');
            $name = is_string($displayName) && trim($displayName) !== ''
                ? trim($displayName)
                : strstr($email, '@', true);
            if (!is_string($name) || trim($name) === '') {
                $name = 'Pengguna Tilik Padi';
            }
            $name = mb_substr($name, 0, 100, 'UTF-8');
            $unusablePassword = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
            $roleId = (int) $role['id_role'];
            $lastLoginAt = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))
                ->format('Y-m-d H:i:s');
            $insert = $connection->prepare(
                'INSERT INTO `user` (nama, email, password, id_role, last_login_at, firebase_uid)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $insert->bind_param('sssiss', $name, $email, $unusablePassword, $roleId, $lastLoginAt, $firebaseUid);
            $insert->execute();
            $user = [
                'id_user' => (int) $insert->insert_id,
                'nama' => $name,
                'email' => $email,
            ];
        }

        $connection->commit();
    } catch (Throwable $exception) {
        $connection->rollback();
        throw $exception;
    }

    return $user;
}

function api_auth_issue_token(mysqli $connection, int $userId): string
{
    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $statement = $connection->prepare(
        'INSERT INTO api_token (id_user, token_hash, expires_at)
         VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 DAY))'
    );
    $statement->bind_param('is', $userId, $tokenHash);
    $statement->execute();

    return $token;
}

function api_auth_revoke_token(mysqli $connection, int $tokenId): void
{
    $statement = $connection->prepare(
        'UPDATE api_token SET revoked_at = UTC_TIMESTAMP()
         WHERE id_api_token = ? AND revoked_at IS NULL'
    );
    $statement->bind_param('i', $tokenId);
    $statement->execute();
}

function api_auth_revoke_user_tokens(mysqli $connection, int $userId): void
{
    $table = $connection->query(
        "SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = 'api_token'"
    )->fetch_row()[0];

    if ((int) $table === 0) {
        return;
    }

    $statement = $connection->prepare(
        'UPDATE api_token SET revoked_at = UTC_TIMESTAMP()
         WHERE id_user = ? AND revoked_at IS NULL'
    );
    $statement->bind_param('i', $userId);
    $statement->execute();
}

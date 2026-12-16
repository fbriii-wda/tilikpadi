<?php

declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('tilikpadi_session');
    session_start();
}

function require_login(): void
{
    $uid = $_SESSION['user']['uid'] ?? null;
    if (!is_string($uid) || $uid === '' || ($_SESSION['user']['role'] ?? null) !== 'Administrator') {
        $_SESSION = [];
        header('Location: page-login.php');
        exit;
    }

    require_once __DIR__ . '/firebase_auth.php';
    try {
        $user = firebase_auth_admin()->getUser($uid);
    } catch (Throwable $exception) {
        error_log('Administrator session verification failed: ' . $exception->getMessage());
        http_response_code(503);
        exit('Verifikasi sesi Firebase tidak tersedia. Coba kembali nanti.');
    }

    if (
        $user->disabled
        || !$user->emailVerified
        || ($user->customClaims['admin'] ?? false) !== true
    ) {
        $_SESSION = [];
        session_destroy();
        header('Location: page-login.php');
        exit;
    }
}

function escape_html(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function valid_csrf_token(?string $token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

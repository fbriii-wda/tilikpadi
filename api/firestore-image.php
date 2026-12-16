<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/firebase_auth.php';
require_once __DIR__ . '/../includes/firebase_images.php';

$path = $_GET['path'] ?? null;
if (!is_string($path)) {
    http_response_code(404);
    exit;
}

$isCatalogImage = preg_match('~^disease_catalog_images/[A-Za-z0-9_-]+$~D', $path) === 1;
$isScanImage = preg_match('~^user/[A-Za-z0-9_-]+/scan_images/[A-Za-z0-9_-]+$~D', $path) === 1;
if (!$isCatalogImage && !$isScanImage) {
    http_response_code(404);
    exit;
}
if (
    $isScanImage
    && (
        !is_string($_SESSION['user']['uid'] ?? null)
        || ($_SESSION['user']['role'] ?? null) !== 'Administrator'
    )
) {
    http_response_code(403);
    exit;
}
if ($isScanImage) {
    try {
        $administrator = firebase_auth_admin()->getUser((string) $_SESSION['user']['uid']);
        if (
            $administrator->disabled
            || !$administrator->emailVerified
            || ($administrator->customClaims['admin'] ?? false) !== true
        ) {
            http_response_code(403);
            exit;
        }
    } catch (Throwable $exception) {
        error_log('Scan image administrator verification failed: ' . $exception->getMessage());
        http_response_code(503);
        exit;
    }
}

try {
    $image = firebase_firestore_image($path);
    if ($image === null) {
        http_response_code(404);
        exit;
    }

    if (!in_array($image['content_type'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
        throw new UnexpectedValueException('Tipe gambar Firestore tidak diizinkan.');
    }

    header('Content-Type: ' . $image['content_type']);
    header('Content-Length: ' . strlen($image['bytes']));
    header('Cache-Control: public, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    echo $image['bytes'];
} catch (Throwable $exception) {
    error_log('Firestore catalog image request failed: ' . $exception->getMessage());
    http_response_code(500);
}

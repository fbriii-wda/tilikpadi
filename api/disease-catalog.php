<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/disease_catalog_local_storage.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=60');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['error' => 'Metode HTTP tidak didukung.'], JSON_THROW_ON_ERROR);
    exit;
}

try {
    $records = database()->query(
        'SELECT disease_name, cause, prevention, recommendation, image_path, updated_at
         FROM disease_catalog
         ORDER BY disease_name ASC'
    )->fetch_all(MYSQLI_ASSOC);

    foreach ($records as &$record) {
        $imagePath = (string) $record['image_path'];
        $record['image_url'] = null;
        if (disease_catalog_is_local_image($imagePath)) {
            try {
                $record['image_url'] = '../' . disease_catalog_local_image_url($imagePath);
            } catch (Throwable $exception) {
                error_log('Disease catalog API local image unavailable: ' . $exception->getMessage());
            }
        } elseif (
            $imagePath !== ''
            && is_string(getenv('FIREBASE_STORAGE_BUCKET'))
            && trim((string) getenv('FIREBASE_STORAGE_BUCKET')) !== ''
        ) {
            try {
                require_once __DIR__ . '/../includes/firebase_storage.php';
                $record['image_url'] = firebase_storage_image_url($imagePath);
            } catch (Throwable $exception) {
                error_log('Disease catalog API Firebase image unavailable: ' . $exception->getMessage());
            }
        }
        unset($record['image_path']);
    }
    unset($record);

    echo json_encode(['data' => $records], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    error_log('Disease catalog API request failed: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Katalog penyakit gagal dimuat dari MySQL.'], JSON_THROW_ON_ERROR);
}

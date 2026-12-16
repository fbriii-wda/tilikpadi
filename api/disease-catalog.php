<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/firebase.php';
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
    $documents = firebase_firestore_list_documents('disease_catalog');
    $records = [];
    foreach ($documents as $document) {
        $data = $document['data'];
        if (
            !is_string($data['disease_name'] ?? null)
            || !is_string($data['cause'] ?? null)
            || !is_string($data['recommendation'] ?? null)
        ) {
            error_log('Disease catalog document has invalid required fields: ' . $document['path']);
            continue;
        }

        $imagePath = is_string($data['image_path'] ?? null) ? $data['image_path'] : '';
        $record = [
            'disease_name' => $data['disease_name'],
            'cause' => $data['cause'],
            'prevention' => is_string($data['prevention'] ?? null) ? $data['prevention'] : '',
            'recommendation' => $data['recommendation'],
            'image_url' => null,
            'updated_at' => $data['updated_at'] instanceof DateTimeInterface
                ? $data['updated_at']->format(DATE_ATOM)
                : null,
        ];
        if (disease_catalog_is_local_image($imagePath)) {
            error_log('Disease catalog still references a local image: ' . $document['path']);
        } elseif (preg_match('~^disease_catalog_images/[A-Za-z0-9_-]+$~D', $imagePath) === 1) {
            $record['image_url'] = 'firestore-image.php?' . http_build_query(['path' => $imagePath]);
        } elseif ($imagePath !== '') {
            error_log('Disease catalog has a legacy or invalid image path: ' . $document['path']);
        }
        $records[] = $record;
    }

    usort(
        $records,
        static fn (array $first, array $second): int => strcasecmp($first['disease_name'], $second['disease_name'])
    );

    echo json_encode(['data' => $records], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    error_log('Disease catalog API request failed: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Katalog penyakit gagal dimuat dari Firebase.'], JSON_THROW_ON_ERROR);
}

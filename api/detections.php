<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/api_auth.php';
require_once __DIR__ . '/../includes/firebase.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

function detections_api_respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit;
}

function detections_api_integer_parameter(string $name, int $default, int $minimum, int $maximum): int
{
    if (!array_key_exists($name, $_GET)) {
        return $default;
    }

    $value = filter_var($_GET[$name], FILTER_VALIDATE_INT);
    if ($value === false || $value < $minimum || $value > $maximum) {
        detections_api_respond(400, ['error' => "Parameter {$name} tidak valid."]);
    }

    return $value;
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    detections_api_respond(405, ['error' => 'Metode HTTP tidak didukung.']);
}

try {
    $currentUser = api_auth_require_detection_user();
    $uid = $currentUser['uid'];
    $collectionPath = 'user/' . $uid . '/scan_history';

    if ($method === 'GET') {
        $limit = detections_api_integer_parameter('limit', 20, 1, 100);
        $offset = detections_api_integer_parameter('offset', 0, 0, 10000);
        $documents = firebase_firestore_list_documents($collectionPath);
        usort(
            $documents,
            static function (array $first, array $second): int {
                $firstTime = $first['data']['scannedAt'] ?? null;
                $secondTime = $second['data']['scannedAt'] ?? null;
                $firstTimestamp = $firstTime instanceof DateTimeInterface ? $firstTime->getTimestamp() : 0;
                $secondTimestamp = $secondTime instanceof DateTimeInterface ? $secondTime->getTimestamp() : 0;

                return $secondTimestamp <=> $firstTimestamp;
            }
        );

        $records = [];
        foreach (array_slice($documents, $offset, $limit) as $document) {
            $data = $document['data'];
            $labels = is_array($data['detectedLabels'] ?? null) ? $data['detectedLabels'] : [];
            $primaryLabel = is_string($labels[0] ?? null) ? $labels[0] : '';
            $confidenceMap = is_array($data['confidenceByLabel'] ?? null)
                ? $data['confidenceByLabel']
                : [];
            $scannedAt = $data['scannedAt'] ?? null;
            $records[] = [
                'id_detection' => $document['id'],
                'source_ref' => $document['id'],
                'nama_penyakit' => $primaryLabel,
                'confidence' => isset($confidenceMap[$primaryLabel])
                    ? (float) $confidenceMap[$primaryLabel]
                    : null,
                'severity' => is_string($data['severity'] ?? null) ? $data['severity'] : null,
                'tanggal_deteksi' => $scannedAt instanceof DateTimeInterface
                    ? $scannedAt->format(DATE_ATOM)
                    : null,
                'infected_ratio_percent' => isset($data['infectedRatioPercent'])
                    ? (float) $data['infectedRatioPercent']
                    : null,
                'image_path' => is_string($data['imageFirestorePath'] ?? null)
                    ? $data['imageFirestorePath']
                    : null,
            ];
        }

        detections_api_respond(200, [
            'data' => $records,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    $payload = api_auth_request_body();
    $allowedFields = [
        'nama_penyakit',
        'confidence',
        'severity',
        'infected_ratio_percent',
        'source_ref',
        'tanggal_deteksi',
    ];
    if (array_diff(array_keys($payload), $allowedFields) !== []) {
        detections_api_respond(400, ['error' => 'Body memuat field yang tidak didukung.']);
    }

    $diseaseName = $payload['nama_penyakit'] ?? null;
    if (!is_string($diseaseName) || trim($diseaseName) === '' || mb_strlen(trim($diseaseName), 'UTF-8') > 100) {
        detections_api_respond(422, ['error' => 'nama_penyakit wajib diisi dan maksimal 100 karakter.']);
    }
    $diseaseName = trim($diseaseName);

    $confidence = $payload['confidence'] ?? null;
    if (
        $confidence !== null
        && (
            (!is_int($confidence) && !is_float($confidence))
            || !is_finite((float) $confidence)
            || $confidence < 0
            || $confidence > 1
        )
    ) {
        detections_api_respond(422, ['error' => 'confidence harus berupa angka antara 0 dan 1 atau null.']);
    }

    $sourceRef = $payload['source_ref'] ?? null;
    if (
        !is_string($sourceRef)
        || preg_match('/^[A-Za-z0-9_-]{1,140}$/D', $sourceRef) !== 1
    ) {
        detections_api_respond(422, ['error' => 'source_ref wajib berupa ID dokumen yang valid.']);
    }

    $scannedAt = $payload['tanggal_deteksi'] ?? null;
    if ($scannedAt === null) {
        $scannedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    } elseif (
        !is_string($scannedAt)
        || strlen($scannedAt) > 40
        || preg_match('/[\x00-\x1F\x7F]/', $scannedAt) === 1
    ) {
        detections_api_respond(422, ['error' => 'tanggal_deteksi harus berupa tanggal ISO-8601 yang valid.']);
    } else {
        try {
            $scannedAt = new DateTimeImmutable($scannedAt);
        } catch (Throwable) {
            detections_api_respond(422, ['error' => 'tanggal_deteksi harus berupa tanggal ISO-8601 yang valid.']);
        }
    }

    $severity = $payload['severity'] ?? null;
    if ($severity !== null && (!is_string($severity) || mb_strlen(trim($severity), 'UTF-8') > 50)) {
        detections_api_respond(422, ['error' => 'severity harus berupa label tingkat keparahan yang valid.']);
    }
    $infectedRatio = $payload['infected_ratio_percent'] ?? null;
    if (
        $infectedRatio !== null
        && (
            (!is_int($infectedRatio) && !is_float($infectedRatio))
            || !is_finite((float) $infectedRatio)
            || $infectedRatio < 0
            || $infectedRatio > 100
        )
    ) {
        detections_api_respond(422, ['error' => 'infected_ratio_percent harus berupa angka antara 0 dan 100.']);
    }

    $documentPath = $collectionPath . '/' . $sourceRef;
    $existing = firebase_firestore_document($documentPath);
    $existingData = $existing['data'] ?? [];
    $labels = is_array($existingData['detectedLabels'] ?? null)
        ? array_values(array_filter($existingData['detectedLabels'], 'is_string'))
        : [];
    if (!in_array($diseaseName, $labels, true)) {
        $labels[] = $diseaseName;
    }
    $confidenceByLabel = is_array($existingData['confidenceByLabel'] ?? null)
        ? $existingData['confidenceByLabel']
        : [];
    if ($confidence !== null) {
        $confidenceByLabel[$diseaseName] = (float) $confidence;
    }

    $record = [
        'detectedLabels' => $labels,
        'confidenceByLabel' => $confidenceByLabel,
        'scannedAt' => $existingData['scannedAt'] ?? $scannedAt,
    ];
    if (is_string($existingData['imagePath'] ?? null)) {
        $record['imagePath'] = $existingData['imagePath'];
    }
    if (is_string($existingData['imageFirestorePath'] ?? null)) {
        $record['imageFirestorePath'] = $existingData['imageFirestorePath'];
    }
    if ($severity !== null) {
        $record['severity'] = trim($severity);
    }
    if ($infectedRatio !== null) {
        $record['infectedRatioPercent'] = (float) $infectedRatio;
    }

    firebase_firestore_set_document($documentPath, $record, true);

    detections_api_respond(201, [
        'message' => 'Hasil deteksi berhasil disimpan ke Firestore.',
        'id_detection' => $sourceRef,
        'image_path' => $record['imageFirestorePath'] ?? null,
    ]);
} catch (Throwable $exception) {
    error_log('Detection API request failed: ' . $exception->getMessage());
    detections_api_respond(500, ['error' => 'Permintaan deteksi gagal diproses. Periksa log PHP.']);
}

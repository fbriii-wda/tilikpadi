<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/api_auth.php';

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
    $connection = database();
    $currentUser = api_auth_require_detection_user($connection);
    $userId = $currentUser['id_user'];

    if ($method === 'GET') {
        $limit = detections_api_integer_parameter('limit', 20, 1, 100);
        $offset = detections_api_integer_parameter('offset', 0, 0, 10000);
        $statement = $connection->prepare(
            'SELECT id_detection, nama_penyakit, confidence, id_keparahan,
                tanggal_deteksi, infected_ratio_percent, NULLIF(image_path, \'\') AS image_path
             FROM detection
             WHERE id_user = ?
             ORDER BY tanggal_deteksi DESC, id_detection DESC
             LIMIT ? OFFSET ?'
        );
        $statement->bind_param('iii', $userId, $limit, $offset);
        $statement->execute();
        $records = $statement->get_result()->fetch_all(MYSQLI_ASSOC);

        foreach ($records as &$record) {
            $record['id_detection'] = (int) $record['id_detection'];
            $record['confidence'] = $record['confidence'] === null
                ? null
                : (float) $record['confidence'];
            $record['id_keparahan'] = $record['id_keparahan'] === null
                ? null
                : (int) $record['id_keparahan'];
            $record['infected_ratio_percent'] = $record['infected_ratio_percent'] === null
                ? null
                : (float) $record['infected_ratio_percent'];
        }
        unset($record);

        detections_api_respond(200, [
            'data' => $records,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    $contentType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
    if ($contentType !== 'application/json') {
        detections_api_respond(415, ['error' => 'Kirim data dengan Content-Type: application/json.']);
    }

    $rawBody = file_get_contents('php://input', false, null, 0, 16385);
    if (!is_string($rawBody) || strlen($rawBody) > 16384) {
        detections_api_respond(413, ['error' => 'Ukuran permintaan melebihi batas 16 KB.']);
    }

    try {
        $payload = json_decode($rawBody, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        detections_api_respond(400, ['error' => 'Body permintaan harus berupa JSON yang valid.']);
    }
    if (!is_array($payload)) {
        detections_api_respond(400, ['error' => 'Body permintaan harus berupa objek JSON.']);
    }

    $allowedFields = [
        'nama_penyakit',
        'confidence',
        'severity',
        'infected_ratio_percent',
        'image_path',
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
    if ($confidence !== null) {
        if (
            (!is_int($confidence) && !is_float($confidence))
            || !is_finite((float) $confidence)
            || $confidence < 0
            || $confidence > 1
        ) {
            detections_api_respond(422, ['error' => 'confidence harus berupa angka antara 0 dan 1 atau null untuk data lama yang belum memilikinya.']);
        }
        $confidence = (float) $confidence;
    }

    $sourceRef = $payload['source_ref'] ?? null;
    if (
        $sourceRef !== null
        && (
            !is_string($sourceRef)
            || trim($sourceRef) === ''
            || strlen($sourceRef) > 160
            || preg_match('/[\x00-\x1F\x7F]/', $sourceRef) === 1
        )
    ) {
        detections_api_respond(422, ['error' => 'source_ref harus berupa ID sumber maksimal 160 byte tanpa karakter kontrol.']);
    }
    if ($confidence === null && $sourceRef === null) {
        detections_api_respond(422, ['error' => 'confidence hanya boleh null untuk data lama dengan source_ref yang stabil.']);
    }

    $infectedRatio = $payload['infected_ratio_percent'] ?? null;
    if ($infectedRatio !== null) {
        if (
            (!is_int($infectedRatio) && !is_float($infectedRatio))
            || !is_finite((float) $infectedRatio)
            || $infectedRatio < 0
            || $infectedRatio > 100
        ) {
            detections_api_respond(422, ['error' => 'infected_ratio_percent harus berupa angka antara 0 dan 100.']);
        }
        $infectedRatio = (float) $infectedRatio;
    }

    $imagePath = $payload['image_path'] ?? '';
    if (!is_string($imagePath) || strlen($imagePath) > 255 || preg_match('/[\x00-\x1F\x7F]/', $imagePath) === 1) {
        detections_api_respond(422, ['error' => 'image_path harus berupa path citra maksimal 255 byte tanpa karakter kontrol.']);
    }

    $scannedAt = $payload['tanggal_deteksi'] ?? null;
    if ($scannedAt === null) {
        $scannedAt = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))
            ->format('Y-m-d H:i:s');
    } elseif (
        !is_string($scannedAt)
        || strlen($scannedAt) > 40
        || preg_match('/[\x00-\x1F\x7F]/', $scannedAt) === 1
    ) {
        detections_api_respond(422, ['error' => 'tanggal_deteksi harus berupa tanggal ISO-8601 yang valid.']);
    } else {
        try {
            $scannedAt = (new DateTimeImmutable($scannedAt))
                ->setTimezone(new DateTimeZone('Asia/Jakarta'))
                ->format('Y-m-d H:i:s');
        } catch (Throwable) {
            detections_api_respond(422, ['error' => 'tanggal_deteksi harus berupa tanggal ISO-8601 yang valid.']);
        }
    }

    $severityId = null;
    if (array_key_exists('severity', $payload) && $payload['severity'] !== null) {
        $severity = $payload['severity'];
        if (!is_string($severity) || trim($severity) === '' || mb_strlen(trim($severity), 'UTF-8') > 50) {
            detections_api_respond(422, ['error' => 'severity harus berupa label tingkat keparahan yang valid.']);
        }

        $severity = trim($severity);
        $severityStatement = $connection->prepare(
            'SELECT id_keparahan FROM tingkat_keparahan WHERE label_keparahan = ? LIMIT 1'
        );
        $severityStatement->bind_param('s', $severity);
        $severityStatement->execute();
        $severityRecord = $severityStatement->get_result()->fetch_assoc();
        if (!is_array($severityRecord)) {
            detections_api_respond(422, ['error' => 'Label severity tidak ditemukan.']);
        }
        $severityId = (int) $severityRecord['id_keparahan'];
    }

    $insert = $connection->prepare(
        'INSERT INTO detection
            (id_user, image_path, source_ref, nama_penyakit, confidence,
             id_keparahan, infected_ratio_percent, tanggal_deteksi)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE id_detection = LAST_INSERT_ID(id_detection)'
    );
    $insert->bind_param(
        'isssdids',
        $userId,
        $imagePath,
        $sourceRef,
        $diseaseName,
        $confidence,
        $severityId,
        $infectedRatio,
        $scannedAt
    );
    $insert->execute();

    detections_api_respond(201, [
        'message' => 'Hasil deteksi berhasil disimpan.',
        'id_detection' => $insert->insert_id,
    ]);
} catch (Throwable $exception) {
    error_log('Detection API request failed: ' . $exception->getMessage());
    detections_api_respond(500, ['error' => 'Permintaan deteksi gagal diproses. Periksa log PHP.']);
}

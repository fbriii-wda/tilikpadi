<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/firebase.php';

$apply = in_array('--apply', $argv, true);
$records = database()->query(
    'SELECT detection.id_detection, detection.source_ref, detection.nama_penyakit,
        detection.confidence, detection.tanggal_deteksi,
        detection.infected_ratio_percent, severity.label_keparahan,
        user.firebase_uid
     FROM detection
     INNER JOIN `user` AS user ON user.id_user = detection.id_user
     LEFT JOIN tingkat_keparahan AS severity
        ON severity.id_keparahan = detection.id_keparahan
     ORDER BY detection.id_detection'
)->fetch_all(MYSQLI_ASSOC);

$plan = [];
$missingDocuments = 0;
$invalidMappings = 0;
foreach ($records as $record) {
    $uid = $record['firebase_uid'];
    $sourceRef = $record['source_ref'];
    if (
        !is_string($uid)
        || $uid === ''
        || !is_string($sourceRef)
        || preg_match('/^[A-Za-z0-9_-]{1,140}$/D', $sourceRef) !== 1
    ) {
        $invalidMappings++;
        continue;
    }

    $documentPath = 'user/' . $uid . '/scan_history/' . $sourceRef;
    $document = firebase_firestore_document($documentPath);
    if ($document === null) {
        $missingDocuments++;
        continue;
    }

    $data = $document['data'];
    $labels = is_array($data['detectedLabels'] ?? null)
        ? array_values(array_filter($data['detectedLabels'], 'is_string'))
        : [];
    $diseaseName = trim((string) $record['nama_penyakit']);
    if ($diseaseName !== '' && !in_array($diseaseName, $labels, true)) {
        $labels[] = $diseaseName;
    }
    $confidenceByLabel = is_array($data['confidenceByLabel'] ?? null)
        ? $data['confidenceByLabel']
        : [];
    if ($record['confidence'] !== null && $diseaseName !== '') {
        $confidenceByLabel[$diseaseName] = (float) $record['confidence'];
    }

    try {
        $scannedAt = $data['scannedAt'] ?? new DateTimeImmutable(
            (string) $record['tanggal_deteksi'],
            new DateTimeZone('Asia/Jakarta')
        );
    } catch (Throwable $exception) {
        throw new RuntimeException(
            'Invalid scan timestamp in legacy detection row ' . (int) $record['id_detection'],
            0,
            $exception
        );
    }
    if (!$scannedAt instanceof DateTimeInterface) {
        $invalidMappings++;
        continue;
    }

    $fields = [
        'detectedLabels' => $labels,
        'confidenceByLabel' => $confidenceByLabel,
        'scannedAt' => $scannedAt,
        'legacyDetectionId' => (int) $record['id_detection'],
        'legacyMetadataImportedAt' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
    ];
    if (is_string($record['label_keparahan']) && trim($record['label_keparahan']) !== '') {
        $fields['severity'] = trim($record['label_keparahan']);
    }
    if ($record['infected_ratio_percent'] !== null) {
        $fields['infectedRatioPercent'] = (float) $record['infected_ratio_percent'];
    }

    $plan[] = ['path' => $documentPath, 'fields' => $fields];
}

if (!$apply) {
    echo 'DRY RUN: ' . count($records) . ' MySQL detections inspected; '
        . count($plan) . ' match Firestore scan documents; '
        . $missingDocuments . ' scan documents are missing; '
        . $invalidMappings . " mappings are invalid.\n";
    echo "Run with --apply to merge legacy confidence/severity fields into matching Firestore scans.\n";
    exit($missingDocuments === 0 && $invalidMappings === 0 ? 0 : 1);
}

if ($missingDocuments !== 0 || $invalidMappings !== 0 || count($plan) !== count($records)) {
    throw new RuntimeException('Migration stopped before writing because one or more MySQL detections do not map to a valid Firestore scan.');
}

foreach ($plan as $entry) {
    firebase_firestore_set_document($entry['path'], $entry['fields']);
}

echo 'Firebase migration complete: merged metadata for ' . count($plan) . " existing scan documents.\n";
echo "MySQL rows and all existing Firestore scan documents were retained.\n";

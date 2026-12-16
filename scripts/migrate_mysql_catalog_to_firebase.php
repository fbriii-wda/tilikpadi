<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/firebase.php';
require_once __DIR__ . '/../includes/firebase_images.php';
require_once __DIR__ . '/../includes/disease_catalog_local_storage.php';

$apply = in_array('--apply', $argv, true);
$connection = database();
$catalogRecords = $connection->query(
    'SELECT id, disease_name, cause, prevention, infected_ratio, recommendation, image_path
     FROM disease_catalog
     ORDER BY id'
)->fetch_all(MYSQLI_ASSOC);
$severityRecords = $connection->query(
    'SELECT id_keparahan, label_keparahan, deskripsi
     FROM tingkat_keparahan
     ORDER BY id_keparahan'
)->fetch_all(MYSQLI_ASSOC);

if (!$apply) {
    $localImages = 0;
    foreach ($catalogRecords as $record) {
        $imagePath = (string) ($record['image_path'] ?? '');
        if (disease_catalog_is_local_image($imagePath)) {
            $filename = substr($imagePath, strlen(DISEASE_CATALOG_LOCAL_IMAGE_PREFIX));
            if (is_file(__DIR__ . '/../uploads/disease_catalog/' . $filename)) {
                $localImages++;
            }
        }
    }

    echo 'DRY RUN: ' . count($catalogRecords) . ' disease records, '
        . $localImages . ' available local images, and '
        . count($severityRecords) . " severity levels will be copied to Firebase.\n";
    echo "Run with --apply to write Firebase documents and Firestore image documents.\n";
    exit(0);
}

$preparedImages = [];
foreach ($catalogRecords as $record) {
    $imagePath = (string) ($record['image_path'] ?? '');
    if (!disease_catalog_is_local_image($imagePath)) {
        continue;
    }

    $filename = substr($imagePath, strlen(DISEASE_CATALOG_LOCAL_IMAGE_PREFIX));
    $localPath = __DIR__ . '/../uploads/disease_catalog/' . $filename;
    if (!is_file($localPath) || !is_readable($localPath)) {
        throw new RuntimeException('Local catalog image is unavailable: ' . $filename);
    }
    $preparedImages[(int) $record['id']] = firebase_firestore_prepare_image($localPath);
}

$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$catalogWritten = 0;
$imagesUploaded = 0;
$severityWritten = 0;

foreach ($catalogRecords as $record) {
    $legacyId = (int) $record['id'];
    $documentPath = 'disease_catalog/mysql-' . $legacyId;
    $migrationSource = 'mysql:disease_catalog:' . $legacyId;
    $existing = firebase_firestore_document($documentPath);
    if (
        $existing !== null
        && ($existing['data']['migration_source'] ?? null) !== $migrationSource
    ) {
        throw new RuntimeException('Target Firestore document already exists: ' . $documentPath);
    }

    $imagePath = is_string($existing['data']['image_path'] ?? null)
        ? $existing['data']['image_path']
        : '';
    $legacyImagePath = (string) ($record['image_path'] ?? '');
    if ($imagePath === '' && disease_catalog_is_local_image($legacyImagePath)) {
        $imagePath = 'disease_catalog_images/mysql-' . $legacyId;
        $imageDocument = firebase_firestore_document($imagePath);
        if ($imageDocument === null) {
            $filename = substr($legacyImagePath, strlen(DISEASE_CATALOG_LOCAL_IMAGE_PREFIX));
            $preparedImage = $preparedImages[$legacyId] ?? null;
            if (!is_array($preparedImage)) {
                throw new RuntimeException('Prepared catalog image is unavailable: ' . $filename);
            }
            firebase_firestore_set_document($imagePath, [
                'image' => $preparedImage['bytes'],
                'content_type' => $preparedImage['content_type'],
                'size_bytes' => $preparedImage['size_bytes'],
                'updated_at' => $now,
            ], false);
        }
        $imagesUploaded++;
    }

    firebase_firestore_set_document($documentPath, [
        'disease_name' => (string) $record['disease_name'],
        'cause' => (string) $record['cause'],
        'prevention' => (string) ($record['prevention'] ?? ''),
        'infected_ratio' => $record['infected_ratio'] === null
            ? null
            : (float) $record['infected_ratio'],
        'recommendation' => (string) $record['recommendation'],
        'image_path' => $imagePath,
        'created_at' => $existing['data']['created_at'] ?? $now,
        'updated_at' => $now,
        'migration_source' => $migrationSource,
    ], false);
    $catalogWritten++;
}

foreach ($severityRecords as $record) {
    $legacyId = (int) $record['id_keparahan'];
    $documentPath = 'severity_levels/mysql-' . $legacyId;
    $migrationSource = 'mysql:tingkat_keparahan:' . $legacyId;
    $existing = firebase_firestore_document($documentPath);
    if (
        $existing !== null
        && ($existing['data']['migration_source'] ?? null) !== $migrationSource
    ) {
        throw new RuntimeException('Target Firestore document already exists: ' . $documentPath);
    }

    firebase_firestore_set_document($documentPath, [
        'label' => (string) $record['label_keparahan'],
        'description' => (string) ($record['deskripsi'] ?? ''),
        'migration_source' => $migrationSource,
    ], false);
    $severityWritten++;
}

echo 'Firebase migration complete: ' . $catalogWritten . ' disease records, '
    . $imagesUploaded . ' Firestore image documents, and ' . $severityWritten . " severity levels written.\n";
echo "MySQL rows and local images were left unchanged as a rollback source.\n";

<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/api_auth.php';
require_once __DIR__ . '/../includes/firebase.php';
require_once __DIR__ . '/../includes/firebase_images.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

function detection_image_api_respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    detection_image_api_respond(405, ['error' => 'Metode HTTP tidak didukung.']);
}

$contentType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
if ($contentType !== 'multipart/form-data') {
    detection_image_api_respond(415, ['error' => 'Kirim foto dengan Content-Type: multipart/form-data.']);
}

$imageDocumentPath = null;
try {
    $currentUser = api_auth_require_detection_user();
    $uid = $currentUser['uid'];

    $contentLength = filter_var($_SERVER['CONTENT_LENGTH'] ?? null, FILTER_VALIDATE_INT);
    if ($contentLength !== false && $contentLength > 11 * 1024 * 1024) {
        detection_image_api_respond(413, ['error' => 'Ukuran permintaan foto melebihi 10 MB.']);
    }

    if (array_diff(array_keys($_POST), ['source_ref']) !== [] || array_diff(array_keys($_FILES), ['image']) !== []) {
        detection_image_api_respond(400, ['error' => 'Permintaan foto memuat field yang tidak didukung.']);
    }

    $sourceRef = $_POST['source_ref'] ?? null;
    if (!is_string($sourceRef) || preg_match('/^[A-Za-z0-9_-]{1,140}$/D', $sourceRef) !== 1) {
        detection_image_api_respond(422, ['error' => 'source_ref wajib berupa ID dokumen yang valid.']);
    }

    $file = $_FILES['image'] ?? null;
    if (!is_array($file) || !isset($file['error'], $file['tmp_name'])) {
        detection_image_api_respond(400, ['error' => 'File image wajib disertakan.']);
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            detection_image_api_respond(413, ['error' => 'Ukuran gambar melebihi batas 10 MB.']);
        }
        detection_image_api_respond(400, ['error' => 'Upload gambar gagal diterima.']);
    }

    $temporaryPath = $file['tmp_name'];
    if (!is_string($temporaryPath) || !is_uploaded_file($temporaryPath)) {
        detection_image_api_respond(400, ['error' => 'Berkas gambar yang diunggah tidak valid.']);
    }

    $fileSize = filesize($temporaryPath);
    if (!is_int($fileSize) || $fileSize < 1 || $fileSize > 10 * 1024 * 1024) {
        detection_image_api_respond(413, ['error' => 'Ukuran gambar harus lebih dari 0 dan maksimal 10 MB.']);
    }

    $scanDocumentPath = 'user/' . $uid . '/scan_history/' . $sourceRef;
    if (firebase_firestore_document($scanDocumentPath) === null) {
        detection_image_api_respond(404, ['error' => 'Data deteksi belum tersimpan untuk akun ini.']);
    }

    $imageDocumentPath = 'user/' . $uid . '/scan_images/' . $sourceRef;
    if (firebase_firestore_image($imageDocumentPath) !== null) {
        firebase_firestore_set_document($scanDocumentPath, [
            'imageFirestorePath' => $imageDocumentPath,
        ]);
        detection_image_api_respond(200, ['image_path' => $imageDocumentPath]);
    }

    firebase_firestore_store_image($imageDocumentPath, $temporaryPath);
    firebase_firestore_set_document($scanDocumentPath, [
        'imageFirestorePath' => $imageDocumentPath,
    ]);

    detection_image_api_respond(201, ['image_path' => $imageDocumentPath]);
} catch (InvalidArgumentException $exception) {
    detection_image_api_respond(422, ['error' => $exception->getMessage()]);
} catch (Throwable $exception) {
    if (is_string($imageDocumentPath)) {
        try {
            firebase_firestore_delete_document($imageDocumentPath);
        } catch (Throwable $cleanupException) {
            error_log('Firestore scan image cleanup failed: ' . $cleanupException->getMessage());
        }
    }
    error_log('Detection image API request failed: ' . $exception->getMessage());
    detection_image_api_respond(500, ['error' => 'Foto deteksi gagal disimpan ke Firestore.']);
}

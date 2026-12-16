<?php

declare(strict_types=1);

require_once __DIR__ . '/firebase.php';

const FIREBASE_FIRESTORE_IMAGE_MAX_BYTES = 716800;

function firebase_firestore_prepare_image(string $temporaryPath): array
{
    if (!is_file($temporaryPath) || !is_readable($temporaryPath)) {
        throw new RuntimeException('Berkas gambar tidak dapat dibaca.');
    }

    $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
    set_error_handler(
        static function (int $severity, string $message): never {
            throw new ErrorException($message, 0, $severity);
        }
    );
    try {
        $imageInfo = getimagesize($temporaryPath);
    } catch (ErrorException) {
        $imageInfo = false;
    } finally {
        restore_error_handler();
    }
    $mimeTypes = [
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_WEBP => 'image/webp',
    ];
    if (
        !is_array($imageInfo)
        || !isset($mimeTypes[$imageInfo[2] ?? null])
        || $mimeType !== $mimeTypes[$imageInfo[2]]
    ) {
        throw new InvalidArgumentException('Format gambar harus JPG, PNG, atau WEBP yang valid.');
    }

    $bytes = file_get_contents($temporaryPath);
    if (!is_string($bytes) || $bytes === '') {
        throw new RuntimeException('Berkas gambar kosong atau tidak dapat dibaca.');
    }
    if (strlen($bytes) <= FIREBASE_FIRESTORE_IMAGE_MAX_BYTES) {
        return [
            'bytes' => new FirebaseFirestoreBytes($bytes),
            'content_type' => $mimeType,
            'size_bytes' => strlen($bytes),
        ];
    }

    if (!function_exists('imagecreatefromstring')) {
        throw new RuntimeException('GD diperlukan untuk mengecilkan gambar agar sesuai batas Firestore.');
    }

    set_error_handler(
        static function (int $severity, string $message): never {
            throw new ErrorException($message, 0, $severity);
        }
    );
    try {
        $source = imagecreatefromstring($bytes);
    } catch (ErrorException) {
        $source = false;
    } finally {
        restore_error_handler();
    }
    if ($source === false) {
        throw new InvalidArgumentException('Gambar tidak dapat diproses.');
    }

    $width = imagesx($source);
    $height = imagesy($source);
    $scales = [1.0, 0.8, 0.65, 0.5, 0.4, 0.3, 0.22];
    $qualities = [82, 72, 62, 52];
    foreach ($scales as $scale) {
        $targetWidth = max(1, (int) floor($width * $scale));
        $targetHeight = max(1, (int) floor($height * $scale));
        $resized = imagecreatetruecolor($targetWidth, $targetHeight);
        $background = imagecolorallocate($resized, 255, 255, 255);
        imagefill($resized, 0, 0, $background);
        imagecopyresampled(
            $resized,
            $source,
            0,
            0,
            0,
            0,
            $targetWidth,
            $targetHeight,
            $width,
            $height
        );

        foreach ($qualities as $quality) {
            ob_start();
            imagejpeg($resized, null, $quality);
            $compressed = ob_get_clean();
            if (is_string($compressed) && strlen($compressed) <= FIREBASE_FIRESTORE_IMAGE_MAX_BYTES) {
                imagedestroy($resized);
                imagedestroy($source);

                return [
                    'bytes' => new FirebaseFirestoreBytes($compressed),
                    'content_type' => 'image/jpeg',
                    'size_bytes' => strlen($compressed),
                ];
            }
        }

        imagedestroy($resized);
    }

    imagedestroy($source);
    throw new InvalidArgumentException('Gambar terlalu besar untuk batas penyimpanan Firestore.');
}

function firebase_firestore_store_image(string $documentPath, string $temporaryPath): array
{
    $image = firebase_firestore_prepare_image($temporaryPath);
    $document = firebase_firestore_set_document(
        $documentPath,
        [
            'image' => $image['bytes'],
            'content_type' => $image['content_type'],
            'size_bytes' => $image['size_bytes'],
            'updated_at' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
        ],
        false
    );

    return [
        'path' => $document['path'],
        'content_type' => $image['content_type'],
        'size_bytes' => $image['size_bytes'],
    ];
}

function firebase_firestore_image(string $documentPath): ?array
{
    $document = firebase_firestore_document($documentPath);
    if ($document === null) {
        return null;
    }

    $bytes = $document['data']['image'] ?? null;
    $contentType = $document['data']['content_type'] ?? null;
    if (!$bytes instanceof FirebaseFirestoreBytes || !is_string($contentType)) {
        throw new UnexpectedValueException('Dokumen gambar Firestore memiliki format yang tidak valid.');
    }

    return [
        'bytes' => $bytes->bytes,
        'content_type' => $contentType,
    ];
}

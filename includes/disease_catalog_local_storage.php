<?php

declare(strict_types=1);

const DISEASE_CATALOG_LOCAL_IMAGE_PREFIX = 'local:disease-catalog/';

function disease_catalog_is_local_image(string $imagePath): bool
{
    return preg_match(
        '/^' . preg_quote(DISEASE_CATALOG_LOCAL_IMAGE_PREFIX, '/') . '[a-f0-9]{32}\.(?:jpg|png|webp)$/D',
        $imagePath
    ) === 1;
}

function disease_catalog_store_local_image(string $temporaryPath, string $extension): string
{
    if (!is_uploaded_file($temporaryPath)) {
        throw new InvalidArgumentException('Berkas gambar tidak valid. Silakan pilih ulang berkas.');
    }
    if (!in_array($extension, ['jpg', 'png', 'webp'], true)) {
        throw new InvalidArgumentException('Format gambar harus JPG, PNG, atau WEBP.');
    }

    $directory = __DIR__ . '/../uploads/disease_catalog';
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('Folder penyimpanan gambar lokal tidak dapat dibuat.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extension;
    $destination = $directory . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($temporaryPath, $destination)) {
        throw new RuntimeException('Gambar tidak dapat disimpan ke folder lokal.');
    }

    return DISEASE_CATALOG_LOCAL_IMAGE_PREFIX . $filename;
}

function disease_catalog_local_image_url(string $imagePath): string
{
    if (!disease_catalog_is_local_image($imagePath)) {
        throw new InvalidArgumentException('Path gambar katalog lokal tidak valid.');
    }

    $filename = substr($imagePath, strlen(DISEASE_CATALOG_LOCAL_IMAGE_PREFIX));
    $filePath = __DIR__ . '/../uploads/disease_catalog/' . $filename;
    if (!is_file($filePath)) {
        throw new RuntimeException('Berkas gambar katalog lokal tidak ditemukan.');
    }

    return 'uploads/disease_catalog/' . rawurlencode($filename);
}

function disease_catalog_delete_local_image(string $imagePath): void
{
    if (!disease_catalog_is_local_image($imagePath)) {
        throw new InvalidArgumentException('Path gambar katalog lokal tidak valid.');
    }

    $filename = substr($imagePath, strlen(DISEASE_CATALOG_LOCAL_IMAGE_PREFIX));
    $filePath = __DIR__ . '/../uploads/disease_catalog/' . $filename;
    if (is_file($filePath) && !unlink($filePath)) {
        throw new RuntimeException('Berkas gambar katalog lokal tidak dapat dihapus.');
    }
}

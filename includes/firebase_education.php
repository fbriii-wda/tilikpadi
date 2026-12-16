<?php

declare(strict_types=1);

require_once __DIR__ . '/firebase.php';

function firebase_education_normalize_name(string $name): string
{
    return mb_strtolower(trim($name), 'UTF-8');
}

function firebase_education_catalog_index(): array
{
    $catalog = [];
    foreach (firebase_firestore_list_documents('disease_catalog') as $document) {
        $name = $document['data']['disease_name'] ?? null;
        if (!is_string($name) || trim($name) === '') {
            continue;
        }

        $segments = explode('/', (string) $document['path']);
        $id = end($segments);
        if (!is_string($id) || preg_match('/^[A-Za-z0-9_-]{1,140}$/D', $id) !== 1) {
            continue;
        }

        $catalog[firebase_education_normalize_name($name)] = [
            'id' => $id,
            'name' => trim($name),
        ];
    }

    return $catalog;
}

function firebase_education_document_id(string $name, ?string $catalogId = null): string
{
    if ($catalogId !== null && preg_match('/^[A-Za-z0-9_-]{1,140}$/D', $catalogId) === 1) {
        return $catalogId;
    }

    $normalizedName = firebase_education_normalize_name($name);
    if ($normalizedName === '') {
        throw new InvalidArgumentException('Nama penyakit tidak boleh kosong.');
    }

    return 'custom-' . substr(hash('sha256', $normalizedName), 0, 40);
}

<?php

declare(strict_types=1);

use Google\Auth\Credentials\ServiceAccountCredentials;
use GuzzleHttp\Client;
use Kreait\Firebase\Factory;

require_once __DIR__ . '/../vendor/autoload.php';

final class FirebaseFirestoreBytes
{
    public function __construct(public readonly string $bytes)
    {
    }
}

function firebase_firestore_access(): array
{
    $credentialsPath = getenv('FIREBASE_CREDENTIALS') ?: __DIR__ . '/../config/firebase_key.json';

    if (!is_file($credentialsPath) || !is_readable($credentialsPath)) {
        throw new RuntimeException('Kredensial Firebase tidak ditemukan atau tidak dapat dibaca.');
    }

    $serviceAccount = json_decode(
        (string) file_get_contents($credentialsPath),
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    if (
        !is_array($serviceAccount)
        || !isset($serviceAccount['project_id'])
        || !is_string($serviceAccount['project_id'])
        || $serviceAccount['project_id'] === ''
    ) {
        throw new RuntimeException('Kredensial Firebase tidak memiliki project_id yang valid.');
    }

    $credentials = new ServiceAccountCredentials(
        ['https://www.googleapis.com/auth/datastore'],
        $serviceAccount
    );
    $token = $credentials->fetchAuthToken();
    $accessToken = $token['access_token'] ?? null;

    if (!is_string($accessToken) || $accessToken === '') {
        throw new RuntimeException('Token akses Firebase tidak tersedia.');
    }

    return [
        'project_id' => $serviceAccount['project_id'],
        'access_token' => $accessToken,
        'client' => new Client(['timeout' => 10]),
    ];
}

function firebase_firestore_collection_documents(string $collectionId): array
{
    if ($collectionId === '' || str_contains($collectionId, '/')) {
        throw new InvalidArgumentException('ID koleksi Firestore tidak valid.');
    }

    $access = firebase_firestore_access();
    $projectId = rawurlencode($access['project_id']);
    $collectionId = rawurlencode($collectionId);
    $url = "https://firestore.googleapis.com/v1/projects/{$projectId}/databases/(default)/documents/{$collectionId}";
    $documents = [];
    $pageToken = null;

    do {
        $query = ['pageSize' => 1000];
        if ($pageToken !== null) {
            $query['pageToken'] = $pageToken;
        }

        $response = $access['client']->get($url, [
            'headers' => ['Authorization' => 'Bearer ' . $access['access_token']],
            'query' => $query,
        ]);
        $page = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $documents = array_merge($documents, $page['documents'] ?? []);
        $pageToken = $page['nextPageToken'] ?? null;
    } while (is_string($pageToken) && $pageToken !== '');

    return $documents;
}

function firebase_firestore_document(string $documentPath): ?array
{
    $segments = firebase_firestore_validate_document_path($documentPath);
    $access = firebase_firestore_access();
    $projectId = rawurlencode($access['project_id']);
    $encodedPath = implode('/', array_map('rawurlencode', $segments));
    $url = "https://firestore.googleapis.com/v1/projects/{$projectId}/databases/(default)/documents/{$encodedPath}";

    try {
        $response = $access['client']->get($url, [
            'headers' => ['Authorization' => 'Bearer ' . $access['access_token']],
        ]);
    } catch (\GuzzleHttp\Exception\ClientException $exception) {
        if ($exception->getResponse()?->getStatusCode() === 404) {
            return null;
        }

        throw $exception;
    }

    $document = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

    return firebase_firestore_decode_document($document);
}

function firebase_firestore_list_documents(string $collectionPath): array
{
    $segments = explode('/', $collectionPath);
    if (
        $segments === []
        || count($segments) % 2 !== 1
        || array_filter($segments, static fn (string $segment): bool => $segment === '') !== []
    ) {
        throw new InvalidArgumentException('Jalur koleksi Firestore tidak valid.');
    }
    foreach ($segments as $segment) {
        if (preg_match('/[\x00-\x20\x7F]/', $segment) === 1) {
            throw new InvalidArgumentException('Jalur koleksi Firestore tidak valid.');
        }
    }

    $access = firebase_firestore_access();
    $projectId = rawurlencode($access['project_id']);
    $encodedPath = implode('/', array_map('rawurlencode', $segments));
    $url = "https://firestore.googleapis.com/v1/projects/{$projectId}/databases/(default)/documents/{$encodedPath}";
    $documents = [];
    $pageToken = null;

    do {
        $query = ['pageSize' => 1000];
        if ($pageToken !== null) {
            $query['pageToken'] = $pageToken;
        }

        $response = $access['client']->get($url, [
            'headers' => ['Authorization' => 'Bearer ' . $access['access_token']],
            'query' => $query,
        ]);
        $page = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        foreach ($page['documents'] ?? [] as $document) {
            $documents[] = firebase_firestore_decode_document($document);
        }
        $pageToken = $page['nextPageToken'] ?? null;
    } while (is_string($pageToken) && $pageToken !== '');

    return $documents;
}

function firebase_firestore_collection_group_documents(string $collectionId): array
{
    if ($collectionId === '' || str_contains($collectionId, '/') || preg_match('/[\x00-\x20\x7F]/', $collectionId) === 1) {
        throw new InvalidArgumentException('ID koleksi Firestore tidak valid.');
    }

    $access = firebase_firestore_access();
    $projectId = rawurlencode($access['project_id']);
    $url = "https://firestore.googleapis.com/v1/projects/{$projectId}/databases/(default)/documents:runQuery";
    $response = $access['client']->post($url, [
        'headers' => ['Authorization' => 'Bearer ' . $access['access_token']],
        'json' => [
            'structuredQuery' => [
                'from' => [[
                    'collectionId' => $collectionId,
                    'allDescendants' => true,
                ]],
            ],
        ],
    ]);
    $results = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    $documents = [];
    foreach ($results as $result) {
        if (isset($result['document']) && is_array($result['document'])) {
            $documents[] = firebase_firestore_decode_document($result['document']);
        }
    }

    return $documents;
}

function firebase_firestore_set_document(string $documentPath, array $data, bool $merge = true): array
{
    $segments = firebase_firestore_validate_document_path($documentPath);
    if ($data === []) {
        throw new InvalidArgumentException('Dokumen Firestore tidak boleh kosong.');
    }

    if ($merge) {
        $existing = firebase_firestore_document($documentPath);
        if ($existing !== null) {
            $data = array_replace($existing['data'], $data);
        }
    }

    $fields = [];
    foreach ($data as $key => $value) {
        if (!is_string($key) || $key === '' || preg_match('/[\x00-\x1F\x7F]/', $key) === 1) {
            throw new InvalidArgumentException('Nama field Firestore tidak valid.');
        }
        $fields[$key] = firebase_firestore_encode_value($value);
    }

    $access = firebase_firestore_access();
    $projectId = rawurlencode($access['project_id']);
    $encodedPath = implode('/', array_map('rawurlencode', $segments));
    $url = "https://firestore.googleapis.com/v1/projects/{$projectId}/databases/(default)/documents/{$encodedPath}";
    $response = $access['client']->patch($url, [
        'headers' => ['Authorization' => 'Bearer ' . $access['access_token']],
        'json' => ['fields' => $fields],
    ]);
    $document = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

    return firebase_firestore_decode_document($document);
}

function firebase_firestore_delete_document(string $documentPath): void
{
    $segments = firebase_firestore_validate_document_path($documentPath);
    $access = firebase_firestore_access();
    $projectId = rawurlencode($access['project_id']);
    $encodedPath = implode('/', array_map('rawurlencode', $segments));
    $url = "https://firestore.googleapis.com/v1/projects/{$projectId}/databases/(default)/documents/{$encodedPath}";

    try {
        $access['client']->delete($url, [
            'headers' => ['Authorization' => 'Bearer ' . $access['access_token']],
        ]);
    } catch (\GuzzleHttp\Exception\ClientException $exception) {
        if ($exception->getResponse()?->getStatusCode() !== 404) {
            throw $exception;
        }
    }
}

function firebase_firestore_validate_document_path(string $documentPath): array
{
    $segments = explode('/', $documentPath);
    if (
        count($segments) < 2
        || count($segments) % 2 !== 0
        || array_filter($segments, static fn (string $segment): bool => $segment === '') !== []
    ) {
        throw new InvalidArgumentException('Jalur dokumen Firestore tidak valid.');
    }
    foreach ($segments as $segment) {
        if (preg_match('/[\x00-\x20\x7F]/', $segment) === 1) {
            throw new InvalidArgumentException('Jalur dokumen Firestore tidak valid.');
        }
    }

    return $segments;
}

function firebase_firestore_decode_document(array $document): array
{
    $name = $document['name'] ?? '';
    $segments = explode('/', (string) $name);

    return [
        'id' => (string) end($segments),
        'path' => preg_replace('~^projects/[^/]+/databases/\\(default\\)/documents/~', '', (string) $name),
        'data' => firebase_firestore_decode_fields($document['fields'] ?? []),
    ];
}

function firebase_firestore_decode_fields(array $fields): array
{
    $decoded = [];
    foreach ($fields as $key => $value) {
        if (is_string($key) && is_array($value)) {
            $decoded[$key] = firebase_firestore_decode_value($value);
        }
    }

    return $decoded;
}

function firebase_firestore_decode_value(array $value): mixed
{
    if (array_key_exists('nullValue', $value)) {
        return null;
    }
    if (array_key_exists('bytesValue', $value)) {
        $bytes = base64_decode((string) $value['bytesValue'], true);
        if (!is_string($bytes)) {
            throw new UnexpectedValueException('Nilai byte Firestore tidak valid.');
        }

        return new FirebaseFirestoreBytes($bytes);
    }
    if (array_key_exists('stringValue', $value)) {
        return $value['stringValue'];
    }
    if (array_key_exists('integerValue', $value)) {
        return (int) $value['integerValue'];
    }
    if (array_key_exists('doubleValue', $value)) {
        return (float) $value['doubleValue'];
    }
    if (array_key_exists('booleanValue', $value)) {
        return (bool) $value['booleanValue'];
    }
    if (array_key_exists('timestampValue', $value)) {
        return new DateTimeImmutable($value['timestampValue']);
    }
    if (array_key_exists('arrayValue', $value)) {
        return array_map(
            static fn (array $item): mixed => firebase_firestore_decode_value($item),
            $value['arrayValue']['values'] ?? []
        );
    }
    if (array_key_exists('mapValue', $value)) {
        return firebase_firestore_decode_fields($value['mapValue']['fields'] ?? []);
    }

    throw new UnexpectedValueException('Nilai Firestore tidak didukung oleh decoder.');
}

function firebase_firestore_encode_value(mixed $value): array
{
    if ($value instanceof FirebaseFirestoreBytes) {
        return ['bytesValue' => base64_encode($value->bytes)];
    }
    if ($value === null) {
        return ['nullValue' => null];
    }
    if (is_string($value)) {
        return ['stringValue' => $value];
    }
    if (is_bool($value)) {
        return ['booleanValue' => $value];
    }
    if (is_int($value)) {
        return ['integerValue' => (string) $value];
    }
    if (is_float($value)) {
        if (!is_finite($value)) {
            throw new InvalidArgumentException('Nilai numerik Firestore harus finite.');
        }

        return ['doubleValue' => $value];
    }
    if ($value instanceof DateTimeInterface) {
        return ['timestampValue' => $value->format('Y-m-d\\TH:i:s.uP')];
    }
    if (is_array($value)) {
        if (array_is_list($value)) {
            return [
                'arrayValue' => [
                    'values' => array_map(
                        static fn (mixed $item): array => firebase_firestore_encode_value($item),
                        $value
                    ),
                ],
            ];
        }

        $fields = [];
        foreach ($value as $key => $item) {
            if (!is_string($key) || $key === '') {
                throw new InvalidArgumentException('Key map Firestore harus berupa string.');
            }
            $fields[$key] = firebase_firestore_encode_value($item);
        }

        return ['mapValue' => ['fields' => $fields]];
    }

    throw new InvalidArgumentException('Tipe data tidak didukung oleh Firestore.');
}

function firebase_firestore_upsert_user(string $documentId, array $user): void
{
    if ($documentId === '' || !ctype_digit($documentId) || str_contains($documentId, '/')) {
        throw new InvalidArgumentException('ID dokumen pengguna Firebase tidak valid.');
    }

    $access = firebase_firestore_access();
    $projectId = rawurlencode($access['project_id']);
    $safeDocumentId = rawurlencode($documentId);
    $url = "https://firestore.googleapis.com/v1/projects/{$projectId}/databases/(default)/documents/users/{$safeDocumentId}";
    $fields = [
        'mysqlUserId' => ['integerValue' => $documentId],
        'name' => ['stringValue' => (string) $user['name']],
        'email' => ['stringValue' => (string) $user['email']],
        'roleId' => ['integerValue' => (string) $user['role_id']],
        'role' => ['stringValue' => (string) $user['role']],
        'syncedAt' => ['timestampValue' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z')],
    ];

    $access['client']->patch($url, [
        'headers' => ['Authorization' => 'Bearer ' . $access['access_token']],
        'json' => ['fields' => $fields],
    ]);
}

function firebase_firestore_delete_user(string $documentId): void
{
    if ($documentId === '' || !ctype_digit($documentId) || str_contains($documentId, '/')) {
        throw new InvalidArgumentException('ID dokumen pengguna Firebase tidak valid.');
    }

    $access = firebase_firestore_access();
    $projectId = rawurlencode($access['project_id']);
    $safeDocumentId = rawurlencode($documentId);
    $url = "https://firestore.googleapis.com/v1/projects/{$projectId}/databases/(default)/documents/users/{$safeDocumentId}";
    try {
        $access['client']->delete($url, [
            'headers' => ['Authorization' => 'Bearer ' . $access['access_token']],
        ]);
    } catch (\GuzzleHttp\Exception\ClientException $exception) {
        if ($exception->getResponse()?->getStatusCode() !== 404) {
            throw $exception;
        }
    }
}

function firebase_auth_list_users(int $maxResults = 1000): array
{
    if ($maxResults < 1 || $maxResults > 1000) {
        throw new InvalidArgumentException('Batas daftar pengguna Firebase harus antara 1 dan 1000.');
    }

    $credentialsPath = getenv('FIREBASE_CREDENTIALS') ?: __DIR__ . '/../config/firebase_key.json';
    if (!is_file($credentialsPath) || !is_readable($credentialsPath)) {
        throw new RuntimeException('Kredensial Firebase tidak ditemukan atau tidak dapat dibaca.');
    }

    $serviceAccount = json_decode(
        (string) file_get_contents($credentialsPath),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
    if (
        !is_array($serviceAccount)
        || !isset($serviceAccount['project_id'])
        || !is_string($serviceAccount['project_id'])
        || $serviceAccount['project_id'] === ''
    ) {
        throw new RuntimeException('Kredensial Firebase tidak memiliki project_id yang valid.');
    }

    $auth = (new Factory())
        ->withServiceAccount($serviceAccount)
        ->createAuth();
    $users = [];

    foreach ($auth->listUsers($maxResults, $maxResults) as $user) {
        $users[] = [
            'uid' => $user->uid,
            'email' => $user->email,
            'display_name' => $user->displayName,
            'email_verified' => $user->emailVerified,
            'disabled' => $user->disabled,
            'custom_claims' => $user->customClaims,
            'created_at' => $user->metadata->createdAt,
            'last_login_at' => $user->metadata->lastLoginAt,
        ];
    }

    return $users;
}

<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/firebase_education.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function education_api_respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit;
}

function education_clean_text(string $text): string
{
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
    return trim($text);
}

function education_collect_section_lines(DOMNode $headingNode, int $maxItems): array
{
    $lines = [];
    $sibling = $headingNode->nextSibling;
    while ($sibling !== null && count($lines) < $maxItems) {
        if ($sibling instanceof DOMElement) {
            $tag = strtolower($sibling->nodeName);
            if (in_array($tag, ['h1', 'h2', 'h3', 'h4', 'h5'], true)) {
                break;
            }
            if ($tag === 'ul' || $tag === 'ol') {
                foreach ($sibling->getElementsByTagName('li') as $item) {
                    $text = education_clean_text($item->textContent);
                    if ($text !== '') {
                        $lines[] = '• ' . $text;
                    }
                    if (count($lines) >= $maxItems) {
                        break;
                    }
                }
            } elseif (in_array($tag, ['p', 'div'], true)) {
                $items = $sibling->getElementsByTagName('li');
                if ($items->length > 0) {
                    foreach ($items as $item) {
                        $text = education_clean_text($item->textContent);
                        if ($text !== '') {
                            $lines[] = '• ' . $text;
                        }
                        if (count($lines) >= $maxItems) {
                            break;
                        }
                    }
                } else {
                    $text = education_clean_text($sibling->textContent);
                    if (mb_strlen($text, 'UTF-8') >= 25) {
                        $lines[] = $text;
                    }
                }
            }
        }
        $sibling = $sibling->nextSibling;
    }

    return $lines;
}

function education_extract_from_html(string $html): array
{
    if (!class_exists(DOMDocument::class)) {
        throw new RuntimeException('Ekstensi PHP DOM belum aktif.');
    }

    $previous = libxml_use_internal_errors(true);
    try {
        $dom = new DOMDocument();
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);
        $noiseNodes = $xpath->query('//script|//style|//nav|//header|//footer|//aside|//form|//iframe|//noscript');
        if ($noiseNodes !== false) {
            foreach ($noiseNodes as $noise) {
                $noise->parentNode?->removeChild($noise);
            }
        }

        $definition = [];
        $treatment = [];
        $headingNodes = $xpath->query('//h1|//h2|//h3|//h4|//h5|//p[strong or b]|//div[strong or b]');
        if ($headingNodes !== false) {
            foreach ($headingNodes as $node) {
                $heading = education_clean_text($node->textContent);
                if ($heading === '' || mb_strlen($heading, 'UTF-8') > 120) {
                    continue;
                }
                if (
                    $definition === []
                    && preg_match('/\b(pengertian|definisi|apa itu|mengenal|deskripsi|overview|about|what is|description)\b/iu', $heading) === 1
                ) {
                    $definition = education_collect_section_lines($node, 4);
                }
                if (
                    $treatment === []
                    && preg_match('/\b(penanganan|cara mengatasi|pengendalian|pencegahan|pengobatan|solusi|treatment|control|management|prevention)\b/iu', $heading) === 1
                ) {
                    $treatment = education_collect_section_lines($node, 12);
                }
            }
        }

        $contentNodes = $xpath->query(
            '//article//p | //article//li | //main//p | //main//li | ' .
            '//*[contains(@class,"content") or contains(@class,"article") or contains(@class,"entry") or contains(@class,"post")]//p | ' .
            '//*[contains(@class,"content") or contains(@class,"article") or contains(@class,"entry") or contains(@class,"post")]//li'
        );
        if ($contentNodes === false || $contentNodes->length === 0) {
            $contentNodes = $xpath->query('//body//p | //body//li');
        }

        $paragraphs = [];
        $listItems = [];
        if ($contentNodes !== false) {
            foreach ($contentNodes as $node) {
                $text = education_clean_text($node->textContent);
                if (mb_strlen($text, 'UTF-8') < 35) {
                    continue;
                }
                if (strtolower($node->nodeName) === 'li') {
                    $line = '• ' . $text;
                    if (!in_array($line, $listItems, true)) {
                        $listItems[] = $line;
                    }
                } elseif (!in_array($text, $paragraphs, true)) {
                    $paragraphs[] = $text;
                }
            }
        }

        if ($definition === []) {
            $definition = array_slice($paragraphs, 0, 2);
        }
        if ($treatment === []) {
            $treatment = $listItems !== []
                ? array_slice($listItems, 0, 10)
                : array_slice(array_values(array_diff($paragraphs, $definition)), 0, 6);
        }

        return [
            'pengertian' => mb_substr(implode("\n", $definition), 0, 2000, 'UTF-8'),
            'penanganan' => mb_substr(implode("\n", $treatment), 0, 3500, 'UTF-8'),
        ];
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
}

function education_public_ipv4(string $host): string
{
    $labels = explode('.', $host);
    $topLevelLabel = end($labels);
    if (
        filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false
        || filter_var($host, FILTER_VALIDATE_IP) !== false
        || count($labels) < 2
        || !is_string($topLevelLabel)
        || preg_match('/[a-z]/i', $topLevelLabel) !== 1
    ) {
        throw new InvalidArgumentException('Referensi harus memakai nama host publik, bukan alamat IP.');
    }

    $records = dns_get_record($host, DNS_A);
    if (!is_array($records)) {
        throw new RuntimeException('Nama host referensi tidak dapat ditemukan.');
    }
    foreach ($records as $record) {
        $address = $record['ip'] ?? null;
        if (
            is_string($address)
            && filter_var(
                $address,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            ) !== false
        ) {
            return $address;
        }
    }

    throw new InvalidArgumentException('Referensi harus mengarah ke alamat IPv4 publik.');
}

function education_fetch_public_reference(string $url): array
{
    $parts = parse_url($url);
    if (
        !is_array($parts)
        || filter_var($url, FILTER_VALIDATE_URL) === false
        || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
        || !is_string($parts['host'] ?? null)
        || str_ends_with((string) ($parts['host'] ?? ''), '.')
        || isset($parts['user'])
        || isset($parts['pass'])
        || (isset($parts['port']) && (int) $parts['port'] !== 443)
    ) {
        throw new InvalidArgumentException('Masukkan tautan HTTPS publik tanpa kredensial atau port khusus.');
    }

    $host = strtolower(rtrim($parts['host'], '.'));
    if (strlen($url) > 2048 || $host === '') {
        throw new InvalidArgumentException('Tautan referensi tidak valid atau terlalu panjang.');
    }
    $address = education_public_ipv4($host);
    $body = '';
    $bodyTooLarge = false;
    $responseHeaders = [];
    $maxBytes = 2 * 1024 * 1024;
    $curl = curl_init($url);
    if ($curl === false) {
        throw new RuntimeException('Tidak dapat memulai koneksi referensi.');
    }

    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => false,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        CURLOPT_PROXY => '',
        CURLOPT_RESOLVE => [$host . ':443:' . $address],
        CURLOPT_USERAGENT => 'TilikPadiEducationBot/1.0',
        CURLOPT_HTTPHEADER => [
            'Accept: text/html,application/xhtml+xml,application/json;q=0.9',
            'Accept-Language: id-ID,id;q=0.9,en;q=0.7',
        ],
        CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
            $length = strlen($line);
            $separator = strpos($line, ':');
            if ($separator !== false) {
                $key = strtolower(trim(substr($line, 0, $separator)));
                $responseHeaders[$key] = trim(substr($line, $separator + 1));
            }
            return $length;
        },
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$bodyTooLarge, $maxBytes): int {
            if (strlen($body) + strlen($chunk) > $maxBytes) {
                $bodyTooLarge = true;
                return 0;
            }
            $body .= $chunk;
            return strlen($chunk);
        },
    ]);

    $result = curl_exec($curl);
    $curlError = curl_error($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);

    if ($bodyTooLarge) {
        throw new InvalidArgumentException('Halaman referensi terlalu besar (maksimal 2 MB).');
    }
    if ($result === false) {
        error_log('Education reference fetch failed: ' . $curlError);
        throw new RuntimeException('Referensi gagal diakses melalui HTTPS.');
    }
    if ($status >= 300 && $status < 400) {
        throw new InvalidArgumentException('Situs mengalihkan tautan. Masukkan URL tujuan akhir HTTPS secara langsung.');
    }
    if ($status < 200 || $status >= 300) {
        throw new RuntimeException('Situs referensi tidak mengembalikan halaman yang dapat dibaca.');
    }

    $contentType = strtolower((string) ($responseHeaders['content-type'] ?? ''));
    if (
        $contentType !== ''
        && !str_contains($contentType, 'text/html')
        && !str_contains($contentType, 'application/xhtml+xml')
        && !str_contains($contentType, 'application/json')
        && !str_contains($contentType, 'text/plain')
    ) {
        throw new InvalidArgumentException('Tautan harus mengarah ke halaman teks atau JSON.');
    }

    return ['body' => $body, 'content_type' => $contentType];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    education_api_respond(405, ['success' => false, 'message' => 'Metode request tidak diizinkan.']);
}

if (!valid_csrf_token($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    education_api_respond(403, ['success' => false, 'message' => 'Sesi formulir tidak valid. Muat ulang halaman.']);
}

$payload = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($payload)) {
    education_api_respond(400, ['success' => false, 'message' => 'Data request tidak valid.']);
}

$name = trim((string) ($payload['nama_penyakit'] ?? ''));
$referenceUrl = trim((string) ($payload['link_referensi'] ?? ''));
if (
    $name === ''
    || mb_strlen($name, 'UTF-8') > 150
    || $referenceUrl === ''
    || strlen($referenceUrl) > 2048
) {
    education_api_respond(400, ['success' => false, 'message' => 'Nama penyakit atau tautan referensi tidak valid.']);
}

try {
    $reference = education_fetch_public_reference($referenceUrl);
    $contentType = $reference['content_type'];
    $jsonData = str_contains($contentType, 'application/json')
        ? json_decode($reference['body'], true)
        : null;

    if (is_array($jsonData)) {
        $item = $jsonData['data'][0] ?? $jsonData[0] ?? $jsonData;
        $definition = '';
        $treatment = '';
        if (is_array($item)) {
            foreach (['pengertian_penyakit', 'pengertian', 'definition', 'description', 'summary'] as $key) {
                if (is_string($item[$key] ?? null)) {
                    $definition = education_clean_text($item[$key]);
                    break;
                }
            }
            foreach (['cara_penanganan', 'penanganan', 'pencegahan', 'recommendation', 'treatment', 'content'] as $key) {
                if (is_string($item[$key] ?? null)) {
                    $treatment = education_clean_text($item[$key]);
                    break;
                }
            }
        }
        $extracted = [
            'pengertian' => mb_substr($definition, 0, 2000, 'UTF-8'),
            'penanganan' => mb_substr($treatment, 0, 3500, 'UTF-8'),
        ];
    } else {
        $extracted = education_extract_from_html($reference['body']);
    }

    $definition = trim($extracted['pengertian']);
    $treatment = trim($extracted['penanganan']);
    if ($definition === '' && $treatment === '') {
        education_api_respond(422, [
            'success' => false,
            'message' => 'Pengertian dan cara penanganan tidak terbaca. Masukkan sumber HTML/JSON yang memuat bagian tersebut.',
        ]);
    }
    if ($definition === '') {
        $definition = 'Lihat penjelasan lengkap penyakit ' . $name . ' pada tautan referensi.';
    }
    if ($treatment === '') {
        $treatment = 'Lengkapi langkah penanganan melalui tombol Edit atau tinjau tautan referensi.';
    }

    try {
        $catalog = firebase_education_catalog_index();
        $catalogEntry = $catalog[firebase_education_normalize_name($name)] ?? null;
        $documentId = firebase_education_document_id(
            $name,
            is_array($catalogEntry) ? $catalogEntry['id'] : null
        );
        $documentPath = 'disease_education/' . $documentId;
        $existing = firebase_firestore_document($documentPath);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        firebase_firestore_set_document($documentPath, [
            'disease_id' => is_array($catalogEntry) ? $catalogEntry['id'] : null,
            'nama_penyakit' => is_array($catalogEntry) ? $catalogEntry['name'] : $name,
            'pengertian_penyakit' => $definition,
            'cara_penanganan' => $treatment,
            'link_referensi' => $referenceUrl,
            'created_at' => $existing['data']['created_at'] ?? $now,
            'updated_at' => $now,
        ], false);
    } catch (Throwable $exception) {
        error_log('Firebase education save failed: ' . $exception->getMessage());
        education_api_respond(500, ['success' => false, 'message' => 'Materi berhasil diambil, tetapi gagal disimpan ke Firestore.']);
    }

    education_api_respond(200, [
        'success' => true,
        'message' => 'Materi edukasi berhasil diambil dan disimpan ke Firestore.',
    ]);
} catch (InvalidArgumentException $exception) {
    education_api_respond(422, ['success' => false, 'message' => $exception->getMessage()]);
} catch (RuntimeException $exception) {
    error_log('Education reference processing failed: ' . $exception->getMessage());
    education_api_respond(422, ['success' => false, 'message' => $exception->getMessage()]);
} catch (Throwable $exception) {
    error_log('Education extraction failed: ' . $exception->getMessage());
    education_api_respond(500, ['success' => false, 'message' => 'Terjadi kesalahan saat mengolah referensi edukasi.']);
}

<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/firebase.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (
    !is_string($_SESSION['user']['uid'] ?? null)
    || ($_SESSION['user']['role'] ?? null) !== 'Administrator'
) {
    http_response_code(401);
    echo json_encode(['error' => 'Sesi login telah berakhir.'], JSON_THROW_ON_ERROR);
    exit;
}

try {
    require_once __DIR__ . '/../includes/firebase_auth.php';
    $administrator = firebase_auth_admin()->getUser((string) $_SESSION['user']['uid']);
    if (
        $administrator->disabled
        || !$administrator->emailVerified
        || ($administrator->customClaims['admin'] ?? false) !== true
    ) {
        http_response_code(403);
        echo json_encode(['error' => 'Akses administrator Firebase tidak tersedia.'], JSON_THROW_ON_ERROR);
        exit;
    }

    $timezone = new DateTimeZone('Asia/Jakarta');
    $today = new DateTimeImmutable('today', $timezone);
    $tomorrow = $today->modify('+1 day');
    $requestedYear = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT);
    $year = $requestedYear === null ? (int) $today->format('Y') : $requestedYear;
    if ($year < 2000 || $year > 2100) {
        http_response_code(400);
        echo json_encode(['error' => 'Tahun statistik tidak valid.'], JSON_THROW_ON_ERROR);
        exit;
    }

    $monthlyScans = array_fill(1, 12, 0);
    $allScans = firebase_firestore_collection_group_documents('scan_history');
    $severityCounts = [];
    $diseaseNames = [];
    $recent = [];
    $profileCache = [];

    foreach ($allScans as $scan) {
        $data = $scan['data'];
        $scannedAt = $data['scannedAt'] ?? null;
        if (!$scannedAt instanceof DateTimeInterface) {
            continue;
        }

        $scannedAtLocal = DateTimeImmutable::createFromInterface($scannedAt)->setTimezone($timezone);
        $labels = is_array($data['detectedLabels'] ?? null) ? $data['detectedLabels'] : [];
        foreach ($labels as $label) {
            if (is_string($label) && trim($label) !== '') {
                $diseaseNames[mb_strtolower(trim($label), 'UTF-8')] = true;
            }
        }

        if ((int) $scannedAtLocal->format('Y') !== $year) {
            continue;
        }
        $monthlyScans[(int) $scannedAtLocal->format('n')]++;

        $severity = is_string($data['severity'] ?? null) ? trim($data['severity']) : '';
        if ($severity !== '') {
            $severityCounts[$severity] = ($severityCounts[$severity] ?? 0) + 1;
        }

        $segments = explode('/', (string) $scan['path']);
        $uid = count($segments) === 4 && $segments[0] === 'user' ? $segments[1] : '';
        if ($uid !== '' && !array_key_exists($uid, $profileCache)) {
            $profile = firebase_firestore_document('user/' . $uid);
            $profileCache[$uid] = $profile['data'] ?? [];
        }

        $label = is_string($labels[0] ?? null) ? $labels[0] : 'Tidak diketahui';
        $confidence = is_array($data['confidenceByLabel'] ?? null)
            ? ($data['confidenceByLabel'][$label] ?? null)
            : null;
        $recent[] = [
            'disease' => $label,
            'confidence' => is_numeric($confidence) ? (float) $confidence : null,
            'date' => $scannedAtLocal->format('Y-m-d H:i:s'),
            'user' => is_string($profileCache[$uid]['nama'] ?? null)
                ? $profileCache[$uid]['nama']
                : null,
            'severity' => $severity !== '' ? $severity : null,
            'sort_at' => $scannedAtLocal->getTimestamp(),
        ];
    }

    $severityDistribution = [];
    foreach (firebase_firestore_list_documents('severity_levels') as $severityDocument) {
        $severityData = $severityDocument['data'];
        $label = $severityData['label'] ?? null;
        if (is_string($label) && trim($label) !== '') {
            $severityDistribution[$label] = [
                'label' => $label,
                'count' => (int) ($severityCounts[$label] ?? 0),
            ];
        }
    }
    foreach ($severityCounts as $label => $count) {
        $severityDistribution[$label] ??= ['label' => $label, 'count' => $count];
    }

    usort(
        $recent,
        static fn (array $first, array $second): int => $second['sort_at'] <=> $first['sort_at']
    );
    $recentDetections = array_map(
        static function (array $detection): array {
            unset($detection['sort_at']);
            return $detection;
        },
        array_slice($recent, 0, 5)
    );

    $applicationUsers = firebase_auth_list_users();
    $activeUsers = 0;
    foreach ($applicationUsers as $applicationUser) {
        $lastLoginAt = $applicationUser['last_login_at'];
        if (
            $lastLoginAt instanceof DateTimeImmutable
            && $lastLoginAt->setTimezone($timezone) >= $today
            && $lastLoginAt->setTimezone($timezone) < $tomorrow
        ) {
            $activeUsers++;
        }
    }

    echo json_encode([
        'registeredUsers' => count($applicationUsers),
        'activeUsers' => $activeUsers,
        'year' => $year,
        'annualScanCount' => array_sum($monthlyScans),
        'monthlyScans' => array_values($monthlyScans),
        'severityDistribution' => array_values($severityDistribution),
        'recentDetections' => $recentDetections,
        'diseaseTypes' => count($diseaseNames),
        'updatedAt' => (new DateTimeImmutable('now', $timezone))->format(DATE_ATOM),
        'errors' => [],
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    error_log('Dashboard Firebase stats failed: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Statistik Firebase gagal dimuat.'], JSON_THROW_ON_ERROR);
}

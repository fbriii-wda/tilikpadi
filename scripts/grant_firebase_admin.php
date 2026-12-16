<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/firebase_auth.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$uid = $argv[1] ?? '';
if (!is_string($uid) || preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $uid) !== 1) {
    fwrite(STDERR, "Usage: php scripts/grant_firebase_admin.php <verified-firebase-uid>\n");
    exit(2);
}

try {
    $auth = firebase_auth_admin();
    $user = $auth->getUser($uid);
    if ($user->disabled || !$user->emailVerified) {
        throw new RuntimeException('The Firebase account must be enabled and email-verified.');
    }

    $claims = $user->customClaims;
    $claims['admin'] = true;
    $auth->setCustomUserClaims($uid, $claims);
    echo "Administrator claim granted to the verified Firebase UID.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Could not grant administrator access: ' . $exception->getMessage() . "\n");
    exit(1);
}

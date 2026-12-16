<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (isset($_SESSION['user']['id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
$message = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!valid_csrf_token($_POST['csrf_token'] ?? null)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Email atau kata sandi tidak valid.';
    } else {
        try {
            require_once __DIR__ . '/includes/firebase_auth.php';
            $signIn = firebase_auth_sign_in($email, $password);
            $firebaseUser = firebase_auth_admin()->getUser((string) $signIn['localId']);
            if ($firebaseUser->disabled) {
                $error = 'Akun Firebase ini dinonaktifkan. Hubungi administrator.';
            } elseif (!$firebaseUser->emailVerified) {
                try {
                    firebase_auth_send_email_verification((string) $signIn['idToken']);
                    $message = 'Email Anda belum terverifikasi. Tautan verifikasi baru telah dikirim. Periksa kotak masuk, folder spam, dan Promosi.';
                } catch (Throwable $verificationException) {
                    error_log('Firebase verification email resend failed: ' . $verificationException->getMessage());
                    $error = 'Email belum terverifikasi dan Firebase gagal mengirim ulang tautan. Pastikan email benar, lalu coba lagi nanti atau hubungi administrator.';
                }
            } elseif (($firebaseUser->customClaims['admin'] ?? false) !== true) {
                $error = 'Akun ini belum diberi akses Administrator Firebase.';
            } else {
                $displayName = $firebaseUser->displayName ?: strstr($email, '@', true);
                $name = is_string($displayName) && trim($displayName) !== ''
                    ? trim($displayName)
                    : $email;
                session_regenerate_id(true);
                $_SESSION['user'] = [
                    'id' => $firebaseUser->uid,
                    'uid' => $firebaseUser->uid,
                    'name' => $name,
                    'email' => $firebaseUser->email ?? $email,
                    'role' => 'Administrator',
                ];
                header('Location: index.php');
                exit;
            }
        } catch (Throwable $exception) {
            if (
                str_contains($exception->getMessage(), 'EMAIL_NOT_FOUND')
                || str_contains($exception->getMessage(), 'INVALID_PASSWORD')
                || str_contains($exception->getMessage(), 'INVALID_LOGIN_CREDENTIALS')
                || str_contains($exception->getMessage(), 'USER_DISABLED')
            ) {
                $error = 'Email atau kata sandi salah.';
            } else {
                error_log('Firebase administrator login failed: ' . $exception->getMessage());
                $error = firebase_auth_setup_error_message($exception)
                    ?? 'Login Firebase gagal. Periksa error log PHP hosting untuk detail.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Halaman Masuk - Tilik Padi</title>
    
    <meta name="description" content="Halaman Masuk - Tilik Padi">
    <meta name="author" content="Tim Tilik Padi">
    
    <link rel="icon" type="image/png" href="assets/images/favicon.png">
    
    <link rel="stylesheet" href="assets/libs/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/libs/bootstrap-icons/bootstrap-icons.css">
    
    <link rel="stylesheet" href="assets/css/main.css?v=202612092101">
</head>
<body>

    <div class="login-wrapper">
        <div class="login-bg-shape login-bg-shape-1"></div>
        <div class="login-bg-shape login-bg-shape-2"></div>
        
        <div class="login-card">
            
            <a href="page-login.php" class="login-brand text-decoration-none">
                <img src="assets/images/newlogo.jpg" alt="Logo Tilik Padi" class="brand-logo-image login-page-logo">
            </a>
            
            <p class="login-subtitle">Silakan masuk untuk mengakses dasbor.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger" role="alert"><?= escape_html($error) ?></div>
            <?php endif; ?>
            <?php if ($message !== ''): ?>
                <div class="alert alert-success" role="status"><?= escape_html($message) ?></div>
            <?php endif; ?>
            
            <form action="page-login.php" method="POST" id="loginForm" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?= escape_html(csrf_token()) ?>">
                
                <div class="login-form-group">
                    <label for="email" class="login-form-label">Alamat Email</label>
                    <div class="login-input-group">
                        <i class="bi bi-envelope input-icon"></i>
                        <input type="email" id="email" name="email" class="login-input" value="<?= escape_html($email) ?>" placeholder="email@gmail.com" required>
                    </div>
                </div>
                
                <div class="login-form-group">
                    <label for="password" class="login-form-label">Kata Sandi</label>
                    <div class="login-input-group">
                        <i class="bi bi-shield-lock input-icon"></i>
                        <input type="password" id="password" name="password" class="login-input login-input-password" placeholder="••••••••" required>
                        <button type="button" class="password-toggle-btn" id="toggle-password" aria-label="Tampilkan kata sandi">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>
                
                <div class="login-options">
                    <label class="custom-control-label">
                        <input type="checkbox" class="custom-checkbox-input" id="rememberMe">
                        <span>Ingat Saya</span>
                    </label>
                    <a href="#" class="forgot-password-link">Lupa Kata Sandi?</a>
                </div>
                
                <button type="submit" class="btn-login" id="btn-submit">
                    <span>Masuk ke Dasbor</span>
                    <i class="bi bi-arrow-right"></i>
                </button>
                
            </form>
            
            <div class="login-divider">Atau masuk dengan</div>
            
            <div class="social-login-grid">
                <button class="btn-social" type="button" id="btn-google">
                    <i class="bi bi-google text-danger"></i>
                    <span>Google</span>
                </button>
            </div>
            
            <p class="login-footer-text">
                Belum memiliki akun? <a href="register.php" id="link-register">Daftar Sekarang</a>
            </p>
            
        </div>
    </div>

    <script src="assets/libs/bootstrap/js/bootstrap.bundle.min.js"></script>
    
    <script src="assets/js/auth.js"></script>
    <script src="assets/js/page-animations.js?v=202611210112"></script>
</body>
</html>

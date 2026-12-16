<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (isset($_SESSION['user']['id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
$message = '';
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirmation = (string) ($_POST['password_confirmation'] ?? '');

    if (!valid_csrf_token($_POST['csrf_token'] ?? null)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif (
        $name === ''
        || mb_strlen($name, 'UTF-8') > 80
        || strlen($email) > 254
        || !filter_var($email, FILTER_VALIDATE_EMAIL)
    ) {
        $error = 'Masukkan nama dan alamat email yang valid.';
    } elseif (strlen($password) < 8 || strlen($password) > 1024) {
        $error = 'Kata sandi harus terdiri dari 8 sampai 1024 karakter.';
    } elseif ($password !== $passwordConfirmation) {
        $error = 'Konfirmasi kata sandi tidak cocok.';
    } else {
        try {
            require_once __DIR__ . '/includes/firebase_auth.php';
            $user = firebase_auth_register($name, $email, $password);
            try {
                firebase_firestore_set_document('user/' . $user['uid'], [
                    'uid' => $user['uid'],
                    'nama' => $name,
                    'email' => $user['email'],
                    'telepon' => '',
                    'role' => 'Petani',
                    'created_at' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
                ], false);
            } catch (Throwable $exception) {
                error_log('Firebase profile creation after registration failed: ' . $exception->getMessage());
                throw new DomainException('Akun Firebase sudah dibuat, tetapi profil Firestore belum tersimpan. Jangan daftarkan ulang; hubungi administrator.');
            }
            $message = 'Akun Firebase berhasil dibuat. Firebase mengirim tautan verifikasi (bukan kode angka) ke email Anda. Verifikasi sebelum masuk ke aplikasi Tilik Padi.';
            $name = '';
            $email = '';
        } catch (DomainException $exception) {
            $error = $exception->getMessage();
        } catch (Throwable $exception) {
            if (str_contains($exception->getMessage(), 'EMAIL_EXISTS')) {
                $error = 'Alamat email tersebut sudah terdaftar.';
            } else {
                error_log('Firebase registration failed: ' . $exception->getMessage());
                $error = firebase_auth_setup_error_message($exception)
                    ?? 'Registrasi Firebase gagal. Periksa error log PHP hosting untuk detail.';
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
    <title>Daftar - Tilik Padi</title>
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
                <img src="assets/images/newlogo.jpg" alt="Logo Tilik Padi" class="brand-logo-image">
            </a>
            <p class="login-subtitle">Buat akun petani Firebase untuk digunakan di aplikasi Tilik Padi.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger" role="alert"><?= escape_html($error) ?></div>
            <?php endif; ?>
            <?php if ($message !== ''): ?>
                <div class="alert alert-success" role="status"><?= escape_html($message) ?></div>
            <?php endif; ?>

            <form method="post" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?= escape_html(csrf_token()) ?>">
                <div class="login-form-group">
                    <label for="name" class="login-form-label">Nama</label>
                    <div class="login-input-group">
                        <i class="bi bi-person input-icon"></i>
                        <input type="text" id="name" name="name" class="login-input" value="<?= escape_html($name) ?>" required>
                    </div>
                </div>
                <div class="login-form-group">
                    <label for="email" class="login-form-label">Email</label>
                    <div class="login-input-group">
                        <i class="bi bi-envelope input-icon"></i>
                        <input type="email" id="email" name="email" class="login-input" value="<?= escape_html($email) ?>" required>
                    </div>
                </div>
                <div class="login-form-group">
                    <label for="password" class="login-form-label">Kata Sandi (minimal 8 karakter)</label>
                    <div class="login-input-group">
                        <i class="bi bi-shield-lock input-icon"></i>
                        <input type="password" id="password" name="password" class="login-input" required minlength="8">
                    </div>
                </div>
                <div class="login-form-group">
                    <label for="password_confirmation" class="login-form-label">Konfirmasi Kata Sandi</label>
                    <div class="login-input-group">
                        <i class="bi bi-shield-lock input-icon"></i>
                        <input type="password" id="password_confirmation" name="password_confirmation" class="login-input" required minlength="8">
                    </div>
                </div>
                <button type="submit" class="btn-login">
                    <span>Daftar</span>
                    <i class="bi bi-arrow-right"></i>
                </button>
            </form>
            <p class="login-footer-text">
                Sudah punya akun? <a href="page-login.php">Masuk</a>
            </p>
        </div>
    </div>
    <script src="assets/libs/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/page-animations.js?v=202611210112"></script>
</body>
</html>

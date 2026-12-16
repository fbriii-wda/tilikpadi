<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/firebase.php';
require_once __DIR__ . '/includes/firebase_auth.php';

$message = null;
$messageType = 'success';
$error = null;
$userForm = ['uid' => '', 'name' => '', 'email' => '', 'role' => 'Petani'];
$userRecords = [];
$currentUid = (string) $_SESSION['user']['uid'];

if (isset($_SESSION['user_management_flash'])) {
    $message = (string) $_SESSION['user_management_flash']['message'];
    $messageType = (string) $_SESSION['user_management_flash']['type'];
    unset($_SESSION['user_management_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userForm = [
        'uid' => trim((string) ($_POST['uid'] ?? '')),
        'name' => trim((string) ($_POST['name'] ?? '')),
        'email' => trim((string) ($_POST['email'] ?? '')),
        'role' => trim((string) ($_POST['role'] ?? 'Petani')),
    ];

    try {
        if (!valid_csrf_token($_POST['csrf_token'] ?? null)) {
            throw new InvalidArgumentException('Sesi formulir tidak valid. Muat ulang halaman dan coba lagi.');
        }

        $action = (string) ($_POST['action'] ?? '');
        $auth = firebase_auth_admin();
        if ($action === 'save') {
            if ($userForm['name'] === '' || mb_strlen($userForm['name'], 'UTF-8') > 80) {
                throw new InvalidArgumentException('Nama wajib diisi dan maksimal 80 karakter.');
            }
            if (!filter_var($userForm['email'], FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Alamat email tidak valid.');
            }
            if (!in_array($userForm['role'], ['Petani', 'Administrator'], true)) {
                throw new InvalidArgumentException('Peran pengguna tidak valid.');
            }

            $password = (string) ($_POST['password'] ?? '');
            if ($userForm['uid'] === '') {
                if ($userForm['role'] !== 'Petani') {
                    throw new InvalidArgumentException('Akun Administrator harus memverifikasi email terlebih dahulu; ubah peran setelah akun dibuat.');
                }
                if (strlen($password) < 8 || strlen($password) > 1024) {
                    throw new InvalidArgumentException('Kata sandi akun baru minimal 8 karakter.');
                }

                $createdUser = firebase_auth_register($userForm['name'], $userForm['email'], $password);
                try {
                    firebase_firestore_set_document('user/' . $createdUser['uid'], [
                        'uid' => $createdUser['uid'],
                        'nama' => $userForm['name'],
                        'email' => $createdUser['email'],
                        'telepon' => '',
                        'role' => 'Petani',
                        'created_at' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
                    ], false);
                } catch (Throwable $exception) {
                    error_log('Firebase profile creation after Auth registration failed: ' . $exception->getMessage());
                    throw new DomainException('Akun Firebase telah dibuat, tetapi profil Firestore gagal dibuat. Jangan daftarkan ulang; periksa log server.');
                }
                $message = 'Akun Firebase berhasil dibuat. Pengguna harus memverifikasi email sebelum menyinkronkan scan.';
            } else {
                if (preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $userForm['uid']) !== 1) {
                    throw new InvalidArgumentException('Firebase UID tidak valid.');
                }
                $existingUser = $auth->getUser($userForm['uid']);
                if (strcasecmp((string) $existingUser->email, $userForm['email']) !== 0) {
                    throw new InvalidArgumentException('Email akun tidak dapat diganti dari portal. Pengguna harus menggantinya melalui alur verifikasi Firebase.');
                }
                if ($password !== '' && (strlen($password) < 8 || strlen($password) > 1024)) {
                    throw new InvalidArgumentException('Kata sandi baru harus terdiri dari 8 sampai 1024 karakter.');
                }
                if ($userForm['role'] === 'Administrator' && !$existingUser->emailVerified) {
                    throw new InvalidArgumentException('Akun harus memverifikasi email sebelum diberi akses Administrator.');
                }
                $wasAdmin = ($existingUser->customClaims['admin'] ?? false) === true;
                if ($wasAdmin && $userForm['role'] !== 'Administrator') {
                    $enabledAdminCount = 0;
                    foreach (firebase_auth_list_users() as $candidate) {
                        if (
                            !$candidate['disabled']
                            && ($candidate['custom_claims']['admin'] ?? false) === true
                        ) {
                            $enabledAdminCount++;
                        }
                    }
                    if ($enabledAdminCount <= 1) {
                        throw new InvalidArgumentException('Administrator aktif terakhir tidak dapat dicabut.');
                    }
                }

                $properties = ['displayName' => $userForm['name']];
                if ($password !== '') {
                    $properties['password'] = $password;
                }
                $auth->updateUser($userForm['uid'], $properties);

                $claims = $existingUser->customClaims;
                if ($userForm['role'] === 'Administrator') {
                    $claims['admin'] = true;
                } else {
                    unset($claims['admin']);
                }
                $auth->setCustomUserClaims($userForm['uid'], $claims);
                firebase_firestore_set_document('user/' . $userForm['uid'], [
                    'nama' => $userForm['name'],
                    'email' => $userForm['email'],
                    'role' => 'Petani',
                ]);
                if ($password !== '') {
                    $auth->revokeRefreshTokens($userForm['uid']);
                }

                if ($userForm['uid'] === $currentUid && $userForm['role'] === 'Petani') {
                    $_SESSION = [];
                    session_destroy();
                    header('Location: page-login.php');
                    exit;
                }
                if ($userForm['uid'] === $currentUid) {
                    $_SESSION['user']['name'] = $userForm['name'];
                }
                $message = 'Profil akun Firebase berhasil diperbarui.';
            }

            $_SESSION['user_management_flash'] = ['type' => 'success', 'message' => $message];
            header('Location: management_pengguna.php');
            exit;
        }

        if (!in_array($action, ['disable', 'enable'], true)) {
            throw new InvalidArgumentException('Aksi pengguna tidak dikenal.');
        }
        $targetUid = trim((string) ($_POST['uid'] ?? ''));
        if (preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $targetUid) !== 1) {
            throw new InvalidArgumentException('Firebase UID tidak valid.');
        }
        if ($targetUid === $currentUid) {
            throw new InvalidArgumentException('Akun yang sedang digunakan tidak dapat dinonaktifkan.');
        }

        $target = $auth->getUser($targetUid);
        if (($target->customClaims['admin'] ?? false) === true && $action === 'disable') {
            $enabledAdminCount = 0;
            foreach (firebase_auth_list_users() as $candidate) {
                if (
                    !$candidate['disabled']
                    && ($candidate['custom_claims']['admin'] ?? false) === true
                ) {
                    $enabledAdminCount++;
                }
            }
            if ($enabledAdminCount <= 1) {
                throw new InvalidArgumentException('Administrator aktif terakhir tidak dapat dinonaktifkan.');
            }
        }

        if ($action === 'disable') {
            $auth->disableUser($targetUid);
        } else {
            $auth->enableUser($targetUid);
        }
        $_SESSION['user_management_flash'] = [
            'type' => 'success',
            'message' => $action === 'disable'
                ? 'Akun Firebase dinonaktifkan; data Firestore tetap dipertahankan.'
                : 'Akun Firebase diaktifkan kembali.',
        ];
        header('Location: management_pengguna.php');
        exit;
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
        $messageType = 'danger';
    } catch (DomainException $exception) {
        $error = $exception->getMessage();
        $messageType = 'danger';
    } catch (Throwable $exception) {
        error_log('Firebase user management failed: ' . $exception->getMessage());
        $error = 'Operasi akun Firebase gagal. Periksa konfigurasi dan log PHP.';
        $messageType = 'danger';
    }
}

if (isset($_GET['edit'])) {
    $editUid = (string) $_GET['edit'];
    try {
        $user = firebase_auth_admin()->getUser($editUid);
        $profile = firebase_firestore_document('user/' . $editUid);
        $userForm = [
            'uid' => $editUid,
            'name' => $user->displayName ?: (string) ($profile['data']['nama'] ?? ''),
            'email' => (string) ($user->email ?? ''),
            'role' => ($user->customClaims['admin'] ?? false) === true ? 'Administrator' : 'Petani',
        ];
    } catch (Throwable $exception) {
        error_log('Firebase user edit form loading failed: ' . $exception->getMessage());
        $error = 'Data akun Firebase tidak dapat dimuat.';
        $messageType = 'danger';
    }
}

try {
    $profiles = [];
    foreach (firebase_firestore_list_documents('user') as $profileDocument) {
        $profiles[$profileDocument['id']] = $profileDocument['data'];
    }

    foreach (firebase_auth_list_users() as $firebaseUser) {
        $profile = $profiles[$firebaseUser['uid']] ?? [];
        $userRecords[] = [
            'uid' => $firebaseUser['uid'],
            'name' => $firebaseUser['display_name']
                ?: (is_string($profile['nama'] ?? null) ? $profile['nama'] : 'Nama belum diisi'),
            'email' => $firebaseUser['email'] ?? '',
            'role' => ($firebaseUser['custom_claims']['admin'] ?? false) === true
                ? 'Administrator'
                : 'Petani',
            'disabled' => $firebaseUser['disabled'],
            'email_verified' => $firebaseUser['email_verified'],
            'created_at' => $firebaseUser['created_at'],
            'last_login_at' => $firebaseUser['last_login_at'],
            'profile_exists' => isset($profiles[$firebaseUser['uid']]),
        ];
    }
    usort(
        $userRecords,
        static fn (array $first, array $second): int =>
            ($second['created_at']?->getTimestamp() ?? 0) <=> ($first['created_at']?->getTimestamp() ?? 0)
    );
} catch (Throwable $exception) {
    error_log('Firebase user list loading failed: ' . $exception->getMessage());
    $userError = 'Daftar akun Firebase Authentication/Firestore gagal dimuat.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manajemen Pengguna - Tilik Padi</title>
  <link rel="icon" type="image/png" href="assets/images/favicon.png">
  <link rel="stylesheet" href="assets/libs/bootstrap/css/bootstrap.min.css">
  <link rel="stylesheet" href="assets/libs/bootstrap-icons/bootstrap-icons.css">
  <link rel="stylesheet" href="assets/css/main.css?v=202612092101">
</head>
<body>
  <div class="sidebar-wrapper" id="sidebar">
    <a href="index.php" class="sidebar-brand"><img src="assets/images/newlogo.jpg" alt="Logo Tilik Padi" class="brand-logo-image"></a>
    <div class="flex-grow-1 overflow-y-auto">
      <div class="sidebar-menu-section"><div class="sidebar-menu-title">Menu</div><ul class="sidebar-menu-list"><li class="sidebar-menu-item"><a href="index.php" class="sidebar-menu-link" title="Ringkasan"><i class="bi bi-grid-fill"></i><span>Beranda</span></a></li></ul></div>
      <div class="sidebar-menu-section"><div class="sidebar-menu-title">Komponen</div><ul class="sidebar-menu-list">
        <li class="sidebar-menu-item"><a href="management_penyakit.php" class="sidebar-menu-link" title="Manajemen Penyakit"><i class="bi bi-bug"></i><span>Manajemen Penyakit &amp; Solusi</span></a></li>
        <li class="sidebar-menu-item"><a href="management_pengguna.php" class="sidebar-menu-link active" title="Manajemen Pengguna"><i class="bi bi-people"></i><span>Manajemen Pengguna</span></a></li>
        <li class="sidebar-menu-item"><a href="riwayat_pemantauan.php" class="sidebar-menu-link" title="Riwayat Pemantauan"><i class="bi bi-journal-text"></i><span>Riwayat Pemantauan</span></a></li>
        <li class="sidebar-menu-item"><a href="detail_edukasi.php" class="sidebar-menu-link" title="Detail Edukasi"><i class="bi bi-book-half"></i><span>Detail Edukasi</span></a></li>
      </ul></div>
      <div class="sidebar-menu-section"><div class="sidebar-menu-title">Profil</div><ul class="sidebar-menu-list"><li class="sidebar-menu-item"><a href="profil_administrator.php" class="sidebar-menu-link" title="Profil Administrator"><i class="bi bi-person-circle"></i><span>Profil Administrator</span></a></li></ul></div>
    </div>
    <div class="sidebar-profile"><img src="assets/images/favicon.png" alt="Admin" class="sidebar-profile-img"><div class="sidebar-profile-info"><div class="sidebar-profile-name"><?= escape_html((string) $_SESSION['user']['name']) ?></div><div class="sidebar-profile-email"><?= escape_html((string) $_SESSION['user']['email']) ?></div></div></div>
  </div>
  <div class="main-wrapper">
    <header class="navbar-custom">
      <div class="navbar-left">
        <button class="btn-desktop-toggle d-none d-xl-flex align-items-center justify-content-center me-3" id="desktop-sidebar-toggle" aria-label="Ciutkan menu samping"><i class="bi bi-chevron-bar-left"></i></button>
        <button class="sidebar-toggle-btn me-2" id="sidebar-toggle" aria-label="Buka atau tutup navigasi"><i class="bi bi-list"></i></button>
      </div>
      <div class="navbar-search-wrapper">
        <input class="navbar-search-input" type="search" id="user-search" placeholder="Cari nama, email, UID..." aria-label="Cari akun Firebase">
        <button class="navbar-search-btn" type="button" aria-label="Cari akun"><i class="bi bi-search"></i></button>
      </div>
      <div class="navbar-actions">
        <button class="navbar-action-btn me-1" aria-label="Aktifkan atau nonaktifkan layar penuh" id="btn-fullscreen"><i class="bi bi-arrows-fullscreen"></i></button>
        <div class="dropdown ms-2">
          <button class="navbar-profile-btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" id="profile-dropdown">
            <img src="assets/images/favicon.png" alt="Foto Profil" class="navbar-profile-img">
            <span class="navbar-profile-name d-none d-md-inline"><?= escape_html((string) $_SESSION['user']['name']) ?></span>
            <i class="bi bi-chevron-down navbar-profile-caret"></i>
          </button>
          <ul class="dropdown-menu dropdown-menu-end dropdown-menu-profile" aria-labelledby="profile-dropdown">
            <li class="dropdown-header">Selamat datang!</li>
            <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right"></i> Keluar</a></li>
          </ul>
        </div>
      </div>
    </header>
    <div class="page-header">
      <div>
        <h1 class="page-title">Manajemen Pengguna</h1>
        <p class="page-subtitle">Akun dikelola di Firebase Authentication; profil dan data aplikasi berada di Firestore.</p>
      </div>
      <nav aria-label="Breadcrumb">
        <ol class="breadcrumb mb-0">
          <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none text-muted-green">Beranda</a></li>
          <li class="breadcrumb-item text-muted-green">Manajemen</li>
          <li class="breadcrumb-item active text-main" aria-current="page">Pengguna</li>
        </ol>
      </nav>
    </div>
    <?php if ($error !== null): ?><div class="alert alert-<?= escape_html($messageType) ?>" role="alert"><?= escape_html($error) ?></div><?php endif; ?>
    <?php if ($message !== null): ?><div class="alert alert-<?= escape_html($messageType) ?>" role="status"><?= escape_html($message) ?></div><?php endif; ?>
    <?php if (isset($userError)): ?><div class="alert alert-danger" role="alert"><?= escape_html($userError) ?></div><?php endif; ?>

    <section class="card border-0 shadow-sm" aria-labelledby="user-list-title">
      <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3"><div><h2 class="h5 mb-1" id="user-list-title">Akun Firebase</h2><p class="text-muted mb-0"><?= count($userRecords) ?> akun; dokumen profil Firestore dipertahankan saat akun dinonaktifkan.</p></div></div>
        <div class="table-responsive"><table class="table table-hover align-middle"><thead><tr><th>Pengguna</th><th>Email / UID</th><th>Peran &amp; status</th><th>Terdaftar</th><th>Login terakhir</th><th class="text-end">Aksi</th></tr></thead><tbody>
          <?php if ($userRecords === []): ?><tr><td colspan="6" class="text-center text-muted py-4">Belum ada akun Firebase.</td></tr><?php else: ?>
            <?php foreach ($userRecords as $userRecord): ?>
              <?php
                $createdAt = $userRecord['created_at'] instanceof DateTimeInterface
                    ? DateTimeImmutable::createFromInterface($userRecord['created_at'])
                        ->setTimezone(new DateTimeZone('Asia/Jakarta'))
                        ->format('d/m/Y H:i')
                    : 'Tidak tersedia';
                $lastLoginAt = $userRecord['last_login_at'] instanceof DateTimeInterface
                    ? DateTimeImmutable::createFromInterface($userRecord['last_login_at'])
                        ->setTimezone(new DateTimeZone('Asia/Jakarta'))
                        ->format('d/m/Y H:i')
                    : 'Belum login';
              ?>
              <tr data-user-row><td><strong><?= escape_html($userRecord['name']) ?></strong></td><td><div class="text-break"><?= escape_html($userRecord['email']) ?></div><div class="small text-muted text-break">UID: <?= escape_html($userRecord['uid']) ?></div></td><td><span class="badge text-bg-<?= $userRecord['disabled'] ? 'secondary' : 'success' ?>"><?= escape_html($userRecord['role']) ?> · <?= $userRecord['disabled'] ? 'Nonaktif' : 'Aktif' ?></span><div class="small text-muted"><?= $userRecord['email_verified'] ? 'Email terverifikasi' : 'Email belum terverifikasi' ?><?= $userRecord['profile_exists'] ? '' : ' · profil Firestore belum ada' ?></div></td><td><?= escape_html($createdAt) ?></td><td><?= escape_html($lastLoginAt) ?></td><td><div class="d-flex justify-content-end gap-2"><a class="btn btn-outline-primary btn-sm" href="management_pengguna.php?edit=<?= rawurlencode($userRecord['uid']) ?>" aria-label="Ubah akun"><i class="bi bi-pencil"></i></a><?php if ($userRecord['uid'] !== $currentUid): ?><form method="post" action="management_pengguna.php" onsubmit="return confirm('<?= $userRecord['disabled'] ? 'Aktifkan' : 'Nonaktifkan' ?> akun Firebase ini?')"><input type="hidden" name="csrf_token" value="<?= escape_html(csrf_token()) ?>"><input type="hidden" name="action" value="<?= $userRecord['disabled'] ? 'enable' : 'disable' ?>"><input type="hidden" name="uid" value="<?= escape_html($userRecord['uid']) ?>"><button class="btn btn-outline-<?= $userRecord['disabled'] ? 'success' : 'danger' ?> btn-sm" type="submit"><?= $userRecord['disabled'] ? 'Aktifkan' : 'Nonaktifkan' ?></button></form><?php endif; ?></div></td></tr>
            <?php endforeach; ?>
            <tr id="users-no-results" hidden><td colspan="6" class="text-center text-muted py-4">Tidak ada akun yang cocok.</td></tr>
          <?php endif; ?>
        </tbody></table></div>
      </div>
    </section>

    <section class="card border-0 shadow-sm mt-4" aria-labelledby="user-form-title">
      <div class="card-body p-4">
        <h2 class="h5 mb-3" id="user-form-title"><?= $userForm['uid'] !== '' ? 'Ubah akun Firebase' : 'Tambah akun petani' ?></h2>
        <p class="text-muted">Akun baru dibuat sebagai Petani dan harus memverifikasi email. Peran Administrator hanya dapat diberikan ke akun terverifikasi.</p>
        <form method="post" action="management_pengguna.php<?= $userForm['uid'] !== '' ? '?edit=' . rawurlencode($userForm['uid']) : '' ?>" class="row g-3">
          <input type="hidden" name="csrf_token" value="<?= escape_html(csrf_token()) ?>">
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="uid" value="<?= escape_html($userForm['uid']) ?>">
          <div class="col-12 col-lg-6"><label class="form-label" for="user-name">Nama</label><input class="form-control" id="user-name" name="name" maxlength="80" required value="<?= escape_html($userForm['name']) ?>"></div>
          <div class="col-12 col-lg-6"><label class="form-label" for="user-email">Email</label><input class="form-control" id="user-email" name="email" type="email" required value="<?= escape_html($userForm['email']) ?>" <?= $userForm['uid'] !== '' ? 'readonly' : '' ?>></div>
          <div class="col-12 col-lg-6"><label class="form-label" for="user-role">Peran</label><select class="form-select" id="user-role" name="role"><option value="Petani" <?= $userForm['role'] === 'Petani' ? 'selected' : '' ?>>Petani</option><?php if ($userForm['uid'] !== ''): ?><option value="Administrator" <?= $userForm['role'] === 'Administrator' ? 'selected' : '' ?>>Administrator</option><?php endif; ?></select></div>
          <div class="col-12 col-lg-6"><label class="form-label" for="user-password">Kata sandi <?= $userForm['uid'] !== '' ? '(opsional)' : '' ?></label><input class="form-control" id="user-password" name="password" type="password" minlength="8" <?= $userForm['uid'] === '' ? 'required' : '' ?> autocomplete="new-password"><div class="form-text">Password dikelola oleh Firebase Authentication dan tidak disimpan di Firestore.</div></div>
          <div class="col-12"><button class="btn btn-success" type="submit"><i class="bi bi-person-check me-1"></i><?= $userForm['uid'] !== '' ? 'Simpan Perubahan' : 'Buat Akun' ?></button><?php if ($userForm['uid'] !== ''): ?> <a class="btn btn-outline-secondary" href="management_pengguna.php">Batal</a><?php endif; ?></div>
        </form>
      </div>
    </section>
    <footer class="footer-custom">
      <div class="footer-left"><span class="footer-logo"><img src="assets/images/favicon.png" alt="Logo Tilik Padi"> Tilik Padi</span><span class="footer-separator">|</span><span class="footer-copy">&copy; 2026 Tilik Padi</span></div>
      <div class="footer-right"><ul class="footer-links"><li><a href="index.php" class="footer-link">Beranda</a></li><li><a href="riwayat_pemantauan.php" class="footer-link">Riwayat Pemantauan</a></li><li><a href="detail_edukasi.php" class="footer-link">Detail Edukasi</a></li></ul></div>
    </footer>
  </div>
  <script>
    (() => {
      const input = document.getElementById('user-search');
      const rows = Array.from(document.querySelectorAll('[data-user-row]'));
      const noResults = document.getElementById('users-no-results');
      input?.addEventListener('input', () => {
        const query = input.value.trim().toLocaleLowerCase('id');
        let visible = 0;
        rows.forEach((row) => {
          const matches = row.textContent.toLocaleLowerCase('id').includes(query);
          row.hidden = !matches;
          visible += matches ? 1 : 0;
        });
        if (noResults) noResults.hidden = visible > 0;
      });
    })();
  </script>
  <script src="assets/libs/bootstrap/js/bootstrap.bundle.min.js"></script>
  <script src="assets/js/dashboard.js?v=202611210049"></script>
  <script src="assets/js/page-animations.js?v=202611210112"></script>
</body>
</html>

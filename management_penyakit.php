<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

require_once __DIR__ . '/includes/firebase.php';
require_once __DIR__ . '/includes/firebase_images.php';
require_once __DIR__ . '/includes/disease_catalog_local_storage.php';

$catalogMessage = null;
$catalogMessageType = 'success';
$catalogError = null;
$catalogRecords = [];
$catalogStorageWarning = null;
$catalogForm = [
    'id' => '',
    'disease_name' => '',
    'cause' => '',
    'prevention' => '',
    'recommendation' => '',
    'image_path' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newImagePath = null;
    if (($_POST['action'] ?? '') === 'save') {
        $catalogForm = [
            'id' => (string) ($_POST['id'] ?? ''),
            'disease_name' => (string) ($_POST['disease_name'] ?? ''),
            'cause' => (string) ($_POST['cause'] ?? ''),
            'prevention' => (string) ($_POST['prevention'] ?? ''),
            'recommendation' => (string) ($_POST['recommendation'] ?? ''),
            'image_path' => '',
        ];
    }

    try {
        if (!valid_csrf_token($_POST['csrf_token'] ?? null)) {
            throw new InvalidArgumentException('Sesi formulir tidak valid. Muat ulang halaman dan coba lagi.');
        }

        $action = $_POST['action'] ?? '';
        if ($action === 'delete') {
            $id = trim((string) ($_POST['id'] ?? ''));
            if (preg_match('/^[A-Za-z0-9_-]{1,140}$/D', $id) !== 1) {
                throw new InvalidArgumentException('ID katalog tidak valid.');
            }

            $record = firebase_firestore_document('disease_catalog/' . $id);
            if ($record === null) {
                throw new InvalidArgumentException('Data penyakit tidak ditemukan.');
            }

            firebase_firestore_delete_document('disease_catalog/' . $id);

            $imagePath = (string) ($record['data']['image_path'] ?? '');
            if ($imagePath === '') {
                $_SESSION['disease_catalog_flash'] = ['type' => 'success', 'message' => 'Data penyakit berhasil dihapus.'];
            } else {
                try {
                    if (str_starts_with($imagePath, 'disease_catalog_images/')) {
                        firebase_firestore_delete_document($imagePath);
                    } elseif (disease_catalog_is_local_image($imagePath)) {
                        disease_catalog_delete_local_image($imagePath);
                    } else {
                        throw new RuntimeException('Referensi gambar lama tidak dikenal.');
                    }
                    $_SESSION['disease_catalog_flash'] = ['type' => 'success', 'message' => 'Data penyakit dan gambar referensi berhasil dihapus.'];
                } catch (Throwable $exception) {
                    error_log('Disease catalog image cleanup failed: ' . $exception->getMessage());
                    $_SESSION['disease_catalog_flash'] = [
                        'type' => 'warning',
                        'message' => 'Data katalog berhasil dihapus, tetapi berkas gambar lama tidak dapat dihapus dari penyimpanannya.',
                    ];
                }
            }

            header('Location: management_penyakit.php');
            exit;
        }

        if ($action !== 'save') {
            throw new InvalidArgumentException('Aksi katalog tidak dikenali.');
        }

        $id = trim((string) ($_POST['id'] ?? ''));
        $diseaseName = trim((string) ($_POST['disease_name'] ?? ''));
        $cause = trim((string) ($_POST['cause'] ?? ''));
        $prevention = trim((string) ($_POST['prevention'] ?? ''));
        $recommendation = trim((string) ($_POST['recommendation'] ?? ''));
        $editId = $id === '' ? null : $id;
        if ($editId !== null && preg_match('/^[A-Za-z0-9_-]{1,140}$/D', $editId) !== 1) {
            throw new InvalidArgumentException('ID katalog tidak valid.');
        }
        if ($diseaseName === '' || mb_strlen($diseaseName, 'UTF-8') > 150) {
            throw new InvalidArgumentException('Nama penyakit wajib diisi dan maksimal 150 karakter.');
        }
        if ($cause === '' || mb_strlen($cause, 'UTF-8') > 10000) {
            throw new InvalidArgumentException('Penyebab wajib diisi dan maksimal 10.000 karakter.');
        }
        if ($prevention === '' || mb_strlen($prevention, 'UTF-8') > 10000) {
            throw new InvalidArgumentException('Pencegahan wajib diisi dan maksimal 10.000 karakter.');
        }
        if ($recommendation === '' || mb_strlen($recommendation, 'UTF-8') > 10000) {
            throw new InvalidArgumentException('Rekomendasi penanganan wajib diisi dan maksimal 10.000 karakter.');
        }

        $existingDocument = null;
        $existingImagePath = '';
        $documentId = $editId ?? bin2hex(random_bytes(12));
        if ($editId !== null) {
            $existingDocument = firebase_firestore_document('disease_catalog/' . $editId);
            if ($existingDocument === null) {
                throw new InvalidArgumentException('Data penyakit yang akan diubah tidak ditemukan.');
            }
            $existingImagePath = (string) ($existingDocument['data']['image_path'] ?? '');
        }

        $hasImage = isset($_FILES['reference_image']) && $_FILES['reference_image']['error'] !== UPLOAD_ERR_NO_FILE;
        if (!$hasImage && $editId === null) {
            throw new InvalidArgumentException('Gambar referensi wajib diunggah untuk data baru.');
        }

        if ($hasImage) {
            $upload = $_FILES['reference_image'];
            if ($upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
                throw new InvalidArgumentException('Unggahan gambar gagal. Silakan pilih ulang berkas.');
            }
            $uploadSize = filesize($upload['tmp_name']);
            if (!is_int($uploadSize) || $uploadSize < 1 || $uploadSize > 5 * 1024 * 1024) {
                throw new InvalidArgumentException('Ukuran gambar maksimal 5 MB.');
            }
            $imageTypes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
            ];
            $fileInfo = new finfo(FILEINFO_MIME_TYPE);
            $contentType = $fileInfo->file($upload['tmp_name']);
            if (!is_string($contentType) || !isset($imageTypes[$contentType])) {
                throw new InvalidArgumentException('Format gambar harus JPG, PNG, atau WEBP.');
            }

            set_error_handler(
                static function (int $severity, string $message): never {
                    throw new ErrorException($message, 0, $severity);
                }
            );
            try {
                $imageInfo = getimagesize($upload['tmp_name']);
            } catch (ErrorException) {
                $imageInfo = false;
            } finally {
                restore_error_handler();
            }
            $imageTypeByMime = [
                'image/jpeg' => IMAGETYPE_JPEG,
                'image/png' => IMAGETYPE_PNG,
                'image/webp' => IMAGETYPE_WEBP,
            ];
            if (!is_array($imageInfo) || ($imageInfo[2] ?? null) !== $imageTypeByMime[$contentType]) {
                throw new InvalidArgumentException('Berkas gambar tidak valid.');
            }

            $newImagePath = 'disease_catalog_images/' . $documentId . '-' . bin2hex(random_bytes(6));
            firebase_firestore_store_image(
                $newImagePath,
                $upload['tmp_name'],
            );
        }

        $imagePath = $newImagePath ?? $existingImagePath;
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $createdAt = $existingDocument['data']['created_at'] ?? $now;
        firebase_firestore_set_document(
            'disease_catalog/' . $documentId,
            [
                'disease_name' => $diseaseName,
                'cause' => $cause,
                'prevention' => $prevention,
                'recommendation' => $recommendation,
                'image_path' => $imagePath,
                'created_at' => $createdAt,
                'updated_at' => $now,
            ],
            false
        );
        $successMessage = $editId === null
            ? 'Informasi penyakit berhasil ditambahkan.'
            : 'Informasi penyakit berhasil diperbarui.';

        $successType = 'success';
        if ($newImagePath !== null && $existingImagePath !== '') {
            try {
                if (str_starts_with($existingImagePath, 'disease_catalog_images/')) {
                    firebase_firestore_delete_document($existingImagePath);
                } elseif (disease_catalog_is_local_image($existingImagePath)) {
                    disease_catalog_delete_local_image($existingImagePath);
                } else {
                    throw new RuntimeException('Referensi gambar lama tidak dikenal.');
                }
            } catch (Throwable $exception) {
                error_log('Disease catalog replaced image cleanup failed: ' . $exception->getMessage());
                $successType = 'warning';
                $successMessage .= ' Gambar lama tidak dapat dihapus dari penyimpanan sebelumnya.';
            }
        }

        $_SESSION['disease_catalog_flash'] = ['type' => $successType, 'message' => $successMessage];
        header('Location: management_penyakit.php');
        exit;
    } catch (InvalidArgumentException $exception) {
        $catalogMessage = $exception->getMessage();
        $catalogMessageType = 'danger';
    } catch (Throwable $exception) {
        if ($newImagePath !== null) {
            try {
                firebase_firestore_delete_document($newImagePath);
            } catch (Throwable $cleanupException) {
                error_log('Disease catalog failed upload cleanup failed: ' . $cleanupException->getMessage());
            }
        }
        error_log('Disease catalog save failed: ' . $exception->getMessage());
        $catalogMessage = 'Penyimpanan katalog ke Firestore gagal. Periksa koneksi dan izin Firebase.';
        $catalogMessageType = 'danger';
    }
}

if (isset($_SESSION['disease_catalog_flash'])) {
    $catalogMessage = $_SESSION['disease_catalog_flash']['message'];
    $catalogMessageType = $_SESSION['disease_catalog_flash']['type'];
    unset($_SESSION['disease_catalog_flash']);
}

try {
    if (isset($_GET['edit'])) {
        $editId = trim((string) $_GET['edit']);
        if (preg_match('/^[A-Za-z0-9_-]{1,140}$/D', $editId) === 1) {
            $document = firebase_firestore_document('disease_catalog/' . $editId);
            if ($document !== null) {
                $catalogForm = array_merge($catalogForm, $document['data'], ['id' => $editId]);
            } else {
                $catalogMessage = 'Data penyakit yang akan diubah tidak ditemukan.';
                $catalogMessageType = 'warning';
            }
        }
    }

    foreach (firebase_firestore_list_documents('disease_catalog') as $document) {
        $record = array_merge($document['data'], ['id' => $document['id']]);
        $imagePath = is_string($record['image_path'] ?? null) ? $record['image_path'] : '';
        $record['image_url'] = null;
        if (disease_catalog_is_local_image($imagePath)) {
            try {
                $record['image_url'] = disease_catalog_local_image_url($imagePath);
            } catch (Throwable $exception) {
                error_log('Disease catalog image URL generation failed: ' . $exception->getMessage());
                $record['image_url'] = null;
                $catalogStorageWarning = 'Sebagian gambar lokal tidak ditemukan. Pastikan folder uploads/disease_catalog tersedia.';
            }
        } elseif (str_starts_with($imagePath, 'disease_catalog_images/')) {
            $record['image_url'] = 'api/firestore-image.php?' . http_build_query(['path' => $imagePath]);
        } else {
            $record['image_url'] = null;
            if ($imagePath !== '') {
                $catalogStorageWarning = 'Sebagian gambar lama belum dimigrasikan ke dokumen gambar Firestore.';
            }
        }
        $catalogRecords[] = $record;
        if ((string) $record['id'] === (string) ($catalogForm['id'] ?? '')) {
            $catalogForm['image_url'] = $record['image_url'];
        }
    }
    usort(
        $catalogRecords,
        static fn (array $first, array $second): int => strcasecmp(
            (string) ($first['disease_name'] ?? ''),
            (string) ($second['disease_name'] ?? '')
        )
    );
} catch (Throwable $exception) {
    error_log('Disease catalog loading failed: ' . $exception->getMessage());
    $catalogError = 'Katalog penyakit belum dapat dimuat dari Firebase.';
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manajemen Penyakit &amp; Solusi - Tilik Padi</title>

  <meta name="description" content="Kelola katalog edukasi penyakit padi dan rekomendasi penanganan.">
  <meta name="author" content="Tim Tilik Padi">

  <link rel="icon" type="image/png" href="assets/images/favicon.png">

  <link rel="stylesheet" href="assets/libs/bootstrap/css/bootstrap.min.css">
  <link rel="stylesheet" href="assets/libs/bootstrap-icons/bootstrap-icons.css">
  <link rel="stylesheet" href="assets/libs/apexcharts/apexcharts.css">
  <link rel="stylesheet" href="assets/libs/flatpickr/flatpickr.min.css">

  <link rel="stylesheet" href="assets/css/main.css?v=202612092101">
</head>

<body>

  <div class="sidebar-wrapper" id="sidebar">
    <a href="index.php" class="sidebar-brand">
      <img src="assets/images/newlogo.jpg" alt="Logo Tilik Padi" class="brand-logo-image">
    </a>

    <div class="flex-grow-1 overflow-y-auto">
      <div class="sidebar-menu-section">
        <div class="sidebar-menu-title">Menu</div>
        <ul class="sidebar-menu-list">
          <li class="sidebar-menu-item"><a href="index.php" class="sidebar-menu-link" id="menu-overview" title="Ringkasan"><i class="bi bi-grid-fill"></i><span>Beranda</span></a></li>
        </ul>
      </div>
      <div class="sidebar-menu-section">
        <div class="sidebar-menu-title">Komponen</div>
        <ul class="sidebar-menu-list">
          <li class="sidebar-menu-item"><a href="management_penyakit.php" class="sidebar-menu-link active" id="menu-basictables" title="Manajemen Penyakit &amp; Solusi"><i class="bi bi-bug"></i><span>Manajemen Penyakit &amp; Solusi</span></a></li>
          <li class="sidebar-menu-item"><a href="management_pengguna.php" class="sidebar-menu-link" id="menu-uiforms" title="Manajemen Pengguna"><i class="bi bi-people"></i><span>Manajemen Pengguna</span></a></li>
          <li class="sidebar-menu-item"><a href="riwayat_pemantauan.php" class="sidebar-menu-link" id="menu-uibuttons" title="Riwayat Pemantauan"><i class="bi bi-journal-text"></i><span>Riwayat Pemantauan</span></a></li>
          <li class="sidebar-menu-item"><a href="detail_edukasi.php" class="sidebar-menu-link" id="menu-detail-edukasi" title="Detail Edukasi"><i class="bi bi-book-half"></i><span>Detail Edukasi</span></a></li>
        </ul>
      </div>
      <div class="sidebar-menu-section">
        <div class="sidebar-menu-title">Profil</div>
        <ul class="sidebar-menu-list">
          <li class="sidebar-menu-item"><a href="profil_administrator.php" class="sidebar-menu-link" id="menu-blankpage" title="Profil Administrator"><i class="bi bi-person-circle"></i><span>Profil Administrator</span></a></li>
        </ul>
      </div>
    </div>

    <div class="sidebar-profile">
      <img src="assets/images/favicon.png" alt="Admin" class="sidebar-profile-img"
        onerror="this.onerror=null;this.src='assets/images/favicon.png'">
      <div class="sidebar-profile-info">
        <div class="sidebar-profile-name"><?= escape_html((string) $_SESSION['user']['name']) ?></div>
        <div class="sidebar-profile-email"><?= escape_html((string) $_SESSION['user']['email']) ?></div>
      </div>
    </div>
  </div>


  <div class="main-wrapper">

    <header class="navbar-custom">
      <div class="navbar-left">
        <button class="btn-desktop-toggle d-none d-xl-flex align-items-center justify-content-center me-3"
          id="desktop-sidebar-toggle" aria-label="Ciutkan menu samping">
          <i class="bi bi-chevron-bar-left"></i>
        </button>
        <button class="sidebar-toggle-btn me-2" id="sidebar-toggle" aria-label="Buka atau tutup navigasi">
          <i class="bi bi-list"></i>
        </button>

      </div>

      <div class="navbar-search-wrapper">
        <input type="text" class="navbar-search-input" placeholder="Cari data pemindaian..." id="main-search">
        <button class="navbar-search-btn" aria-label="Cari">
          <i class="bi bi-search"></i>
        </button>
      </div>

      <div class="navbar-actions">
        <button class="navbar-action-btn me-1" aria-label="Aktifkan atau nonaktifkan layar penuh" id="btn-fullscreen">
          <i class="bi bi-arrows-fullscreen"></i>
        </button>
        <div class="dropdown ms-2">
          <button class="navbar-profile-btn dropdown-toggle" type="button" data-bs-toggle="dropdown"
            aria-expanded="false" id="profile-dropdown">
            <img src="assets/images/favicon.png" alt="Foto Profil" class="navbar-profile-img">
            <span class="navbar-profile-name d-none d-md-inline"><?= escape_html((string) $_SESSION['user']['name']) ?></span>
            <i class="bi bi-chevron-down navbar-profile-caret"></i>
          </button>
          <ul class="dropdown-menu dropdown-menu-end dropdown-menu-profile" aria-labelledby="profile-dropdown">
            <li class="dropdown-header">Selamat datang!</li>
            <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right"></i>
                Keluar</a></li>
          </ul>
        </div>
      </div>
    </header>

    <div class="page-header">
      <div>
        <h1 class="page-title">Manajemen Penyakit &amp; Solusi</h1>
        <p class="page-subtitle">Kelola basis pengetahuan penyakit padi, artikel edukasi, dan rekomendasi penanganan.</p>
      </div>
      <nav aria-label="navigasi jejak">
        <ol class="breadcrumb mb-0">
          <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none text-muted-green">Beranda</a></li>
          <li class="breadcrumb-item text-muted-green">Manajemen</li>
          <li class="breadcrumb-item active text-main" aria-current="page">Gambar Penyakit</li>
        </ol>
      </nav>
    </div>

    <?php if ($catalogMessage !== null): ?>
      <div class="alert alert-<?= escape_html($catalogMessageType) ?>" role="alert"><?= escape_html($catalogMessage) ?></div>
    <?php endif; ?>
    <?php if ($catalogError !== null): ?>
      <div class="alert alert-danger" role="alert"><?= escape_html($catalogError) ?></div>
    <?php endif; ?>
    <?php if ($catalogStorageWarning !== null): ?>
      <div class="alert alert-warning" role="alert"><?= escape_html($catalogStorageWarning) ?></div>
    <?php endif; ?>

    <section class="card border-0 shadow-sm mb-4" aria-labelledby="disease-form-title">
      <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
          <div>
            <h2 class="h5 mb-1" id="disease-form-title"><?= $catalogForm['id'] !== '' ? 'Ubah Informasi Penyakit' : 'Tambah Informasi Penyakit' ?></h2>
          
          </div>
          <?php if ($catalogForm['id'] !== ''): ?>
            <a href="management_penyakit.php" class="btn btn-outline-secondary btn-sm">Batal mengubah</a>
          <?php endif; ?>
        </div>

        <form method="post" action="management_penyakit.php" enctype="multipart/form-data" class="row g-3">
          <input type="hidden" name="csrf_token" value="<?= escape_html(csrf_token()) ?>">
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="id" value="<?= escape_html((string) $catalogForm['id']) ?>">

        <div class="row g-3 text-start">
  <div class="col-12">
    <label class="form-label" for="disease-name">Nama Penyakit <span class="text-danger">*</span></label>
    <input class="form-control" type="text" id="disease-name" name="disease_name" maxlength="150" required
      placeholder="Contoh: Hawar Daun Bakteri" value="<?= escape_html((string) $catalogForm['disease_name']) ?>">
  </div>

  <div class="col-12">
    <label class="form-label" for="disease-cause">Penyebab Penyakit <span class="text-danger">*</span></label>
    <textarea class="form-control" id="disease-cause" name="cause" rows="4" maxlength="10000" required
      placeholder="Jelaskan patogen atau faktor penyebab penyakit."><?= escape_html((string) $catalogForm['cause']) ?></textarea>
  </div>

  <div class="col-12">
    <label class="form-label" for="prevention">Pencegahan Penyakit <span class="text-danger">*</span></label>
    <textarea class="form-control" id="prevention" name="prevention" rows="4" maxlength="10000" required
      placeholder="Contoh: penggunaan benih sehat, jarak tanam ideal, dan sanitasi lahan."><?= escape_html((string) ($catalogForm['prevention'] ?? '')) ?></textarea>
  </div>

  <div class="col-12">
    <label class="form-label" for="recommendation">Rekomendasi Penanganan Penyakit <span class="text-danger">*</span></label>
    <textarea class="form-control" id="recommendation" name="recommendation" rows="4" maxlength="10000" required
      placeholder="Contoh: pengaturan irigasi, pemupukan, atau bahan pengendalian yang sesuai."><?= escape_html((string) $catalogForm['recommendation']) ?></textarea>
  </div>

  <div class="col-12">
    <label class="form-label" for="reference-image">Upload Gambar Penyakit <?= $catalogForm['id'] === '' ? '<span class="text-danger">*</span>' : '' ?></label>
    <input class="form-control" type="file" id="reference-image" name="reference_image" accept="image/jpeg,image/png,image/webp" <?= $catalogForm['id'] === '' ? 'required' : '' ?> aria-describedby="image-guide">
    <div class="form-text" id="image-guide">JPG, PNG, atau WEBP; maksimal 5 MB sebelum dikompres dan disimpan sebagai dokumen gambar Firestore.</div>
  </div>
</div>
          <?php if (!empty($catalogForm['image_url'])): ?>
            <div class="col-12">
              <div class="form-label">Gambar tersimpan saat ini</div>
              <img src="<?= escape_html((string) $catalogForm['image_url']) ?>" alt="Gambar referensi penyakit saat ini" class="img-thumbnail" style="max-height: 120px">
            </div>
          <?php endif; ?>
          <div class="col-12 d-flex justify-content-start">
            <button class="btn btn-success" type="submit"><i class="bi bi-upload me-1"></i><?= $catalogForm['id'] !== '' ? 'Simpan Perubahan' : 'Simpan Penyakit' ?></button>
          </div>
        </form>
      </div>
    </section>

    <section class="card border-0 shadow-sm" aria-labelledby="catalog-list-title">
      <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
          <div>
            <h2 class="h5 mb-1" id="catalog-list-title">Gambar Edukasi Penyakit</h2>
            <p class="text-muted mb-0">Jumlah data: <?= count($catalogRecords) ?></p>
          </div>
          <div class="input-group" style="max-width: 320px">
            <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
            <input class="form-control" type="search" id="catalog-search" placeholder="Cari nama atau penyebab..." aria-label="Cari katalog penyakit">
          </div>
        </div>
        <div class="table-responsive">
          <table class="table align-middle">
            <thead>
              <tr>
                <th scope="col">Penyakit</th>
                <th scope="col">Penyebab Penyakit</th>
                <th scope="col">Pencegahan Penyakit</th>
                <th scope="col">Rekomendasi Penanganan</th>
                <th scope="col">Gambar Penyakit</th>
                <th scope="col" class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody id="catalog-table-body">
              <?php if ($catalogRecords === []): ?>
                <tr id="catalog-empty-row"><td colspan="6" class="text-center text-muted py-4">Belum ada data katalog penyakit.</td></tr>
              <?php else: ?>
                <?php foreach ($catalogRecords as $record): ?>
                  <tr data-catalog-row>
                    <td><strong><?= escape_html((string) $record['disease_name']) ?></strong></td>
                    <td class="text-wrap" style="min-width: 180px; max-width: 260px"><?= nl2br(escape_html((string) $record['cause'])) ?></td>
                    <td class="text-wrap" style="min-width: 200px; max-width: 320px">
                      <?php if (is_string($record['prevention'] ?? null) && $record['prevention'] !== ''): ?>
                        <?= nl2br(escape_html($record['prevention'])) ?>
                      <?php else: ?>
                        <span class="text-muted small">Belum diisi</span>
                      <?php endif; ?>
                    </td>
                    <td class="text-wrap" style="min-width: 200px; max-width: 320px"><?= nl2br(escape_html((string) $record['recommendation'])) ?></td>
                    <td>
                      <?php if (is_string($record['image_url'])): ?>
                        <a href="<?= escape_html($record['image_url']) ?>" target="_blank" rel="noopener noreferrer" aria-label="Buka gambar referensi <?= escape_html((string) $record['disease_name']) ?>">
                          <img src="<?= escape_html($record['image_url']) ?>" alt="Referensi <?= escape_html((string) $record['disease_name']) ?>" class="img-thumbnail" style="width: 72px; height: 56px; object-fit: cover">
                        </a>
                      <?php else: ?>
                        <span class="text-muted small">Tidak tersedia</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <div class="d-flex justify-content-end gap-2">
                        <a class="btn btn-outline-primary btn-sm" href="management_penyakit.php?edit=<?= rawurlencode((string) $record['id']) ?>" aria-label="Ubah <?= escape_html((string) $record['disease_name']) ?>"><i class="bi bi-pencil"></i></a>
                        <form method="post" action="management_penyakit.php" onsubmit="return confirm('Hapus data penyakit ini?')">
                          <input type="hidden" name="csrf_token" value="<?= escape_html(csrf_token()) ?>">
                          <input type="hidden" name="action" value="delete">
                          <input type="hidden" name="id" value="<?= escape_html((string) $record['id']) ?>">
                          <button class="btn btn-outline-danger btn-sm" type="submit" aria-label="Hapus <?= escape_html((string) $record['disease_name']) ?>"><i class="bi bi-trash"></i></button>
                        </form>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
                <tr id="catalog-no-results" hidden><td colspan="6" class="text-center text-muted py-4">Tidak ada data yang cocok dengan pencarian.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <script>
      (() => {
        const searchInput = document.getElementById('catalog-search');
        const rows = Array.from(document.querySelectorAll('[data-catalog-row]'));
        const noResults = document.getElementById('catalog-no-results');

        searchInput?.addEventListener('input', () => {
          const query = searchInput.value.trim().toLocaleLowerCase('id');
          let visibleCount = 0;
          rows.forEach((row) => {
            const matches = row.textContent.toLocaleLowerCase('id').includes(query);
            row.hidden = !matches;
            visibleCount += matches ? 1 : 0;
          });
          if (noResults) noResults.hidden = visibleCount > 0;
        });
      })();
    </script>

    <footer class="footer-custom">
      <div class="footer-left">
        <span class="footer-logo">
          <img src="assets/images/favicon.png" alt="Logo Tilik Padi"> Tilik Padi
        </span>
        <span class="footer-separator">|</span>
        <span class="footer-copy">&copy; 2026 Dibuat oleh Admin Tilik Padi</span>
      </div>
      <div class="footer-right">
        <ul class="footer-links">
          <li><a href="index.php" class="footer-link">Beranda</a></li>
          <li><a href="index.php#scan-analytics" class="footer-link">Analitik Pemindaian</a></li>
          <li><a href="index.php#scan-history" class="footer-link">Riwayat Scan</a></li>
        </ul>
      </div>
    </footer>

  </div>

  <script src="assets/libs/bootstrap/js/bootstrap.bundle.min.js"></script>
  <script src="assets/libs/apexcharts/apexcharts.min.js"></script>
  <script src="assets/libs/flatpickr/flatpickr.min.js"></script>

  <script src="assets/js/dashboard.js?v=202611210049"></script>
  <script src="assets/js/page-animations.js?v=202611210112"></script>
</body>

</html>
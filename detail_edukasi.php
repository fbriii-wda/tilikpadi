<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/firebase_education.php';

$flash = $_SESSION['education_flash'] ?? null;
unset($_SESSION['education_flash']);
$pageError = null;
$educationRecords = [];
$diseaseList = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!valid_csrf_token($_POST['csrf_token'] ?? null)) {
            throw new InvalidArgumentException('Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
        }

        $action = (string) ($_POST['action'] ?? '');
        $id = trim((string) ($_POST['id_edukasi'] ?? ''));
        if (preg_match('/^[A-Za-z0-9_-]{1,140}$/D', $id) !== 1) {
            throw new InvalidArgumentException('ID edukasi tidak valid.');
        }
        $documentPath = 'disease_education/' . $id;

        if ($action === 'delete') {
            if (firebase_firestore_document($documentPath) === null) {
                throw new InvalidArgumentException('Materi edukasi tidak ditemukan.');
            }
            firebase_firestore_delete_document($documentPath);
            $_SESSION['education_flash'] = [
                'type' => 'success',
                'message' => 'Materi edukasi berhasil dihapus.',
            ];
        } elseif ($action === 'update') {
            $existing = firebase_firestore_document($documentPath);
            if ($existing === null) {
                throw new InvalidArgumentException('Materi edukasi yang akan diubah tidak ditemukan.');
            }

            $name = trim((string) ($_POST['nama_penyakit'] ?? ''));
            $definition = trim((string) ($_POST['pengertian_penyakit'] ?? ''));
            $treatment = trim((string) ($_POST['cara_penanganan'] ?? ''));
            $reference = trim((string) ($_POST['link_referensi'] ?? ''));
            if ($name === '' || mb_strlen($name, 'UTF-8') > 150) {
                throw new InvalidArgumentException('Nama penyakit wajib diisi dan maksimal 150 karakter.');
            }
            if ($definition === '' || mb_strlen($definition, 'UTF-8') > 2000) {
                throw new InvalidArgumentException('Pengertian wajib diisi dan maksimal 2.000 karakter.');
            }
            if ($treatment === '' || mb_strlen($treatment, 'UTF-8') > 3500) {
                throw new InvalidArgumentException('Cara penanganan wajib diisi dan maksimal 3.500 karakter.');
            }
            if (
                filter_var($reference, FILTER_VALIDATE_URL) === false
                || !in_array(strtolower((string) parse_url($reference, PHP_URL_SCHEME)), ['https', 'http'], true)
            ) {
                throw new InvalidArgumentException('Link referensi harus berupa URL HTTP atau HTTPS yang valid.');
            }

            $catalog = firebase_education_catalog_index();
            $catalogEntry = $catalog[firebase_education_normalize_name($name)] ?? null;
            firebase_firestore_set_document($documentPath, [
                'disease_id' => is_array($catalogEntry) ? $catalogEntry['id'] : null,
                'nama_penyakit' => $name,
                'pengertian_penyakit' => $definition,
                'cara_penanganan' => $treatment,
                'link_referensi' => $reference,
                'created_at' => $existing['data']['created_at'] ?? new DateTimeImmutable('now', new DateTimeZone('UTC')),
                'updated_at' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
            ], false);
            $_SESSION['education_flash'] = [
                'type' => 'success',
                'message' => 'Detail edukasi berhasil diperbarui.',
            ];
        } else {
            throw new InvalidArgumentException('Aksi edukasi tidak dikenali.');
        }

        header('Location: detail_edukasi.php');
        exit;
    } catch (Throwable $exception) {
        $flash = ['type' => 'danger', 'message' => $exception->getMessage()];
    }
}

try {
    $catalog = firebase_education_catalog_index();
    foreach ($catalog as $entry) {
        $diseaseList[] = $entry['name'];
    }
    sort($diseaseList, SORT_NATURAL | SORT_FLAG_CASE);

    foreach (firebase_firestore_list_documents('disease_education') as $document) {
        $data = $document['data'];
        $segments = explode('/', (string) $document['path']);
        $id = end($segments);
        if (!is_string($id) || preg_match('/^[A-Za-z0-9_-]{1,140}$/D', $id) !== 1) {
            error_log('Invalid education document path: ' . (string) $document['path']);
            continue;
        }

        $educationRecords[] = [
            'id_edukasi' => $id,
            'nama_penyakit' => is_string($data['nama_penyakit'] ?? null) ? $data['nama_penyakit'] : '',
            'pengertian_penyakit' => is_string($data['pengertian_penyakit'] ?? null) ? $data['pengertian_penyakit'] : '',
            'cara_penanganan' => is_string($data['cara_penanganan'] ?? null) ? $data['cara_penanganan'] : '',
            'link_referensi' => is_string($data['link_referensi'] ?? null) ? $data['link_referensi'] : '',
        ];
    }
    usort(
        $educationRecords,
        static fn (array $first, array $second): int => strcasecmp($second['nama_penyakit'], $first['nama_penyakit'])
    );
} catch (Throwable $exception) {
    error_log('Firebase education data loading failed: ' . $exception->getMessage());
    $pageError = 'Data edukasi gagal dimuat dari Firestore. Coba muat ulang halaman.';
}

$userName = escape_html((string) ($_SESSION['user']['name'] ?? 'Administrator'));
$userEmail = escape_html((string) ($_SESSION['user']['email'] ?? ''));
$csrfToken = csrf_token();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Detail Edukasi - Admin Tilik Padi</title>
  <meta name="description" content="Kelola materi edukasi penyakit padi.">
  <link rel="icon" type="image/png" href="assets/images/favicon.png">
  <link rel="stylesheet" href="assets/libs/bootstrap/css/bootstrap.min.css">
  <link rel="stylesheet" href="assets/libs/bootstrap-icons/bootstrap-icons.css">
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
          <li class="sidebar-menu-item"><a href="index.php" class="sidebar-menu-link" title="Beranda"><i class="bi bi-grid-fill"></i><span>Beranda</span></a></li>
        </ul>
      </div>
      <div class="sidebar-menu-section">
        <div class="sidebar-menu-title">Komponen</div>
        <ul class="sidebar-menu-list">
          <li class="sidebar-menu-item"><a href="management_penyakit.php" class="sidebar-menu-link" title="Manajemen Penyakit"><i class="bi bi-bug"></i><span>Manajemen Penyakit &amp; Solusi</span></a></li>
          <li class="sidebar-menu-item"><a href="management_pengguna.php" class="sidebar-menu-link" title="Manajemen Pengguna"><i class="bi bi-people"></i><span>Manajemen Pengguna</span></a></li>
          <li class="sidebar-menu-item"><a href="riwayat_pemantauan.php" class="sidebar-menu-link" title="Riwayat Pemantauan"><i class="bi bi-journal-text"></i><span>Riwayat Pemantauan</span></a></li>
          <li class="sidebar-menu-item"><a href="detail_edukasi.php" class="sidebar-menu-link active" title="Detail Edukasi"><i class="bi bi-book-half"></i><span>Detail Edukasi</span></a></li>
        </ul>
      </div>
      <div class="sidebar-menu-section">
        <div class="sidebar-menu-title">Profil</div>
        <ul class="sidebar-menu-list">
          <li class="sidebar-menu-item"><a href="profil_administrator.php" class="sidebar-menu-link" title="Profil Administrator"><i class="bi bi-person-circle"></i><span>Profil Administrator</span></a></li>
        </ul>
      </div>
    </div>
    <div class="sidebar-profile">
      <img src="assets/images/favicon.png" alt="Admin" class="sidebar-profile-img">
      <div class="sidebar-profile-info">
        <div class="sidebar-profile-name"><?= $userName ?></div>
        <div class="sidebar-profile-email"><?= $userEmail ?></div>
      </div>
    </div>
  </div>

  <div class="main-wrapper">
    <header class="navbar-custom">
      <div class="navbar-left">
        <button class="btn-desktop-toggle d-none d-xl-flex align-items-center justify-content-center me-3" id="desktop-sidebar-toggle" aria-label="Ciutkan menu samping"><i class="bi bi-chevron-bar-left"></i></button>
        <button class="sidebar-toggle-btn me-2" id="sidebar-toggle" aria-label="Buka atau tutup navigasi"><i class="bi bi-list"></i></button>
      </div>
      <div class="navbar-search-wrapper">
        <input type="search" class="navbar-search-input" placeholder="Cari materi edukasi..." id="search-edukasi" aria-label="Cari materi edukasi">
        <button class="navbar-search-btn" aria-label="Cari"><i class="bi bi-search"></i></button>
      </div>
      <div class="navbar-actions">
        <button class="navbar-action-btn me-1" aria-label="Aktifkan atau nonaktifkan layar penuh" id="btn-fullscreen"><i class="bi bi-arrows-fullscreen"></i></button>
        <div class="dropdown ms-2">
          <button class="navbar-profile-btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" id="profile-dropdown">
            <img src="assets/images/favicon.png" alt="Foto Profil" class="navbar-profile-img">
            <span class="navbar-profile-name d-none d-md-inline"><?= $userName ?></span>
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
        <h1 class="page-title">Detail Edukasi</h1>
        <p class="page-subtitle">Ambil materi dari referensi publik, lalu tinjau dan kelola materi edukasi penyakit padi di Firestore.</p>
      </div>
      <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0">
          <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none">Beranda</a></li>
          <li class="breadcrumb-item text-muted">Komponen</li>
          <li class="breadcrumb-item active" aria-current="page">Detail Edukasi</li>
        </ol>
      </nav>
    </div>

    <?php if (is_array($flash)): ?>
      <div class="alert alert-<?= escape_html((string) ($flash['type'] ?? 'danger')) ?>" role="alert"><?= escape_html((string) ($flash['message'] ?? '')) ?></div>
    <?php endif; ?>
    <?php if ($pageError !== null): ?>
      <div class="alert alert-danger" role="alert"><?= escape_html($pageError) ?></div>
    <?php endif; ?>

    <div class="row g-4">
      <div class="col-12">
        <div class="card">
          <div class="card-header">
            <h2 class="card-title mb-1">Tarik Detail Edukasi dari Referensi</h2>
            <p class="text-muted small mb-0">Masukkan tautan HTTPS publik yang tepercaya. Periksa dan sunting hasil sebelum digunakan.</p>
          </div>
          <div class="card-body">
            <div id="fetch-alert" class="alert d-none" role="status"></div>
            <form id="form-tarik-edukasi" class="row g-3">
              <input type="hidden" name="csrf_token" value="<?= escape_html($csrfToken) ?>">
              <div class="col-md-5">
                <label for="nama_penyakit" class="form-label fw-semibold">Nama Penyakit <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="nama_penyakit" name="nama_penyakit" list="daftar-penyakit-katalog" maxlength="150" required placeholder="Contoh: Blas atau Tungro">
                <datalist id="daftar-penyakit-katalog">
                  <?php foreach ($diseaseList as $diseaseName): ?>
                    <option value="<?= escape_html($diseaseName) ?>">
                  <?php endforeach; ?>
                </datalist>
              </div>
              <div class="col-md-7">
                <label for="link_referensi" class="form-label fw-semibold">Link Referensi HTTPS <span class="text-danger">*</span></label>
                <input type="url" class="form-control" id="link_referensi" name="link_referensi" maxlength="2048" required placeholder="https://contoh.go.id/artikel-penyakit-padi">
              </div>
              <div class="col-12 d-flex justify-content-end">
                <button type="submit" class="btn btn-success px-4" id="btn-submit-edukasi"><i class="bi bi-cloud-arrow-down me-1"></i> Tarik &amp; Simpan ke Firestore</button>
              </div>
            </form>
          </div>
        </div>
      </div>

      <div class="col-12">
        <div class="card">
          <div class="card-header">
            <h2 class="card-title mb-1">Daftar Edukasi Penyakit Padi</h2>
            <p class="text-muted small mb-0">Total <?= count($educationRecords) ?> materi tersimpan di Firestore.</p>
          </div>
          <div class="table-responsive">
            <table class="table table-hover align-top mb-0" id="tabel-edukasi">
              <thead class="table-light">
                <tr>
                  <th style="width: 36%">Nama Penyakit &amp; Pengertian</th>
                  <th style="width: 44%">Cara Penanganan</th>
                  <th style="width: 10%">Referensi</th>
                  <th style="width: 10%" class="text-end">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php if ($educationRecords === []): ?>
                  <tr><td colspan="4" class="text-center py-4 text-muted">Belum ada materi edukasi.</td></tr>
                <?php else: ?>
                  <?php foreach ($educationRecords as $record): ?>
                    <?php $rowJson = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>
                    <tr data-education-row>
                      <td>
                        <div class="fw-bold text-success fs-6 mb-1"><?= escape_html($record['nama_penyakit']) ?></div>
                        <div class="text-muted small" style="white-space: pre-line; line-height: 1.55"><?= escape_html($record['pengertian_penyakit']) ?></div>
                      </td>
                      <td><div class="small" style="white-space: pre-line; line-height: 1.55"><?= escape_html($record['cara_penanganan']) ?></div></td>
                      <td><a href="<?= escape_html($record['link_referensi']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-success"><i class="bi bi-box-arrow-up-right me-1"></i>Sumber</a></td>
                      <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-secondary me-1 btn-edit-row" data-bs-toggle="modal" data-bs-target="#modalEditEdukasi" data-row="<?= escape_html((string) $rowJson) ?>" title="Edit"><i class="bi bi-pencil"></i></button>
                        <form method="post" class="d-inline" onsubmit="return confirm('Hapus materi edukasi ini?');">
                          <input type="hidden" name="csrf_token" value="<?= escape_html($csrfToken) ?>">
                          <input type="hidden" name="action" value="delete">
                          <input type="hidden" name="id_edukasi" value="<?= escape_html($record['id_edukasi']) ?>">
                          <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                  <tr id="education-no-results" hidden><td colspan="4" class="text-center text-muted py-4">Tidak ada materi yang cocok dengan pencarian.</td></tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <footer class="footer-custom">
      <div class="footer-left"><span class="footer-logo"><img src="assets/images/favicon.png" alt="Logo Tilik Padi"> Tilik Padi</span><span class="footer-separator">|</span><span class="footer-copy">&copy; 2026 Dibuat oleh Admin Tilik Padi</span></div>
      <div class="footer-right"><ul class="footer-links"><li><a href="index.php" class="footer-link">Beranda</a></li><li><a href="riwayat_pemantauan.php" class="footer-link">Riwayat Pemantauan</a></li><li><a href="detail_edukasi.php" class="footer-link">Detail Edukasi</a></li></ul></div>
    </footer>
  </div>

  <div class="modal fade" id="modalEditEdukasi" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <form method="post" class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title fs-5">Edit Detail Edukasi</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body row g-3">
          <input type="hidden" name="csrf_token" value="<?= escape_html($csrfToken) ?>">
          <input type="hidden" name="action" value="update">
          <input type="hidden" name="id_edukasi" id="edit_id_edukasi">
          <div class="col-md-5"><label for="edit_nama_penyakit" class="form-label fw-semibold">Nama Penyakit</label><input type="text" class="form-control" name="nama_penyakit" id="edit_nama_penyakit" maxlength="150" required></div>
          <div class="col-md-7"><label for="edit_link_referensi" class="form-label fw-semibold">Link Referensi</label><input type="url" class="form-control" name="link_referensi" id="edit_link_referensi" required></div>
          <div class="col-12"><label for="edit_pengertian_penyakit" class="form-label fw-semibold">Pengertian Penyakit</label><textarea class="form-control" name="pengertian_penyakit" id="edit_pengertian_penyakit" rows="4" maxlength="2000" required></textarea></div>
          <div class="col-12"><label for="edit_cara_penanganan" class="form-label fw-semibold">Cara Penanganan</label><textarea class="form-control" name="cara_penanganan" id="edit_cara_penanganan" rows="6" maxlength="3500" required></textarea></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-success">Simpan Perubahan</button></div>
      </form>
    </div>
  </div>

  <script src="assets/libs/bootstrap/js/bootstrap.bundle.min.js"></script>
  <script src="assets/js/dashboard.js?v=202611210049"></script>
  <script src="assets/js/page-animations.js?v=202611210112"></script>
  <script>
    document.getElementById('form-tarik-edukasi')?.addEventListener('submit', async (event) => {
      event.preventDefault();
      const form = event.currentTarget;
      const button = document.getElementById('btn-submit-edukasi');
      const alertBox = document.getElementById('fetch-alert');
      button.disabled = true;
      button.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Mengambil materi...';
      try {
        const response = await fetch('api_tarik_edukasi.php', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': form.elements.csrf_token.value
          },
          body: JSON.stringify({
            nama_penyakit: form.elements.nama_penyakit.value,
            link_referensi: form.elements.link_referensi.value
          })
        });
        const result = await response.json();
        alertBox.classList.remove('d-none', 'alert-success', 'alert-danger');
        alertBox.classList.add(response.ok && result.success ? 'alert-success' : 'alert-danger');
        alertBox.textContent = result.message || 'Permintaan tidak berhasil.';
        if (response.ok && result.success) setTimeout(() => window.location.reload(), 900);
      } catch {
        alertBox.classList.remove('d-none', 'alert-success');
        alertBox.classList.add('alert-danger');
        alertBox.textContent = 'Tidak dapat terhubung ke server. Coba lagi.';
      } finally {
        button.disabled = false;
        button.innerHTML = '<i class="bi bi-cloud-arrow-down me-1"></i> Tarik &amp; Simpan ke Firestore';
      }
    });

    document.querySelectorAll('.btn-edit-row').forEach((button) => {
      button.addEventListener('click', () => {
        const data = JSON.parse(button.dataset.row);
        document.getElementById('edit_id_edukasi').value = data.id_edukasi;
        document.getElementById('edit_nama_penyakit').value = data.nama_penyakit;
        document.getElementById('edit_link_referensi').value = data.link_referensi;
        document.getElementById('edit_pengertian_penyakit').value = data.pengertian_penyakit;
        document.getElementById('edit_cara_penanganan').value = data.cara_penanganan;
      });
    });

    document.getElementById('search-edukasi')?.addEventListener('input', (event) => {
      const keyword = event.currentTarget.value.toLocaleLowerCase('id');
      const rows = document.querySelectorAll('[data-education-row]');
      let visible = 0;
      rows.forEach((row) => {
        row.hidden = !row.textContent.toLocaleLowerCase('id').includes(keyword);
        if (!row.hidden) visible += 1;
      });
      const empty = document.getElementById('education-no-results');
      if (empty) empty.hidden = visible > 0;
    });
  </script>
</body>
</html>

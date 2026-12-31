<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/ui.php';

if (empty($_SESSION['admin_logged_in'])) {
    header('Location: admin_login.php');
    exit;
}

$adminNama = (string)($_SESSION['admin_nama'] ?? 'Admin FTI');
$adminUsername = (string)($_SESSION['admin_username'] ?? '');
$adminEmail = (string)($_SESSION['admin_email'] ?? '');
$adminIdentity = trim($adminUsername . ($adminEmail !== '' ? ' / ' . $adminEmail : ''));

$students = [];
$res = @$conn->query("
    SELECT nim, nama, fakultas, status_aktif, foto_path, face_descriptor
    FROM mahasiswa_fti
    ORDER BY updated_at DESC, id DESC
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $students[] = $row;
    }
    $res->free();
}

$recentLogs = [];
$logRes = @$conn->query("
    SELECT nim_terdeteksi, nama_terdeteksi, fakultas_terdeteksi,
           euclidean_distance, threshold_digunakan, status_verifikasi, created_at
    FROM login_logs
    ORDER BY created_at DESC, id DESC
    LIMIT 5
");
if ($logRes) {
    while ($row = $logRes->fetch_assoc()) {
        $recentLogs[] = $row;
    }
    $logRes->free();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Panel Admin - Pendaftaran Wajah FTI</title>
  <link rel="stylesheet" href="assets/style.css" />
  <script defer src="https://cdn.jsdelivr.net/npm/face-api.js@0.22.2/dist/face-api.min.js"></script>
  <script defer src="assets/enroll_admin.js"></script>
</head>
<body>
  <?php renderTopbar('admin_enroll'); ?>

  <main class="container">
    <?php renderAdminBanner('ADMIN ENROLL', $adminNama, $adminIdentity); ?>

    <div class="main-grid-enroll">
      <section class="card">
        <h2>Input Data &amp; Foto Wajah FTI</h2>
        <p class="muted">
          Ekstraksi descriptor 128-D via <code>face-api.js</code> dan simpan ke <code>api/save_face.php</code>.
        </p>

        <div id="enrollStatus" class="status-pill full-pill">Memuat model CNN / Face-API.js...</div>

        <form id="enrollForm" class="form-stack">
          <div class="field">
            <label for="nim">NIK / NPM</label>
            <input type="text" id="nim" name="nim" placeholder="Contoh: 20231099" required />
          </div>

          <div class="field">
            <label for="nama">Nama Lengkap</label>
            <input type="text" id="nama" name="nama" placeholder="Contoh: Nadia Putri" required />
          </div>

          <div class="field">
            <label for="fakultas">Fakultas</label>
            <select id="fakultas" name="fakultas" required>
              <option value="FTI" selected>FTI (Fakultas Teknologi Informasi)</option>
              <option value="NON-FTI">Fakultas Lain (Akan Ditolak)</option>
            </select>
          </div>

          <div class="field">
            <label for="faceFile">Unggah Foto Wajah Mahasiswa</label>
            <input type="file" id="faceFile" name="faceFile" accept="image/png,image/jpeg,image/webp" />
            <span class="helper-note">Pilih file foto JPG/PNG/WEBP atau langsung buka kamera di bawah ini.</span>
          </div>

          <div class="actions" style="margin-bottom: 0;">
            <button id="btnOpenCamera" type="button" class="btn btn-secondary btn-sm">Buka Kamera</button>
            <button id="btnCaptureFace" type="button" class="btn btn-primary btn-sm hidden" disabled>Ambil Foto Wajah</button>
            <button id="btnCloseCamera" type="button" class="btn btn-secondary btn-sm hidden">Tutup Kamera</button>
          </div>

          <div id="enrollCameraBox" class="camera-box hidden" style="margin-bottom: 0;">
            <div class="scanline"></div>
            <video id="enrollVideo" autoplay muted playsinline></video>
          </div>

          <div class="preview-wrap">
            <img id="previewImage" alt="Preview wajah mahasiswa" class="hidden" />
            <canvas id="enrollCanvas" class="hidden"></canvas>
          </div>

          <button id="btnSaveStudent" type="submit" class="btn btn-primary btn-full" disabled>
            Ekstrak &amp; Simpan ke mahasiswa_fti
          </button>
        </form>
      </section>

      <section class="card">
        <div class="card-head-row" style="margin-bottom: 0.75rem;">
          <div>
            <h2>Tabel <code>mahasiswa_fti</code></h2>
            <p class="muted">
              Daftar mahasiswa FTI terdaftar beserta status aktif dan vektor descriptor 128-D.
            </p>
          </div>
          <span class="tag tag-fti">Total: <span id="studentCount"><?= count($students) ?></span> Data</span>
        </div>

        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Foto &amp; Nama</th>
                <th>NIK / NPM</th>
                <th>Fakultas</th>
                <th>Status</th>
                <th>Descriptor</th>
              </tr>
            </thead>
            <tbody id="studentTableBody">
              <?php if (empty($students)): ?>
                <tr>
                  <td colspan="5" class="empty-cell">Belum ada mahasiswa FTI yang terdaftar.</td>
                </tr>
              <?php else: ?>
                <?php foreach ($students as $s): ?>
                  <?php
                    $isFti = strtoupper($s['fakultas'] ?? '') === 'FTI';
                    $isAktif = !empty($s['status_aktif']);
                    $descPreview = formatDescriptorPreview($s['face_descriptor'] ?? '');
                  ?>
                  <tr data-nim="<?= e($s['nim']) ?>">
                    <td>
                      <div class="student-cell">
                        <?= studentAvatarHtml($s['nama'], $s['foto_path'] ?? null, 'avatar-thumb') ?>
                        <div>
                          <div class="student-cell-name"><?= e($s['nama']) ?></div>
                          <div class="student-cell-path"><?= e(!empty($s['foto_path']) ? $s['foto_path'] : 'Tanpa file foto') ?></div>
                        </div>
                      </div>
                    </td>
                    <td class="cell-nowrap mono"><?= e($s['nim']) ?></td>
                    <td>
                      <span class="tag <?= $isFti ? 'tag-fti' : 'tag-other' ?>">
                        <?= e($s['fakultas']) ?>
                      </span>
                    </td>
                    <td>
                      <span class="tag <?= $isAktif ? 'tag-active' : 'tag-other' ?>">
                        <?= $isAktif ? 'Aktif' : 'Nonaktif' ?>
                      </span>
                    </td>
                    <td class="cell-nowrap cell-muted mono"><?= e($descPreview) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>
    </div>

    <section class="card section-spaced">
      <div class="card-head-row">
        <div>
          <h2>Riwayat Pemindaian Wajah Terbaru</h2>
          <p class="muted">
            5 aktivitas pemindaian wajah terakhir dari halaman login mahasiswa.
          </p>
        </div>
        <a href="admin_logs.php" class="btn btn-secondary btn-sm">Lihat Semua Riwayat Scan</a>
      </div>

      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Waktu</th>
              <th>NIM</th>
              <th>Nama</th>
              <th>Fakultas</th>
              <th>Distance</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($recentLogs)): ?>
              <tr>
                <td colspan="6" class="empty-cell">Belum ada aktivitas pemindaian wajah.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($recentLogs as $log): ?>
                <?= renderScanLogRow($log) ?>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </main>
</body>
</html>

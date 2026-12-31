<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/ui.php';

if (empty($_SESSION['fti_logged_in'])) {
    header('Location: index.php');
    exit;
}

$nim = (string)($_SESSION['fti_nim'] ?? '-');
$nama = (string)($_SESSION['fti_nama'] ?? '-');
$fakultas = (string)($_SESSION['fti_fakultas'] ?? 'FTI');
$distance = $_SESSION['fti_distance'] ?? null;
$fotoPath = $_SESSION['fti_foto_path'] ?? null;
$statusAktif = isset($_SESSION['fti_status_aktif']) ? (int)$_SESSION['fti_status_aktif'] : 1;
$cnnConfidence = $_SESSION['fti_confidence'] ?? null;
$cnnMethod = (string)($_SESSION['fti_method'] ?? 'CNN 128-D + Euclidean Distance');

if (($fotoPath === null || $fotoPath === '') && $nim !== '-') {
    $stmt = @$conn->prepare("SELECT foto_path, status_aktif FROM mahasiswa_fti WHERE nim = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('s', $nim);
        if ($stmt->execute()) {
            $res = $stmt->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            if ($row) {
                $fotoPath = $row['foto_path'] ?? '';
                $statusAktif = (int)($row['status_aktif'] ?? 1);
            }
        }
        $stmt->close();
    }
}

$safeFoto = resolveSafeFotoPath($fotoPath);
$distDisplay = $distance !== null
    ? number_format((float)$distance, 4) . ' (<= ' . number_format((float)EUCLIDEAN_THRESHOLD, 2) . ')'
    : 'Terverifikasi (<= ' . number_format((float)EUCLIDEAN_THRESHOLD, 2) . ')';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Dashboard Mahasiswa FTI - FTI Face Auth</title>
  <link rel="stylesheet" href="assets/style.css" />
</head>
<body>
  <?php renderTopbar('dashboard'); ?>

  <main class="container section-spaced">
    <section class="card">
      <div class="card-head-row" style="margin-bottom: 0;">
        <div>
          <div class="status-pill ok" style="margin-bottom: 0.65rem;">SESI BIOMETRIK TERVERIFIKASI</div>
          <h2>Dashboard Mahasiswa FTI</h2>
          <p class="muted" style="margin-bottom: 0;">
            Halaman portal akademik terproteksi sesi PHP (<code>$_SESSION['fti_logged_in'] = true</code>).
          </p>
        </div>
        <a href="logout_fti.php" class="btn btn-danger-outline btn-sm">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
            <polyline points="16 17 21 12 16 7" />
            <line x1="21" y1="12" x2="9" y2="12" />
          </svg>
          <span>Logout (logout_fti.php)</span>
        </a>
      </div>

      <div class="dashboard-body">
        <div class="profile-photo-card">
          <?= studentAvatarHtml($nama, $fotoPath, 'avatar-lg') ?>
          <div class="photo-path-text mono">
            <?= e($safeFoto ?? (!empty($fotoPath) ? $fotoPath : 'Foto profil biometrik')) ?>
          </div>
          <span class="tag tag-fti">Status: <?= $statusAktif === 1 ? 'Aktif (1)' : 'Nonaktif (0)' ?></span>
        </div>

        <div>
          <h3 style="font-size: 1.25rem; margin-bottom: 0.9rem;">Selamat Datang, <?= e($nama) ?></h3>

          <div class="info-grid-2">
            <div class="info-tile">
              <div class="info-tile-label">NIK / NPM</div>
              <div class="info-tile-value mono"><?= e($nim) ?></div>
            </div>

            <div class="info-tile">
              <div class="info-tile-label">FAKULTAS</div>
              <div class="info-tile-value text-sky">
                <?= e($fakultas === 'FTI' ? 'FTI (Fakultas Teknologi Informasi)' : $fakultas) ?>
              </div>
            </div>

            <div class="info-tile">
              <div class="info-tile-label">EUCLIDEAN DISTANCE</div>
              <div class="info-tile-value text-green"><?= e($distDisplay) ?></div>
            </div>

            <div class="info-tile">
              <div class="info-tile-label">KEYAKINAN &amp; MODEL CNN</div>
              <div class="info-tile-value">
                <?= $cnnConfidence !== null ? e(number_format((float)$cnnConfidence, 2) . '% — ') : '' ?><?= e($cnnMethod) ?>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>
  </main>
</body>
</html>

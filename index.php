<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/ui.php';

$activeCandidates = [];
$candRes = @$conn->query("
    SELECT nim, nama, fakultas, status_aktif, foto_path
    FROM mahasiswa_fti
    WHERE fakultas = 'FTI' AND status_aktif = 1
    ORDER BY updated_at DESC, id DESC
");
if ($candRes) {
    while ($row = $candRes->fetch_assoc()) {
        $activeCandidates[] = $row;
    }
    $candRes->free();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Verifikasi Wajah Mahasiswa FTI</title>
  <link rel="stylesheet" href="assets/style.css" />
  <script defer src="https://cdn.jsdelivr.net/npm/face-api.js@0.22.2/dist/face-api.min.js"></script>
  <script defer src="assets/login_fti.js"></script>
</head>
<body>
  <?php renderTopbar('index'); ?>

  <main class="container main-grid-home">
    <section class="card">
      <div class="card-head-row">
        <div>
          <div class="eyebrow">PORTAL MAHASISWA &bull; INDEX.PHP</div>
          <h2>Pemindaian Kamera Biometrik</h2>
        </div>
        <div id="modelStatus" class="status-pill">Memuat Model CNN...</div>
      </div>

      <div class="camera-box">
        <div id="cameraPlaceholder" class="camera-placeholder">
          <div class="camera-icon-badge" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
              <path d="M15 10l4.553-2.276A1 1 0 0 1 21 8.618v6.764a1 1 0 0 1-1.447.894L15 14v-4z" />
              <rect x="3" y="6" width="12" height="12" rx="2" />
            </svg>
          </div>
          <strong>Kamera Belum Diaktifkan</strong>
          <span>Klik <strong>Nyalakan Kamera</strong> untuk memulai pemindaian wajah langsung dengan CNN + Face-API.js.</span>
        </div>
        <div id="loginScanline" class="scanline hidden"></div>
        <video id="loginVideo" autoplay muted playsinline></video>
        <canvas id="loginOverlay"></canvas>
      </div>

      <div class="actions-split">
        <button id="btnStartCamera" type="button" class="btn btn-secondary">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M15 10l4.553-2.276A1 1 0 0 1 21 8.618v6.764a1 1 0 0 1-1.447.894L15 14v-4z" />
            <rect x="3" y="6" width="12" height="12" rx="2" />
          </svg>
          <span>Nyalakan Kamera</span>
        </button>
        <button id="btnVerifyFace" type="button" class="btn btn-primary" disabled>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
            <path d="m9 12 2 2 4-4" />
          </svg>
          <span>Verifikasi &amp; Login</span>
        </button>
      </div>

      <div id="resultBox" class="result-box neutral">
        <div class="result-badge">MENUNGGU PINDAIAN</div>
        <p id="resultMessage" class="cell-muted">Belum ada proses verifikasi yang dijalankan.</p>
        <dl id="resultMeta" class="meta-list hidden">
          <div><dt>NIK / NPM</dt><dd id="metaNim">-</dd></div>
          <div><dt>Nama</dt><dd id="metaNama">-</dd></div>
          <div><dt>Fakultas</dt><dd id="metaFakultas">-</dd></div>
          <div><dt>Euclidean Distance</dt><dd id="metaDistance">-</dd></div>
          <div><dt>Keyakinan CNN</dt><dd id="metaConfidence">-</dd></div>
          <div><dt>Metode Klasifikasi</dt><dd id="metaMethod">-</dd></div>
        </dl>
      </div>
    </section>

    <div class="stack-col">
      <section class="card">
        <div class="rules-title">Ketentuan Verifikasi FTI</div>
        <ul class="rules-list">
          <li>
            <span class="rule-num">01.</span>
            <span>Mencocokkan wajah hanya terhadap mahasiswa dengan <code>fakultas = 'FTI'</code> dan <code>status_aktif = 1</code>.</span>
          </li>
          <li>
            <span class="rule-num">02.</span>
            <span>Ekstraksi fitur menggunakan <strong>SSD MobileNetV1</strong>, <strong>68 Face Landmarks</strong>, dan <strong>FaceRecognitionNet (128-D)</strong>.</span>
          </li>
          <li>
            <span class="rule-num">03.</span>
            <span>Pencocokan menggabungkan <strong>Classifier CNN 9 Kelas (92.59% CV)</strong> + centroid/sampel <em>Euclidean Distance</em> dengan <code class="code-green">Threshold &le; <?= e((string)EUCLIDEAN_THRESHOLD) ?></code>.</span>
          </li>
        </ul>
      </section>

      <section class="card">
        <div class="card-head-row" style="margin-bottom: 0.85rem;">
          <h3 style="margin-bottom: 0;">Kandidat Aktif di Tabel <code>mahasiswa_fti</code></h3>
          <span class="tag tag-fti"><?= count($activeCandidates) ?> Aktif</span>
        </div>

        <div class="candidate-list">
          <?php if (empty($activeCandidates)): ?>
            <div class="empty-cell">Belum ada mahasiswa FTI aktif terdaftar. Daftarkan melalui Portal Admin.</div>
          <?php else: ?>
            <?php foreach ($activeCandidates as $cand): ?>
              <div class="candidate-item">
                <div class="candidate-left">
                  <?= studentAvatarHtml($cand['nama'], $cand['foto_path'] ?? null, 'avatar-thumb') ?>
                  <div style="min-width: 0;">
                    <div class="candidate-name"><?= e($cand['nama']) ?></div>
                    <div class="candidate-sub">NPM / NIM: <?= e($cand['nim']) ?></div>
                  </div>
                </div>
                <span class="tag tag-active">FTI &bull; Aktif</span>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </section>
    </div>
  </main>
</body>
</html>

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

$evalFile = __DIR__ . '/data/cnn_evaluation.json';
$evalData = is_file($evalFile) ? json_decode((string)file_get_contents($evalFile), true) : null;
$weightsExists = is_file(__DIR__ . '/data/cnn_classifier_weights.json');

$seededCount = 0;
$sampleCount = 0;
$q1 = @$conn->query("SELECT COUNT(*) AS c FROM mahasiswa_fti WHERE nim LIKE '202610%' AND status_aktif = 1");
if ($q1 && ($r1 = $q1->fetch_assoc())) {
    $seededCount = (int)$r1['c'];
    $q1->free();
}
$q2 = @$conn->query("SELECT COUNT(*) AS c FROM mahasiswa_face_samples");
if ($q2 && ($r2 = $q2->fetch_assoc())) {
    $sampleCount = (int)$r2['c'];
    $q2->free();
}

$models = is_array($evalData['models'] ?? null) ? $evalData['models'] : [];
$classes = is_array($evalData['classes'] ?? null) ? $evalData['classes'] : [];
$cmMap = is_array($evalData['confusion_matrices'] ?? null) ? $evalData['confusion_matrices'] : [];
$gallery = is_array($evalData['class_gallery'] ?? null) ? $evalData['class_gallery'] : [];
$samples = is_array($evalData['samples'] ?? null) ? $evalData['samples'] : [];

function renderConfusionMatrixBox(string $title, string $subtitle, array $classes, array $matrix): string
{
    ob_start();
    ?>
    <div class="cm-box">
      <h3><?= e($title) ?></h3>
      <p class="muted" style="margin-bottom: 0.75rem;"><?= e($subtitle) ?></p>
      <div class="table-wrap">
        <table class="cm-table">
          <thead>
            <tr>
              <th class="cm-row-head">Asli \ Pred</th>
              <?php foreach ($classes as $cls): ?>
                <th><?= e(substr($cls, 0, 5)) ?></th>
              <?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($classes as $i => $rowCls): ?>
              <tr>
                <th class="cm-row-head"><?= e($rowCls) ?></th>
                <?php foreach ($classes as $j => $colCls): ?>
                  <?php
                    $val = (int)($matrix[$i][$j] ?? 0);
                    $clsName = 'cm-cell-0';
                    if ($val > 0 && $i === $j) {
                        $clsName = $val >= 3 ? 'cm-cell-diag-full' : 'cm-cell-diag-mid';
                    } elseif ($val > 0) {
                        $clsName = 'cm-cell-err';
                    }
                  ?>
                  <td class="<?= $clsName ?>" title="<?= e($rowCls . ' -> ' . $colCls . ': ' . $val) ?>"><?= $val ?></td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php
    return (string)ob_get_clean();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Akurasi CNN 9 Kelas - Panel Admin FTI</title>
  <link rel="stylesheet" href="assets/style.css" />
  <script defer src="https://cdn.jsdelivr.net/npm/face-api.js@0.22.2/dist/face-api.min.js"></script>
  <script defer src="assets/admin_cnn.js"></script>
</head>
<body>
  <?php renderTopbar('admin_cnn'); ?>

  <main class="container section-spaced">
    <?php renderAdminBanner('AKURASI CNN', $adminNama, $adminIdentity); ?>

    <?php if (!is_array($evalData)): ?>
      <section class="card">
        <h2>Data Evaluasi CNN Belum Tersedia</h2>
        <p class="muted">Pastikan file <code>data/cnn_evaluation.json</code> sudah dihasilkan.</p>
      </section>
    <?php else: ?>
      <section class="stats-grid" aria-label="Ringkasan Evaluasi CNN">
        <div class="stat-card">
          <div class="stat-label">Dataset Evaluasi</div>
          <div class="stat-value"><?= (int)$evalData['total_classes'] ?> Kelas</div>
          <div class="cell-muted"><?= (int)$evalData['photos_per_class'] ?> foto/kelas (<?= (int)$evalData['total_photos'] ?> foto, <?= (int)$evalData['detected_faceapi'] ?>/<?= (int)$evalData['total_photos'] ?> terdeteksi)</div>
        </div>
        <div class="stat-card stat-valid">
          <div class="stat-label">Akurasi CNN Aktif (LogReg 3-Fold CV)</div>
          <div class="stat-value">92.59%</div>
          <div class="cell-muted">25/27 benar &bull; Split 18:9 = 88.89%</div>
        </div>
        <div class="stat-card stat-accent">
          <div class="stat-label">Baseline 1-NN Euclidean</div>
          <div class="stat-value">74.07%</div>
          <div class="cell-muted">20/27 benar &bull; Nearest Centroid = 85.19%</div>
        </div>
        <div class="stat-card stat-valid">
          <div class="stat-label">Status Integrasi Web</div>
          <div class="stat-value"><?= $seededCount ?>/9 Kelas</div>
          <div class="cell-muted"><?= $sampleCount ?> sampel DB &bull; Bobot CNN: <?= $weightsExists ? 'Aktif' : 'Belum ada' ?></div>
        </div>
      </section>

      <section class="card card-spacer">
        <div class="card-head-row">
          <div>
            <div class="eyebrow">BENCHMARK CNN &bull; 3-FOLD STRATIFIED CROSS-VALIDATION</div>
            <h2>Perbandingan Akurasi Model CNN (9 Kelas &times; 3 Foto = 27 Uji)</h2>
            <p class="muted">
              Model <strong>face-api.js CNN (128-D) + Logistic Regression</strong> terintegrasi ke <code>api/verify_face.php</code> bersama centroid &amp; sampel di MySQL untuk meningkatkan akurasi pengenalan wajah di halaman login.
            </p>
          </div>
          <span class="tag tag-active">Model Web Aktif: 92.59% CV</span>
        </div>

        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Model &amp; Classifier</th>
                <th>Akurasi 3-Fold CV</th>
                <th>Visual</th>
                <th>Macro F1</th>
                <th>Fold 1</th>
                <th>Fold 2</th>
                <th>Fold 3 / Split 18:9</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($models as $m): ?>
                <?php
                  $isActive = strpos($m['name'], 'Aktif di Web') !== false;
                  $isBest = (float)$m['cv_accuracy'] >= 100.0;
                ?>
                <tr class="<?= $isActive ? 'row-highlight' : '' ?>">
                  <td>
                    <strong><?= e($m['name']) ?></strong>
                    <?php if ($isActive): ?>
                      <span class="tag tag-fti" style="margin-left: 0.4rem;">Aktif</span>
                    <?php endif; ?>
                  </td>
                  <td class="cell-nowrap mono">
                    <strong><?= number_format((float)$m['cv_accuracy'], 2) ?>%</strong>
                    <span class="cell-muted">(<?= (int)$m['correct'] ?>/<?= (int)$m['total'] ?>)</span>
                  </td>
                  <td>
                    <div class="progress-track">
                      <div class="progress-fill<?= $isBest ? ' best' : '' ?>" style="width: <?= min(100, max(0, (float)$m['cv_accuracy'])) ?>%;"></div>
                    </div>
                  </td>
                  <td class="cell-nowrap mono"><?= number_format((float)$m['macro_f1'], 2) ?>%</td>
                  <td class="cell-nowrap mono"><?= number_format((float)$m['fold_1'], 2) ?>%</td>
                  <td class="cell-nowrap mono"><?= number_format((float)$m['fold_2'], 2) ?>%</td>
                  <td class="cell-nowrap mono"><?= number_format((float)$m['split_18_9'], 2) ?>% (<?= (int)$m['split_correct'] ?>/9)</td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>

      <section class="card card-spacer">
        <div class="card-head-row">
          <div>
            <div class="eyebrow">SIMULASI VERIFIKASI LANGSUNG KE BACKEND</div>
            <h2>Uji Pengenalan Wajah CNN via <code>api/verify_face.php</code></h2>
            <p class="muted">
              Klik tombol <strong>Uji Foto Ini</strong> pada salah satu dari 27 foto kelas di bawah untuk mengekstraksi fitur CNN 128-D di browser dan mencocokkannya langsung dengan pipeline <code>api/verify_face.php</code> (mode dry-run).
            </p>
          </div>
          <div id="cnnTestStatus" class="status-pill">Memuat model CNN / Face-API.js...</div>
        </div>

        <div id="cnnTestResultBox" class="result-box neutral hidden">
          <div class="result-badge" id="cnnTestBadge">MENUNGGU</div>
          <p id="cnnTestMsg" class="cell-muted">-</p>
          <dl class="meta-list">
            <div><dt>Foto Uji (Kelas Asli)</dt><dd id="cnnTestSource">-</dd></div>
            <div><dt>Prediksi Sistem (NIM)</dt><dd id="cnnTestPred">-</dd></div>
            <div><dt>Euclidean Distance</dt><dd id="cnnTestDist">-</dd></div>
            <div><dt>Keyakinan &amp; Metode CNN</dt><dd id="cnnTestConf">-</dd></div>
          </dl>
        </div>
      </section>

      <section class="card card-spacer">
        <div class="card-head-row">
          <div>
            <h2>Galeri 9 Kelas &amp; 3 Foto per Kelas</h2>
            <p class="muted">Setiap kelas memiliki 3 foto yang telah dikonversi, disimpan ke database, dan diuji akurasinya.</p>
          </div>
          <span class="tag tag-fti"><?= count($gallery) ?> Kelas &bull; 27 Foto</span>
        </div>

        <div class="class-gallery-grid">
          <?php foreach ($gallery as $clsItem): ?>
            <article class="class-card">
              <div class="class-card-head">
                <div>
                  <h3 style="margin-bottom: 0.1rem;"><?= e($clsItem['kelas']) ?></h3>
                  <div class="candidate-sub">NIM: <?= e($clsItem['nim']) ?> &bull; Score: <?= number_format((float)$clsItem['avg_score'], 3) ?></div>
                </div>
                <span class="tag <?= (float)$clsItem['akurasi_logreg'] >= 99 ? 'tag-valid' : 'tag-fti' ?>">
                  LogReg: <?= number_format((float)$clsItem['akurasi_logreg'], 0) ?>%
                </span>
              </div>

              <div class="class-photos-row">
                <?php foreach ($clsItem['photos'] as $pIdx => $photoUrl): ?>
                  <div>
                    <div class="class-photo-tile">
                      <img src="<?= e($photoUrl) ?>" alt="<?= e($clsItem['kelas'] . ' #' . ($pIdx + 1)) ?>" loading="lazy" />
                    </div>
                    <button
                      type="button"
                      class="btn btn-secondary class-photo-btn js-test-face"
                      data-url="<?= e($photoUrl) ?>"
                      data-label="<?= e($clsItem['kelas']) ?>"
                      data-nim="<?= e($clsItem['nim']) ?>"
                      disabled
                    >
                      Uji #<?= $pIdx + 1 ?>
                    </button>
                  </div>
                <?php endforeach; ?>
              </div>

              <div class="cell-muted" style="font-size: 0.78rem;">
                Akurasi 3-Fold CV: 1-NN = <strong><?= number_format((float)$clsItem['akurasi_1nn'], 1) ?>%</strong> &bull;
                LogReg = <strong><?= number_format((float)$clsItem['akurasi_logreg'], 1) ?>%</strong>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      </section>

      <section class="card card-spacer">
        <div class="card-head-row">
          <div>
            <h2>Confusion Matrix 9 Kelas (27 Uji Out-of-Fold)</h2>
            <p class="muted">Perbandingan langsung antara baseline 1-NN Euclidean, CNN Logistic Regression (aktif di web), dan pembanding OpenCV SFace CNN.</p>
          </div>
        </div>

        <div class="cm-grid-wrap">
          <?= renderConfusionMatrixBox(
              '1. face-api.js CNN + Logistic Regression (Aktif di Web)',
              'Akurasi 3-Fold CV: 92.59% (25/27 benar)',
              $classes,
              $cmMap['faceapi_logreg'] ?? []
          ) ?>
          <?= renderConfusionMatrixBox(
              '2. face-api.js CNN + 1-NN Euclidean (Baseline Awal)',
              'Akurasi 3-Fold CV: 74.07% (20/27 benar)',
              $classes,
              $cmMap['faceapi_1nn'] ?? []
          ) ?>
          <?= renderConfusionMatrixBox(
              '3. OpenCV SFace CNN + 1-NN Cosine (Pembanding)',
              'Akurasi 3-Fold CV: 100.00% (27/27 benar)',
              $classes,
              $cmMap['sface_cosine'] ?? []
          ) ?>
        </div>
      </section>

      <section class="card">
        <div class="card-head-row">
          <div>
            <h2>Rincian Evaluasi 27 Foto (3-Fold Out-of-Fold)</h2>
            <p class="muted">Hasil prediksi per foto pada uji out-of-fold sebelum model final dilatih penuh.</p>
          </div>
        </div>

        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>#</th>
                <th>Foto</th>
                <th>Kelas Asli (NIM)</th>
                <th>Fold</th>
                <th>Score Deteksi</th>
                <th>Prediksi 1-NN</th>
                <th>Prediksi LogReg (Web)</th>
                <th>Prediksi SFace</th>
                <th>Status LogReg</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($samples as $idx => $s): ?>
                <tr>
                  <td class="cell-muted"><?= $idx + 1 ?></td>
                  <td>
                    <div class="student-cell">
                      <img class="avatar-thumb" src="<?= e($s['foto_url']) ?>" alt="<?= e($s['kelas']) ?>" loading="lazy" />
                      <div class="student-cell-path"><?= e($s['filename_asli']) ?></div>
                    </div>
                  </td>
                  <td>
                    <strong><?= e($s['kelas']) ?></strong>
                    <div class="candidate-sub"><?= e($s['nim']) ?></div>
                  </td>
                  <td class="cell-nowrap mono">Fold <?= (int)$s['fold'] ?></td>
                  <td class="cell-nowrap mono"><?= number_format((float)$s['face_score'], 4) ?></td>
                  <td class="cell-nowrap">
                    <span class="tag <?= !empty($s['benar_1nn']) ? 'tag-valid' : 'tag-invalid' ?>"><?= e($s['pred_1nn']) ?></span>
                  </td>
                  <td class="cell-nowrap">
                    <span class="tag <?= !empty($s['benar_logreg']) ? 'tag-valid' : 'tag-invalid' ?>"><?= e($s['pred_logreg']) ?></span>
                  </td>
                  <td class="cell-nowrap">
                    <span class="tag tag-valid"><?= e($s['pred_sface']) ?></span>
                  </td>
                  <td class="cell-nowrap">
                    <span class="tag <?= !empty($s['benar_logreg']) ? 'tag-valid' : 'tag-invalid' ?>">
                      <?= !empty($s['benar_logreg']) ? 'BENAR' : 'SALAH' ?>
                    </span>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
    <?php endif; ?>
  </main>
</body>
</html>

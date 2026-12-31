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

$statusFilter = trim($_GET['status'] ?? '');
if (!in_array($statusFilter, ['VALID', 'TIDAK VALID'], true)) {
    $statusFilter = '';
}
$searchQuery = trim($_GET['q'] ?? '');

$stats = [
    'total_scan' => 0,
    'total_valid' => 0,
    'total_invalid' => 0,
    'unique_students' => 0,
];

$statRes = @$conn->query("
    SELECT
        COUNT(*) AS total_scan,
        SUM(CASE WHEN status_verifikasi = 'VALID' THEN 1 ELSE 0 END) AS total_valid,
        SUM(CASE WHEN status_verifikasi = 'TIDAK VALID' THEN 1 ELSE 0 END) AS total_invalid,
        COUNT(DISTINCT CASE WHEN status_verifikasi = 'VALID' AND nim_terdeteksi IS NOT NULL AND nim_terdeteksi <> '' THEN nim_terdeteksi END) AS unique_students
    FROM login_logs
");
if ($statRes) {
    $statRow = $statRes->fetch_assoc();
    if ($statRow) {
        $stats['total_scan'] = (int)($statRow['total_scan'] ?? 0);
        $stats['total_valid'] = (int)($statRow['total_valid'] ?? 0);
        $stats['total_invalid'] = (int)($statRow['total_invalid'] ?? 0);
        $stats['unique_students'] = (int)($statRow['unique_students'] ?? 0);
    }
    $statRes->free();
}

$conditions = [];
$params = [];
$types = '';

if ($statusFilter !== '') {
    $conditions[] = 'status_verifikasi = ?';
    $params[] = $statusFilter;
    $types .= 's';
}

if ($searchQuery !== '') {
    $like = '%' . $searchQuery . '%';
    $conditions[] = '(COALESCE(nim_terdeteksi, \'\') LIKE ? OR COALESCE(nama_terdeteksi, \'\') LIKE ? OR COALESCE(fakultas_terdeteksi, \'\') LIKE ? OR COALESCE(alasan, \'\') LIKE ? OR COALESCE(ip_address, \'\') LIKE ?)';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'sssss';
}

$sql = "
    SELECT id, nim_terdeteksi, nama_terdeteksi, fakultas_terdeteksi,
           euclidean_distance, threshold_digunakan, status_verifikasi,
           alasan, ip_address, created_at
    FROM login_logs
";
if (!empty($conditions)) {
    $sql .= ' WHERE ' . implode(' AND ', $conditions);
}
$sql .= ' ORDER BY created_at DESC, id DESC LIMIT 200';

$logs = [];
$queryError = '';
$stmt = @$conn->prepare($sql);
if ($stmt) {
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $logs[] = $row;
            }
            $res->free();
        }
    } else {
        $queryError = 'Gagal mengambil riwayat pemindaian wajah.';
    }
    $stmt->close();
} else {
    $queryError = 'Gagal menyiapkan query riwayat pemindaian wajah.';
}

$reloadHref = 'admin_logs.php';
$activeQuery = array_filter(['status' => $statusFilter, 'q' => $searchQuery], static fn($v): bool => $v !== '');
if (!empty($activeQuery)) {
    $reloadHref .= '?' . http_build_query($activeQuery);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Riwayat Pemindaian Wajah - Panel Admin FTI</title>
  <link rel="stylesheet" href="assets/style.css" />
</head>
<body>
  <?php renderTopbar('admin_logs'); ?>

  <main class="container section-spaced">
    <?php renderAdminBanner('RIWAYAT SCAN', $adminNama, $adminIdentity); ?>

    <section class="stats-grid" aria-label="Ringkasan Pemindaian Wajah">
      <div class="stat-card">
        <div class="stat-label">Total Pemindaian</div>
        <div class="stat-value"><?= $stats['total_scan'] ?></div>
      </div>
      <div class="stat-card stat-valid">
        <div class="stat-label">Scan Valid (Berhasil)</div>
        <div class="stat-value"><?= $stats['total_valid'] ?></div>
      </div>
      <div class="stat-card stat-invalid">
        <div class="stat-label">Scan Ditolak</div>
        <div class="stat-value"><?= $stats['total_invalid'] ?></div>
      </div>
      <div class="stat-card stat-accent">
        <div class="stat-label">Mahasiswa Unik Valid</div>
        <div class="stat-value"><?= $stats['unique_students'] ?></div>
      </div>
    </section>

    <section class="card">
      <div class="card-head-row">
        <div>
          <h2>Log Aktivitas Pemindaian Wajah</h2>
          <p class="muted">
            Menampilkan <strong><?= count($logs) ?></strong> catatan terbaru (maksimal 200 log terakhir) dari siapa saja yang melakukan pemindaian wajah di halaman login.
          </p>
        </div>
        <a href="<?= e($reloadHref) ?>" class="btn btn-secondary btn-sm">Muat Ulang</a>
      </div>

      <form method="GET" action="admin_logs.php" class="filter-bar">
        <select name="status" aria-label="Filter status verifikasi">
          <option value="" <?= $statusFilter === '' ? 'selected' : '' ?>>Semua Status</option>
          <option value="VALID" <?= $statusFilter === 'VALID' ? 'selected' : '' ?>>VALID (Berhasil)</option>
          <option value="TIDAK VALID" <?= $statusFilter === 'TIDAK VALID' ? 'selected' : '' ?>>TIDAK VALID (Ditolak)</option>
        </select>

        <input
          type="text"
          name="q"
          placeholder="Cari NIM, nama, fakultas, keterangan, atau IP..."
          value="<?= e($searchQuery) ?>"
          aria-label="Cari riwayat pemindaian"
        />

        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <?php if ($statusFilter !== '' || $searchQuery !== ''): ?>
          <a href="admin_logs.php" class="btn btn-secondary btn-sm">Reset</a>
        <?php endif; ?>
      </form>

      <?php if ($queryError !== ''): ?>
        <div class="status-pill full-pill err"><?= e($queryError) ?></div>
      <?php endif; ?>

      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>Waktu</th>
              <th>NIM</th>
              <th>Nama</th>
              <th>Fakultas</th>
              <th>Distance</th>
              <th>Status</th>
              <th>Keterangan</th>
              <th>IP</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($logs)): ?>
              <tr>
                <td colspan="9" class="empty-cell">
                  <?= ($statusFilter !== '' || $searchQuery !== '')
                      ? 'Tidak ada log pemindaian yang sesuai dengan filter.'
                      : 'Belum ada aktivitas pemindaian wajah.' ?>
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($logs as $i => $log): ?>
                <?= renderScanLogRow($log, $i + 1) ?>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </main>
</body>
</html>

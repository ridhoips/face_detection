<?php

/**
 * Escapes HTML output consistently across all templates.
 */
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * Returns up to two uppercase initials for student avatar placeholders.
 */
function studentInitials(string $nama): string
{
    $parts = preg_split('/\s+/', trim($nama)) ?: [];
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        if ($part !== '') {
            $initials .= strtoupper(substr($part, 0, 1));
        }
    }
    return $initials !== '' ? $initials : 'FTI';
}

/**
 * Resolves a stored student photo path if it safely points to an existing file in uploads/fti_faces or uploads/dataset_9kelas.
 */
function resolveSafeFotoPath(?string $fotoPath): ?string
{
    if (!is_string($fotoPath) || $fotoPath === '') {
        return null;
    }
    $normalized = ltrim(str_replace('\\', '/', $fotoPath), '/');
    $allowedPrefix = strpos($normalized, 'uploads/fti_faces/') === 0
        || strpos($normalized, 'uploads/dataset_9kelas/') === 0;
    if (!$allowedPrefix || strpos($normalized, '..') !== false) {
        return null;
    }
    $diskPath = dirname(__DIR__) . '/' . $normalized;
    return is_file($diskPath) ? $normalized : null;
}

/**
 * Renders either the student's uploaded photo or a blue initials avatar.
 */
function studentAvatarHtml(string $nama, ?string $fotoPath, string $className = 'avatar-thumb'): string
{
    $safeFoto = resolveSafeFotoPath($fotoPath);
    if ($safeFoto !== null) {
        return '<img class="' . e($className) . '" src="' . e($safeFoto) . '" alt="' . e($nama) . '" />';
    }
    return '<div class="' . e($className) . ' avatar-fallback">' . e(studentInitials($nama)) . '</div>';
}

/**
 * Formats a 128-D JSON descriptor string into a short preview for tables.
 */
function formatDescriptorPreview(?string $descriptorJson): string
{
    $arr = json_decode((string)$descriptorJson, true);
    if (!is_array($arr) || count($arr) === 0) {
        return '-';
    }
    $preview = array_map(
        static fn($v): string => number_format((float)$v, 4, '.', ''),
        array_slice($arr, 0, 3)
    );
    return '[' . implode(', ', $preview) . ', ...]';
}

/**
 * Formats Euclidean distance against threshold for display.
 */
function formatDistancePair($distance, $threshold): string
{
    if ($distance === null || $distance === '') {
        return '-';
    }
    return number_format((float)$distance, 4) . ' / ' . number_format((float)$threshold, 2);
}

/**
 * Renders the shared top navigation bar with clean role-appropriate links.
 */
function renderTopbar(string $activeKey): void
{
    if (in_array($activeKey, ['admin_enroll', 'admin_logs', 'admin_cnn'], true)) {
        $navItems = [
            'admin_enroll' => ['label' => 'Panel Admin', 'href' => 'admin_enroll.php'],
            'admin_cnn' => ['label' => 'Akurasi CNN', 'href' => 'admin_cnn.php'],
            'admin_logs' => ['label' => 'Riwayat Scan', 'href' => 'admin_logs.php'],
            'index' => ['label' => 'Login Wajah', 'href' => 'index.php'],
            'logout' => ['label' => 'Logout', 'href' => 'admin_logout.php'],
        ];
    } elseif ($activeKey === 'dashboard') {
        $navItems = [
            'dashboard' => ['label' => 'Dashboard FTI', 'href' => 'dashboard_fti.php'],
            'logout' => ['label' => 'Keluar', 'href' => 'logout_fti.php'],
        ];
    } else {
        $navItems = [
            'index' => ['label' => 'Login Wajah', 'href' => 'index.php'],
            'admin_login' => ['label' => 'Login Admin', 'href' => 'admin_login.php'],
        ];
    }
    ?>
  <header class="topbar">
    <div class="container topbar-inner">
      <div class="brand">
        <div class="brand-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
            <path d="M4 8V6a2 2 0 0 1 2-2h2" />
            <path d="M4 16v2a2 2 0 0 0 2 2h2" />
            <path d="M16 4h2a2 2 0 0 1 2 2v2" />
            <path d="M16 20h2a2 2 0 0 0 2-2v-2" />
            <circle cx="9.5" cy="10" r="1" fill="currentColor" stroke="none" />
            <circle cx="14.5" cy="10" r="1" fill="currentColor" stroke="none" />
            <path d="M9 14.5c.8.9 1.9 1.3 3 1.3s2.2-.4 3-1.3" />
          </svg>
        </div>
        <div class="brand-text">
          <div class="brand-meta">
            <span class="badge">FTI FACE AUTH</span>
            <span class="db-chip">DB: fti_face_auth</span>
          </div>
          <h1>Autentikasi Biometrik Wajah FTI</h1>
        </div>
      </div>

      <nav class="nav-links" aria-label="Navigasi Portal">
        <?php foreach ($navItems as $key => $item): ?>
          <a href="<?= e($item['href']) ?>" class="<?= $activeKey === $key ? 'active' : '' ?>">
            <?= e($item['label']) ?>
          </a>
        <?php endforeach; ?>
      </nav>
    </div>
  </header>
    <?php
}

/**
 * Renders the active administrator banner shown at the top of protected admin pages.
 */
function renderAdminBanner(string $badgeLabel, string $adminNama, string $adminIdentity): void
{
    ?>
  <div class="admin-banner">
    <div class="admin-banner-left">
      <span class="badge badge-outline"><?= e($badgeLabel) ?></span>
      <span>
        Administrator aktif: <strong><?= e($adminNama) ?></strong><?php if ($adminIdentity !== ''): ?> (<?= e($adminIdentity) ?>)<?php endif; ?>
      </span>
    </div>
    <a href="admin_logout.php" class="btn btn-danger-outline btn-sm">Logout Admin (admin_logout.php)</a>
  </div>
    <?php
}

/**
 * Renders a single scan history row for both admin_enroll.php and admin_logs.php.
 */
function renderScanLogRow(array $log, ?int $rowNumber = null): string
{
    $isValid = ($log['status_verifikasi'] ?? '') === 'VALID';
    $fakultasText = $log['fakultas_terdeteksi'] ?? '-';
    $isFti = strtoupper($fakultasText) === 'FTI';
    $distText = formatDistancePair($log['euclidean_distance'] ?? null, $log['threshold_digunakan'] ?? 0.65);
    $waktuText = !empty($log['created_at']) ? date('d/m/Y H:i:s', strtotime($log['created_at'])) : '-';

    $cells = '';
    if ($rowNumber !== null) {
        $cells .= '<td class="cell-muted">' . $rowNumber . '</td>';
    }
    $cells .= '<td class="cell-nowrap">' . e($waktuText) . '</td>';
    $cells .= '<td class="cell-nowrap mono">' . e(!empty($log['nim_terdeteksi']) ? $log['nim_terdeteksi'] : '-') . '</td>';
    $cells .= '<td>' . e(!empty($log['nama_terdeteksi']) ? $log['nama_terdeteksi'] : 'Tidak Dikenali') . '</td>';
    $cells .= '<td><span class="tag ' . ($isFti ? 'tag-fti' : 'tag-other') . '">' . e($fakultasText) . '</span></td>';
    $cells .= '<td class="cell-nowrap mono">' . e($distText) . '</td>';
    $cells .= '<td><span class="tag ' . ($isValid ? 'tag-valid' : 'tag-invalid') . '">' . e($log['status_verifikasi'] ?? '') . '</span></td>';

    if ($rowNumber !== null) {
        $cells .= '<td class="cell-muted">' . e($log['alasan'] ?? '-') . '</td>';
        $cells .= '<td class="cell-nowrap cell-muted mono">' . e(!empty($log['ip_address']) ? $log['ip_address'] : '-') . '</td>';
    }

    return '<tr>' . $cells . '</tr>';
}

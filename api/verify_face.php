<?php
ini_set('display_errors', '0');
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/db.php';

function hitungEuclideanDistance(array $vecA, array $vecB): float {
    $sum = 0.0;
    $count = count($vecA);
    for ($i = 0; $i < $count; $i++) {
        $diff = (float)$vecA[$i] - (float)$vecB[$i];
        $sum += $diff * $diff;
    }
    return sqrt($sum);
}

function catatLog(
    mysqli $conn,
    ?string $nim,
    ?string $nama,
    ?string $fakultas,
    ?float $distance,
    float $threshold,
    string $status,
    string $alasan
): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $stmt = @$conn->prepare("
        INSERT INTO login_logs (
            nim_terdeteksi, nama_terdeteksi, fakultas_terdeteksi,
            euclidean_distance, threshold_digunakan, status_verifikasi, alasan, ip_address
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    if ($stmt) {
        $stmt->bind_param('sssddsss', $nim, $nama, $fakultas, $distance, $threshold, $status, $alasan, $ip);
        @$stmt->execute();
        $stmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status_verifikasi' => 'TIDAK VALID', 'message' => 'Metode harus POST.']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
$probe = $data['descriptor'] ?? null;

if (!is_array($probe) || count($probe) !== 128) {
    http_response_code(400);
    echo json_encode([
        'status_verifikasi' => 'TIDAK VALID',
        'message' => 'Wajah belum terdeteksi dengan jelas. Coba arahkan wajah ke kamera.'
    ]);
    exit;
}

foreach ($probe as $v) {
    if (!is_numeric($v)) {
        http_response_code(400);
        echo json_encode(['status_verifikasi' => 'TIDAK VALID', 'message' => 'Nilai vektor wajah tidak valid.']);
        exit;
    }
}

$probeFloats = array_map('floatval', $probe);
$threshold = defined('EUCLIDEAN_THRESHOLD') ? (float)EUCLIDEAN_THRESHOLD : 0.65;

$sql = "SELECT nim, nama, fakultas, status_aktif, foto_path, face_descriptor FROM mahasiswa_fti WHERE fakultas = 'FTI' AND status_aktif = 1";
$res = @$conn->query($sql);

if (!$res) {
    http_response_code(500);
    echo json_encode([
        'status_verifikasi' => 'TIDAK VALID',
        'message' => 'Gagal membaca tabel mahasiswa_fti. Pastikan database.sql sudah diimpor.'
    ]);
    exit;
}

$bestMatch = null;
$bestDistance = INF;

while ($row = $res->fetch_assoc()) {
    $storedVec = json_decode($row['face_descriptor'], true);
    if (!is_array($storedVec) || count($storedVec) !== 128) {
        continue;
    }
    $dist = hitungEuclideanDistance($probeFloats, $storedVec);
    if ($dist < $bestDistance) {
        $bestDistance = $dist;
        $bestMatch = $row;
    }
}
$res->free();

if ($bestMatch !== null && is_finite($bestDistance) && $bestDistance <= $threshold) {
    $distRounded = round($bestDistance, 4);
    $_SESSION['fti_logged_in'] = true;
    $_SESSION['fti_nim'] = $bestMatch['nim'];
    $_SESSION['fti_nama'] = $bestMatch['nama'];
    $_SESSION['fti_fakultas'] = $bestMatch['fakultas'];
    $_SESSION['fti_distance'] = $distRounded;
    $_SESSION['fti_foto_path'] = $bestMatch['foto_path'] ?? '';
    $_SESSION['fti_status_aktif'] = (int)($bestMatch['status_aktif'] ?? 1);

    catatLog(
        $conn,
        $bestMatch['nim'],
        $bestMatch['nama'],
        $bestMatch['fakultas'],
        $bestDistance,
        $threshold,
        'VALID',
        'Cocok dengan wajah mahasiswa FTI terdaftar.'
    );

    echo json_encode([
        'status_verifikasi' => 'VALID',
        'message' => 'Verifikasi berhasil! Selamat datang mahasiswa FTI.',
        'euclidean_distance' => round($bestDistance, 6),
        'threshold' => $threshold,
        'mahasiswa' => [
            'nim' => $bestMatch['nim'],
            'nama' => $bestMatch['nama'],
            'fakultas' => $bestMatch['fakultas'],
            'foto_path' => $bestMatch['foto_path'] ?? null
        ]
    ]);
} else {
    $distValue = is_finite($bestDistance) ? round($bestDistance, 6) : null;
    $alasan = $bestMatch === null
        ? 'Belum ada wajah mahasiswa FTI terdaftar.'
        : 'Wajah tidak cocok dengan data mahasiswa FTI terdaftar.';

    catatLog($conn, null, null, 'NON-FTI / UNREGISTERED', $distValue, $threshold, 'TIDAK VALID', $alasan);

    echo json_encode([
        'status_verifikasi' => 'TIDAK VALID',
        'message' => 'Akses ditolak: wajah tidak terdaftar sebagai mahasiswa FTI.',
        'euclidean_distance' => $distValue,
        'threshold' => $threshold,
        'mahasiswa' => null
    ]);
}
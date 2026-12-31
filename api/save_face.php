<?php
ini_set('display_errors', '0');
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['admin_logged_in'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak: silakan login sebagai admin terlebih dahulu.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Metode request harus POST.']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Format JSON tidak valid.']);
    exit;
}

$nim = trim($data['nim'] ?? '');
$nama = trim($data['nama'] ?? '');
$fakultas = strtoupper(trim($data['fakultas'] ?? 'FTI'));
$descriptor = $data['descriptor'] ?? null;
$imageBase64 = $data['image_base64'] ?? '';

if ($nim === '' || $nama === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'NIM dan Nama wajib diisi.']);
    exit;
}

if ($fakultas !== 'FTI') {
    http_response_code(422);
    echo json_encode([
        'status' => 'error',
        'message' => 'Pendaftaran ditolak: hanya mahasiswa FTI yang diizinkan.'
    ]);
    exit;
}

if (!is_array($descriptor) || count($descriptor) !== 128) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Face descriptor harus 128 angka.']);
    exit;
}

foreach ($descriptor as $val) {
    if (!is_numeric($val)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Nilai face descriptor tidak valid.']);
        exit;
    }
}

$fotoPath = null;
if (is_string($imageBase64) && preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,(.+)$/i', $imageBase64, $matches)) {
    $ext = strtolower($matches[1]) === 'jpeg' ? 'jpg' : strtolower($matches[1]);
    $bin = base64_decode($matches[2], true);
    if ($bin !== false) {
        $uploadDir = __DIR__ . '/../uploads/fti_faces';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0775, true);
        }
        $safeNim = preg_replace('/[^A-Za-z0-9_-]/', '_', $nim);
        $fileName = $safeNim . '_' . time() . '.' . $ext;
        $fullPath = $uploadDir . '/' . $fileName;
        if (@file_put_contents($fullPath, $bin) !== false) {
            $fotoPath = 'uploads/fti_faces/' . $fileName;
        }
    }
}

$descriptorFloats = array_map('floatval', $descriptor);
$descriptorJson = json_encode($descriptorFloats);
$descriptorPreview = '[' . implode(', ', array_map(
    static fn(float $v): string => number_format($v, 4, '.', ''),
    array_slice($descriptorFloats, 0, 3)
)) . ', ...]';
$enrolledBy = isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null;

$stmt = $conn->prepare("
    INSERT INTO mahasiswa_fti (nim, nama, fakultas, status_aktif, face_descriptor, foto_path, enrolled_by)
    VALUES (?, ?, 'FTI', 1, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        nama = VALUES(nama),
        fakultas = 'FTI',
        status_aktif = 1,
        face_descriptor = VALUES(face_descriptor),
        foto_path = COALESCE(VALUES(foto_path), foto_path),
        enrolled_by = VALUES(enrolled_by)
");

if (!$stmt) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Gagal menyiapkan query: ' . $conn->error]);
    exit;
}

$stmt->bind_param('ssssi', $nim, $nama, $descriptorJson, $fotoPath, $enrolledBy);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan ke database: ' . $stmt->error]);
    $stmt->close();
    exit;
}

$stmt->close();

echo json_encode([
    'status' => 'success',
    'message' => "Wajah mahasiswa FTI ({$nim} - {$nama}) berhasil didaftarkan.",
    'student' => [
        'nim' => $nim,
        'nama' => $nama,
        'fakultas' => 'FTI',
        'status_aktif' => 1,
        'foto_path' => $fotoPath,
        'descriptor_preview' => $descriptorPreview
    ]
]);
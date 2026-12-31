<?php
$DB_HOST = getenv('DB_HOST') ?: '127.0.0.1';
$DB_USER = getenv('DB_USER') ?: 'root';
$DB_PASS = getenv('DB_PASS') ?: '';
$DB_NAME = getenv('DB_NAME') ?: 'fti_face_auth';

// Threshold longgar agar tetap bisa masuk meski ekspresi berubah (senyum, datar, dll.)
define('EUCLIDEAN_THRESHOLD', 0.65);

mysqli_report(MYSQLI_REPORT_OFF);

$conn = @new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
if ($conn->connect_error) {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
    }
    die(json_encode([
        'status' => 'error',
        'status_verifikasi' => 'TIDAK VALID',
        'message' => 'Koneksi database gagal: ' . $conn->connect_error
    ]));
}
$conn->set_charset('utf8mb4');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
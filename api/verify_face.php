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

/**
 * Evaluates the trained 9-class StandardScaler + Logistic Regression CNN head.
 */
function prediksiLogisticRegression(array $probeFloats, string $weightsFile): ?array {
    if (!is_file($weightsFile)) {
        return null;
    }
    $weights = json_decode((string)file_get_contents($weightsFile), true);
    if (!is_array($weights)) {
        return null;
    }

    $mean = $weights['scaler_mean'] ?? null;
    $scale = $weights['scaler_scale'] ?? null;
    $coef = $weights['coef'] ?? null;
    $intercept = $weights['intercept'] ?? null;
    $classes = $weights['classes'] ?? null;
    $nimByClass = $weights['nim_by_class'] ?? null;

    if (
        !is_array($mean) || count($mean) !== 128 ||
        !is_array($scale) || count($scale) !== 128 ||
        !is_array($coef) || !is_array($intercept) ||
        !is_array($classes) || !is_array($nimByClass)
    ) {
        return null;
    }

    $z = [];
    for ($i = 0; $i < 128; $i++) {
        $s = (float)$scale[$i];
        $z[$i] = $s > 1e-12 ? ((float)$probeFloats[$i] - (float)$mean[$i]) / $s : 0.0;
    }

    $logits = [];
    $maxLogit = -INF;
    $numClasses = count($classes);
    for ($c = 0; $c < $numClasses; $c++) {
        $row = $coef[$c] ?? null;
        if (!is_array($row) || count($row) !== 128) {
            return null;
        }
        $dot = (float)$intercept[$c];
        for ($i = 0; $i < 128; $i++) {
            $dot += (float)$row[$i] * $z[$i];
        }
        $logits[$c] = $dot;
        if ($dot > $maxLogit) {
            $maxLogit = $dot;
        }
    }

    $expSum = 0.0;
    $exps = [];
    for ($c = 0; $c < $numClasses; $c++) {
        $val = exp($logits[$c] - $maxLogit);
        $exps[$c] = $val;
        $expSum += $val;
    }

    $bestIdx = 0;
    $bestProb = -1.0;
    for ($c = 0; $c < $numClasses; $c++) {
        $prob = $expSum > 0 ? ($exps[$c] / $expSum) : 0.0;
        if ($prob > $bestProb) {
            $bestProb = $prob;
            $bestIdx = $c;
        }
    }

    $bestClass = (string)$classes[$bestIdx];
    return [
        'class' => $bestClass,
        'nim' => (string)($nimByClass[$bestClass] ?? ''),
        'prob' => $bestProb,
        'trained_nims' => array_values(array_map('strval', $nimByClass)),
    ];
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
$dryRun = !empty($data['dry_run']) && !empty($_SESSION['admin_logged_in']);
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

$studentsByNim = [];
$minDistByNim = [];

while ($row = $res->fetch_assoc()) {
    $nim = (string)$row['nim'];
    $studentsByNim[$nim] = $row;
    $storedVec = json_decode($row['face_descriptor'], true);
    if (is_array($storedVec) && count($storedVec) === 128) {
        $minDistByNim[$nim] = hitungEuclideanDistance($probeFloats, $storedVec);
    }
}
$res->free();

// Also compare against per-photo sample embeddings if mahasiswa_face_samples exists
$sampleRes = @$conn->query("SELECT nim, face_descriptor FROM mahasiswa_face_samples");
if ($sampleRes) {
    while ($sRow = $sampleRes->fetch_assoc()) {
        $sNim = (string)$sRow['nim'];
        if (!isset($studentsByNim[$sNim])) {
            continue;
        }
        $sampleVec = json_decode($sRow['face_descriptor'], true);
        if (!is_array($sampleVec) || count($sampleVec) !== 128) {
            continue;
        }
        $d = hitungEuclideanDistance($probeFloats, $sampleVec);
        if (!isset($minDistByNim[$sNim]) || $d < $minDistByNim[$sNim]) {
            $minDistByNim[$sNim] = $d;
        }
    }
    $sampleRes->free();
}

$nearestNim = null;
$nearestDist = INF;
foreach ($minDistByNim as $nim => $d) {
    if ($d < $nearestDist) {
        $nearestDist = $d;
        $nearestNim = $nim;
    }
}
$nearestStudent = $nearestNim !== null ? ($studentsByNim[$nearestNim] ?? null) : null;

$weightsPath = __DIR__ . '/../data/cnn_classifier_weights.json';
$lrResult = prediksiLogisticRegression($probeFloats, $weightsPath);

$bestMatch = null;
$bestDistance = INF;
$verificationMethod = 'CNN 128-D + Euclidean Distance';
$cnnConfidence = null;

if ($lrResult !== null) {
    $lrNim = $lrResult['nim'];
    $lrStudent = $studentsByNim[$lrNim] ?? null;
    $lrDist = $minDistByNim[$lrNim] ?? INF;
    $lrProb = (float)$lrResult['prob'];
    $isNearestCustom = $nearestNim !== null && !in_array($nearestNim, $lrResult['trained_nims'], true);

    // Keep custom-enrolled students (outside the 9 trained classes) accurate when clearly closer
    if ($isNearestCustom && is_finite($nearestDist) && $nearestDist <= $threshold && ($lrStudent === null || $nearestDist < ($lrDist - 0.03))) {
        $bestMatch = $nearestStudent;
        $bestDistance = $nearestDist;
        $verificationMethod = 'CNN 128-D + Euclidean Distance';
        $cnnConfidence = round(max(0.0, min(99.9, (1.0 - $nearestDist) * 100.0)), 2);
    } elseif ($lrStudent !== null && $lrProb >= 0.50 && is_finite($lrDist) && $lrDist <= $threshold) {
        $bestMatch = $lrStudent;
        $bestDistance = $lrDist;
        $verificationMethod = 'CNN 128-D + Logistic Regression (92.59% CV)';
        $cnnConfidence = round($lrProb * 100.0, 2);
    } elseif ($nearestStudent !== null && is_finite($nearestDist) && $nearestDist <= $threshold) {
        $bestMatch = $nearestStudent;
        $bestDistance = $nearestDist;
        $verificationMethod = 'CNN 128-D + Euclidean Distance';
        $cnnConfidence = round(max(0.0, min(99.9, (1.0 - $nearestDist) * 100.0)), 2);
    } else {
        $bestDistance = min($nearestDist, $lrDist);
    }
} else {
    if ($nearestStudent !== null && is_finite($nearestDist) && $nearestDist <= $threshold) {
        $bestMatch = $nearestStudent;
        $bestDistance = $nearestDist;
        $cnnConfidence = round(max(0.0, min(99.9, (1.0 - $nearestDist) * 100.0)), 2);
    } else {
        $bestDistance = $nearestDist;
    }
}

if ($bestMatch !== null && is_finite($bestDistance) && $bestDistance <= $threshold) {
    $distRounded = round($bestDistance, 4);
    if (!$dryRun) {
        $_SESSION['fti_logged_in'] = true;
        $_SESSION['fti_nim'] = $bestMatch['nim'];
        $_SESSION['fti_nama'] = $bestMatch['nama'];
        $_SESSION['fti_fakultas'] = $bestMatch['fakultas'];
        $_SESSION['fti_distance'] = $distRounded;
        $_SESSION['fti_foto_path'] = $bestMatch['foto_path'] ?? '';
        $_SESSION['fti_status_aktif'] = (int)($bestMatch['status_aktif'] ?? 1);
        $_SESSION['fti_confidence'] = $cnnConfidence;
        $_SESSION['fti_method'] = $verificationMethod;

        $logReason = $verificationMethod === 'CNN 128-D + Logistic Regression (92.59% CV)'
            ? "Cocok via CNN + Logistic Regression ({$cnnConfidence}%) - mahasiswa FTI terdaftar."
            : "Cocok via CNN + Euclidean Distance ({$cnnConfidence}%) - mahasiswa FTI terdaftar.";

        catatLog(
            $conn,
            $bestMatch['nim'],
            $bestMatch['nama'],
            $bestMatch['fakultas'],
            $bestDistance,
            $threshold,
            'VALID',
            $logReason
        );
    }

    echo json_encode([
        'status_verifikasi' => 'VALID',
        'message' => 'Verifikasi berhasil! Selamat datang mahasiswa FTI.',
        'euclidean_distance' => round($bestDistance, 6),
        'threshold' => $threshold,
        'cnn_confidence' => $cnnConfidence,
        'verification_method' => $verificationMethod,
        'dry_run' => $dryRun,
        'mahasiswa' => [
            'nim' => $bestMatch['nim'],
            'nama' => $bestMatch['nama'],
            'fakultas' => $bestMatch['fakultas'],
            'foto_path' => $bestMatch['foto_path'] ?? null
        ]
    ]);
} else {
    $distValue = is_finite($bestDistance) ? round($bestDistance, 6) : null;
    $alasan = empty($studentsByNim)
        ? 'Belum ada wajah mahasiswa FTI terdaftar.'
        : 'Wajah tidak cocok dengan data mahasiswa FTI terdaftar.';

    if (!$dryRun) {
        catatLog($conn, null, null, 'NON-FTI / UNREGISTERED', $distValue, $threshold, 'TIDAK VALID', $alasan);
    }

    echo json_encode([
        'status_verifikasi' => 'TIDAK VALID',
        'message' => 'Akses ditolak: wajah tidak terdaftar sebagai mahasiswa FTI.',
        'euclidean_distance' => $distValue,
        'threshold' => $threshold,
        'cnn_confidence' => null,
        'verification_method' => $verificationMethod,
        'dry_run' => $dryRun,
        'mahasiswa' => null
    ]);
}

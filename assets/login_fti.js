const MODEL_URL = 'https://justadudewhohacks.github.io/face-api.js/models';

const video = document.getElementById('loginVideo');
const overlay = document.getElementById('loginOverlay');
const cameraPlaceholder = document.getElementById('cameraPlaceholder');
const loginScanline = document.getElementById('loginScanline');
const btnStart = document.getElementById('btnStartCamera');
const btnVerify = document.getElementById('btnVerifyFace');
const modelStatus = document.getElementById('modelStatus');

const resultBox = document.getElementById('resultBox');
const resultMessage = document.getElementById('resultMessage');
const resultMeta = document.getElementById('resultMeta');
const metaNim = document.getElementById('metaNim');
const metaNama = document.getElementById('metaNama');
const metaFakultas = document.getElementById('metaFakultas');
const metaDistance = document.getElementById('metaDistance');
const metaConfidence = document.getElementById('metaConfidence');
const metaMethod = document.getElementById('metaMethod');

let modelsLoaded = false;
let streamActive = false;

async function loadFaceModels() {
  try {
    await Promise.all([
      faceapi.nets.ssdMobilenetv1.loadFromUri(MODEL_URL),
      faceapi.nets.faceLandmark68Net.loadFromUri(MODEL_URL),
      faceapi.nets.faceRecognitionNet.loadFromUri(MODEL_URL)
    ]);
    modelsLoaded = true;
    modelStatus.textContent = 'Model CNN Siap (128-D)';
    modelStatus.className = 'status-pill ok';
  } catch (err) {
    modelStatus.textContent = 'Gagal memuat model: ' + err.message;
    modelStatus.className = 'status-pill err';
  }
}

btnStart.addEventListener('click', async () => {
  if (!modelsLoaded) return;
  try {
    const stream = await navigator.mediaDevices.getUserMedia({
      video: { width: 640, height: 480, facingMode: 'user' },
      audio: false
    });
    video.srcObject = stream;
    streamActive = true;
    if (cameraPlaceholder) cameraPlaceholder.classList.add('hidden');
    if (loginScanline) loginScanline.classList.remove('hidden');
    btnVerify.disabled = false;
    modelStatus.textContent = 'Kamera Aktif (Siap Pindai)';
    modelStatus.className = 'status-pill ok';
  } catch (err) {
    modelStatus.textContent = 'Izin kamera gagal: ' + err.message;
    modelStatus.className = 'status-pill err';
  }
});

btnVerify.addEventListener('click', async () => {
  if (!streamActive || !modelsLoaded) return;

  btnVerify.disabled = true;
  modelStatus.textContent = 'Memproses wajah...';

  // minConfidence rendah (0.3) agar ekspresi apa pun tetap terdeteksi
  const detectorOptions = new faceapi.SsdMobilenetv1Options({ minConfidence: 0.3 });
  const detection = await faceapi
    .detectSingleFace(video, detectorOptions)
    .withFaceLandmarks()
    .withFaceDescriptor();

  const dims = faceapi.matchDimensions(overlay, video, true);
  const ctx = overlay.getContext('2d');
  ctx.clearRect(0, 0, overlay.width, overlay.height);

  if (!detection) {
    showResult('TIDAK VALID', 'Wajah belum terlihat jelas di kamera.', null);
    btnVerify.disabled = false;
    modelStatus.textContent = 'Kamera aktif. Coba posisikan wajah di depan kamera.';
    return;
  }

  const resized = faceapi.resizeResults(detection, dims);
  faceapi.draw.drawDetections(overlay, resized);

  let redirecting = false;
  try {
    const res = await fetch('api/verify_face.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        descriptor: Array.from(detection.descriptor)
      })
    });

    const rawText = await res.text();
    let data;
    try {
      data = JSON.parse(rawText);
    } catch (_) {
      throw new Error('Respon server bukan JSON: ' + rawText.replace(/<[^>]+>/g, ' ').trim().slice(0, 140));
    }

    showResult(
      data.status_verifikasi || 'TIDAK VALID',
      data.message || 'Verifikasi selesai.',
      data
    );

    if (data.status_verifikasi === 'VALID') {
      redirecting = true;
      modelStatus.textContent = 'Wajah VALID! Mengalihkan ke halaman masuk FTI...';
      modelStatus.className = 'status-pill ok';
      setTimeout(() => {
        window.location.href = 'dashboard_fti.php';
      }, 900);
    }
  } catch (err) {
    showResult('TIDAK VALID', 'Gagal verifikasi: ' + err.message, null);
  } finally {
    if (!redirecting) {
      modelStatus.textContent = 'Kamera aktif. Siap memindai ulang.';
      btnVerify.disabled = false;
    }
  }
});

function showResult(status, message, data) {
  const isValid = status === 'VALID';
  resultBox.className = 'result-box ' + (isValid ? 'valid' : 'invalid');
  resultBox.querySelector('.result-badge').textContent = status;
  resultMessage.textContent = message;

  if (data && (data.mahasiswa || data.euclidean_distance !== undefined)) {
    resultMeta.classList.remove('hidden');
    metaNim.textContent = data.mahasiswa?.nim || '-';
    metaNama.textContent = data.mahasiswa?.nama || '-';
    metaFakultas.textContent = data.mahasiswa?.fakultas || 'BUKAN FTI / TIDAK TERDAFTAR';
    metaDistance.textContent =
      data.euclidean_distance !== null && data.euclidean_distance !== undefined
        ? `${data.euclidean_distance} (batas: ${data.threshold})`
        : '-';
    if (metaConfidence) {
      metaConfidence.textContent =
        data.cnn_confidence !== null && data.cnn_confidence !== undefined
          ? `${data.cnn_confidence}%`
          : '-';
    }
    if (metaMethod) {
      metaMethod.textContent = data.verification_method || '-';
    }
  } else {
    resultMeta.classList.add('hidden');
  }
}

window.addEventListener('DOMContentLoaded', loadFaceModels);
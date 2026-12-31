const MODEL_URL = 'https://justadudewhohacks.github.io/face-api.js/models';

const cnnTestStatus = document.getElementById('cnnTestStatus');
const cnnTestResultBox = document.getElementById('cnnTestResultBox');
const cnnTestBadge = document.getElementById('cnnTestBadge');
const cnnTestMsg = document.getElementById('cnnTestMsg');
const cnnTestSource = document.getElementById('cnnTestSource');
const cnnTestPred = document.getElementById('cnnTestPred');
const cnnTestDist = document.getElementById('cnnTestDist');
const cnnTestConf = document.getElementById('cnnTestConf');
const testButtons = Array.from(document.querySelectorAll('.js-test-face'));

let modelsLoaded = false;

async function initCnnTester() {
  if (!cnnTestStatus) return;
  try {
    await Promise.all([
      faceapi.nets.ssdMobilenetv1.loadFromUri(MODEL_URL),
      faceapi.nets.faceLandmark68Net.loadFromUri(MODEL_URL),
      faceapi.nets.faceRecognitionNet.loadFromUri(MODEL_URL)
    ]);
    modelsLoaded = true;
    cnnTestStatus.textContent = 'Model CNN Siap — Klik "Uji #1..#3" pada foto';
    cnnTestStatus.className = 'status-pill ok';
    testButtons.forEach((btn) => { btn.disabled = false; });
  } catch (err) {
    cnnTestStatus.textContent = 'Gagal memuat model CNN: ' + err.message;
    cnnTestStatus.className = 'status-pill err';
  }
}

async function testSinglePhoto(btn) {
  if (!modelsLoaded) return;

  const url = btn.dataset.url;
  const trueLabel = btn.dataset.label;
  const trueNim = btn.dataset.nim;

  testButtons.forEach((b) => { b.disabled = true; });
  cnnTestStatus.textContent = `Mengekstraksi CNN 128-D untuk ${trueLabel}...`;
  cnnTestStatus.className = 'status-pill';

  try {
    const img = await faceapi.fetchImage(url);
    const options = new faceapi.SsdMobilenetv1Options({ minConfidence: 0.25 });
    const detection = await faceapi
      .detectSingleFace(img, options)
      .withFaceLandmarks()
      .withFaceDescriptor();

    if (!detection) {
      throw new Error('Wajah tidak terdeteksi pada foto.');
    }

    const res = await fetch('api/verify_face.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        descriptor: Array.from(detection.descriptor),
        dry_run: true
      })
    });
    const data = await res.json();

    const predNama = data.mahasiswa?.nama || '-';
    const predNim = data.mahasiswa?.nim || '-';
    const isCorrect = data.status_verifikasi === 'VALID' && predNim === trueNim;

    cnnTestResultBox.classList.remove('hidden', 'neutral', 'valid', 'invalid');
    cnnTestResultBox.classList.add(isCorrect ? 'valid' : 'invalid');
    cnnTestBadge.textContent = isCorrect ? 'COCOK & TEPAT' : (data.status_verifikasi || 'TIDAK COCOK');
    cnnTestMsg.textContent = isCorrect
      ? `Model CNN berhasil mengenali ${trueLabel} dengan tepat.`
      : (data.message || 'Prediksi tidak sesuai kelas asli.');

    cnnTestSource.textContent = `${trueLabel} (${trueNim})`;
    cnnTestPred.textContent = `${predNama} (${predNim})`;
    cnnTestDist.textContent =
      data.euclidean_distance !== null && data.euclidean_distance !== undefined
        ? `${data.euclidean_distance} (batas: ${data.threshold})`
        : '-';
    cnnTestConf.textContent =
      data.cnn_confidence !== null && data.cnn_confidence !== undefined
        ? `${data.cnn_confidence}% — ${data.verification_method || '-'}`
        : (data.verification_method || '-');

    cnnTestStatus.textContent = isCorrect
      ? `Uji ${trueLabel} berhasil (${data.cnn_confidence ?? '-'}%)`
      : `Uji ${trueLabel} selesai (prediksi: ${predNama})`;
    cnnTestStatus.className = isCorrect ? 'status-pill ok' : 'status-pill err';
    cnnTestResultBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  } catch (err) {
    cnnTestStatus.textContent = 'Gagal menguji foto: ' + err.message;
    cnnTestStatus.className = 'status-pill err';
  } finally {
    testButtons.forEach((b) => { b.disabled = false; });
  }
}

testButtons.forEach((btn) => {
  btn.addEventListener('click', () => testSinglePhoto(btn));
});

window.addEventListener('DOMContentLoaded', initCnnTester);

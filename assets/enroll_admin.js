const MODEL_URL = 'https://justadudewhohacks.github.io/face-api.js/models';

const statusEl = document.getElementById('enrollStatus');
const btnSave = document.getElementById('btnSaveStudent');
const faceFileInput = document.getElementById('faceFile');
const previewImg = document.getElementById('previewImage');
const enrollCanvas = document.getElementById('enrollCanvas');
const enrollForm = document.getElementById('enrollForm');
const tableBody = document.getElementById('studentTableBody');
const studentCountEl = document.getElementById('studentCount');

const btnOpenCamera = document.getElementById('btnOpenCamera');
const btnCaptureFace = document.getElementById('btnCaptureFace');
const btnCloseCamera = document.getElementById('btnCloseCamera');
const enrollCameraBox = document.getElementById('enrollCameraBox');
const enrollVideo = document.getElementById('enrollVideo');

let modelsReady = false;
let extractedDescriptor = null;
let uploadedBase64 = '';
let cameraStream = null;

function setStatus(message, tone = '') {
  statusEl.textContent = message;
  statusEl.className = tone ? `status-pill full-pill ${tone}` : 'status-pill full-pill';
}

async function initModels() {
  try {
    await Promise.all([
      faceapi.nets.ssdMobilenetv1.loadFromUri(MODEL_URL),
      faceapi.nets.faceLandmark68Net.loadFromUri(MODEL_URL),
      faceapi.nets.faceRecognitionNet.loadFromUri(MODEL_URL)
    ]);
    modelsReady = true;
    setStatus('Model CNN siap. Pilih foto wajah atau klik "Buka Kamera".', 'ok');
    btnSave.disabled = false;
    if (cameraStream && btnCaptureFace) {
      btnCaptureFace.disabled = false;
    }
  } catch (err) {
    setStatus('Gagal memuat model CNN: ' + err.message, 'err');
  }
}

function clearPreview() {
  extractedDescriptor = null;
  uploadedBase64 = '';
  previewImg.classList.add('hidden');
  previewImg.removeAttribute('src');
  enrollCanvas.classList.add('hidden');
  const ctx = enrollCanvas.getContext('2d');
  if (ctx) {
    ctx.clearRect(0, 0, enrollCanvas.width, enrollCanvas.height);
  }
}

function stopCamera() {
  if (cameraStream) {
    cameraStream.getTracks().forEach((track) => track.stop());
    cameraStream = null;
  }
  if (enrollVideo) {
    enrollVideo.srcObject = null;
  }
  if (enrollCameraBox) enrollCameraBox.classList.add('hidden');
  if (btnOpenCamera) btnOpenCamera.classList.remove('hidden');
  if (btnCaptureFace) {
    btnCaptureFace.classList.add('hidden');
    btnCaptureFace.disabled = true;
    btnCaptureFace.textContent = 'Ambil Foto Wajah';
  }
  if (btnCloseCamera) btnCloseCamera.classList.add('hidden');
}

function analyzeFaceFromDataUrl(dataUrl, sourceLabel) {
  extractedDescriptor = null;
  uploadedBase64 = dataUrl;
  enrollCanvas.classList.add('hidden');
  const prevCtx = enrollCanvas.getContext('2d');
  if (prevCtx) prevCtx.clearRect(0, 0, enrollCanvas.width, enrollCanvas.height);

  previewImg.onload = async () => {
    if (!modelsReady) {
      setStatus('Tunggu model CNN selesai dimuat...');
      return;
    }

    setStatus('Mendeteksi wajah & mengekstraksi fitur CNN...');

    try {
      const detections = await faceapi
        .detectAllFaces(previewImg)
        .withFaceLandmarks()
        .withFaceDescriptors();

      if (detections.length === 0) {
        setStatus(`Tidak ada wajah terdeteksi pada ${sourceLabel}. Gunakan pencahayaan yang jelas dan hadapkan wajah ke depan.`, 'err');
        return;
      }

      if (detections.length > 1) {
        setStatus(`Terdeteksi lebih dari 1 wajah pada ${sourceLabel}. Pastikan hanya 1 wajah mahasiswa saja.`, 'err');
        return;
      }

      const det = detections[0];
      extractedDescriptor = Array.from(det.descriptor);

      enrollCanvas.classList.remove('hidden');
      const dims = faceapi.matchDimensions(enrollCanvas, previewImg, true);
      const resized = faceapi.resizeResults(det, dims);
      const ctx = enrollCanvas.getContext('2d');
      ctx.clearRect(0, 0, enrollCanvas.width, enrollCanvas.height);
      faceapi.draw.drawDetections(enrollCanvas, resized);
      faceapi.draw.drawFaceLandmarks(enrollCanvas, resized);

      setStatus(`Wajah valid terdeteksi dari ${sourceLabel} (128-D descriptor siap disimpan).`, 'ok');
    } catch (err) {
      setStatus('Gagal memproses wajah: ' + err.message, 'err');
    }
  };

  previewImg.classList.remove('hidden');
  previewImg.src = dataUrl;
}

faceFileInput.addEventListener('change', (e) => {
  extractedDescriptor = null;
  const file = e.target.files?.[0];
  if (!file) return;

  stopCamera();

  const reader = new FileReader();
  reader.onload = () => {
    const dataUrl = String(reader.result || '');
    analyzeFaceFromDataUrl(dataUrl, 'foto');
  };
  reader.readAsDataURL(file);
});

if (btnOpenCamera && enrollVideo) {
  btnOpenCamera.addEventListener('click', async () => {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      setStatus('Browser tidak mendukung akses kamera.', 'err');
      return;
    }

    try {
      stopCamera();
      const stream = await navigator.mediaDevices.getUserMedia({
        video: { width: 640, height: 480, facingMode: 'user' },
        audio: false
      });
      cameraStream = stream;
      enrollVideo.srcObject = stream;
      enrollCameraBox.classList.remove('hidden');
      btnOpenCamera.classList.add('hidden');
      btnCaptureFace.classList.remove('hidden');
      btnCaptureFace.disabled = !modelsReady;
      btnCloseCamera.classList.remove('hidden');
      setStatus(
        modelsReady
          ? 'Kamera aktif. Posisikan 1 wajah jelas lalu klik "Ambil Foto Wajah".'
          : 'Kamera aktif. Tunggu model CNN selesai dimuat sebelum mengambil foto...',
        'ok'
      );
    } catch (err) {
      setStatus('Izin kamera gagal: ' + err.message, 'err');
    }
  });
}

if (btnCaptureFace && enrollVideo) {
  btnCaptureFace.addEventListener('click', () => {
    if (!cameraStream || enrollVideo.readyState < 2) {
      setStatus('Kamera belum siap. Tunggu sebentar lalu coba lagi.', 'err');
      return;
    }

    if (!modelsReady) {
      setStatus('Tunggu model CNN selesai dimuat...');
      return;
    }

    const w = enrollVideo.videoWidth || 640;
    const h = enrollVideo.videoHeight || 480;
    const snapCanvas = document.createElement('canvas');
    snapCanvas.width = w;
    snapCanvas.height = h;
    snapCanvas.getContext('2d').drawImage(enrollVideo, 0, 0, w, h);
    const dataUrl = snapCanvas.toDataURL('image/jpeg', 0.92);

    faceFileInput.value = '';
    btnCaptureFace.textContent = 'Ambil Ulang Foto';
    analyzeFaceFromDataUrl(dataUrl, 'kamera');
  });
}

if (btnCloseCamera) {
  btnCloseCamera.addEventListener('click', () => {
    stopCamera();
    if (btnCaptureFace) btnCaptureFace.textContent = 'Ambil Foto Wajah';
    if (!extractedDescriptor) {
      setStatus(
        modelsReady
          ? 'Kamera ditutup. Pilih foto wajah atau klik "Buka Kamera".'
          : 'Memuat model CNN / Face-API.js...'
      );
    }
  });
}

enrollForm.addEventListener('submit', async (e) => {
  e.preventDefault();
  if (!extractedDescriptor) {
    setStatus('Silakan pilih foto wajah atau ambil dari kamera terlebih dahulu.', 'err');
    return;
  }

  const payload = {
    nim: document.getElementById('nim').value.trim(),
    nama: document.getElementById('nama').value.trim(),
    fakultas: document.getElementById('fakultas').value.trim(),
    descriptor: extractedDescriptor,
    image_base64: uploadedBase64
  };

  btnSave.disabled = true;
  setStatus('Menyimpan data wajah ke database MySQL...');

  try {
    const res = await fetch('api/save_face.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const result = await res.json();

    if (res.ok && result.status === 'success') {
      setStatus(result.message, 'ok');

      const emptyRow = tableBody.querySelector('.empty-cell');
      if (emptyRow) emptyRow.closest('tr').remove();

      const existingRow = Array.from(tableBody.querySelectorAll('tr')).find(
        (row) => row.dataset.nim === result.student.nim || row.children[1]?.textContent.trim() === result.student.nim
      );
      if (existingRow) existingRow.remove();

      const fotoPath = result.student.foto_path || '';
      const descPreview = result.student.descriptor_preview || '-';
      const avatarHtml = fotoPath
        ? `<img class="avatar-thumb" src="${escapeHtml(fotoPath)}" alt="${escapeHtml(result.student.nama)}" />`
        : `<div class="avatar-thumb avatar-fallback">${escapeHtml(getInitials(result.student.nama))}</div>`;

      const tr = document.createElement('tr');
      tr.dataset.nim = result.student.nim;
      tr.innerHTML = `
        <td>
          <div class="student-cell">
            ${avatarHtml}
            <div>
              <div class="student-cell-name">${escapeHtml(result.student.nama)}</div>
              <div class="student-cell-path">${escapeHtml(fotoPath || 'Tanpa file foto')}</div>
            </div>
          </div>
        </td>
        <td class="cell-nowrap mono">${escapeHtml(result.student.nim)}</td>
        <td><span class="tag tag-fti">FTI</span></td>
        <td><span class="tag tag-active">Aktif</span></td>
        <td class="cell-nowrap cell-muted mono">${escapeHtml(descPreview)}</td>
      `;
      tableBody.prepend(tr);

      if (studentCountEl) {
        studentCountEl.textContent = String(
          tableBody.querySelectorAll('tr').length
        );
      }

      enrollForm.reset();
      stopCamera();
      if (btnCaptureFace) btnCaptureFace.textContent = 'Ambil Foto Wajah';
      clearPreview();
    } else {
      setStatus(result.message || 'Gagal menyimpan data.', 'err');
    }
  } catch (err) {
    setStatus('Kesalahan jaringan: ' + err.message, 'err');
  } finally {
    btnSave.disabled = false;
  }
});

function getInitials(name) {
  return String(name || '')
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((p) => p.charAt(0).toUpperCase())
    .join('') || 'FTI';
}

function escapeHtml(str) {
  return String(str)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;');
}

window.addEventListener('beforeunload', stopCamera);
window.addEventListener('DOMContentLoaded', initModels);

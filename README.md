# Sistem Autentikasi Biometrik Wajah Mahasiswa FTI (CNN + Euclidean Distance)

Aplikasi web verifikasi identitas dan login wajah mahasiswa Fakultas Teknologi Informasi (**FTI**) menggunakan **PHP + MySQL** di sisi server serta **face-api.js** (`SSD MobileNetV1`, `68 Face Landmarks`, `FaceRecognitionNet` 128-D) di browser dengan pencocokan **Euclidean Distance** (`threshold <= 0.65`).

## Fitur Utama
- **Login Wajah Mahasiswa (`index.php`)**: Pemindaian wajah real-time melalui webcam dengan overlay kotak deteksi dan pencocokan descriptor 128-D terhadap mahasiswa FTI aktif.
- **Dashboard Mahasiswa (`dashboard_fti.php`)**: Portal terproteksi sesi PHP (`$_SESSION['fti_logged_in']`) yang menampilkan profil foto, NIK/NPM, fakultas, dan nilai Euclidean Distance.
- **Portal Login Admin (`admin_login.php`)**: Autentikasi administrator menggunakan email atau username (`password_verify()`).
- **Panel Pendaftaran Wajah (`admin_enroll.php`)**: Input NIK/NPM, nama, dan fakultas, serta ekstraksi descriptor 128-D dari **unggah file foto** maupun **kamera langsung**.
- **Riwayat Pemindaian Wajah (`admin_logs.php`)**: Pemantauan seluruh aktivitas scan (`VALID` dan `TIDAK VALID`), ringkasan statistik, filter status, dan pencarian log.

## Akun Admin Default
- **Email:** `admin@fti.ac.id`
- **Username:** `admin_fti`
- **Password:** `admin123`

## Cara Menjalankan Lokal
1. Buka folder proyek di **Visual Studio Code** (`File -> Open Folder`).
2. Pastikan server **MySQL** (XAMPP / Laragon) aktif, lalu import `database.sql`.
3. Sesuaikan konfigurasi database di `config/db.php` jika berbeda dari default (`127.0.0.1`, user `root`, password kosong, database `fti_face_auth`).
4. Jalankan server PHP lokal dari terminal:
   ```bash
   php -S 127.0.0.1:8000
   ```
5. Buka `http://127.0.0.1:8000/admin_login.php` untuk masuk ke panel admin dan mendaftarkan wajah mahasiswa FTI, lalu uji login wajah di `http://127.0.0.1:8000/index.php`.

# Sistem Autentikasi Biometrik Wajah Mahasiswa FTI (CNN + Euclidean Distance)

Aplikasi web verifikasi identitas dan login wajah mahasiswa Fakultas Teknologi Informasi (**FTI**) menggunakan **PHP + MySQL** di sisi server serta **face-api.js** (`SSD MobileNetV1`, `68 Face Landmarks`, `FaceRecognitionNet` 128-D) di browser yang dipadukan dengan classifier **CNN Logistic Regression** dan pencocokan **Euclidean Distance** (`threshold <= 0.65`).

## Fitur Utama
- **Login Wajah Mahasiswa (`index.php`)**: Pemindaian wajah real-time melalui webcam dengan overlay deteksi, klasifikasi CNN 128-D + Logistic Regression (untuk 9 kelas terlatih, 92.59% 3-Fold CV), serta pencocokan centroid & sampel `Euclidean Distance`.
- **Dashboard Mahasiswa (`dashboard_fti.php`)**: Portal terproteksi sesi PHP (`$_SESSION['fti_logged_in']`) yang menampilkan profil foto, NIK/NPM, fakultas, nilai Euclidean Distance, dan keyakinan CNN.
- **Portal Login Admin (`admin_login.php`)**: Autentikasi administrator menggunakan email atau username (`password_verify()`).
- **Panel Pendaftaran Wajah (`admin_enroll.php`)**: Input NIK/NPM, nama, dan fakultas, serta ekstraksi descriptor 128-D dari **unggah file foto** maupun **kamera langsung**.
- **Evaluasi Akurasi CNN 9 Kelas (`admin_cnn.php`)**: Menampilkan hasil benchmark **9 kelas × 3 foto (27 foto)**, perbandingan akurasi (`1-NN Euclidean`, `Nearest Centroid`, `Linear SVM`, `Logistic Regression`, `MLP`, dan pembanding `OpenCV SFace CNN`), Confusion Matrix 9×9, galeri 27 foto, serta uji langsung ke `api/verify_face.php`.
- **Riwayat Pemindaian Wajah (`admin_logs.php`)**: Pemantauan seluruh aktivitas scan (`VALID` dan `TIDAK VALID`), ringkasan statistik, filter status, dan pencarian log.

## Akun Admin Default
- **Email:** `admin@fti.ac.id`
- **Username:** `admin_fti`
- **Password:** `admin123`

## Cara Menjalankan Lokal
1. Buka folder proyek di **Visual Studio Code** (`File -> Open Folder`).
2. Pastikan server **MySQL** (XAMPP / Laragon) aktif, lalu import `database.sql` dan `database_9kelas.sql` (untuk mengisi 9 kelas + 27 foto sampel).
3. Sesuaikan konfigurasi database di `config/db.php` jika berbeda dari default (`127.0.0.1`, user `root`, password kosong, database `fti_face_auth`).
4. Jalankan server PHP lokal dari terminal:
   ```bash
   php -S 127.0.0.1:8000
   ```
5. Buka `http://127.0.0.1:8000/admin_login.php` untuk membuka Panel Admin & Akurasi CNN, lalu uji login wajah di `http://127.0.0.1:8000/index.php`.

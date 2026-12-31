CREATE DATABASE IF NOT EXISTS fti_face_auth CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE fti_face_auth;

CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(60) NOT NULL UNIQUE,
    email VARCHAR(120) DEFAULT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    nama_lengkap VARCHAR(120) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mahasiswa_fti (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nim VARCHAR(30) NOT NULL UNIQUE,
    nama VARCHAR(120) NOT NULL,
    fakultas VARCHAR(30) NOT NULL DEFAULT 'FTI',
    status_aktif TINYINT(1) NOT NULL DEFAULT 1,
    face_descriptor LONGTEXT NOT NULL,
    foto_path VARCHAR(255) DEFAULT NULL,
    enrolled_by INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_mahasiswa_admin FOREIGN KEY (enrolled_by) REFERENCES admins(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS mahasiswa_face_samples (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nim VARCHAR(30) NOT NULL,
    foto_path VARCHAR(255) NOT NULL,
    face_descriptor LONGTEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_samples_nim (nim)
);

CREATE TABLE IF NOT EXISTS login_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nim_terdeteksi VARCHAR(30) DEFAULT NULL,
    nama_terdeteksi VARCHAR(120) DEFAULT NULL,
    fakultas_terdeteksi VARCHAR(30) DEFAULT NULL,
    euclidean_distance DECIMAL(10, 6) DEFAULT NULL,
    threshold_digunakan DECIMAL(10, 6) NOT NULL DEFAULT 0.500000,
    status_verifikasi ENUM('VALID', 'TIDAK VALID') NOT NULL,
    alasan VARCHAR(255) NOT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Akun admin awal (email: admin@fti.ac.id | username: admin_fti | password: admin123)
INSERT IGNORE INTO admins (username, email, password_hash, nama_lengkap)
VALUES ('admin_fti', 'admin@fti.ac.id', '$2y$10$lvlVrSFuX1TeZG98w/iF/egIfHec6gm.i.rcmzpZSTDWzw/hfGZI.', 'Admin FTI');

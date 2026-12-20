CREATE DATABASE IF NOT EXISTS camping CHARACTER SET utf8mb4;
USE camping;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS alat (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(120) NOT NULL,
    jenis VARCHAR(60) NOT NULL,
    jumlah INT NOT NULL DEFAULT 0,
    kapasitas INT NOT NULL DEFAULT 1,
    harga_sewa INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS penyewa (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(120) NOT NULL,
    no_hp VARCHAR(30) NOT NULL,
    alamat TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS sewa (
    id INT AUTO_INCREMENT PRIMARY KEY,
    penyewa_id INT NOT NULL,
    tanggal_sewa DATE NOT NULL,
    tanggal_kembali_rencana DATE NOT NULL,
    tanggal_kembali_aktual DATE NULL,
    status ENUM('aktif', 'kembali') NOT NULL DEFAULT 'aktif',
    total_biaya INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_sewa_penyewa FOREIGN KEY (penyewa_id) REFERENCES penyewa(id)
);

CREATE TABLE IF NOT EXISTS sewa_item (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sewa_id INT NOT NULL,
    alat_id INT NOT NULL,
    qty INT NOT NULL DEFAULT 1,
    harga_satuan INT NOT NULL DEFAULT 0,
    CONSTRAINT fk_item_sewa FOREIGN KEY (sewa_id) REFERENCES sewa(id) ON DELETE CASCADE,
    CONSTRAINT fk_item_alat FOREIGN KEY (alat_id) REFERENCES alat(id)
);

-- Password awal untuk admin: admin123
INSERT IGNORE INTO users (username, password_hash)
VALUES ('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

INSERT INTO alat (nama, jenis, jumlah, kapasitas, harga_sewa)
VALUES
    ('Tenda Dome 4 Orang', 'Tenda', 5, 4, 45000),
    ('Carrier 60L', 'Tas', 8, 1, 25000),
    ('Sleeping Bag Polar', 'Tidur', 10, 1, 15000),
    ('Kompor Portable', 'Masak', 6, 2, 15000);
-- =====================================================================
-- database/trayek.sql  --  Instalasi baru: struktur + data awal + akun uji tiap role
-- Cara pakai: phpMyAdmin -> Import -> pilih file ini -> Go
--         atau: mysql -u root -p < database/trayek.sql
-- File ini MENGHAPUS & membuat ulang tabel, data lama akan hilang.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS db_trayek_bus CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_trayek_bus;

DROP TABLE IF EXISTS log_api;
DROP TABLE IF EXISTS pemesanan;
DROP TABLE IF EXISTS trayek;
DROP TABLE IF EXISTS users;

-- ---------------------------------------------------------------------
-- TABEL 1: users -> akun dan role (admin | operator | penumpang)
--   password berisi HASH (password_hash), bukan teks asli.
--   role default 'penumpang' = role terendah. Register selalu memakai default ini.
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  nama       VARCHAR(100) NOT NULL,
  username   VARCHAR(30)  NOT NULL UNIQUE,
  email      VARCHAR(150) NOT NULL UNIQUE,
  password   VARCHAR(255) NOT NULL,
  role       ENUM('admin','operator','penumpang') NOT NULL DEFAULT 'penumpang',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ---------------------------------------------------------------------
-- TABEL 2: trayek -> resource utama (objek UTS)
--   lat_tujuan / lng_tujuan dipakai oleh endpoint GET /trayek/{id}/cuaca.
-- ---------------------------------------------------------------------
CREATE TABLE trayek (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  kode_trayek  VARCHAR(20)   NOT NULL UNIQUE,
  nama_trayek  VARCHAR(100)  NOT NULL,
  asal         VARCHAR(100)  NOT NULL,
  tujuan       VARCHAR(100)  NOT NULL,
  tarif        DECIMAL(12,2) NOT NULL,
  lat_tujuan   DECIMAL(9,6)  NULL,
  lng_tujuan   DECIMAL(9,6)  NULL,
  created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ---------------------------------------------------------------------
-- TABEL 3: pemesanan -> resource kedua yang berelasi (foreign key)
--   user_id = pemilik pesanan (dipakai untuk aturan kepemilikan data)
-- ---------------------------------------------------------------------
CREATE TABLE pemesanan (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  user_id      INT NOT NULL,
  trayek_id    INT NOT NULL,
  jumlah_tiket INT NOT NULL,
  total_bayar  DECIMAL(12,2) NOT NULL,
  status       ENUM('menunggu','dibayar','dibatalkan') NOT NULL DEFAULT 'menunggu',
  created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  -- Pesanan ikut terhapus jika user dihapus; trayek yang masih dipesan TIDAK bisa dihapus (409)
  CONSTRAINT fk_pemesanan_user   FOREIGN KEY (user_id)   REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_pemesanan_trayek FOREIGN KEY (trayek_id) REFERENCES trayek(id)
);

-- ---------------------------------------------------------------------
-- TABEL 4: log_api -> jejak setiap request dan panggilan API pihak ketiga
--   Password dan token TIDAK pernah disimpan di sini.
-- ---------------------------------------------------------------------
CREATE TABLE log_api (
  id         BIGINT AUTO_INCREMENT PRIMARY KEY,
  waktu      DATETIME     NOT NULL,
  method     VARCHAR(10)  NOT NULL,
  path       VARCHAR(255) NOT NULL,
  status     SMALLINT     NOT NULL,
  ip         VARCHAR(45)  NOT NULL,
  username   VARCHAR(30)  NULL,
  pesan      TEXT         NULL,
  durasi_ms  INT          NOT NULL DEFAULT 0,
  INDEX idx_log_waktu (waktu),
  INDEX idx_log_ip_waktu (ip, waktu)
);

-- ---------------------------------------------------------------------
-- DATA AWAL: akun uji tiap role (hanya untuk praktikum/UTS, ganti di aplikasi nyata)
--   admin    / admin123     -> role admin
--   operator / operator123  -> role operator
--   budi     / budi123      -> role penumpang
-- ---------------------------------------------------------------------
INSERT INTO users (nama, username, email, password, role) VALUES
('Administrator',     'admin',    'admin@example.com',    '$2y$10$P9RreN6RKQfC8L4Am8dS0ugYDbUDpptX5Y5BD/xK5f8kofdVdZxhO', 'admin'),
('Operator Terminal', 'operator', 'operator@example.com', '$2y$10$qI61IdJL7PploFzF42BN5eD.3N2L3VjI6psjCCvY3YqLcvw/Mn7.y', 'operator'),
('Budi Santoso',      'budi',     'budi@example.com',     '$2y$10$UNueZKTFDQ86YZ6/Ko1xiuKOV1CTB6AGA8azvjdnJroLVYrntoUNm', 'penumpang');

-- Data awal trayek. Koordinat = lokasi kota tujuan (untuk API cuaca).
INSERT INTO trayek (kode_trayek, nama_trayek, asal, tujuan, tarif, lat_tujuan, lng_tujuan) VALUES
('TR001', 'Bus Ekonomi',   'Semarang',   'Solo',       50000,  -7.575500, 110.824300),
('TR002', 'Bus Eksekutif', 'Semarang',   'Yogyakarta', 85000,  -7.795600, 110.369500),
('TR003', 'Bus Antarkota', 'Solo',       'Surabaya',   120000, -7.257500, 112.752100),
('TR004', 'Bus Cepat',     'Yogyakarta', 'Semarang',   75000,  -6.966700, 110.416700);

-- Data awal pemesanan milik budi (user_id 3)
INSERT INTO pemesanan (user_id, trayek_id, jumlah_tiket, total_bayar, status) VALUES
(3, 2, 2, 170000, 'dibayar'),
(3, 1, 1, 50000,  'menunggu');

-- XYZ Digital Print — Schema & Seed Contract (PRD.md:109-180, S-001 AC-1)
-- Target Engine: MySQL 8.x / MariaDB 11.8.x (InnoDB, utf8mb4)

CREATE DATABASE IF NOT EXISTS xyz_digital_print
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE xyz_digital_print;

CREATE TABLE IF NOT EXISTS users (
    id_user INT(11) AUTO_INCREMENT PRIMARY KEY,
    nama_lengkap VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    no_telepon VARCHAR(20) NOT NULL,
    role ENUM('pelanggan', 'admin') NOT NULL DEFAULT 'pelanggan',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS produk (
    id_produk INT(11) AUTO_INCREMENT PRIMARY KEY,
    nama_produk VARCHAR(100) NOT NULL,
    kategori ENUM('dimensi', 'merchandise_po') NOT NULL,
    harga_dasar DECIMAL(12,2) NOT NULL,
    minimal_order INT(11) NOT NULL DEFAULT 1,
    estimasi_hari INT(11) NOT NULL DEFAULT 2,
    status_aktif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pesanan (
    id_pesanan INT(11) AUTO_INCREMENT PRIMARY KEY,
    kode_pesanan VARCHAR(25) NOT NULL UNIQUE,
    id_user INT(11) NOT NULL,
    total_harga DECIMAL(12,2) NOT NULL,
    bukti_bayar VARCHAR(255) DEFAULT NULL,
    status_bayar ENUM('menunggu', 'lunas', 'ditolak') NOT NULL DEFAULT 'menunggu',
    status_proofing ENUM('belum', 'menunggu_acc', 'disetujui', 'revisi') NOT NULL DEFAULT 'belum',
    status_produksi ENUM('validasi', 'proofing', 'cetak', 'finishing', 'siap_diambil') NOT NULL DEFAULT 'validasi',
    estimasi_selesai DATE DEFAULT NULL,
    tanggal_pesan TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_user) REFERENCES users(id_user) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS detail_pesanan (
    id_detail INT(11) AUTO_INCREMENT PRIMARY KEY,
    id_pesanan INT(11) NOT NULL,
    id_produk INT(11) NOT NULL,
    panjang_cm DECIMAL(8,2) DEFAULT NULL,
    lebar_cm DECIMAL(8,2) DEFAULT NULL,
    jumlah INT(11) NOT NULL DEFAULT 1,
    opsi_finishing VARCHAR(100) DEFAULT 'Tanpa Finishing',
    file_desain VARCHAR(255) NOT NULL,
    file_proof VARCHAR(255) DEFAULT NULL,
    catatan_preflight VARCHAR(255) DEFAULT NULL,
    subtotal DECIMAL(12,2) NOT NULL,
    FOREIGN KEY (id_pesanan) REFERENCES pesanan(id_pesanan) ON DELETE CASCADE,
    FOREIGN KEY (id_produk) REFERENCES produk(id_produk) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS riwayat_produksi (
    id_riwayat INT(11) AUTO_INCREMENT PRIMARY KEY,
    id_pesanan INT(11) NOT NULL,
    tahap_status VARCHAR(50) NOT NULL,
    keterangan TEXT,
    waktu_update TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_pesanan) REFERENCES pesanan(id_pesanan) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Seed Data (Dev/QA defaults per S-001 AC-1 & A-7; rotate passwords in prod)
-- admin@xyzprint.test -> Admin123!
-- budi@mail.test      -> Budi123!
-- ============================================================================

INSERT INTO users (id_user, nama_lengkap, email, password_hash, no_telepon, role) VALUES
(1, 'Admin XYZ Print', 'admin@xyzprint.test', '$2y$12$6ZTOc2E9ddnupTG9f0OfEOkGA4/aOniVPoiUgBwUq3MRTKJk5/j.i', '081200000001', 'admin'),
(2, 'Budi Santoso', 'budi@mail.test', '$2y$12$6aIqr/6ks8hE.qGXF1ZJ9e9UcFdPrNf.a5v/exOhtsvSewRrn2K8G', '081234567890', 'pelanggan')
ON DUPLICATE KEY UPDATE nama_lengkap = VALUES(nama_lengkap);

INSERT INTO produk (id_produk, nama_produk, kategori, harga_dasar, minimal_order, estimasi_hari, status_aktif) VALUES
(1, 'Spanduk Flexi 280gr', 'dimensi', 25000.00, 1, 1, 1),
(2, 'Spanduk Flexi Korea 440gr', 'dimensi', 45000.00, 1, 2, 1),
(3, 'Stiker Vinyl Ritrama', 'dimensi', 65000.00, 1, 2, 1),
(4, 'Lanyard Tissue Printing 2 Sisi', 'merchandise_po', 15000.00, 20, 4, 1),
(5, 'Mug Keramik Custom', 'merchandise_po', 22000.00, 12, 3, 1),
(6, 'Totebag Kanvas Sublim', 'merchandise_po', 30000.00, 15, 5, 1)
ON DUPLICATE KEY UPDATE nama_produk = VALUES(nama_produk);

INSERT INTO pesanan (id_pesanan, kode_pesanan, id_user, total_harga, bukti_bayar, status_bayar, status_proofing, status_produksi, estimasi_selesai, tanggal_pesan) VALUES
(1, 'XYZ-202611-001', 2, 80000.00, 'seed_bukti_001.png', 'lunas', 'menunggu_acc', 'proofing', DATE_ADD(CURDATE(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY)),
(2, 'XYZ-202611-002', 2, 675000.00, 'seed_bukti_002.png', 'lunas', 'disetujui', 'cetak', DATE_ADD(CURDATE(), INTERVAL 3 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY))
ON DUPLICATE KEY UPDATE kode_pesanan = VALUES(kode_pesanan);

INSERT INTO detail_pesanan (id_detail, id_pesanan, id_produk, panjang_cm, lebar_cm, jumlah, opsi_finishing, file_desain, file_proof, catatan_preflight, subtotal) VALUES
(1, 1, 1, 300.00, 100.00, 1, 'Mata Ayam (4 Sudut)', 'seed_desain_001.png', 'seed_proof_001.png', 'OK | 3000x1000px | ~25 DPI (Contoh Seed) | Rasio cocok', 80000.00),
(2, 2, 4, NULL, NULL, 50, 'Standar', 'seed_desain_002.png', 'seed_proof_002.png', 'OK | 1200x1200px | Resolusi memadai', 675000.00)
ON DUPLICATE KEY UPDATE id_pesanan = VALUES(id_pesanan);

INSERT INTO riwayat_produksi (id_riwayat, id_pesanan, tahap_status, keterangan, waktu_update) VALUES
(1, 1, 'validasi', 'Pesanan berhasil dibuat dan menunggu verifikasi admin.', DATE_SUB(NOW(), INTERVAL 24 HOUR)),
(2, 1, 'proofing', 'Pembayaran terverifikasi lunas. Pratinjau cetak telah diunggah dan menunggu persetujuan pelanggan.', DATE_SUB(NOW(), INTERVAL 12 HOUR)),
(3, 2, 'validasi', 'Pesanan berhasil dibuat dan menunggu verifikasi admin.', DATE_SUB(NOW(), INTERVAL 48 HOUR)),
(4, 2, 'proofing', 'Pratinjau cetak diunggah oleh operator.', DATE_SUB(NOW(), INTERVAL 36 HOUR)),
(5, 2, 'proofing', 'Pelanggan menyetujui pratinjau cetak. Spesifikasi dikunci untuk produksi.', DATE_SUB(NOW(), INTERVAL 24 HOUR)),
(6, 2, 'cetak', 'Pesanan masuk antrean mesin cetak.', DATE_SUB(NOW(), INTERVAL 6 HOUR))
ON DUPLICATE KEY UPDATE tahap_status = VALUES(tahap_status);

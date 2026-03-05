-- =====================================================
-- Migration: Tabel Buku, Kategori, Peminjaman
-- Perpustakaan Digital MAN Kapuas
-- =====================================================

USE `perpustakaan_digital`;

-- =====================================================
-- Tabel Kategori Buku
-- =====================================================
CREATE TABLE IF NOT EXISTS `kategori` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `nama_kategori` VARCHAR(100) NOT NULL,
    `keterangan` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- Tabel Buku
-- =====================================================
CREATE TABLE IF NOT EXISTS `buku` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `judul` VARCHAR(255) NOT NULL,
    `penulis` VARCHAR(150) NOT NULL,
    `penerbit` VARCHAR(150) DEFAULT NULL,
    `tahun_terbit` YEAR DEFAULT NULL,
    `isbn` VARCHAR(20) DEFAULT NULL,
    `kategori_id` INT DEFAULT NULL,
    `jumlah_total` INT NOT NULL DEFAULT 1,
    `jumlah_tersedia` INT NOT NULL DEFAULT 1,
    `deskripsi` TEXT DEFAULT NULL,
    `cover` VARCHAR(255) DEFAULT NULL,
    `rak` VARCHAR(50) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`kategori_id`) REFERENCES `kategori`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- Tabel Peminjaman
-- =====================================================
CREATE TABLE IF NOT EXISTS `peminjaman` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `buku_id` INT NOT NULL,
    `tanggal_pinjam` DATE NOT NULL,
    `tanggal_kembali` DATE NOT NULL,
    `tanggal_dikembalikan` DATE DEFAULT NULL,
    `status` ENUM('dipinjam', 'dikembalikan', 'terlambat') NOT NULL DEFAULT 'dipinjam',
    `denda` DECIMAL(10,2) DEFAULT 0,
    `catatan` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`buku_id`) REFERENCES `buku`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- Data Contoh Kategori
-- =====================================================
INSERT INTO `kategori` (`nama_kategori`, `keterangan`) VALUES
('Agama Islam', 'Buku-buku tentang ilmu agama Islam, Al-Quran, Hadits, Fiqih'),
('Sains & Teknologi', 'Buku pelajaran IPA, Fisika, Kimia, Biologi, Informatika'),
('Matematika', 'Buku pelajaran dan referensi matematika'),
('Bahasa', 'Buku Bahasa Indonesia, Bahasa Inggris, Bahasa Arab'),
('Sejarah & Sosial', 'Buku Sejarah, Sosiologi, Geografi, Ekonomi'),
('Sastra & Novel', 'Karya sastra, novel, cerpen, puisi'),
('Ensiklopedia', 'Ensiklopedia umum dan referensi'),
('Keterampilan', 'Buku keterampilan, seni, dan olahraga');

-- =====================================================
-- Data Contoh Buku
-- =====================================================
INSERT INTO `buku` (`judul`, `penulis`, `penerbit`, `tahun_terbit`, `isbn`, `kategori_id`, `jumlah_total`, `jumlah_tersedia`, `deskripsi`, `rak`) VALUES
('Tafsir Al-Misbah Vol. 1', 'M. Quraish Shihab', 'Lentera Hati', 2017, '978-602-1234-01', 1, 3, 3, 'Tafsir Al-Quran lengkap karya Prof. Quraish Shihab, mencakup pesan, kesan, dan keserasian Al-Quran.', 'A1'),
('Fiqih Islam Lengkap', 'Sulaiman Rasjid', 'Sinar Baru Algensindo', 2018, '978-602-1234-02', 1, 5, 5, 'Panduan fiqih Islam yang komprehensif mencakup ibadah, muamalah, munakahat, dan jinayah.', 'A1'),
('Fisika untuk SMA/MA Kelas XI', 'Marthen Kanginan', 'Erlangga', 2020, '978-602-1234-03', 2, 4, 4, 'Buku teks Fisika kelas XI sesuai kurikulum terbaru dengan latihan soal lengkap.', 'B1'),
('Biologi Campbell Edisi 11', 'Lisa A. Urry', 'Erlangga', 2021, '978-602-1234-04', 2, 2, 2, 'Referensi biologi standar dunia, edisi terbaru dengan ilustrasi terkini.', 'B2'),
('Matematika Wajib Kelas XII', 'Kemendikbud', 'Pusat Perbukuan', 2022, '978-602-1234-05', 3, 6, 6, 'Buku teks pelajaran Matematika Wajib kelas XII kurikulum merdeka.', 'C1'),
('Kalkulus Edisi 9', 'Purcell & Varberg', 'Erlangga', 2019, '978-602-1234-06', 3, 3, 3, 'Buku kalkulus standar untuk tingkat lanjut dan persiapan perguruan tinggi.', 'C1'),
('Bahasa Indonesia: Ekspresi Diri', 'Kemendikbud', 'Pusat Perbukuan', 2022, '978-602-1234-07', 4, 5, 5, 'Buku teks Bahasa Indonesia SMA/MA kurikulum merdeka.', 'D1'),
('English in Focus', 'Artono Wardiman', 'Pusat Perbukuan', 2021, '978-602-1234-08', 4, 4, 4, 'Buku pelajaran Bahasa Inggris untuk tingkat SMA/MA.', 'D2'),
('Sejarah Indonesia Modern', 'M.C. Ricklefs', 'Gadjah Mada University Press', 2018, '978-602-1234-09', 5, 3, 3, 'Sejarah Indonesia dari masa kolonial hingga era reformasi.', 'E1'),
('Laskar Pelangi', 'Andrea Hirata', 'Bentang Pustaka', 2015, '978-602-1234-10', 6, 4, 4, 'Novel inspiratif tentang perjuangan anak-anak Belitong dalam meraih pendidikan.', 'F1'),
('Bumi Manusia', 'Pramoedya Ananta Toer', 'Lentera Dipantara', 2016, '978-602-1234-11', 6, 3, 3, 'Novel sejarah karya Pramoedya, bagian pertama dari Tetralogi Buru.', 'F1'),
('Ensiklopedia Sains', 'DK Publishing', 'Erlangga', 2020, '978-602-1234-12', 7, 2, 2, 'Ensiklopedia sains lengkap dengan ilustrasi visual yang menarik.', 'G1');

-- =====================================================
-- Data Contoh Peminjaman (untuk siswa demo, user_id = 3)
-- =====================================================
INSERT INTO `peminjaman` (`user_id`, `buku_id`, `tanggal_pinjam`, `tanggal_kembali`, `tanggal_dikembalikan`, `status`) VALUES
(3, 10, '2026-02-20', '2026-03-06', NULL, 'dipinjam'),
(3, 3, '2026-02-15', '2026-03-01', '2026-02-28', 'dikembalikan'),
(3, 7, '2026-02-10', '2026-02-24', '2026-02-23', 'dikembalikan');

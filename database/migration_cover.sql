-- =====================================================
-- Migration: Tambah kolom cover pada tabel buku
-- Perpustakaan Digital MAN Kapuas
-- Jalankan ini jika kolom 'cover' belum ada
-- =====================================================

USE `perpustakaan_digital`;

-- Tambah kolom cover jika belum ada
ALTER TABLE `buku`
    ADD COLUMN IF NOT EXISTS `cover` VARCHAR(255) DEFAULT NULL AFTER `deskripsi`;

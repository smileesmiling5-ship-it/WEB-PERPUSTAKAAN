-- =====================================================
-- Migration: Tambah kolom foto_profil pada tabel users
-- Perpustakaan Digital MAN Kapuas
-- =====================================================

USE `perpustakaan_digital`;

-- Tambah kolom foto_profil jika belum ada
ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `foto_profil` VARCHAR(255) DEFAULT NULL AFTER `email`;

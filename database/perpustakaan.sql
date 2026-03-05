-- =====================================================
-- Database: Perpustakaan Digital MAN Kapuas
-- =====================================================

CREATE DATABASE IF NOT EXISTS `perpustakaan_digital` 
DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

USE `perpustakaan_digital`;

-- =====================================================
-- Tabel Users
-- =====================================================
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `nama` VARCHAR(100) NOT NULL,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `email` VARCHAR(100) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `role` ENUM('admin', 'petugas', 'siswa') NOT NULL DEFAULT 'siswa',
    `foto` VARCHAR(255) DEFAULT NULL,
    `status` ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- Data Default Users
-- =====================================================

-- Admin: admin / admin123
INSERT INTO `users` (`nama`, `username`, `email`, `password`, `role`) VALUES
('Administrator', 'admin', 'admin@mankapuas.sch.id', '$2y$10$xb33qijE.bdc3E/hzfVK/exBKbw5jEL61l7JN8AQLcyU5wRuhO0vm', 'admin');

-- Petugas: petugas / petugas123  
INSERT INTO `users` (`nama`, `username`, `email`, `password`, `role`) VALUES
('Petugas Perpustakaan', 'petugas', 'petugas@mankapuas.sch.id', '$2y$10$OR7UhfwSLW1iimJ0NXtPH.2YPgkIABBY6mfb9Q/keRAc9ov57G0KO', 'petugas');

-- Siswa: siswa / siswa123
INSERT INTO `users` (`nama`, `username`, `email`, `password`, `role`) VALUES
('Siswa Demo', 'siswa', 'siswa@mankapuas.sch.id', '$2y$10$iRyWfs/TGnrioThALe5ZhukNipPq6ZdJNE9Jxv3mOP/7q.kbxH.xO', 'siswa');

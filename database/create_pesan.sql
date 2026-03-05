-- =====================================================
-- Tabel Chat / Pesan
-- Sistem Informasi Perpustakaan Digital MAN Kapuas
-- =====================================================

USE `perpustakaan_digital`;

CREATE TABLE IF NOT EXISTS `pesan` (
    `id`          INT AUTO_INCREMENT PRIMARY KEY,
    `sender_id`   INT NOT NULL,
    `receiver_id` INT NOT NULL,
    `pesan`       TEXT NOT NULL,
    `dibaca`      TINYINT(1) DEFAULT 0,
    `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sender   (sender_id),
    INDEX idx_receiver (receiver_id),
    INDEX idx_pair     (sender_id, receiver_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

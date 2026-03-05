<?php
/**
 * API: Kembalikan Buku
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
checkRole('siswa');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: peminjaman.php");
    exit();
}

$userId = $_SESSION['user_id'];
$peminjamanId = (int) ($_POST['peminjaman_id'] ?? 0);

if ($peminjamanId <= 0) {
    $_SESSION['flash_error'] = 'Data peminjaman tidak valid!';
    header("Location: peminjaman.php");
    exit();
}

// Cek peminjaman milik user ini
$stmtCek = $conn->prepare("
    SELECT p.*, b.judul 
    FROM peminjaman p 
    JOIN buku b ON p.buku_id = b.id 
    WHERE p.id = ? AND p.user_id = ? AND p.status = 'dipinjam'
");
$stmtCek->bind_param("ii", $peminjamanId, $userId);
$stmtCek->execute();
$pinjaman = $stmtCek->get_result()->fetch_assoc();

if (!$pinjaman) {
    $_SESSION['flash_error'] = 'Peminjaman tidak ditemukan atau sudah dikembalikan!';
    header("Location: peminjaman.php");
    exit();
}

// Proses pengembalian
$tanggalDikembalikan = date('Y-m-d');
$isLate = strtotime($tanggalDikembalikan) > strtotime($pinjaman['tanggal_kembali']);
$status = 'dikembalikan';

// Hitung denda jika terlambat (Rp 1.000 per hari)
$denda = 0;
$hariTerlambat = 0;
if ($isLate) {
    $hariTerlambat = (int) ((strtotime($tanggalDikembalikan) - strtotime($pinjaman['tanggal_kembali'])) / 86400);
    $denda = $hariTerlambat * 1000;
}

$conn->begin_transaction();

try {
    // Update peminjaman
    $stmtUpdate = $conn->prepare("
        UPDATE peminjaman 
        SET status = ?, tanggal_dikembalikan = ?, denda = ? 
        WHERE id = ?
    ");
    $stmtUpdate->bind_param("ssdi", $status, $tanggalDikembalikan, $denda, $peminjamanId);
    $stmtUpdate->execute();

    // Tambah stok buku kembali
    $stmtStok = $conn->prepare("UPDATE buku SET jumlah_tersedia = jumlah_tersedia + 1 WHERE id = ?");
    $stmtStok->bind_param("i", $pinjaman['buku_id']);
    $stmtStok->execute();

    $conn->commit();

    $msg = 'Buku "' . $pinjaman['judul'] . '" berhasil dikembalikan!';
    if ($isLate) {
        $msg .= ' (Terlambat ' . $hariTerlambat . ' hari, denda: Rp ' . number_format($denda, 0, ',', '.') . ')';
    }
    $_SESSION['flash_success'] = $msg;
    header("Location: peminjaman.php");
    exit();
} catch (Exception $e) {
    $conn->rollback();
    $_SESSION['flash_error'] = 'Gagal mengembalikan buku. Silakan coba lagi.';
    header("Location: peminjaman.php");
    exit();
}
?>
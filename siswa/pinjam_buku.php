<?php
/**
 * API: Pinjam Buku
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
checkRole('siswa');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: katalog.php");
    exit();
}

$userId = $_SESSION['user_id'];
$bukuId = (int) ($_POST['buku_id'] ?? 0);
$durasi = (int) ($_POST['durasi'] ?? 7); // Default 7 hari

// Validasi durasi (3, 7, atau 14 hari)
$durasiValid = [3, 7, 14];
if (!in_array($durasi, $durasiValid)) {
    $durasi = 7;
}

// Validasi buku
if ($bukuId <= 0) {
    $_SESSION['flash_error'] = 'Buku tidak valid!';
    header("Location: katalog.php");
    exit();
}

// Cek apakah buku ada dan tersedia
$stmtBuku = $conn->prepare("SELECT id, judul, jumlah_tersedia FROM buku WHERE id = ?");
$stmtBuku->bind_param("i", $bukuId);
$stmtBuku->execute();
$buku = $stmtBuku->get_result()->fetch_assoc();

if (!$buku) {
    $_SESSION['flash_error'] = 'Buku tidak ditemukan!';
    header("Location: katalog.php");
    exit();
}

if ($buku['jumlah_tersedia'] <= 0) {
    $_SESSION['flash_error'] = 'Maaf, semua eksemplar buku "' . $buku['judul'] . '" sedang dipinjam.';
    header("Location: detail_buku.php?id=" . $bukuId);
    exit();
}

// Cek apakah siswa sudah meminjam buku ini
$stmtCek = $conn->prepare("SELECT id FROM peminjaman WHERE user_id = ? AND buku_id = ? AND status = 'dipinjam'");
$stmtCek->bind_param("ii", $userId, $bukuId);
$stmtCek->execute();
if ($stmtCek->get_result()->num_rows > 0) {
    $_SESSION['flash_error'] = 'Kamu sudah meminjam buku ini!';
    header("Location: detail_buku.php?id=" . $bukuId);
    exit();
}

// Cek batas maksimal peminjaman aktif (maks 3 buku)
$stmtMax = $conn->prepare("SELECT COUNT(*) as total FROM peminjaman WHERE user_id = ? AND status = 'dipinjam'");
$stmtMax->bind_param("i", $userId);
$stmtMax->execute();
$totalAktif = $stmtMax->get_result()->fetch_assoc()['total'];

if ($totalAktif >= 3) {
    $_SESSION['flash_error'] = 'Kamu sudah mencapai batas maksimal peminjaman (3 buku). Kembalikan buku terlebih dahulu.';
    header("Location: detail_buku.php?id=" . $bukuId);
    exit();
}

// Proses peminjaman (Booking)
$tanggalPinjam = date('Y-m-d');
$tanggalKembali = date('Y-m-d', strtotime("+$durasi days"));

$conn->begin_transaction();

try {
    // Insert peminjaman dengan status 'booking'
    $stmtInsert = $conn->prepare("
        INSERT INTO peminjaman (user_id, buku_id, tanggal_pinjam, tanggal_kembali, status) 
        VALUES (?, ?, ?, ?, 'booking')
    ");
    $stmtInsert->bind_param("iiss", $userId, $bukuId, $tanggalPinjam, $tanggalKembali);
    $stmtInsert->execute();

    // Kurangi stok buku
    $stmtUpdate = $conn->prepare("UPDATE buku SET jumlah_tersedia = jumlah_tersedia - 1 WHERE id = ? AND jumlah_tersedia > 0");
    $stmtUpdate->bind_param("i", $bukuId);
    $stmtUpdate->execute();

    $conn->commit();

    $_SESSION['flash_success'] = 'Berhasil mem-booking buku "' . $buku['judul'] . '"! Segera ambil buku di perpustakaan. Batas pengembalian: ' . date('d F Y', strtotime($tanggalKembali)) . '.';
    header("Location: peminjaman.php");
    exit();
} catch (Exception $e) {
    $conn->rollback();
    $_SESSION['flash_error'] = 'Gagal meminjam buku. Silakan coba lagi.';
    header("Location: detail_buku.php?id=" . $bukuId);
    exit();
}
?>
<?php
/**
 * API Proses Pengembalian via Barcode/Manual
 * Dipanggil via AJAX dari admin/pengembalian_scan.php
 */

require_once '../config.php';
// Cek level admin/petugas
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'petugas'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Akses ditolak.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Metode tidak diizinkan.']);
    exit;
}

$barcode = trim($_POST['barcode'] ?? '');

if (empty($barcode)) {
    echo json_encode(['success' => false, 'message' => 'Masukkan Barcode/ISBN buku terlebih dahulu.']);
    exit;
}

// 1. Cari buku berdasarkan ISBN atau ID
$stmtCekBuku = $conn->prepare("SELECT id, judul FROM buku WHERE isbn = ? OR id = ? LIMIT 1");
$stmtCekBuku->bind_param("ss", $barcode, $barcode);
$stmtCekBuku->execute();
$buku = $stmtCekBuku->get_result()->fetch_assoc();

if (!$buku) {
    echo json_encode(['success' => false, 'message' => 'Buku dengan Barcode/ISBN/Kode tersebut tidak ditemukan di database.']);
    exit;
}

// 2. Cek apakah ada peminjaman aktif untuk buku ini
$stmtPinjam = $conn->prepare("
    SELECT p.*, u.nama as peminjam_nama
    FROM peminjaman p
    JOIN users u ON p.user_id = u.id
    WHERE p.buku_id = ? AND p.status = 'dipinjam'
    ORDER BY p.tanggal_pinjam ASC LIMIT 1
");
$stmtPinjam->bind_param("i", $buku['id']);
$stmtPinjam->execute();
$pinjaman = $stmtPinjam->get_result()->fetch_assoc();

if (!$pinjaman) {
    echo json_encode(['success' => false, 'message' => 'Buku ini sedang tidak dipinjam oleh siapa pun (Status Stok bersedia).']);
    exit;
}

// 3. Hitung Denda Keterlambatan
$tanggalDikembalikan = date('Y-m-d');
$isLate = strtotime($tanggalDikembalikan) > strtotime($pinjaman['tanggal_kembali']);

$denda = 0;
$hariTerlambat = 0;
if ($isLate) {
    $hariTerlambat = (int) ((strtotime($tanggalDikembalikan) - strtotime($pinjaman['tanggal_kembali'])) / 86400);

    // Ambil nominal denda_per_hari dinamis dari tabel pengaturan
    $denda_per_hari = 1000; // Default
    $resDenda = $conn->query("SELECT nilai FROM pengaturan WHERE nama_pengaturan = 'denda_per_hari'");
    if ($resDenda && $resDenda->num_rows > 0) {
        $rowDenda = $resDenda->fetch_assoc();
        $denda_per_hari = (int) $rowDenda['nilai'];
    }

    $denda = $hariTerlambat * $denda_per_hari;
}

// 4. Proses Eksekusi Database (Return)
$conn->begin_transaction();
try {
    // A. Update status di tabel peminjaman
    $stmtUpdate = $conn->prepare("UPDATE peminjaman SET status = 'dikembalikan', tanggal_dikembalikan = ?, denda = ? WHERE id = ?");
    $stmtUpdate->bind_param("sdi", $tanggalDikembalikan, $denda, $pinjaman['id']);
    $stmtUpdate->execute();

    // B. Tambah/kembalikan stok di tabel buku
    $stmtStok = $conn->prepare("UPDATE buku SET jumlah_tersedia = jumlah_tersedia + 1 WHERE id = ?");
    $stmtStok->bind_param("i", $buku['id']);
    $stmtStok->execute();

    // C. (Opsional) Insert Notifikasi ke Peminjam
    $pesanNotif = "Terima Kasih! Buku *" . $buku['judul'] . "* telah divalidasi dan dikembalikan dengan status sukses.";
    if ($isLate) {
        $pesanNotif .= " (Anda terlambat " . $hariTerlambat . " hari. Catatan Denda: Rp " . number_format($denda, 0, ',', '.') . ")";
    }
    $judulNotif = "Pengembalian Buku Berhasil";
    $stmtNotif = $conn->prepare("INSERT INTO notifikasi_sistem (user_id, pesan, judul, tipe) VALUES (?, ?, ?, 'success')");
    $stmtNotif->bind_param("iss", $pinjaman['user_id'], $pesanNotif, $judulNotif);
    $stmtNotif->execute(); // non blocking fail safe

    $conn->commit();

    $responseMessage = 'Buku "' . htmlspecialchars($buku['judul']) . '" berhasil dikembalikan dari ' . htmlspecialchars($pinjaman['peminjam_nama']) . '.';
    if ($isLate) {
        $responseMessage .= '<br><strong style="color:#ef4444;">Terlambat ' . $hariTerlambat . ' hari! Denda Rp ' . number_format($denda, 0, ',', '.') . '</strong>';
    }

    echo json_encode([
        'success' => true,
        'message' => $responseMessage,
        'data' => [
            'judul' => htmlspecialchars($buku['judul']),
            'peminjam' => htmlspecialchars($pinjaman['peminjam_nama']),
            'terlambat' => $isLate ? $hariTerlambat : 0,
            'denda' => $denda
        ]
    ]);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan sistem saat memproses pengembalian.']);
}

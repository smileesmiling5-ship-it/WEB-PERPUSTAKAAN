<?php
/**
 * API Proses Peminjaman via Barcode
 * Dipanggil via AJAX dari admin/peminjaman_scan.php
 */

require_once '../config.php';
// Cek level admin/petugas saja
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
$user_id = (int) ($_POST['user_id'] ?? 0);

// Ambil max_hari_pinjam dari tabel pengaturan
$batas_hari_pinjam = 7; // Default fallback
$resConfig = $conn->query("SELECT nilai FROM pengaturan WHERE nama_pengaturan = 'max_hari_pinjam'");
if ($resConfig && $resConfig->num_rows > 0) {
    $rowConfig = $resConfig->fetch_assoc();
    $batas_hari_pinjam = (int) $rowConfig['nilai'];
}

// Gunakan durasi dari POST jika valid, atau batas max dari sistem
$durasi_req = (int) ($_POST['durasi_hari'] ?? $batas_hari_pinjam);
$durasi_hari = ($durasi_req > 0 && $durasi_req <= $batas_hari_pinjam) ? $durasi_req : $batas_hari_pinjam;

if (empty($barcode) || $user_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Data tidak lengkap. Pilih siswa dan masukkan barcode/ISBN.']);
    exit;
}

// 1. Cari buku berdasarkan ISBN atau ID
$stmtCekBuku = $conn->prepare("SELECT * FROM buku WHERE isbn = ? OR id = ? LIMIT 1");
$stmtCekBuku->bind_param("ss", $barcode, $barcode);
$stmtCekBuku->execute();
$buku = $stmtCekBuku->get_result()->fetch_assoc();

if (!$buku) {
    echo json_encode(['success' => false, 'message' => 'Buku dengan Barcode/ISBN tersebut tidak ditemukan.']);
    exit;
}

if ($buku['jumlah_tersedia'] <= 0) {
    echo json_encode(['success' => false, 'message' => 'Stok buku "' . htmlspecialchars($buku['judul']) . '" sedang kosong.']);
    exit;
}

// 2. Insert ke Peminjaman
$tanggal_pinjam = date('Y-m-d');
$tanggal_kembali = date('Y-m-d', strtotime("+$durasi_hari days"));

$conn->begin_transaction();
try {
    // Kurangi stok
    $stmtStok = $conn->prepare("UPDATE buku SET jumlah_tersedia = jumlah_tersedia - 1 WHERE id = ?");
    $stmtStok->bind_param("i", $buku['id']);
    $stmtStok->execute();

    // Insert pinjam
    $stmtPinjam = $conn->prepare("INSERT INTO peminjaman (user_id, buku_id, tanggal_pinjam, tanggal_kembali, status, denda) VALUES (?, ?, ?, ?, 'dipinjam', 0)");
    $stmtPinjam->bind_param("iiss", $user_id, $buku['id'], $tanggal_pinjam, $tanggal_kembali);
    $stmtPinjam->execute();

    // Insert Notifikasi
    $pesanNotif = "Anda baru saja meminjam buku berjudul *" . $buku['judul'] . "*. Harap dikembalikan selambat-lambatnya tanggal " . date('d M Y', strtotime($tanggal_kembali)) . ".";
    $judulNotif = "Peminjaman Buku Berhasil";
    $stmtNotif = $conn->prepare("INSERT INTO notifikasi_sistem (user_id, pesan, judul, tipe) VALUES (?, ?, ?, 'info')");
    $stmtNotif->bind_param("iss", $user_id, $pesanNotif, $judulNotif);
    if (!$stmtNotif->execute()) {
        // Abaikan jika notif error agar pinjam tetap jalan
    }

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Berhasil meminjam buku "' . htmlspecialchars($buku['judul']) . '"',
        'data' => [
            'judul' => htmlspecialchars($buku['judul']),
            'tanggal_kembali' => date('d M Y', strtotime($tanggal_kembali))
        ]
    ]);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan sistem saat memproses peminjaman.']);
}

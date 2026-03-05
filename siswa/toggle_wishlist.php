<?php
/**
 * Toggle Wishlist (Simpan/Hapus Buku dari Keranjang)
 * AJAX Endpoint - Siswa
 */

require_once '../config.php';

// Memastikan respons dalam format JSON
header('Content-Type: application/json');

// Memastikan user yang login adalah siswa
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'siswa') {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak. Tidak ada sesi valid.']);
    exit;
}

$userId = $_SESSION['user_id'];

// Hanya menerima request POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Metode tidak diizinkan.']);
    exit;
}

// Ambil input JSON
$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['buku_id'])) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'ID buku tidak ditemukan.']);
    exit;
}

$bukuId = (int) $input['buku_id'];

try {
    // Validasi apakah buku memang ada di database
    $stmtCekBuku = $conn->prepare("SELECT id FROM buku WHERE id = ?");
    $stmtCekBuku->bind_param("i", $bukuId);
    $stmtCekBuku->execute();
    if ($stmtCekBuku->get_result()->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Buku tidak ditemukan di sistem.']);
        exit;
    }

    // Cek apakah buku sudah ada di wishlist user ini
    $stmtCekWishlist = $conn->prepare("SELECT id FROM wishlist WHERE user_id = ? AND buku_id = ?");
    $stmtCekWishlist->bind_param("ii", $userId, $bukuId);
    $stmtCekWishlist->execute();
    $result = $stmtCekWishlist->get_result();

    if ($result->num_rows > 0) {
        // Jika sudah ada -> Hapus (Unsaved/Remove)
        $stmtDelete = $conn->prepare("DELETE FROM wishlist WHERE user_id = ? AND buku_id = ?");
        $stmtDelete->bind_param("ii", $userId, $bukuId);
        $stmtDelete->execute();

        echo json_encode([
            'status' => 'success',
            'action' => 'removed',
            'message' => 'Buku dihapus dari keranjang.'
        ]);
    } else {
        // Jika belum ada -> Tambahkan (Saved/Insert)
        $stmtInsert = $conn->prepare("INSERT INTO wishlist (user_id, buku_id) VALUES (?, ?)");
        $stmtInsert->bind_param("ii", $userId, $bukuId);
        $stmtInsert->execute();

        echo json_encode([
            'status' => 'success',
            'action' => 'added',
            'message' => 'Buku ditambahkan ke keranjang.'
        ]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Terjadi kesalahan server: ' . $e->getMessage()
    ]);
}
?>
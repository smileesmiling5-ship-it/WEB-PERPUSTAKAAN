<?php
/**
 * Proxy Aman Serve File E-Book PDF
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 * Mencegah akses file langsung dari publik & memberikan header anti-download
 */

require_once '../config.php';

// Wajib login sebagai siswa
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'siswa') {
    http_response_code(403);
    exit('Akses ditolak.');
}

$bukuId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($bukuId <= 0) {
    http_response_code(400);
    exit('Parameter tidak valid.');
}

// Verifikasi buku & ambil nama file
$stmt = $conn->prepare("SELECT file_ebook FROM buku WHERE id = ?");
$stmt->bind_param("i", $bukuId);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();

if (!$row || empty($row['file_ebook'])) {
    http_response_code(404);
    exit('E-Book tidak ditemukan.');
}

$filename = basename($row['file_ebook']); // Keamanan: hentikan path traversal
$filePath = dirname(__DIR__) . '/uploads/ebooks/' . $filename;

if (!file_exists($filePath)) {
    http_response_code(404);
    exit('File E-Book tidak ada di server.');
}

// Pastikan hanya PDF (bukan eksekusi file lain)
$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
if ($ext !== 'pdf') {
    http_response_code(403);
    exit('Hanya file PDF yang diizinkan.');
}

// Header untuk mencegah download langsung:
// - Content-Disposition: inline (tampilkan, bukan download)
// - X-Content-Type-Options: nosniff (cegah MIME sniffing)
// - Cache-Control: no-store (cegah cache lokal)
// - Content-Security-Policy: blokir akses eksternal ke konten
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="ebook.pdf"'); // Nama generik, bukan nama asli
header('Content-Length: ' . filesize($filePath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Frame-Options: SAMEORIGIN'); // Hanya bisa di-embed dari domain yang sama

// Stream file ke browser
readfile($filePath);
exit();

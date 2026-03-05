<?php
/**
 * Stream PDF securely for E-Reader
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
checkRole('siswa');

$userId = $_SESSION['user_id'];
$peminjamanId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($peminjamanId <= 0) {
    http_response_code(400);
    die("ID Invalid");
}

$stmt = $conn->prepare("
    SELECT p.status, b.file_ebook 
    FROM peminjaman p
    JOIN buku b ON p.buku_id = b.id
    WHERE p.id = ? AND p.user_id = ?
");
$stmt->bind_param("ii", $peminjamanId, $userId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    http_response_code(403);
    die("Forbidden");
}

$data = $result->fetch_assoc();

if ($data['status'] !== 'dipinjam') {
    http_response_code(403);
    die("Forbidden");
}

$filepath = '../uploads/ebooks/' . $data['file_ebook'];

if (!file_exists($filepath)) {
    http_response_code(404);
    die("Not Found");
}

// Stream the PDF back to the browser so PDF.js can read it natively
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . basename($filepath) . '"');
header('Content-Transfer-Encoding: binary');
header('Accept-Ranges: bytes');
header('Content-Length: ' . filesize($filepath));

// Read the file and send to output buffer
readfile($filepath);
exit;
?>
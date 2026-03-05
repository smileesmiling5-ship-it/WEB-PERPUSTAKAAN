<?php
/**
 * API Ping Membaca
 * Menerima sinyal dari siswa yang sedang membaca E-Book untuk mencatat waktu aktif terakhir.
 */

require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'siswa') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method Not Allowed']);
    exit;
}

$bukuId = isset($_POST['buku_id']) ? (int) $_POST['buku_id'] : 0;
$userId = $_SESSION['user_id'];

if ($bukuId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid book ID']);
    exit;
}

$action = $_POST['action'] ?? 'ping';

// Cek apakah sudah ada log membaca untuk user & buku ini dalam 1 hari terakhir (biar tidak tumpuk log)
// Batas "sesi" kita asumsikan jika waktu terakhir aktif lebih dari 2 jam lalu, maka dianggap sesi baru.
$stmtCek = $conn->prepare("
    SELECT id, waktu_terakhir_aktif 
    FROM log_membaca 
    WHERE user_id = ? AND buku_id = ? 
    ORDER BY waktu_terakhir_aktif DESC 
    LIMIT 1
");
$stmtCek->bind_param("ii", $userId, $bukuId);
$stmtCek->execute();
$log = $stmtCek->get_result()->fetch_assoc();

if ($log) {
    if ($action === 'stop') {
        // Jika stop membaca (keluar halaman), mundurkan waktu aktif agar langsung lenyap dari daftar 'Aktif'
        $stmtUpd = $conn->prepare("UPDATE log_membaca SET waktu_terakhir_aktif = DATE_SUB(NOW(), INTERVAL 10 MINUTE) WHERE id = ?");
        $stmtUpd->bind_param("i", $log['id']);
        $stmtUpd->execute();

        echo json_encode(['success' => true, 'action' => 'stopped']);
        exit;
    }

    $lastActiveTime = strtotime($log['waktu_terakhir_aktif']);
    $now = time();
    $diffMinutes = ($now - $lastActiveTime) / 60;

    // Jika masih dalam sesi baca yang sama (< 2 jam sejak aktif terakhir), update saja
    if ($diffMinutes < 120) {
        $stmtUpd = $conn->prepare("UPDATE log_membaca SET waktu_terakhir_aktif = NOW() WHERE id = ?");
        $stmtUpd->bind_param("i", $log['id']);
        $stmtUpd->execute();

        echo json_encode(['success' => true, 'action' => 'updated']);
        exit;
    }
}

if ($action === 'stop') {
    echo json_encode(['success' => true, 'action' => 'skipped_stop']);
    exit;
}

// Jika belum ada log atau sesi sudah terlalu lama, buat log baru
$stmtIns = $conn->prepare("INSERT INTO log_membaca (user_id, buku_id, waktu_mulai, waktu_terakhir_aktif) VALUES (?, ?, NOW(), NOW())");
$stmtIns->bind_param("ii", $userId, $bukuId);

if ($stmtIns->execute()) {
    echo json_encode(['success' => true, 'action' => 'inserted']);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error']);
}

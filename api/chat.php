<?php
/**
 * Chat API — kirim & ambil pesan
 * Supports: send, fetch, mark_read, online_staff
 */

require_once '../config.php';

if (!isLoggedIn()) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

header('Content-Type: application/json');
$conn->query("
    CREATE TABLE IF NOT EXISTS `pesan` (
        `id`          INT AUTO_INCREMENT PRIMARY KEY,
        `sender_id`   INT NOT NULL,
        `receiver_id` INT NOT NULL,
        `pesan`       TEXT NOT NULL,
        `dibaca`      TINYINT(1) DEFAULT 0,
        `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_sender   (sender_id),
        INDEX idx_receiver (receiver_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$myId = (int) $_SESSION['user_id'];
$myRole = $_SESSION['role'];

// ---- Send message ----
if ($action === 'send') {
    $receiverId = (int) ($_POST['receiver_id'] ?? 0);
    $pesan = trim($_POST['pesan'] ?? '');

    if (!$receiverId || $pesan === '') {
        echo json_encode(['success' => false, 'error' => 'Invalid data']);
        exit();
    }

    $stmt = $conn->prepare("INSERT INTO pesan (sender_id, receiver_id, pesan) VALUES (?,?,?)");
    $stmt->bind_param("iis", $myId, $receiverId, $pesan);
    if ($stmt->execute()) {
        echo json_encode([
            'success' => true,
            'id' => $conn->insert_id,
            'created_at' => date('H:i'),
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => 'DB error']);
    }
    exit();
}

// ---- Fetch messages between two users ----
if ($action === 'fetch') {
    $otherId = (int) ($_GET['other_id'] ?? 0);
    $afterId = (int) ($_GET['after_id'] ?? 0);

    if (!$otherId) {
        echo json_encode([]);
        exit();
    }

    // Mark as read
    $markRead = $conn->prepare("UPDATE pesan SET dibaca=1 WHERE receiver_id=? AND sender_id=? AND dibaca=0");
    $markRead->bind_param("ii", $myId, $otherId);
    $markRead->execute();

    $stmt = $conn->prepare("
        SELECT p.id, p.sender_id, p.pesan,
               DATE_FORMAT(p.created_at,'%H:%i') AS waktu,
               DATE_FORMAT(p.created_at,'%d %b %Y') AS tanggal,
               u.nama AS sender_nama
        FROM pesan p
        JOIN users u ON p.sender_id = u.id
        WHERE ((p.sender_id=? AND p.receiver_id=?) OR (p.sender_id=? AND p.receiver_id=?))
          AND p.id > ?
        ORDER BY p.id ASC
        LIMIT 100
    ");
    $stmt->bind_param("iiiii", $myId, $otherId, $otherId, $myId, $afterId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode($rows);
    exit();
}

// ---- Get all messages (for admin/petugas inbox) ----
if ($action === 'fetch_all') {
    $afterId = (int) ($_GET['after_id'] ?? 0);

    $stmt = $conn->prepare("
        SELECT p.id, p.sender_id, p.receiver_id, p.pesan, p.dibaca,
               DATE_FORMAT(p.created_at,'%H:%i') AS waktu,
               DATE_FORMAT(p.created_at,'%d %b %Y') AS tanggal,
               us.nama AS sender_nama, us.role AS sender_role,
               ur.nama AS receiver_nama
        FROM pesan p
        JOIN users us ON p.sender_id  = us.id
        JOIN users ur ON p.receiver_id = ur.id
        WHERE (p.sender_id=? OR p.receiver_id=?) AND p.id > ?
        ORDER BY p.id ASC LIMIT 200
    ");
    $stmt->bind_param("iii", $myId, $myId, $afterId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode($rows);
    exit();
}

// ---- List of conversations (for admin/petugas) ----
if ($action === 'conversations') {
    $stmt = $conn->prepare("
        SELECT
            u.id, u.nama, u.role,
            (SELECT pesan FROM pesan
             WHERE (sender_id=u.id AND receiver_id=?) OR (sender_id=? AND receiver_id=u.id)
             ORDER BY id DESC LIMIT 1) AS last_msg,
            (SELECT DATE_FORMAT(created_at,'%H:%i') FROM pesan
             WHERE (sender_id=u.id AND receiver_id=?) OR (sender_id=? AND receiver_id=u.id)
             ORDER BY id DESC LIMIT 1) AS last_time,
            (SELECT COUNT(*) FROM pesan
             WHERE sender_id=u.id AND receiver_id=? AND dibaca=0) AS unread
        FROM users u
        WHERE u.role='siswa'
          AND EXISTS (
              SELECT 1 FROM pesan
              WHERE (sender_id=u.id AND receiver_id=?) OR (sender_id=? AND receiver_id=u.id)
          )
        ORDER BY last_time DESC
    ");
    $stmt->bind_param("iiiiiii", $myId, $myId, $myId, $myId, $myId, $myId, $myId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode($rows);
    exit();
}

// ---- Get unread count ----
if ($action === 'unread_count') {
    $stmt = $conn->prepare("SELECT COUNT(*) as c FROM pesan WHERE receiver_id=? AND dibaca=0");
    $stmt->bind_param("i", $myId);
    $stmt->execute();
    $c = $stmt->get_result()->fetch_assoc()['c'];
    echo json_encode(['count' => (int) $c]);
    exit();
}

// ---- List available staff (for siswa) ----
if ($action === 'staff_list') {
    $stmt = $conn->prepare("
        SELECT u.id, u.nama, u.role,
            (SELECT pesan FROM pesan
             WHERE (sender_id=u.id AND receiver_id=?) OR (sender_id=? AND receiver_id=u.id)
             ORDER BY id DESC LIMIT 1) AS last_msg,
            (SELECT COUNT(*) FROM pesan
             WHERE sender_id=u.id AND receiver_id=? AND dibaca=0) AS unread
        FROM users u WHERE u.role IN ('admin','petugas') AND u.status='aktif'
        ORDER BY u.role, u.nama
    ");
    $stmt->bind_param("iii", $myId, $myId, $myId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode($rows);
    exit();
}

echo json_encode(['error' => 'Unknown action']);

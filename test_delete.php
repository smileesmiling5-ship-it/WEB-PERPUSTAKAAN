<?php
require 'config.php';
echo "=== Test Hapus Siswa ===\n";

// Cek siswa yang ada
$stmt = $conn->prepare("SELECT id, nama, role FROM users WHERE role = 'siswa' LIMIT 3");
$stmt->execute();
$res = $stmt->get_result();
echo "Siswa yang ada:\n";
while ($r = $res->fetch_assoc()) {
    echo "  ID: " . $r['id'] . " - " . $r['nama'] . "\n";
}

echo "\n=== Test Hapus Buku ===\n";
$stmt2 = $conn->prepare("SELECT id, judul FROM buku LIMIT 3");
$stmt2->execute();
$res2 = $stmt2->get_result();
echo "Buku yang ada:\n";
while ($r2 = $res2->fetch_assoc()) {
    echo "  ID: " . $r2['id'] . " - " . $r2['judul'] . "\n";
}

echo "\n=== Cek Error MySQL ===\n";
echo "MySQL error (hapus buku test): ";
$stmtTest = $conn->prepare("DELETE FROM buku WHERE id = 99999");
$stmtTest->execute();
echo $conn->error ?: "tidak ada error\n";

echo "\n=== Cek Error MySQL (user) ===\n";
$stmtTest2 = $conn->prepare("DELETE FROM users WHERE id = 99999 AND role = 'siswa'");
$stmtTest2->execute();
echo ($conn->error ?: "tidak ada error") . "\n";

echo "\nDone.\n";

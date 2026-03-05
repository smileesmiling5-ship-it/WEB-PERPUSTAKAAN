<?php
require 'config.php';
$jsonData = '[{"Nama":"Budi Santoso","Username":"budis","Email":"budi@man-kps.sch.id","Password":"123456"},{"Nama":"Siti Aminah","Username":"sitia","Email":"siti@man-kps.sch.id","Password":"123456"}]';

$rows = json_decode($jsonData, true);
$sukses = 0;
$gagal = 0;
$stmtCek = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
$stmtInsert = $conn->prepare("INSERT INTO users (nama, username, email, password, role, status) VALUES (?, ?, ?, ?, 'siswa', 'aktif')");

foreach ($rows as $r) {
    echo "Processing: " . $r['Nama'] . "\n";
    $rnama = trim($r['Nama'] ?? '');
    $ruser = trim($r['Username'] ?? '');
    $remail = trim($r['Email'] ?? '');
    $rpass = trim($r['Password'] ?? '');

    $stmtCek->bind_param("ss", $ruser, $remail);
    $stmtCek->execute();
    if ($stmtCek->get_result()->num_rows > 0) {
        $gagal++;
        continue;
    }

    $hash = password_hash($rpass, PASSWORD_DEFAULT);
    $stmtInsert->bind_param("ssss", $rnama, $ruser, $remail, $hash);
    if ($stmtInsert->execute()) {
        $sukses++;
    } else {
        $gagal++;
    }
}
echo "Sukses: $sukses, Gagal: $gagal\n";
?>
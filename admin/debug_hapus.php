<?php
require_once '../config.php';
checkRole('admin');

$log = [];

// Cek semua buku
$result = $conn->query("SELECT id, judul FROM buku ORDER BY id LIMIT 20");
$bukus = [];
while ($r = $result->fetch_assoc())
    $bukus[] = $r;

// Jika ada request hapus
$hapusId = isset($_GET['hapus_id']) ? (int) $_GET['hapus_id'] : 0;
if ($hapusId > 0) {
    // Step 1: cek buku ada?
    $cek = $conn->query("SELECT id, judul FROM buku WHERE id = $hapusId");
    if ($cek->num_rows == 0) {
        $log[] = "❌ Buku ID=$hapusId tidak ditemukan!";
    } else {
        $b = $cek->fetch_assoc();
        $log[] = "✅ Buku ditemukan: {$b['judul']}";

        // Step 2: cek peminjaman terkait
        $cekPeminj = $conn->query("SELECT COUNT(*) as total FROM peminjaman WHERE buku_id = $hapusId");
        $totalPeminj = $cekPeminj->fetch_assoc()['total'];
        $log[] = "ℹ️ Data peminjaman terkait: $totalPeminj baris";

        // Step 3: hapus peminjaman dulu
        $delPeminj = $conn->query("DELETE FROM peminjaman WHERE buku_id = $hapusId");
        if ($delPeminj) {
            $log[] = "✅ Peminjaman terkait berhasil dihapus ({$conn->affected_rows} baris)";
        } else {
            $log[] = "❌ Gagal hapus peminjaman: " . $conn->error;
        }

        // Step 4: hapus buku
        $delBuku = $conn->query("DELETE FROM buku WHERE id = $hapusId");
        if ($delBuku) {
            $log[] = "✅ Buku berhasil dihapus!";
        } else {
            $log[] = "❌ Gagal hapus buku: " . $conn->error;
        }
    }

    // Refresh daftar buku
    $result2 = $conn->query("SELECT id, judul FROM buku ORDER BY id LIMIT 20");
    $bukus = [];
    while ($r = $result2->fetch_assoc())
        $bukus[] = $r;
}
?>
<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>Debug Hapus Buku</title>
    <style>
        body {
            font-family: monospace;
            padding: 20px;
            background: #111;
            color: #fff;
        }

        .log {
            background: #222;
            padding: 12px;
            margin: 12px 0;
            border-radius: 6px;
        }

        a {
            color: #4af;
        }
    </style>
</head>

<body>
    <h2>🔧 Debug Hapus Buku</h2>
    <p><a href="buku.php">← Kembali ke Kelola Buku</a></p>

    <?php if (!empty($log)): ?>
        <div class="log">
            <b>Log Proses:</b><br>
            <?php foreach ($log as $l)
                echo htmlspecialchars($l) . "<br>"; ?>
        </div>
    <?php endif; ?>

    <h3>Daftar Buku (klik untuk test hapus):</h3>
    <?php foreach ($bukus as $b): ?>
        <p>ID=
            <?= $b['id'] ?>:
            <?= htmlspecialchars($b['judul']) ?>
            | <a href="?hapus_id=<?= $b['id'] ?>" onclick="return confirm('Hapus buku ini?')">🗑️ Test Hapus</a>
        </p>
    <?php endforeach; ?>

    <?php if (empty($bukus)): ?>
        <p>Tidak ada buku tersisa.</p>
    <?php endif; ?>

    <hr>
    <p>MySQL Version:
        <?= $conn->server_version ?> | DB:
        <?= DB_NAME ?>
    </p>
</body>

</html>
<?php
/**
 * Dashboard Petugas
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
checkRole('petugas');

// Hitung statistik
$totalBuku = $conn->query("SELECT COUNT(*) as total FROM buku")->fetch_assoc()['total'] ?? 0;

$stmtActive = $conn->query("SELECT COUNT(*) as total FROM peminjaman WHERE status = 'dipinjam'");
$peminjamanAktif = $stmtActive->fetch_assoc()['total'] ?? 0;

$stmtReturn = $conn->query("SELECT COUNT(*) as total FROM peminjaman WHERE status = 'dikembalikan' AND DATE(tanggal_kembali) = CURDATE()");
$pengembalianHariIni = $stmtReturn->fetch_assoc()['total'] ?? 0;

// Aktivitas Terbaru
$aktivitasTerbaru = $conn->query("
    SELECT p.*, b.judul, u.nama 
    FROM peminjaman p 
    JOIN buku b ON p.buku_id = b.id 
    JOIN users u ON p.user_id = u.id 
    ORDER BY p.id DESC 
    LIMIT 5
");
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Petugas — Perpustakaan Digital MAN Kapuas</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Poppins:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
</head>

<body>
    <nav class="topbar">
        <div class="topbar-brand">
            <div class="topbar-logo"><img src="../assets/images/logo.png" alt="Logo MAN Kapuas" style="width:100%;height:100%;object-fit:contain;border-radius:50%;"></div>
            <div class="topbar-title">Perpustakaan <span>Digital</span></div>
        </div>
        <div class="topbar-right">
            <div class="topbar-user">
                <div class="user-info">
                    <div class="user-name">
                        <?= htmlspecialchars($_SESSION['nama']) ?>
                    </div>
                    <div class="user-role">
                        <?= htmlspecialchars($_SESSION['role']) ?>
                    </div>
                </div>
                <?php
                $pgAvatar = $_SESSION['foto_profil'] ?? null;
                $pgHasAvatar = $pgAvatar && file_exists(dirname(__DIR__) . '/uploads/avatars/' . $pgAvatar);
                ?>
                <div class="user-avatar" style="<?= $pgHasAvatar ? 'padding:0; overflow:hidden;' : '' ?>">
                    <?php if ($pgHasAvatar): ?>
                        <img src="../uploads/avatars/<?= htmlspecialchars($pgAvatar) ?>" alt=""
                            style="width:100%; height:100%; object-fit:cover; border-radius:50%;">
                    <?php else: ?>
                        <?= strtoupper(substr($_SESSION['nama'], 0, 1)) ?>
                    <?php endif; ?>
                </div>
            </div>
            <a href="profil.php" style="display:inline-flex; align-items:center; gap:6px; padding:8px 14px; border-radius:var(--radius-sm);
                       background:transparent; border:1px solid var(--glass-border); color:var(--text-primary);
                       text-decoration:none; font-size:13px; font-weight:500; transition:all .2s;"
                onmouseover="this.style.background='var(--glass)'" onmouseout="this.style.background='transparent'">
                <span class="material-icons-outlined" style="font-size:18px;">manage_accounts</span>
                Profil
            </a>
            <a href="../logout.php" class="btn-logout">
                <span class="material-icons-outlined" style="font-size:18px;">logout</span>
                Logout
            </a>
        </div>
    </nav>

    <!-- Dashboard Content -->
    <div class="dashboard-content">
        <div class="welcome-section">
            <h1 class="welcome-greeting">Selamat Datang, <span>
                    <?= htmlspecialchars($_SESSION['nama']) ?>
                </span></h1>
            <p class="welcome-subtitle">Panel Petugas — Kelola peminjaman & pengembalian buku</p>
        </div>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon books"><span class="material-icons-outlined">menu_book</span></div>
                <div class="stat-info">
                    <h3><?= $totalBuku ?></h3>
                    <p>Total Buku</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon borrow"><span class="material-icons-outlined">shopping_cart</span></div>
                <div class="stat-info">
                    <h3><?= $peminjamanAktif ?></h3>
                    <p>Peminjaman Aktif</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon return"><span class="material-icons-outlined">assignment_return</span></div>
                <div class="stat-info">
                    <h3><?= $pengembalianHariIni ?></h3>
                    <p>Pengembalian Hari Ini</p>
                </div>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="section-card">
            <div class="section-header">
                <h2 class="section-title">
                    <span class="material-icons-outlined">history</span>
                    Transaksi Terbaru
                </h2>
            </div>
            <?php if ($aktivitasTerbaru && $aktivitasTerbaru->num_rows > 0): ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Peminjam</th>
                                <th>Buku</th>
                                <th>Tgl Pinjam</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($row = $aktivitasTerbaru->fetch_assoc()): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['nama']) ?></td>
                                    <td><?= htmlspecialchars($row['judul']) ?></td>
                                    <td><?= date('d/m/Y', strtotime($row['tanggal_pinjam'])) ?></td>
                                    <td>
                                        <span
                                            class="status-badge <?= $row['status'] === 'dipinjam' ? 'dipinjam' : 'dikembalikan' ?>">
                                            <span class="status-dot"></span>
                                            <?= $row['status'] === 'dipinjam' ? 'Dipinjam' : 'Dikembalikan' ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <span class="material-icons-outlined">inbox</span>
                    <p>Belum ada transaksi terbaru.</p>
                    <p style="margin-top:8px;font-size:12px;color:var(--text-muted);">Transaksi peminjaman & pengembalian
                        akan ditampilkan di sini.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>

</html>
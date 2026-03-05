<?php
/**
 * Log Aktivitas Membaca
 * Sistem Informasi Perpustakaan Digital MAN Kapuas (Admin)
 * Menampilkan siswa yang saat ini sedang membaca e-book secara realtime.
 */

require_once '../config.php';
checkRole('admin');

$pageTitle = 'Aktivitas Membaca';

// Hapus log yang sudah lebih dari 1 hari supaya tabel tidak bengkak
$conn->query("DELETE FROM log_membaca WHERE waktu_terakhir_aktif < DATE_SUB(NOW(), INTERVAL 1 DAY)");

// Ambil data siswa yang sedang membaca (Ping terakhir dalam 5 menit terakhir)
$queryAktif = "
    SELECT l.*, u.nama, u.email, u.foto_profil, b.judul, b.cover
    FROM log_membaca l
    JOIN users u ON l.user_id = u.id
    JOIN buku b ON l.buku_id = b.id
    WHERE l.waktu_terakhir_aktif >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)
    ORDER BY l.waktu_terakhir_aktif DESC
";
$resAktif = $conn->query($queryAktif);
$jumlahAktif = $resAktif->num_rows;

// Ambil data historis (Pernah membaca hari ini, offline lebih dari 5 menit)
$querySelesai = "
    SELECT l.*, u.nama, u.email, u.foto_profil, b.judul, b.cover, 
           TIMESTAMPDIFF(MINUTE, l.waktu_mulai, l.waktu_terakhir_aktif) as durasi
    FROM log_membaca l
    JOIN users u ON l.user_id = u.id
    JOIN buku b ON l.buku_id = b.id
    WHERE l.waktu_terakhir_aktif < DATE_SUB(NOW(), INTERVAL 5 MINUTE)
    ORDER BY l.waktu_terakhir_aktif DESC
    LIMIT 20
";
$resSelesai = $conn->query($querySelesai);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?= $pageTitle ?> — Perpustakaan Digital Admin
    </title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .page-header {
            margin-bottom: 24px;
        }

        .refresh-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
        }

        .refresh-btn:hover {
            box-shadow: 0 4px 15px rgba(20, 184, 166, 0.3);
            transform: translateY(-1px);
        }

        .user-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--glass-border);
            border-radius: 12px;
            padding: 16px;
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 12px;
            transition: all 0.2s;
        }

        .user-card:hover {
            background: rgba(255, 255, 255, 0.06);
            border-color: rgba(20, 184, 166, 0.3);
        }

        .u-avatar {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            background: var(--surface);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            font-weight: 600;
            color: var(--primary-light);
            overflow: hidden;
            flex-shrink: 0;
            border: 2px solid rgba(20, 184, 166, 0.2);
        }

        .u-info {
            flex: 1;
        }

        .u-name {
            font-size: 15px;
            font-weight: 600;
        }

        .u-book {
            font-size: 13px;
            color: var(--primary-light);
            margin-top: 4px;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .u-time {
            font-size: 11px;
            color: var(--text-muted);
            margin-top: 4px;
        }

        .u-status {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }

        .status-active {
            background: rgba(34, 197, 94, 0.1);
            color: #4ade80;
            border: 1px solid rgba(34, 197, 94, 0.2);
        }

        .status-online-dot {
            width: 8px;
            height: 8px;
            background: #4ade80;
            border-radius: 50%;
            box-shadow: 0 0 8px #4ade80;
            animation: pulse 1.5s infinite;
        }

        .status-offline {
            background: rgba(255, 255, 255, 0.05);
            color: var(--text-muted);
            border: 1px solid var(--glass-border);
        }

        @keyframes pulse {
            0% {
                transform: scale(0.95);
                box-shadow: 0 0 0 0 rgba(74, 222, 128, 0.7);
            }

            70% {
                transform: scale(1);
                box-shadow: 0 0 0 6px rgba(74, 222, 128, 0);
            }

            100% {
                transform: scale(0.95);
                box-shadow: 0 0 0 0 rgba(74, 222, 128, 0);
            }
        }
    </style>
</head>

<body class="has-sidebar">
    <?php include 'sidebar.php'; ?>

    <nav class="topbar">
        <button class="menu-toggle" onclick="toggleAdminSidebar()">
            <span class="material-icons-outlined">menu</span>
        </button>
        <div class="topbar-brand">
            <div class="topbar-logo"><img src="../assets/images/logo.png" alt="Logo"
                    style="width:100%; height:100%; object-fit:contain; border-radius:50%;"></div>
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
            </div>
        </div>
    </nav>

    <div class="dashboard-content">
        <div class="page-header" style="display:flex; justify-content:space-between; align-items:center;">
            <div>
                <h1 style="font-size: 24px; font-weight: 700; display:flex; align-items:center; gap:8px;">
                    <span class="material-icons-outlined" style="color:var(--primary-light);">visibility</span>
                    Pemantauan Aktivitas Membaca
                </h1>
                <p style="color: var(--text-muted); font-size: 14px;">Log realtime siswa yang sedang membaca E-Book pada
                    radius 5 menit terakhir.</p>
            </div>
            <button onclick="window.location.reload();" class="refresh-btn">
                <span class="material-icons-outlined" style="font-size:16px;">refresh</span> Refresh Data
            </button>
        </div>

        <div style="display:grid; grid-template-columns:1fr; gap:24px;">

            <!-- Sedang Online -->
            <div class="section-card" style="padding: 24px; border: 1px solid rgba(20, 184, 166, 0.2);">
                <h2 style="font-size: 16px; margin-bottom: 16px; display:flex; align-items:center; gap:8px;">
                    <div class="status-online-dot"></div>
                    Sedang Membaca (Online) -
                    <?= $jumlahAktif ?> Siswa
                </h2>

                <?php if ($jumlahAktif > 0): ?>
                    <?php while ($row = $resAktif->fetch_assoc()): ?>
                        <div class="user-card">
                            <div class="u-avatar">
                                <?php if ($row['foto_profil'] && file_exists('../uploads/avatars/' . $row['foto_profil'])): ?>
                                    <img src="../uploads/avatars/<?= $row['foto_profil'] ?>"
                                        style="width:100%; height:100%; object-fit:cover;">
                                <?php else: ?>
                                    <?= strtoupper(substr($row['nama'], 0, 1)) ?>
                                <?php endif; ?>
                            </div>
                            <div class="u-info">
                                <div class="u-name">
                                    <?= htmlspecialchars($row['nama']) ?>
                                </div>
                                <div class="u-book">
                                    <span class="material-icons-outlined" style="font-size:14px;">auto_stories</span>
                                    <?= htmlspecialchars($row['judul']) ?>
                                </div>
                                <div class="u-time">Mulai:
                                    <?= date('H:i, d M Y', strtotime($row['waktu_mulai'])) ?>
                                </div>
                            </div>
                            <div class="u-status status-active">
                                <span class="material-icons-outlined" style="font-size:14px;">radio_button_checked</span> Aktif
                                Membaca
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div style="text-align:center; padding: 40px 0; color:var(--text-muted);">
                        <span class="material-icons-outlined" style="font-size:48px; opacity:0.3;">snooze</span>
                        <p style="margin-top:12px;">Saat ini tidak ada siswa yang sedang membaca E-Book.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Historis Hari Ini -->
            <div class="section-card" style="padding: 24px;">
                <h2 style="font-size: 16px; margin-bottom: 16px; color:var(--text-muted);">Aktivitas Terakhir (Offline)
                </h2>

                <?php if ($resSelesai->num_rows > 0): ?>
                    <?php while ($row = $resSelesai->fetch_assoc()): ?>
                        <div class="user-card" style="opacity:0.7;">
                            <div class="u-avatar" style="border-color:var(--glass-border); color:var(--text-muted);">
                                <?php if ($row['foto_profil'] && file_exists('../uploads/avatars/' . $row['foto_profil'])): ?>
                                    <img src="../uploads/avatars/<?= $row['foto_profil'] ?>"
                                        style="width:100%; height:100%; object-fit:cover; filter:grayscale(100%);">
                                <?php else: ?>
                                    <?= strtoupper(substr($row['nama'], 0, 1)) ?>
                                <?php endif; ?>
                            </div>
                            <div class="u-info">
                                <div class="u-name" style="color:var(--text-primary);">
                                    <?= htmlspecialchars($row['nama']) ?>
                                </div>
                                <div class="u-book" style="color:var(--text-muted);">
                                    <span class="material-icons-outlined" style="font-size:14px;">menu_book</span>
                                    <?= htmlspecialchars($row['judul']) ?>
                                </div>
                                <div class="u-time">Terakhir aktif:
                                    <?= date('H:i', strtotime($row['waktu_terakhir_aktif'])) ?> (Durasi: ~
                                    <?= $row['durasi'] ?> menit)
                                </div>
                            </div>
                            <div class="u-status status-offline">
                                Selesai / Offline
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div style="text-align:center; padding: 20px 0; color:var(--text-muted); font-size:13px;">
                        Belum ada riwayat historis hari ini.
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </div>

    <script>
        // Auto refresh halaman tiap 30 detik untuk data realtime
        setTimeout(() => {
            window.location.reload();
        }, 30000);
    </script>
</body>

</html>
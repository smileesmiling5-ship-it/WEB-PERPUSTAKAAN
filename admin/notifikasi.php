<?php
/**
 * Notifikasi Admin
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
checkRole('admin');

$pageTitle = 'Notifikasi';

$userId = $_SESSION['user_id'];

// Handle Mark as Read
if (isset($_GET['action']) && $_GET['action'] == 'read' && isset($_GET['key']) && isset($_GET['url'])) {
    $stmt = $conn->prepare("INSERT IGNORE INTO notifikasi_read (user_id, notif_key) VALUES (?, ?)");
    $stmt->bind_param("is", $userId, $_GET['key']);
    $stmt->execute();
    header("Location: " . $_GET['url']);
    exit;
}

// Get Dismissed Keys
$dismissed = [];
$stmtDis = $conn->prepare("SELECT notif_key FROM notifikasi_read WHERE user_id=?");
$stmtDis->bind_param('i', $userId);
$stmtDis->execute();
$resDis = $stmtDis->get_result();
while ($row = $resDis->fetch_assoc()) {
    $dismissed[] = $row['notif_key'];
}

// -------------------------------------------------------
// Build dynamic notifications from existing data
// -------------------------------------------------------
$notifications = [];

// 1. Buku terlambat dikembalikan
$stmtLate = $conn->query("
    SELECT p.id, u.nama AS peminjam, b.judul, p.tanggal_kembali,
           DATEDIFF(CURDATE(), p.tanggal_kembali) AS telat_hari
    FROM peminjaman p
    JOIN users u ON p.user_id = u.id
    JOIN buku b  ON p.buku_id = b.id
    WHERE p.status = 'dipinjam' AND p.tanggal_kembali < CURDATE()
    ORDER BY telat_hari DESC
");
while ($r = $stmtLate->fetch_assoc()) {
    $notifKey = 'admin_late_' . $r['id'];
    if (in_array($notifKey, $dismissed))
        continue;

    $denda = $r['telat_hari'] * 1000;
    $notifications[] = [
        'type' => 'danger',
        'icon' => 'alarm_off',
        'title' => 'Buku Terlambat Dikembalikan',
        'body' => "<strong>{$r['peminjam']}</strong> telambat <strong>{$r['telat_hari']} hari</strong> mengembalikan «{$r['judul']}». Estimasi denda: <strong>Rp " . number_format($denda, 0, ',', '.') . "</strong>.",
        'link' => '?action=read&key=' . $notifKey . '&url=peminjaman.php',
        'time' => 'Jatuh tempo: ' . date('d M Y', strtotime($r['tanggal_kembali'])),
        'new' => true,
    ];
}

// 2. Buku hampir jatuh tempo (dalam 2 hari ke depan)
$stmtSoon = $conn->query("
    SELECT p.id, u.nama AS peminjam, b.judul, p.tanggal_kembali,
           DATEDIFF(p.tanggal_kembali, CURDATE()) AS sisa_hari
    FROM peminjaman p
    JOIN users u ON p.user_id = u.id
    JOIN buku b  ON p.buku_id = b.id
    WHERE p.status = 'dipinjam'
      AND p.tanggal_kembali BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 2 DAY)
    ORDER BY sisa_hari ASC
");
while ($r = $stmtSoon->fetch_assoc()) {
    $notifKey = 'admin_soon_' . $r['id'];
    if (in_array($notifKey, $dismissed))
        continue;

    $sisa = $r['sisa_hari'] == 0 ? 'hari ini' : "dalam {$r['sisa_hari']} hari";
    $notifications[] = [
        'type' => 'warning',
        'icon' => 'schedule',
        'title' => 'Hampir Jatuh Tempo',
        'body' => "Buku «{$r['judul']}» yang dipinjam oleh <strong>{$r['peminjam']}</strong> harus dikembalikan <strong>{$sisa}</strong>.",
        'link' => '?action=read&key=' . $notifKey . '&url=peminjaman.php',
        'time' => 'Deadline: ' . date('d M Y', strtotime($r['tanggal_kembali'])),
        'new' => true,
    ];
}

// 3. Buku dikembalikan hari ini (validasi selesai)
$stmtToday = $conn->query("
    SELECT p.id, u.nama AS peminjam, b.judul, p.denda, p.tanggal_dikembalikan
    FROM peminjaman p
    JOIN users u ON p.user_id = u.id
    JOIN buku b  ON p.buku_id = b.id
    WHERE p.status = 'dikembalikan' AND DATE(p.tanggal_dikembalikan) = CURDATE()
    ORDER BY p.tanggal_dikembalikan DESC
    LIMIT 10
");
while ($r = $stmtToday->fetch_assoc()) {
    $dendaTxt = $r['denda'] > 0 ? " + denda Rp " . number_format($r['denda'], 0, ',', '.') : ' tanpa denda';
    $notifications[] = [
        'type' => 'success',
        'icon' => 'check_circle',
        'title' => 'Buku Berhasil Dikembalikan',
        'body' => "<strong>{$r['peminjam']}</strong> telah mengembalikan «{$r['judul']}»{$dendaTxt}.",
        'link' => 'peminjaman.php',
        'time' => date('H:i', strtotime($r['tanggal_dikembalikan'])) . ' hari ini',
        'new' => false,
    ];
}

// 4. Stok buku hampir habis (< 2 tersedia)
$stmtStock = $conn->query("
    SELECT id, judul, penulis, jumlah_tersedia, jumlah_total
    FROM buku WHERE jumlah_tersedia < 2 AND jumlah_total > 0
    ORDER BY jumlah_tersedia ASC, id ASC LIMIT 8
");
while ($r = $stmtStock->fetch_assoc()) {
    $notifKey = 'admin_stock_' . $r['id'];
    if (in_array($notifKey, $dismissed))
        continue;

    $tersedia = $r['jumlah_tersedia'] == 0 ? 'Habis' : "{$r['jumlah_tersedia']} tersisa";
    $notifications[] = [
        'type' => $r['jumlah_tersedia'] == 0 ? 'danger' : 'warning',
        'icon' => 'inventory_2',
        'title' => 'Stok Buku Menipis',
        'body' => "Buku «{$r['judul']}» oleh {$r['penulis']} — stok: <strong>{$tersedia}</strong> dari {$r['jumlah_total']}.",
        'link' => '?action=read&key=' . $notifKey . '&url=buku.php',
        'time' => 'Cek koleksi',
        'new' => true,
    ];
}

// 5. Siswa baru (dalam 7 hari terakhir)
$stmtNew = $conn->query("
    SELECT id, nama, username, email, created_at
    FROM users
    WHERE role = 'siswa' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ORDER BY created_at DESC, id DESC LIMIT 5
");
while ($r = $stmtNew->fetch_assoc()) {
    $notifKey = 'admin_newuser_' . $r['id'];
    if (in_array($notifKey, $dismissed))
        continue;

    $notifications[] = [
        'type' => 'info',
        'icon' => 'person_add',
        'title' => 'Siswa Baru Terdaftar',
        'body' => "<strong>{$r['nama']}</strong> (@{$r['username']}) baru saja mendaftar ke sistem perpustakaan.",
        'link' => '?action=read&key=' . $notifKey . '&url=siswa.php',
        'time' => date('d M Y, H:i', strtotime($r['created_at'])),
        'new' => true,
    ];
}

// Stats
$totalNew = count(array_filter($notifications, fn($n) => $n['new']));
$totalAll = count($notifications);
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
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Poppins:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <script src="../assets/js/transitions.js" defer></script>
    <style>
        /* =============================================
           NOTIFICATION PAGE
        ============================================= */
        .notif-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            flex-wrap: wrap;
            gap: 12px;
        }

        .notif-count-row {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 24px;
        }

        .notif-count-chip {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: 20px;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            transition: all .2s;
            color: var(--text-secondary);
        }

        .notif-count-chip.active,
        .notif-count-chip:hover {
            border-color: var(--primary-light);
            color: var(--primary-light);
            background: rgba(20, 184, 166, 0.08);
        }

        .notif-count-chip .chip-badge {
            background: var(--primary-light);
            color: #0f172a;
            border-radius: 10px;
            padding: 1px 8px;
            font-size: 11px;
            font-weight: 700;
        }

        .notif-count-chip.danger .chip-badge {
            background: #ef4444;
            color: white;
        }

        .notif-count-chip.warning .chip-badge {
            background: #f59e0b;
            color: #0f172a;
        }

        .notif-count-chip.success .chip-badge {
            background: #22c55e;
            color: #0f172a;
        }

        .notif-count-chip.info .chip-badge {
            background: #3b82f6;
            color: white;
        }

        /* Notification list */
        .notif-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .notif-item {
            display: flex;
            align-items: flex-start;
            gap: 16px;
            padding: 18px 20px;
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: 14px;
            transition: all .2s;
            position: relative;
            animation: notifIn 0.3s ease both;
            text-decoration: none;
            color: inherit;
        }

        .notif-item:hover {
            border-color: var(--primary-light);
            background: rgba(20, 184, 166, 0.04);
            transform: translateX(3px);
        }

        .notif-item.is-new {
            border-left: 3px solid;
        }

        .notif-item.is-new.danger {
            border-left-color: #ef4444;
        }

        .notif-item.is-new.warning {
            border-left-color: #f59e0b;
        }

        .notif-item.is-new.success {
            border-left-color: #22c55e;
        }

        .notif-item.is-new.info {
            border-left-color: #3b82f6;
        }

        @keyframes notifIn {
            from {
                opacity: 0;
                transform: translateY(8px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .notif-dot {
            position: absolute;
            top: 16px;
            right: 16px;
            width: 8px;
            height: 8px;
            border-radius: 50%;
        }

        .notif-dot.danger {
            background: #ef4444;
            box-shadow: 0 0 6px #ef4444;
        }

        .notif-dot.warning {
            background: #f59e0b;
            box-shadow: 0 0 6px #f59e0b;
        }

        .notif-dot.success {
            background: #22c55e;
        }

        .notif-dot.info {
            background: #3b82f6;
        }

        .notif-icon-wrap {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            font-size: 22px;
        }

        .notif-icon-wrap.danger {
            background: rgba(239, 68, 68, 0.12);
            color: #f87171;
        }

        .notif-icon-wrap.warning {
            background: rgba(245, 158, 11, 0.12);
            color: #fbbf24;
        }

        .notif-icon-wrap.success {
            background: rgba(34, 197, 94, 0.12);
            color: #4ade80;
        }

        .notif-icon-wrap.info {
            background: rgba(59, 130, 246, 0.12);
            color: #60a5fa;
        }

        .notif-body {
            flex: 1;
            min-width: 0;
        }

        .notif-title {
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 4px;
            color: var(--text-primary);
        }

        .notif-text {
            font-size: 13px;
            color: var(--text-secondary);
            line-height: 1.55;
        }

        .notif-time {
            font-size: 11px;
            color: var(--text-muted);
            margin-top: 6px;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .notif-time .material-icons-outlined {
            font-size: 13px;
        }

        .notif-action {
            display: flex;
            align-items: center;
            color: var(--text-muted);
            flex-shrink: 0;
            align-self: center;
        }

        /* Empty state */
        .notif-empty {
            text-align: center;
            padding: 64px 24px;
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: 16px;
        }

        .notif-empty .material-icons-outlined {
            font-size: 56px;
            opacity: .3;
            display: block;
            margin-bottom: 14px;
        }

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            border: none;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all .2s;
            font-family: 'Inter', sans-serif;
            text-decoration: none;
        }

        .btn-outline {
            background: transparent;
            border: 1px solid var(--glass-border);
            color: var(--text-primary);
        }

        .btn-outline:hover {
            border-color: var(--primary-light);
            color: var(--primary-light);
        }

        /* Filter hidden rows */
        .notif-item.hidden {
            display: none;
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
                <div class="user-avatar">
                    <?= strtoupper(substr($_SESSION['nama'], 0, 1)) ?>
                </div>
            </div>
            <a href="dashboard.php" class="btn-logout"
                style="background:transparent;border:1px solid var(--glass-border);color:var(--text-primary);">
                <span class="material-icons-outlined" style="font-size:18px;">dashboard</span> Beranda
            </a>
            <a href="../logout.php" class="btn-logout">
                <span class="material-icons-outlined" style="font-size:18px;">logout</span> Keluar
            </a>
        </div>
    </nav>

    <div class="dashboard-content">

        <!-- Header -->
        <div class="notif-header">
            <div>
                <h1 style="font-size:24px;font-weight:700;display:flex;align-items:center;gap:10px;">
                    <span class="material-icons-outlined" style="color:var(--primary-light);">notifications</span>
                    Notifikasi
                    <?php if ($totalNew > 0): ?>
                        <span
                            style="background:linear-gradient(135deg,#ef4444,#f97316);color:white;font-size:13px;padding:2px 10px;border-radius:20px;font-weight:700;">
                            <?= $totalNew ?> Baru
                        </span>
                    <?php endif; ?>
                </h1>
                <p style="color:var(--text-muted);font-size:14px;margin-top:4px;">Pantau semua aktivitas dan peringatan
                    perpustakaan.</p>
            </div>
            <a href="dashboard.php" class="btn btn-outline">
                <span class="material-icons-outlined">arrow_back</span> Kembali
            </a>
        </div>

        <!-- Filter Chips -->
        <div class="notif-count-row">
            <button class="notif-count-chip active" onclick="filterNotif('all', this)">
                <span class="material-icons-outlined" style="font-size:16px;">all_inbox</span>
                Semua
                <span class="chip-badge">
                    <?= $totalAll ?>
                </span>
            </button>
            <button class="notif-count-chip danger" onclick="filterNotif('danger', this)">
                <span class="material-icons-outlined" style="font-size:16px;">alarm_off</span>
                Terlambat / Kritis
                <span class="chip-badge danger">
                    <?= count(array_filter($notifications, fn($n) => $n['type'] === 'danger')) ?>
                </span>
            </button>
            <button class="notif-count-chip warning" onclick="filterNotif('warning', this)">
                <span class="material-icons-outlined" style="font-size:16px;">schedule</span>
                Peringatan
                <span class="chip-badge warning">
                    <?= count(array_filter($notifications, fn($n) => $n['type'] === 'warning')) ?>
                </span>
            </button>
            <button class="notif-count-chip success" onclick="filterNotif('success', this)">
                <span class="material-icons-outlined" style="font-size:16px;">check_circle</span>
                Selesai
                <span class="chip-badge success">
                    <?= count(array_filter($notifications, fn($n) => $n['type'] === 'success')) ?>
                </span>
            </button>
            <button class="notif-count-chip info" onclick="filterNotif('info', this)">
                <span class="material-icons-outlined" style="font-size:16px;">info</span>
                Info
                <span class="chip-badge info">
                    <?= count(array_filter($notifications, fn($n) => $n['type'] === 'info')) ?>
                </span>
            </button>
        </div>

        <!-- Notification List -->
        <?php if (empty($notifications)): ?>
            <div class="notif-empty">
                <span class="material-icons-outlined">notifications_none</span>
                <p style="font-size:16px;font-weight:600;margin-bottom:6px;">Tidak Ada Notifikasi</p>
                <p style="color:var(--text-muted);font-size:13px;">Semua aktivitas perpustakaan berjalan normal. Tidak ada
                    peringatan saat ini.</p>
            </div>
        <?php else: ?>
            <div class="notif-list" id="notifList">
                <?php foreach ($notifications as $i => $n): ?>
                    <a href="<?= $n['link'] ?>" class="notif-item <?= $n['type'] ?> <?= $n['new'] ? 'is-new' : '' ?>"
                        data-type="<?= $n['type'] ?>" style="animation-delay: <?= $i * 0.05 ?>s;">
                        <?php if ($n['new']): ?>
                            <div class="notif-dot <?= $n['type'] ?>"></div>
                        <?php endif; ?>
                        <div class="notif-icon-wrap <?= $n['type'] ?>">
                            <span class="material-icons-outlined">
                                <?= $n['icon'] ?>
                            </span>
                        </div>
                        <div class="notif-body">
                            <div class="notif-title">
                                <?= $n['title'] ?>
                            </div>
                            <div class="notif-text">
                                <?= $n['body'] ?>
                            </div>
                            <div class="notif-time">
                                <span class="material-icons-outlined">access_time</span>
                                <?= $n['time'] ?>
                                <?php if ($n['new']): ?>
                                    <span
                                        style="margin-left:8px;background:rgba(20,184,166,0.12);color:var(--primary-light);font-size:10px;padding:1px 8px;border-radius:8px;font-weight:600;">BARU</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="notif-action">
                            <span class="material-icons-outlined" style="font-size:18px;">chevron_right</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    </div>

    <script>
        function filterNotif(type, btn) {
            document.querySelectorAll('.notif-count-chip').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            document.querySelectorAll('.notif-item').forEach(item => {
                if (type === 'all' || item.dataset.type === type) {
                    item.classList.remove('hidden');
                } else {
                    item.classList.add('hidden');
                }
            });
        }
    </script>
</body>

</html>
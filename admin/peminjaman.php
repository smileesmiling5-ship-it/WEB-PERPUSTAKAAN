<?php
/**
 * Validasi Peminjaman
 * Sistem Informasi Perpustakaan Digital MAN Kapuas (Admin)
 */

require_once '../config.php';
checkRole('admin');

$pageTitle = 'Validasi Peminjaman';

// ---------------------------------------------------------
// Proses Validasi Pengembalian (Selesaikan Pinjaman)
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'return') {
    $peminjamanId = (int) $_POST['id'];

    // Ambil data peminjaman
    $stmtCek = $conn->prepare("SELECT p.*, b.judul FROM peminjaman p JOIN buku b ON p.buku_id = b.id WHERE p.id = ? AND p.status = 'dipinjam'");
    $stmtCek->bind_param("i", $peminjamanId);
    $stmtCek->execute();
    $pinjaman = $stmtCek->get_result()->fetch_assoc();

    if ($pinjaman) {
        $tanggalDikembalikan = date('Y-m-d');
        $isLate = strtotime($tanggalDikembalikan) > strtotime($pinjaman['tanggal_kembali']);

        $denda = 0;
        $hariTerlambat = 0;
        if ($isLate) {
            $hariTerlambat = (int) ((strtotime($tanggalDikembalikan) - strtotime($pinjaman['tanggal_kembali'])) / 86400);

            // Ambil nominal denda_per_hari dari pengaturan
            $denda_per_hari = 1000; // Default
            $resDenda = $conn->query("SELECT nilai FROM pengaturan WHERE nama_pengaturan = 'denda_per_hari'");
            if ($resDenda && $resDenda->num_rows > 0) {
                $rowDenda = $resDenda->fetch_assoc();
                $denda_per_hari = (int) $rowDenda['nilai'];
            }

            $denda = $hariTerlambat * $denda_per_hari;
        }

        $conn->begin_transaction();
        try {
            // Update peminjaman status
            $stmtUpdate = $conn->prepare("UPDATE peminjaman SET status = 'dikembalikan', tanggal_dikembalikan = ?, denda = ? WHERE id = ?");
            $stmtUpdate->bind_param("sdi", $tanggalDikembalikan, $denda, $peminjamanId);
            $stmtUpdate->execute();

            // Kembalikan stok buku
            $stmtBuku = $conn->prepare("UPDATE buku SET jumlah_tersedia = jumlah_tersedia + 1 WHERE id = ?");
            $stmtBuku->bind_param("i", $pinjaman['buku_id']);
            $stmtBuku->execute();

            $conn->commit();

            $msg = 'Pengembalian buku "' . $pinjaman['judul'] . '" berhasil divalidasi!';
            if ($isLate) {
                $msg .= ' (Terlambat ' . $hariTerlambat . ' hari, Denda: Rp ' . number_format($denda, 0, ',', '.') . ')';
            }
            $_SESSION['flash_msg'] = $msg;
            $_SESSION['flash_type'] = 'success';
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['flash_msg'] = 'Gagal memvalidasi pengembalian.';
            $_SESSION['flash_type'] = 'danger';
        }
    } else {
        $_SESSION['flash_msg'] = 'Data peminjaman tidak valid atau sudah dikembalikan.';
        $_SESSION['flash_type'] = 'danger';
    }

    header("Location: peminjaman.php");
    exit();
}

// ---------------------------------------------------------
// Proses Validasi Booking (Ubah status ke Dipinjam)
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'approve_booking') {
    $peminjamanId = (int) $_POST['id'];

    // Ubah status booking menjadi dipinjam. Tanggal pinjam mulai hari ini.
    $stmtAcc = $conn->prepare("UPDATE peminjaman SET status = 'dipinjam', tanggal_pinjam = CURDATE() WHERE id = ? AND status = 'booking'");
    $stmtAcc->bind_param("i", $peminjamanId);

    if ($stmtAcc->execute()) {
        $_SESSION['flash_msg'] = 'Booking berhasil divalidasi! Buku telah resmi dipinjam.';
        $_SESSION['flash_type'] = 'success';
    } else {
        $_SESSION['flash_msg'] = 'Gagal memvalidasi booking.';
        $_SESSION['flash_type'] = 'danger';
    }

    header("Location: peminjaman.php");
    exit();
}

// ---------------------------------------------------------
// Tolak / Batalkan Booking
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reject_booking') {
    $peminjamanId = (int) $_POST['id'];

    // Ambil data booking untuk kembalikan stok
    $stmtCek = $conn->prepare("SELECT p.*, b.judul FROM peminjaman p JOIN buku b ON p.buku_id = b.id WHERE p.id = ? AND p.status = 'booking'");
    $stmtCek->bind_param("i", $peminjamanId);
    $stmtCek->execute();
    $pinjaman = $stmtCek->get_result()->fetch_assoc();

    if ($pinjaman) {
        $conn->begin_transaction();
        try {
            // Hapus data booking
            $stmtDel = $conn->prepare("DELETE FROM peminjaman WHERE id = ? AND status = 'booking'");
            $stmtDel->bind_param("i", $peminjamanId);
            $stmtDel->execute();

            // Kembalikan stok buku (booking sudah mengurangi stok)
            $stmtBuku = $conn->prepare("UPDATE buku SET jumlah_tersedia = jumlah_tersedia + 1 WHERE id = ?");
            $stmtBuku->bind_param("i", $pinjaman['buku_id']);
            $stmtBuku->execute();

            $conn->commit();
            $_SESSION['flash_msg'] = 'Booking "' . $pinjaman['judul'] . '" berhasil ditolak dan dibatalkan.';
            $_SESSION['flash_type'] = 'success';
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['flash_msg'] = 'Gagal membatalkan booking.';
            $_SESSION['flash_type'] = 'danger';
        }
    } else {
        $_SESSION['flash_msg'] = 'Data booking tidak ditemukan.';
        $_SESSION['flash_type'] = 'danger';
    }

    header("Location: peminjaman.php");
    exit();
}

// ---------------------------------------------------------
// Hapus Riwayat Peminjaman (status = dikembalikan)
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_riwayat') {
    $peminjamanId = (int) $_POST['id'];

    $stmtDel = $conn->prepare("DELETE FROM peminjaman WHERE id = ? AND status = 'dikembalikan'");
    $stmtDel->bind_param("i", $peminjamanId);

    if ($stmtDel->execute() && $stmtDel->affected_rows > 0) {
        $_SESSION['flash_msg'] = 'Riwayat peminjaman berhasil dihapus.';
        $_SESSION['flash_type'] = 'success';
    } else {
        $_SESSION['flash_msg'] = 'Gagal menghapus riwayat atau data tidak ditemukan.';
        $_SESSION['flash_type'] = 'danger';
    }

    header("Location: peminjaman.php");
    exit();
}

// ---------------------------------------------------------
// Ambil Data Booking, Peminjaman Aktif & Selesai
// ---------------------------------------------------------

// Data Booking
$queryBooking = "
    SELECT p.*, b.judul, b.isbn, u.nama as peminjam, u.email
    FROM peminjaman p
    JOIN buku b ON p.buku_id = b.id
    JOIN users u ON p.user_id = u.id
    WHERE p.status = 'booking'
    ORDER BY p.tanggal_pinjam ASC
";
$dataBooking = $conn->query($queryBooking);

// Peminjaman Aktif
$queryAktif = "
    SELECT p.*, b.judul, b.isbn, u.nama as peminjam, u.email
    FROM peminjaman p
    JOIN buku b ON p.buku_id = b.id
    JOIN users u ON p.user_id = u.id
    WHERE p.status = 'dipinjam'
    ORDER BY p.tanggal_pinjam ASC
";
$dataAktif = $conn->query($queryAktif);

// Peminjaman Selesai (Riwayat)
$querySelesai = "
    SELECT p.*, b.judul, b.isbn, u.nama as peminjam 
    FROM peminjaman p
    JOIN buku b ON p.buku_id = b.id
    JOIN users u ON p.user_id = u.id
    WHERE p.status = 'dikembalikan'
    ORDER BY p.tanggal_dikembalikan DESC
";
$dataSelesai = $conn->query($querySelesai);

// Hitung metrik
$totalBooking = $dataBooking->num_rows;
$totalAktif = $dataAktif->num_rows;
$totalSelesai = $dataSelesai->num_rows;

$stmtTerlambat = $conn->query("SELECT COUNT(*) as total FROM peminjaman WHERE status = 'dipinjam' AND tanggal_kembali < CURDATE()");
$totalTerlambat = $stmtTerlambat->fetch_assoc()['total'];

// Ambil tarif denda per hari (default 1000)
$dendaPerHari = 1000;
$resDenda = $conn->query("SELECT nilai FROM pengaturan WHERE nama_pengaturan = 'denda_per_hari'");
if ($resDenda && $resDenda->num_rows > 0) {
    $dendaPerHari = (int) $resDenda->fetch_assoc()['nilai'];
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> — Perpustakaan Digital Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Poppins:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <script src="../assets/js/transitions.js" defer></script>
    <style>
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border: none;
            border-radius: var(--radius-sm);
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            font-family: 'Inter', sans-serif;
            text-decoration: none;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: white;
        }

        .btn-primary:hover {
            box-shadow: 0 4px 15px rgba(20, 184, 166, 0.3);
            transform: translateY(-1px);
        }

        /* Tabs */
        .tab-nav {
            display: flex;
            gap: 4px;
            margin-bottom: 24px;
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-sm);
            padding: 4px;
            width: fit-content;
        }

        .tab-btn {
            padding: 10px 20px;
            background: transparent;
            border: none;
            border-radius: 6px;
            color: var(--text-muted);
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .tab-btn:hover {
            color: var(--text-primary);
        }

        .tab-btn.active {
            background: rgba(20, 184, 166, 0.12);
            color: var(--primary-light);
            font-weight: 600;
        }

        .tab-badge {
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: 700;
            background: rgba(20, 184, 166, 0.2);
            color: var(--primary-light);
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
            animation: fadeSlideUp 0.3s ease-out;
        }

        /* Flash Messages */
        .flash-msg {
            padding: 14px 18px;
            border-radius: var(--radius-sm);
            margin-bottom: 20px;
            font-size: 13px;
        }

        .flash-success {
            background: rgba(34, 197, 94, 0.1);
            color: #4ade80;
            border: 1px solid rgba(34, 197, 94, 0.2);
        }

        .flash-danger {
            background: rgba(239, 68, 68, 0.1);
            color: #ef4444;
            border: 1px solid rgba(239, 68, 68, 0.2);
        }

        .empty-state {
            text-align: center;
            padding: 48px 24px;
            color: var(--text-muted);
        }

        .empty-state .material-icons-outlined {
            font-size: 48px;
            margin-bottom: 16px;
            opacity: 0.5;
        }

        @keyframes fadeSlideUp {
            from {
                opacity: 0;
                transform: translateY(10px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }

            /* Modal */
            .modal-overlay {
                position: fixed;
                inset: 0;
                background: rgba(0, 0, 0, 0.7);
                backdrop-filter: blur(5px);
                z-index: 1000;
                display: none;
                align-items: center;
                justify-content: center;
                padding: 20px;
            }

            .modal-overlay.active {
                display: flex;
            }

            .modal-content {
                background: rgba(15, 43, 43, 0.85);
                border: 1px solid rgba(20, 184, 166, 0.3);
                border-radius: 16px;
                width: 100%;
                max-width: 640px;
                max-height: 92vh;
                overflow-y: auto;
                position: relative;
                box-shadow: 0 24px 48px rgba(0, 0, 0, 0.4), inset 0 1px 0 rgba(255, 255, 255, 0.1);
                backdrop-filter: blur(20px);
                -webkit-backdrop-filter: blur(20px);
            }

            .modal-header {
                padding: 24px 30px;
                border-bottom: 1px solid rgba(255, 255, 255, 0.08);
                display: flex;
                justify-content: space-between;
                align-items: center;
                position: sticky;
                top: 0;
                background: rgba(15, 43, 43, 0.95);
                backdrop-filter: blur(10px);
                z-index: 10;
            }

            .modal-title {
                font-size: 20px;
                font-weight: 700;
                color: #fff;
                letter-spacing: 0.3px;
            }

            .modal-close {
                background: rgba(255, 255, 255, 0.05);
                border: 1px solid rgba(255, 255, 255, 0.1);
                color: var(--text-secondary);
                cursor: pointer;
                width: 32px;
                height: 32px;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 20px;
                transition: all 0.3s;
            }

            .modal-close:hover {
                background: rgba(239, 68, 68, 0.2);
                color: #ef4444;
                border-color: rgba(239, 68, 68, 0.4);
                transform: rotate(90deg);
            }

            .modal-body {
                padding: 30px;
            }
    </style>
</head>

<body class="has-sidebar">
    <?php include 'sidebar.php'; ?>


    <!-- Top Navigation -->
    <nav class="topbar">
        <button class="menu-toggle" onclick="toggleAdminSidebar()">
            <span class="material-icons-outlined">menu</span>
        </button>
        <div class="topbar-brand">
            <div class="topbar-logo"><img src="../assets/images/logo.png" alt="Logo MAN Kapuas"
                    style="width:100%;height:100%;object-fit:contain;border-radius:50%;"></div>
            <div class="topbar-title">Perpustakaan <span>Digital</span></div>
        </div>
        <div class="topbar-right">
            <div class="topbar-user">
                <div class="user-info">
                    <div class="user-name"><?= htmlspecialchars($_SESSION['nama']) ?></div>
                    <div class="user-role"><?= htmlspecialchars($_SESSION['role']) ?></div>
                </div>
                <div class="user-avatar">
                    <?= strtoupper(substr($_SESSION['nama'], 0, 1)) ?>
                </div>
            </div>
            <a href="dashboard.php" class="btn-logout"
                style="background:transparent; border:1px solid var(--glass-border); color:var(--text-primary);">
                <span class="material-icons-outlined" style="font-size:18px;">dashboard</span>
                Beranda
            </a>
            <a href="../logout.php" class="btn-logout">
                <span class="material-icons-outlined" style="font-size:18px;">logout</span>
                Keluar
            </a>
        </div>
    </nav>

    <!-- Dashboard Content -->
    <div class="dashboard-content">

        <?php if (isset($_SESSION['flash_msg'])): ?>
            <div class="flash-msg flash-<?= $_SESSION['flash_type'] ?>">
                <?= $_SESSION['flash_msg'] ?>
            </div>
            <?php
            unset($_SESSION['flash_msg']);
            unset($_SESSION['flash_type']);
            ?>
        <?php endif; ?>

        <div class="page-header">
            <div>
                <h1 style="font-size: 24px; font-weight: 700;">Validasi Peminjaman</h1>
                <p style="color: var(--text-muted); font-size: 14px;">Kelola sirkulasi buku dan validasi pengembalian
                    oleh siswa.</p>
            </div>
        </div>

        <!-- Stats Overview -->
        <div class="stats-grid" style="margin-bottom: 24px;">
            <div class="stat-card">
                <div class="stat-icon borrow"><span class="material-icons-outlined">shopping_cart</span></div>
                <div class="stat-info">
                    <h3><?= $totalAktif ?></h3>
                    <p>Total Dipinjam</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: rgba(239,68,68,0.15); color: #f87171;"><span
                        class="material-icons-outlined">warning</span></div>
                <div class="stat-info">
                    <h3><?= $totalTerlambat ?></h3>
                    <p>Terlambat</p>
                </div>
            </div>
        </div>

        <!-- System Content Container -->
        <div class="section-card" style="padding: 24px;">

            <div class="tab-nav">
                <button class="tab-btn active" onclick="switchTab('booking', this)">
                    Antrean Booking
                    <span class="tab-badge"><?= $totalBooking ?></span>
                </button>
                <button class="tab-btn" onclick="switchTab('aktif', this)">
                    Peminjaman Aktif
                    <span class="tab-badge"><?= $totalAktif ?></span>
                </button>
                <button class="tab-btn" onclick="switchTab('selesai', this)">
                    Riwayat Selesai
                </button>
            </div>

            <!-- Tab: Booking -->
            <div class="tab-content active" id="tab-booking">
                <?php if ($totalBooking > 0): ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Peminjam</th>
                                    <th>Buku</th>
                                    <th>Tgl Booking</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($row = $dataBooking->fetch_assoc()): ?>
                                    <tr>
                                        <td>
                                            <div style="font-weight: 500; color: var(--text-primary);">
                                                <?= htmlspecialchars($row['peminjam']) ?>
                                            </div>
                                            <div style="font-size: 11px; color: var(--text-muted);">
                                                <?= htmlspecialchars($row['email']) ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div style="font-weight: 500;"><?= htmlspecialchars($row['judul']) ?></div>
                                            <div style="font-size: 11px; color: var(--text-muted);">ISBN:
                                                <?= htmlspecialchars($row['isbn'] ?: '-') ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?= date('d M Y', strtotime($row['tanggal_pinjam'])) ?>
                                        </td>
                                        <td>
                                            <span class="status-badge"
                                                style="background: rgba(59, 130, 246, 0.15); color: #60a5fa; border: 1px solid rgba(59, 130, 246, 0.3);">
                                                Booking
                                            </span>
                                        </td>
                                        <td>
                                            <div class="actions">
                                                <form method="POST"
                                                    onsubmit="return confirm('Validasi booking ini dan berikan buku kepada siswa?')"
                                                    style="display:inline;">
                                                    <input type="hidden" name="action" value="approve_booking">
                                                    <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                                    <button type="submit" class="btn btn-primary"
                                                        style="background: linear-gradient(135deg, #3b82f6, #2563eb);">
                                                        <span class="material-icons-outlined"
                                                            style="font-size:14px;">fact_check</span> Approve
                                                    </button>
                                                </form>
                                                <form method="POST"
                                                    onsubmit="return confirm('Tolak dan batalkan booking ini? Stok buku akan dikembalikan.')"
                                                    style="display:inline;">
                                                    <input type="hidden" name="action" value="reject_booking">
                                                    <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                                    <button type="submit" class="btn btn-danger">
                                                        <span class="material-icons-outlined"
                                                            style="font-size:14px;">close</span> Tolak
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <span class="material-icons-outlined">hourglass_empty</span>
                        <p>Tidak ada antrean booking saat ini.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Tab: Aktif -->
            <div class="tab-content" id="tab-aktif">
                <?php if ($totalAktif > 0): ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Peminjam</th>
                                    <th>Buku</th>
                                    <th>Deadline</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($row = $dataAktif->fetch_assoc()):
                                    $isLate = strtotime(date('Y-m-d')) > strtotime($row['tanggal_kembali']);
                                    $diff = (new DateTime())->diff(new DateTime($row['tanggal_kembali']));
                                    ?>
                                    <tr>
                                        <td>
                                            <div style="font-weight: 500; color: var(--text-primary);">
                                                <?= htmlspecialchars($row['peminjam']) ?>
                                            </div>
                                            <div style="font-size: 11px; color: var(--text-muted);">
                                                <?= htmlspecialchars($row['email']) ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div style="font-weight: 500;"><?= htmlspecialchars($row['judul']) ?></div>
                                            <div style="font-size: 11px; color: var(--text-muted);">ISBN:
                                                <?= htmlspecialchars($row['isbn'] ?: '-') ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?= date('d M Y', strtotime($row['tanggal_kembali'])) ?>
                                            <?php if ($isLate):
                                                $liveFine = $diff->days * $dendaPerHari;
                                                ?>
                                                <div style="color: #ef4444; font-size: 11px; margin-top:2px;">Terlewat
                                                    <?= $diff->days ?> hari
                                                </div>
                                                <div
                                                    style="margin-top: 4px; display: inline-block; background: rgba(239, 68, 68, 0.1); color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.3); padding: 2px 6px; border-radius: 4px; font-size: 10px; font-weight: 600;">
                                                    Denda: Rp <?= number_format($liveFine, 0, ',', '.') ?>
                                                </div>
                                            <?php else: ?>
                                                <div style="color: var(--text-muted); font-size: 11px; margin-top:2px;">
                                                    <?= $diff->days ?> hari tersisa
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="status-badge <?= $isLate ? 'terlambat' : 'dipinjam' ?>">
                                                <?= $isLate ? 'Terlambat' : 'Dipinjam' ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php
                                            // Data to pass to JS
                                            $returnData = [
                                                'id' => $row['id'],
                                                'peminjam' => $row['peminjam'],
                                                'judul' => $row['judul'],
                                                'tanggal_pinjam' => date('d M Y', strtotime($row['tanggal_pinjam'])),
                                                'tanggal_kembali' => date('d M Y', strtotime($row['tanggal_kembali'])),
                                                'isLate' => $isLate,
                                                'liveFine' => $isLate ? $liveFine : 0,
                                                'hariTerlambat' => $isLate ? $diff->days : 0
                                            ];
                                            ?>
                                            <button type="button" class="btn btn-primary"
                                                onclick='openReturnModal(<?= json_encode($returnData, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                                <span class="material-icons-outlined">done_all</span> Validasi
                                            </button>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <span class="material-icons-outlined">inbox</span>
                        <p>Tidak ada peminjaman aktif saat ini.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Tab: Selesai -->
            <div class="tab-content" id="tab-selesai">
                <?php if ($totalSelesai > 0): ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Peminjam</th>
                                    <th>Buku</th>
                                    <th>Tgl Kembali</th>
                                    <th>Denda</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($row = $dataSelesai->fetch_assoc()): ?>
                                    <tr>
                                        <td>
                                            <div style="font-weight: 500; color: var(--text-primary);">
                                                <?= htmlspecialchars($row['peminjam']) ?>
                                            </div>
                                        </td>
                                        <td><?= htmlspecialchars($row['judul']) ?></td>
                                        <td><?= date('d M Y', strtotime($row['tanggal_dikembalikan'])) ?></td>
                                        <td>
                                            <?php if ($row['denda'] > 0): ?>
                                                <span style="color: #ef4444; font-weight: 600;">Rp
                                                    <?= number_format($row['denda'], 0, ',', '.') ?></span>
                                            <?php else: ?>
                                                <span style="color: var(--text-muted);">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="status-badge dikembalikan">Dikembalikan</span>
                                        </td>
                                        <td>
                                            <form method="POST"
                                                onsubmit="return confirm('Hapus riwayat peminjaman ini secara permanen?')"
                                                style="display:inline;">
                                                <input type="hidden" name="action" value="delete_riwayat">
                                                <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                                <button type="submit" class="btn btn-danger">
                                                    <span class="material-icons-outlined" style="font-size:14px;">delete</span>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <span class="material-icons-outlined">history</span>
                        <p>Belum ada riwayat pengembalian.</p>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </div>

    <!-- Modal Validasi Pengembalian (Verifikasi Denda) -->
    <div class="modal-overlay" id="returnModal">
        <div class="modal-content" style="max-width: 500px;">
            <div class="modal-header">
                <h3 class="modal-title">Verifikasi Pengembalian</h3>
                <button class="modal-close" onclick="closeModal('returnModal')">&times;</button>
            </div>
            <div class="modal-body">
                <div
                    style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.05); border-radius: 12px; padding: 20px; margin-bottom: 24px; backdrop-filter: blur(10px); box-shadow: inset 0 2px 10px rgba(0,0,0,0.1);">
                    <div style="display: flex; gap: 16px; align-items: flex-start; margin-bottom: 16px;">
                        <div
                            style="width: 48px; height: 48px; background: rgba(20, 184, 166, 0.1); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: var(--primary-light);">
                            <span class="material-icons-outlined" style="font-size: 24px;">person</span>
                        </div>
                        <div style="flex: 1;">
                            <div
                                style="font-size: 12px; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; font-weight: 600; margin-bottom: 4px;">
                                Peminjam</div>
                            <div style="font-size: 16px; font-weight: 600; color: white; letter-spacing: 0.3px;"
                                id="ret_peminjam">-</div>
                        </div>
                    </div>

                    <div
                        style="display: flex; gap: 16px; align-items: flex-start; margin-bottom: 20px; padding-bottom: 20px; border-bottom: 1px solid rgba(255,255,255,0.05);">
                        <div
                            style="width: 48px; height: 48px; background: rgba(59, 130, 246, 0.1); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #3b82f6;">
                            <span class="material-icons-outlined" style="font-size: 24px;">auto_stories</span>
                        </div>
                        <div style="flex: 1;">
                            <div
                                style="font-size: 12px; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; font-weight: 600; margin-bottom: 4px;">
                                Buku yang Dipinjam</div>
                            <div style="font-size: 16px; font-weight: 500; color: var(--text-primary); line-height: 1.4;"
                                id="ret_buku">-</div>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                        <div style="background: rgba(0,0,0,0.2); padding: 12px 16px; border-radius: 8px;">
                            <div
                                style="font-size: 11px; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px;">
                                Tgl Pinjam</div>
                            <div style="font-size: 14px; font-weight: 500; color: white;" id="ret_tgl_pinjam">-</div>
                        </div>
                        <div style="background: rgba(0,0,0,0.2); padding: 12px 16px; border-radius: 8px;">
                            <div
                                style="font-size: 11px; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px;">
                                Batas Kembali</div>
                            <div style="font-size: 14px; font-weight: 500; color: white;" id="ret_tgl_kembali">-</div>
                        </div>
                    </div>
                </div>

                <!-- Notifikasi Denda (Muncul jika terlambat) -->
                <div id="ret_denda_alert"
                    style="display: none; background: linear-gradient(135deg, rgba(239, 68, 68, 0.15), rgba(220, 38, 38, 0.05)); border: 1px solid rgba(239, 68, 68, 0.3); border-left: 4px solid #ef4444; border-radius: 12px; padding: 20px; margin-bottom: 24px; box-shadow: 0 4px 20px rgba(239, 68, 68, 0.1);">
                    <div style="display: flex; align-items: flex-start; gap: 16px;">
                        <div
                            style="width: 40px; height: 40px; background: rgba(239, 68, 68, 0.2); border-radius: 50%; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                            <span class="material-icons-outlined"
                                style="color: #ef4444; font-size: 24px;">priority_high</span>
                        </div>
                        <div style="flex: 1;">
                            <div
                                style="color: #ef4444; font-weight: 700; font-size: 16px; margin-bottom: 6px; letter-spacing: 0.3px;">
                                Keterlambatan Terdeteksi!</div>
                            <div
                                style="color: rgba(255,255,255,0.85); font-size: 14px; line-height: 1.5; margin-bottom: 12px;">
                                Sepertinya buku ini dikembalikan melewati batas waktu yang telah ditentukan, yaitu telat
                                <span id="ret_hari_telat"
                                    style="font-weight:700; color:white; background:rgba(0,0,0,0.3); padding:2px 8px; border-radius:4px;">0</span>
                                hari.</div>

                            <div
                                style="background: rgba(0,0,0,0.25); border: 1px solid rgba(239, 68, 68, 0.2); padding: 12px 16px; border-radius: 8px; display: flex; justify-content: space-between; align-items: center;">
                                <span
                                    style="font-size: 13px; color: var(--text-muted); font-weight: 500; text-transform: uppercase;">Total
                                    Denda</span>
                                <span style="color: #ef4444; font-weight: 700; font-size: 18px;">Rp <span
                                        id="ret_nominal_denda">0</span></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="ret_normal_alert"
                    style="background: linear-gradient(135deg, rgba(34, 197, 94, 0.15), rgba(22, 163, 74, 0.05)); border: 1px solid rgba(34, 197, 94, 0.3); border-left: 4px solid #22c55e; border-radius: 12px; padding: 16px 20px; margin-bottom: 24px; display: flex; align-items: center; gap: 16px; box-shadow: 0 4px 20px rgba(34, 197, 94, 0.1);">
                    <div
                        style="width: 40px; height: 40px; background: rgba(34, 197, 94, 0.2); border-radius: 50%; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <span class="material-icons-outlined" style="color: #22c55e; font-size: 24px;">verified</span>
                    </div>
                    <div>
                        <div style="color: #4ade80; font-weight: 600; font-size: 15px; margin-bottom: 4px;">Status Aman
                        </div>
                        <div style="color: rgba(255,255,255,0.7); font-size: 13px;">Buku dikembalikan tepat waktu. Tidak
                            ada denda yang dikenakan.</div>
                    </div>
                </div>

                <form method="POST" action="peminjaman.php">
                    <input type="hidden" name="action" value="return">
                    <input type="hidden" name="id" id="ret_id" value="">

                    <div style="display:flex; justify-content:flex-end; gap:12px;">
                        <button type="button" class="btn" style="background:var(--glass); color:white;"
                            onclick="closeModal('returnModal')">Batal</button>
                        <button type="submit" class="btn btn-primary">Konfirmasi Pengembalian</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script>
        function switchTab(tabId, btn) {
            // Hilangkan active class di semua tab-btn dan tab-content
            document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
            document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));

            // Tambahkan class active pada button dan content yang dituju
            btn.classList.add('active');
            document.getElementById('tab-' + tabId).classList.add('active');
        }

        // Modal Open / Close
        function openModal(id) {
            document.getElementById(id).classList.add('active');
        }

        function closeModal(id) {
            document.getElementById(id).classList.remove('active');
            // reset form if inside modal
            const form = document.querySelector(`#${id} form`);
            if (form) form.reset();
        }

        function openReturnModal(data) {
            document.getElementById('ret_id').value = data.id;
            document.getElementById('ret_peminjam').innerText = data.peminjam;
            document.getElementById('ret_buku').innerText = data.judul;
            document.getElementById('ret_tgl_pinjam').innerText = data.tanggal_pinjam;
            document.getElementById('ret_tgl_kembali').innerText = data.tanggal_kembali;

            const alertLate = document.getElementById('ret_denda_alert');
            const alertNormal = document.getElementById('ret_normal_alert');

            if (data.isLate) {
                alertLate.style.display = 'block';
                alertNormal.style.display = 'none';
                document.getElementById('ret_hari_telat').innerText = data.hariTerlambat;

                // Format IDR currency
                let formattedDenda = Number(data.liveFine).toLocaleString('id-ID');
                document.getElementById('ret_nominal_denda').innerText = formattedDenda;
            } else {
                alertLate.style.display = 'none';
                alertNormal.style.display = 'flex';
            }

            openModal('returnModal');
        }
    </script>
</body>

</html>
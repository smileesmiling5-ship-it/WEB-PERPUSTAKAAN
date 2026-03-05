<?php
/**
 * Laporan Statistik Perpustakaan
 * Sistem Informasi Perpustakaan Digital MAN Kapuas (Admin)
 */

require_once '../config.php';
checkRole('admin');

$pageTitle = 'Laporan Statistik';

// ---------------------------------------------------------
// Filter Tanggal (Default: bulan berjalan)
// ---------------------------------------------------------
$startDate = isset($_GET['start_date']) && !empty($_GET['start_date'])
    ? $_GET['start_date']
    : date('Y-m-01');
$endDate = isset($_GET['end_date']) && !empty($_GET['end_date'])
    ? $_GET['end_date']
    : date('Y-m-d');

$startDate = date('Y-m-d', strtotime($startDate));
$endDate = date('Y-m-d', strtotime($endDate));

// ---------------------------------------------------------
// Metrik Utama (Global)
// ---------------------------------------------------------
$totalBuku = $conn->query("SELECT COUNT(*) as c FROM buku")->fetch_assoc()['c'];
$totalSiswa = $conn->query("SELECT COUNT(*) as c FROM users WHERE role='siswa'")->fetch_assoc()['c'];
$totalAktif = $conn->query("SELECT COUNT(*) as c FROM peminjaman WHERE status='dipinjam'")->fetch_assoc()['c'];
$totalDenda = $conn->query("SELECT COALESCE(SUM(denda),0) as c FROM peminjaman WHERE status='dikembalikan'")->fetch_assoc()['c'];

// ---------------------------------------------------------
// Data Berdasarkan Filter Tanggal
// ---------------------------------------------------------
$stmtLaporan = $conn->prepare("
    SELECT p.id, u.nama AS peminjam, b.judul, b.isbn, p.tanggal_pinjam,
           p.tanggal_kembali, p.tanggal_dikembalikan, p.status, p.denda
    FROM peminjaman p
    JOIN users u ON p.user_id = u.id
    JOIN buku b  ON p.buku_id = b.id
    WHERE DATE(p.tanggal_pinjam) BETWEEN ? AND ?
    ORDER BY p.tanggal_pinjam DESC
");
$stmtLaporan->bind_param("ss", $startDate, $endDate);
$stmtLaporan->execute();
$dataLaporan = $stmtLaporan->get_result();

$stmtStats = $conn->prepare("
    SELECT
        COUNT(*) as total_pinjam,
        SUM(CASE WHEN status='dikembalikan' THEN 1 ELSE 0 END) as total_kembali,
        SUM(CASE WHEN status='dipinjam'     THEN 1 ELSE 0 END) as masih_pinjam,
        COALESCE(SUM(CASE WHEN status='dikembalikan' THEN denda ELSE 0 END),0) as total_denda_periode
    FROM peminjaman
    WHERE DATE(tanggal_pinjam) BETWEEN ? AND ?
");
$stmtStats->bind_param("ss", $startDate, $endDate);
$stmtStats->execute();
$statsPeriode = $stmtStats->get_result()->fetch_assoc();

$top5Buku = $conn->query("
    SELECT b.judul, b.penulis, COUNT(p.id) as total_pinjam
    FROM peminjaman p JOIN buku b ON p.buku_id = b.id
    GROUP BY p.buku_id ORDER BY total_pinjam DESC LIMIT 5
");
$top5Siswa = $conn->query("
    SELECT u.nama, u.username, COUNT(p.id) as total_pinjam
    FROM peminjaman p JOIN users u ON p.user_id = u.id
    GROUP BY p.user_id ORDER BY total_pinjam DESC LIMIT 5
");

$jumlahLaporan = $dataLaporan->num_rows;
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
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 24px;
            gap: 16px;
            flex-wrap: wrap;
        }

        /* ===================================================
           CUSTOM DATE RANGE PICKER
        ==================================================== */
        .filter-card {
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius);
            padding: 22px 24px;
            margin-bottom: 24px;
        }

        .filter-title {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: 16px;
        }

        .filter-title .material-icons-outlined {
            font-size: 18px;
            color: var(--primary-light);
        }

        /* Shortcut chips */
        .date-shortcuts {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        .shortcut-chip {
            padding: 6px 15px;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--glass-border);
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
            color: var(--text-secondary);
            cursor: pointer;
            transition: all 0.2s;
            white-space: nowrap;
        }

        .shortcut-chip:hover {
            background: rgba(20, 184, 166, 0.1);
            border-color: var(--primary-light);
            color: var(--primary-light);
        }

        .shortcut-chip.active {
            background: rgba(20, 184, 166, 0.18);
            border-color: var(--primary-light);
            color: var(--primary-light);
            font-weight: 600;
        }

        /* Trigger buttons */
        .drp-range-row {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }

        .drp-btn {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px 18px;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-sm);
            cursor: pointer;
            transition: all .25s;
            min-width: 200px;
            user-select: none;
            position: relative;
        }

        .drp-btn:hover {
            border-color: var(--primary-light);
            background: rgba(20, 184, 166, 0.07);
        }

        .drp-btn.focused {
            border-color: var(--primary-light);
            box-shadow: 0 0 0 3px rgba(20, 184, 166, 0.12);
            background: rgba(20, 184, 166, 0.05);
        }

        .drp-btn-icon {
            font-size: 20px;
            color: var(--primary-light);
            flex-shrink: 0;
        }

        .drp-btn-text {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .drp-btn-label {
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: var(--text-muted);
            font-weight: 600;
        }

        .drp-btn-val {
            font-size: 14px;
            font-weight: 600;
            color: var(--text-primary);
        }

        .drp-arrow-sep {
            color: var(--text-muted);
            display: flex;
            align-items: center;
        }

        /* Calendar Dropdown */
        .drp-calendar-wrap {
            position: relative;
        }

        .drp-calendar {
            position: absolute;
            z-index: 9999;
            top: calc(100% + 10px);
            left: 0;
            width: 300px;
            background: #0d1526;
            border: 1px solid rgba(20, 184, 166, 0.35);
            border-radius: 16px;
            padding: 18px;
            box-shadow: 0 24px 64px rgba(0, 0, 0, 0.7), 0 0 0 1px rgba(20, 184, 166, 0.08);
            display: none;
        }

        .drp-calendar.open {
            display: block;
            animation: calIn 0.2s cubic-bezier(0.34, 1.56, 0.64, 1);
        }

        @keyframes calIn {
            from {
                opacity: 0;
                transform: translateY(-10px) scale(0.96);
            }

            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        /* Calendar header */
        .cal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 14px;
        }

        .cal-nav-btn {
            width: 30px;
            height: 30px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-secondary);
            transition: all .2s;
            font-size: 16px;
        }

        .cal-nav-btn:hover {
            background: rgba(20, 184, 166, 0.15);
            border-color: var(--primary-light);
            color: var(--primary-light);
        }

        .cal-month-label {
            font-weight: 700;
            font-size: 14px;
            color: var(--text-primary);
        }

        /* Grid */
        .cal-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 2px;
        }

        .cal-weekday {
            text-align: center;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--text-muted);
            padding: 6px 0;
            margin-bottom: 2px;
        }

        .cal-day {
            position: relative;
            text-align: center;
            padding: 8px 0;
            border-radius: 8px;
            font-size: 13px;
            cursor: pointer;
            color: var(--text-secondary);
            transition: all .15s;
        }

        .cal-day:hover:not(.empty):not(.other-month) {
            background: rgba(20, 184, 166, 0.15);
            color: var(--primary-light);
        }

        .cal-day.empty,
        .cal-day.other-month {
            opacity: 0.2;
            cursor: default;
            pointer-events: none;
        }

        .cal-day.in-range {
            background: rgba(20, 184, 166, 0.1);
            border-radius: 0;
            color: var(--text-primary);
        }

        .cal-day.range-start,
        .cal-day.range-end {
            background: linear-gradient(135deg, #0d9488, #2dd4bf) !important;
            color: white !important;
            font-weight: 700;
            border-radius: 8px !important;
            box-shadow: 0 4px 12px rgba(20, 184, 166, 0.4);
            z-index: 1;
        }

        .cal-day.today::after {
            content: '';
            position: absolute;
            bottom: 3px;
            left: 50%;
            transform: translateX(-50%);
            width: 4px;
            height: 4px;
            border-radius: 50%;
            background: var(--primary-light);
        }

        /* Calendar footer */
        .cal-footer {
            display: flex;
            justify-content: space-between;
            margin-top: 14px;
            gap: 8px;
        }

        .cal-action-btn {
            flex: 1;
            padding: 8px;
            text-align: center;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all .2s;
            border: none;
            font-family: 'Inter', sans-serif;
        }

        .cal-clear {
            background: rgba(255, 255, 255, 0.05);
            color: var(--text-muted);
        }

        .cal-clear:hover {
            background: rgba(239, 68, 68, 0.1);
            color: #f87171;
        }

        .cal-apply {
            background: linear-gradient(135deg, #0d9488, #2dd4bf);
            color: white;
        }

        .cal-apply:hover {
            box-shadow: 0 4px 12px rgba(20, 184, 166, 0.35);
        }

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            border: none;
            border-radius: var(--radius-sm);
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            font-family: 'Inter', sans-serif;
            text-decoration: none;
            white-space: nowrap;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: white;
        }

        .btn-primary:hover {
            box-shadow: 0 4px 15px rgba(20, 184, 166, 0.3);
            transform: translateY(-1px);
        }

        .btn-outline {
            background: transparent;
            border: 1px solid var(--glass-border);
            color: var(--text-primary);
        }

        .btn-outline:hover {
            background: var(--glass);
            border-color: var(--primary-light);
            color: var(--primary-light);
        }

        .btn-print {
            background: linear-gradient(135deg, #7c3aed, #8b5cf6);
            color: white;
        }

        .btn-print:hover {
            box-shadow: 0 4px 15px rgba(124, 58, 237, 0.35);
            transform: translateY(-1px);
        }

        .btn-pdf {
            background: linear-gradient(135deg, #ef4444, #f87171);
            color: white;
        }

        .btn-pdf:hover {
            box-shadow: 0 4px 15px rgba(239, 68, 68, 0.35);
            transform: translateY(-1px);
        }

        .btn-excel {
            background: linear-gradient(135deg, #10b981, #34d399);
            color: white;
        }

        .btn-excel:hover {
            box-shadow: 0 4px 15px rgba(16, 185, 129, 0.35);
            transform: translateY(-1px);
        }

        .date-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 16px;
        }

        /* Period Stats */
        .period-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 14px;
            margin-bottom: 28px;
        }

        .period-stat {
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius);
            padding: 20px 18px;
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .period-stat-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .period-stat-icon.teal {
            background: rgba(20, 184, 166, 0.15);
            color: #2dd4bf;
        }

        .period-stat-icon.green {
            background: rgba(34, 197, 94, 0.15);
            color: #4ade80;
        }

        .period-stat-icon.amber {
            background: rgba(245, 158, 11, 0.15);
            color: #fbbf24;
        }

        .period-stat-icon.red {
            background: rgba(239, 68, 68, 0.15);
            color: #f87171;
        }

        .period-stat-info h4 {
            font-family: 'Poppins', sans-serif;
            font-size: 22px;
            font-weight: 700;
            line-height: 1;
            margin-bottom: 4px;
        }

        .period-stat-info p {
            font-size: 11px;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Insight grid */
        .insight-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 28px;
        }

        @media (max-width: 900px) {
            .insight-grid {
                grid-template-columns: 1fr;
            }
        }

        .insight-card {
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius);
            overflow: hidden;
        }

        .insight-header {
            padding: 16px 20px;
            border-bottom: 1px solid var(--glass-border);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .insight-header .material-icons-outlined {
            font-size: 20px;
            color: var(--primary-light);
        }

        .insight-header h3 {
            font-size: 14px;
            font-weight: 600;
        }

        .rank-item {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px 20px;
            border-bottom: 1px solid var(--glass-border);
            transition: background 0.2s;
        }

        .rank-item:last-child {
            border-bottom: none;
        }

        .rank-item:hover {
            background: rgba(255, 255, 255, 0.02);
        }

        .rank-num {
            font-family: 'Poppins', sans-serif;
            font-size: 20px;
            font-weight: 800;
            width: 28px;
            text-align: center;
            flex-shrink: 0;
        }

        .rank-num.gold {
            color: #f59e0b;
        }

        .rank-num.silver {
            color: #94a3b8;
        }

        .rank-num.bronze {
            color: #b45309;
        }

        .rank-num.other {
            color: var(--text-muted);
        }

        .rank-info {
            flex: 1;
            min-width: 0;
        }

        .rank-title {
            font-size: 13px;
            font-weight: 500;
            color: var(--text-primary);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .rank-sub {
            font-size: 11px;
            color: var(--text-muted);
            margin-top: 2px;
        }

        .rank-count {
            font-family: 'Poppins', sans-serif;
            font-size: 16px;
            font-weight: 700;
            color: var(--primary-light);
            flex-shrink: 0;
        }

        /* Print */
        @media print {

            .topbar,
            .filter-card,
            .btn,
            .no-print {
                display: none !important;
            }

            body {
                background: white !important;
                color: black !important;
            }

            .dashboard-content {
                padding: 0 !important;
                max-width: 100% !important;
            }

            .period-stat {
                border: 1px solid #e2e8f0 !important;
                background: white !important;
            }

            .period-stat-info h4 {
                color: black !important;
            }

            .period-stat-info p {
                color: #64748b !important;
            }

            .section-card,
            .insight-card,
            .rank-item {
                border: 1px solid #e2e8f0 !important;
                background: white !important;
            }

            .data-table {
                color: black !important;
            }

            .data-table th {
                background: #f8f9fa !important;
                color: black !important;
            }

            .data-table td {
                color: #334155 !important;
                border-bottom: 1px solid #e2e8f0 !important;
            }

            .print-header {
                display: block !important;
            }

            .status-badge {
                border: 1px solid currentColor !important;
            }

            .insight-grid {
                grid-template-columns: 1fr 1fr !important;
            }

            @page {
                margin: 20mm;
            }
        }

        .print-header {
            display: none;
            text-align: center;
            margin-bottom: 24px;
        }

        .print-header h2 {
            font-size: 20px;
            font-weight: 700;
            color: black;
        }

        .print-header p {
            font-size: 13px;
            color: #64748b;
            margin-top: 4px;
        }
    </style>
</head>

<body class="has-sidebar">
    <?php include 'sidebar.php'; ?>

    <nav class="topbar no-print">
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
                <div class="user-avatar"><?= strtoupper(substr($_SESSION['nama'], 0, 1)) ?></div>
            </div>
            <a href="dashboard.php" class="btn-logout"
                style="background:transparent; border:1px solid var(--glass-border); color:var(--text-primary);">
                <span class="material-icons-outlined" style="font-size:18px;">dashboard</span> Beranda
            </a>
            <a href="../logout.php" class="btn-logout">
                <span class="material-icons-outlined" style="font-size:18px;">logout</span> Keluar
            </a>
        </div>
    </nav>

    <div class="dashboard-content">

        <div class="print-header">
            <h2>Laporan Statistik Perpustakaan Digital MAN Kapuas</h2>
            <p>Periode: <?= date('d F Y', strtotime($startDate)) ?> – <?= date('d F Y', strtotime($endDate)) ?></p>
            <p>Dicetak: <?= date('d F Y H:i') ?> | Oleh: <?= htmlspecialchars($_SESSION['nama']) ?></p>
        </div>

        <div class="page-header no-print">
            <div>
                <h1 style="font-size: 24px; font-weight: 700;">Laporan Statistik</h1>
                <p style="color: var(--text-muted); font-size: 14px;">Analitik dan rekap data perpustakaan.</p>
            </div>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <button class="btn btn-print" onclick="window.print()">
                    <span class="material-icons-outlined">print</span> Cetak
                </button>
                <button class="btn btn-pdf" onclick="unduhPDF()">
                    <span class="material-icons-outlined">picture_as_pdf</span> PDF
                </button>
                <a href="export_excel.php?start_date=<?= urlencode($startDate) ?>&end_date=<?= urlencode($endDate) ?>"
                    class="btn btn-excel">
                    <span class="material-icons-outlined">table_view</span> Excel
                </a>
            </div>
        </div>

        <!-- Global Stats -->
        <div class="stats-grid" style="margin-bottom: 24px;">
            <div class="stat-card">
                <div class="stat-icon books"><span class="material-icons-outlined">menu_book</span></div>
                <div class="stat-info">
                    <h3><?= $totalBuku ?></h3>
                    <p>Total Judul Buku</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon users"><span class="material-icons-outlined">group</span></div>
                <div class="stat-info">
                    <h3><?= $totalSiswa ?></h3>
                    <p>Total Siswa</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon borrow"><span class="material-icons-outlined">shopping_cart</span></div>
                <div class="stat-info">
                    <h3><?= $totalAktif ?></h3>
                    <p>Peminjaman Aktif</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon return" style="background:rgba(124,58,237,0.15);color:#a78bfa;">
                    <span class="material-icons-outlined">payments</span>
                </div>
                <div class="stat-info">
                    <h3>Rp <?= number_format($totalDenda, 0, ',', '.') ?></h3>
                    <p>Total Pendapatan Denda</p>
                </div>
            </div>
        </div>

        <!-- ==============================
             PREMIUM DATE RANGE FILTER
        ============================== -->
        <div class="filter-card no-print">
            <div class="filter-title">
                <span class="material-icons-outlined">date_range</span>
                Filter Rentang Tanggal Laporan
            </div>

            <!-- Shortcut Chips -->
            <div class="date-shortcuts">
                <button type="button" class="shortcut-chip" onclick="applyShortcut('today',this)">Hari Ini</button>
                <button type="button" class="shortcut-chip" onclick="applyShortcut('week',this)">Minggu Ini</button>
                <button type="button" class="shortcut-chip" onclick="applyShortcut('month',this)">Bulan Ini</button>
                <button type="button" class="shortcut-chip" onclick="applyShortcut('lastmonth',this)">Bulan
                    Lalu</button>
                <button type="button" class="shortcut-chip" onclick="applyShortcut('quarter',this)">3 Bulan
                    Terakhir</button>
                <button type="button" class="shortcut-chip" onclick="applyShortcut('year',this)">Tahun Ini</button>
            </div>

            <!-- Custom Date Pickers -->
            <form method="GET" id="filterForm">
                <input type="hidden" name="start_date" id="start_hidden" value="<?= htmlspecialchars($startDate) ?>">
                <input type="hidden" name="end_date" id="end_hidden" value="<?= htmlspecialchars($endDate) ?>">

                <div class="drp-range-row">
                    <!-- From picker -->
                    <div class="drp-calendar-wrap" id="from-wrap">
                        <div class="drp-btn" id="from-btn" onclick="toggleCal('from')">
                            <span class="material-icons-outlined drp-btn-icon">event</span>
                            <div class="drp-btn-text">
                                <span class="drp-btn-label">Dari Tanggal</span>
                                <span class="drp-btn-val"
                                    id="from-display"><?= date('d M Y', strtotime($startDate)) ?></span>
                            </div>
                            <span class="material-icons-outlined"
                                style="margin-left:auto;color:var(--text-muted);font-size:16px;">expand_more</span>
                        </div>
                        <div class="drp-calendar" id="from-cal">
                            <div class="cal-header">
                                <button type="button" class="cal-nav-btn"
                                    onclick="changeMonth('from',-1)">&#8249;</button>
                                <span class="cal-month-label" id="from-month-label"></span>
                                <button type="button" class="cal-nav-btn"
                                    onclick="changeMonth('from',1)">&#8250;</button>
                            </div>
                            <div class="cal-grid" id="from-grid"></div>
                            <div class="cal-footer">
                                <button type="button" class="cal-action-btn cal-clear"
                                    onclick="clearDate('from')">Hapus</button>
                                <button type="button" class="cal-action-btn cal-apply"
                                    onclick="closeCal('from')">Pilih</button>
                            </div>
                        </div>
                    </div>

                    <div class="drp-arrow-sep">
                        <span class="material-icons-outlined" style="font-size:22px;">arrow_forward</span>
                    </div>

                    <!-- To picker -->
                    <div class="drp-calendar-wrap" id="to-wrap">
                        <div class="drp-btn" id="to-btn" onclick="toggleCal('to')">
                            <span class="material-icons-outlined drp-btn-icon">event_available</span>
                            <div class="drp-btn-text">
                                <span class="drp-btn-label">Sampai Tanggal</span>
                                <span class="drp-btn-val"
                                    id="to-display"><?= date('d M Y', strtotime($endDate)) ?></span>
                            </div>
                            <span class="material-icons-outlined"
                                style="margin-left:auto;color:var(--text-muted);font-size:16px;">expand_more</span>
                        </div>
                        <div class="drp-calendar" id="to-cal">
                            <div class="cal-header">
                                <button type="button" class="cal-nav-btn"
                                    onclick="changeMonth('to',-1)">&#8249;</button>
                                <span class="cal-month-label" id="to-month-label"></span>
                                <button type="button" class="cal-nav-btn" onclick="changeMonth('to',1)">&#8250;</button>
                            </div>
                            <div class="cal-grid" id="to-grid"></div>
                            <div class="cal-footer">
                                <button type="button" class="cal-action-btn cal-clear"
                                    onclick="clearDate('to')">Hapus</button>
                                <button type="button" class="cal-action-btn cal-apply"
                                    onclick="closeCal('to')">Pilih</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="date-actions">
                    <button type="submit" class="btn btn-primary">
                        <span class="material-icons-outlined">filter_list</span> Terapkan Filter
                    </button>
                    <a href="laporan.php" class="btn btn-outline">
                        <span class="material-icons-outlined">refresh</span> Reset
                    </a>
                </div>
            </form>
        </div>

        <!-- Period Stats -->
        <h3 style="font-size:15px; font-weight:600; margin-bottom:14px; color:var(--text-secondary);">
            Statistik Periode: <?= date('d F Y', strtotime($startDate)) ?> – <?= date('d F Y', strtotime($endDate)) ?>
        </h3>
        <div class="period-stats">
            <div class="period-stat">
                <div class="period-stat-icon teal"><span class="material-icons-outlined">receipt_long</span></div>
                <div class="period-stat-info">
                    <h4><?= $statsPeriode['total_pinjam'] ?? 0 ?></h4>
                    <p>Total Peminjaman</p>
                </div>
            </div>
            <div class="period-stat">
                <div class="period-stat-icon green"><span class="material-icons-outlined">check_circle</span></div>
                <div class="period-stat-info">
                    <h4><?= $statsPeriode['total_kembali'] ?? 0 ?></h4>
                    <p>Sudah Dikembalikan</p>
                </div>
            </div>
            <div class="period-stat">
                <div class="period-stat-icon amber"><span class="material-icons-outlined">auto_stories</span></div>
                <div class="period-stat-info">
                    <h4><?= $statsPeriode['masih_pinjam'] ?? 0 ?></h4>
                    <p>Masih Dipinjam</p>
                </div>
            </div>
            <div class="period-stat">
                <div class="period-stat-icon red"><span class="material-icons-outlined">payments</span></div>
                <div class="period-stat-info">
                    <h4>Rp <?= number_format($statsPeriode['total_denda_periode'] ?? 0, 0, ',', '.') ?></h4>
                    <p>Denda Terkumpul</p>
                </div>
            </div>
        </div>

        <!-- Top 5 -->
        <div class="insight-grid">
            <div class="insight-card">
                <div class="insight-header">
                    <span class="material-icons-outlined">military_tech</span>
                    <h3>Top 5 Buku Terpopuler</h3>
                </div>
                <?php if ($top5Buku->num_rows > 0):
                    $idx = 0;
                    $rankColors = ['gold', 'silver', 'bronze', 'other', 'other'];
                    while ($row = $top5Buku->fetch_assoc()):
                        $rc = $rankColors[$idx] ?? 'other';
                        ?>
                        <div class="rank-item">
                            <span class="rank-num <?= $rc ?>"><?= $idx + 1 ?></span>
                            <div class="rank-info">
                                <div class="rank-title"><?= htmlspecialchars($row['judul']) ?></div>
                                <div class="rank-sub"><?= htmlspecialchars($row['penulis']) ?></div>
                            </div>
                            <span class="rank-count"><?= $row['total_pinjam'] ?>×</span>
                        </div>
                        <?php $idx++; endwhile; else: ?>
                    <div style="padding:24px;text-align:center;color:var(--text-muted);font-size:13px;">Belum ada data.
                    </div>
                <?php endif; ?>
            </div>

            <div class="insight-card">
                <div class="insight-header">
                    <span class="material-icons-outlined">workspace_premium</span>
                    <h3>Top 5 Siswa Teraktif</h3>
                </div>
                <?php if ($top5Siswa->num_rows > 0):
                    $idx = 0;
                    while ($row = $top5Siswa->fetch_assoc()):
                        $rc = $rankColors[$idx] ?? 'other';
                        ?>
                        <div class="rank-item">
                            <span class="rank-num <?= $rc ?>"><?= $idx + 1 ?></span>
                            <div class="rank-info">
                                <div class="rank-title"><?= htmlspecialchars($row['nama']) ?></div>
                                <div class="rank-sub">@<?= htmlspecialchars($row['username']) ?></div>
                            </div>
                            <span class="rank-count"><?= $row['total_pinjam'] ?>×</span>
                        </div>
                        <?php $idx++; endwhile; else: ?>
                    <div style="padding:24px;text-align:center;color:var(--text-muted);font-size:13px;">Belum ada data.
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- History Table -->
        <div class="section-card" style="padding: 24px;">
            <div class="section-header" style="margin-bottom: 16px;">
                <h2 class="section-title">
                    <span class="material-icons-outlined">table_chart</span>
                    Detail Riwayat Peminjaman
                    <span
                        style="font-size:12px;background:rgba(20,184,166,0.1);color:var(--primary-light);padding:2px 10px;border-radius:10px;font-weight:600;margin-left:8px;font-family:'Inter',sans-serif;">
                        <?= $jumlahLaporan ?> data
                    </span>
                </h2>
            </div>

            <?php if ($jumlahLaporan > 0): ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Peminjam</th>
                                <th>Judul Buku</th>
                                <th>Tgl Pinjam</th>
                                <th>Deadline</th>
                                <th>Tgl Kembali</th>
                                <th>Denda</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1;
                            while ($row = $dataLaporan->fetch_assoc()):
                                $isLate = $row['status'] === 'dipinjam' && strtotime(date('Y-m-d')) > strtotime($row['tanggal_kembali']);
                                $displayStatus = $isLate ? 'terlambat' : $row['status'];
                                ?>
                                <tr>
                                    <td style="color:var(--text-muted);"><?= $no++ ?></td>
                                    <td style="font-weight:500;"><?= htmlspecialchars($row['peminjam']) ?></td>
                                    <td>
                                        <?= htmlspecialchars($row['judul']) ?>
                                        <?php if ($row['isbn']): ?>
                                            <div style="font-size:11px;color:var(--text-muted);">ISBN:
                                                <?= htmlspecialchars($row['isbn']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= date('d/m/Y', strtotime($row['tanggal_pinjam'])) ?></td>
                                    <td><?= date('d/m/Y', strtotime($row['tanggal_kembali'])) ?></td>
                                    <td><?= $row['tanggal_dikembalikan'] ? date('d/m/Y', strtotime($row['tanggal_dikembalikan'])) : '<span style="color:var(--text-muted)">—</span>' ?>
                                    </td>
                                    <td>
                                        <?php if ($row['denda'] > 0): ?>
                                            <span style="color:#f87171;font-weight:600;">Rp
                                                <?= number_format($row['denda'], 0, ',', '.') ?></span>
                                        <?php else: ?><span style="color:var(--text-muted)">—</span><?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="status-badge <?= $displayStatus ?>">
                                            <?= ['dipinjam' => 'Dipinjam', 'dikembalikan' => 'Dikembalikan', 'terlambat' => 'Terlambat'][$displayStatus] ?? ucfirst($displayStatus) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div style="text-align:center;padding:48px;color:var(--text-muted);">
                    <span class="material-icons-outlined"
                        style="font-size:48px;opacity:0.4;display:block;margin-bottom:12px;">inbox</span>
                    <p>Tidak ada data pada periode <strong><?= date('d M Y', strtotime($startDate)) ?></strong> hingga
                        <strong><?= date('d M Y', strtotime($endDate)) ?></strong>.
                    </p>
                </div>
            <?php endif; ?>
        </div>

    </div><!-- /dashboard-content -->

    <script>
        // ===========================================================
        //  Custom Calendar Date Range Picker
        // ===========================================================
        const MONTHS_ID = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        const DAYS_ID = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

        // Current calendar view state
        const state = {
            from: { year: 0, month: 0, selected: null },
            to: { year: 0, month: 0, selected: null },
        };

        // Parse PHP dates
        function strToDate(s) {
            const [y, m, d] = s.split('-').map(Number);
            return new Date(y, m - 1, d);
        }
        function fmtISO(d) { return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; }
        function fmtID(d) { return `${String(d.getDate()).padStart(2, '0')} ${MONTHS_ID[d.getMonth()]} ${d.getFullYear()}`; }

        // Init from PHP values
        (function init() {
            const sd = strToDate('<?= $startDate ?>');
            const ed = strToDate('<?= $endDate ?>');
            state.from.selected = sd;
            state.from.year = sd.getFullYear(); state.from.month = sd.getMonth();
            state.to.selected = ed;
            state.to.year = ed.getFullYear(); state.to.month = ed.getMonth();
            renderCal('from'); renderCal('to');
        })();

        function renderCal(which) {
            const s = state[which];
            const today = new Date(); today.setHours(0, 0, 0, 0);

            // Month label
            document.getElementById(`${which}-month-label`).textContent = `${MONTHS_ID[s.month]} ${s.year}`;

            const grid = document.getElementById(`${which}-grid`);
            grid.innerHTML = '';

            // Day headers
            DAYS_ID.forEach(d => {
                const h = document.createElement('div');
                h.className = 'cal-weekday';
                h.textContent = d;
                grid.appendChild(h);
            });

            // First day offset
            const first = new Date(s.year, s.month, 1).getDay(); // 0=Sun
            for (let i = 0; i < first; i++) {
                const blank = document.createElement('div');
                blank.className = 'cal-day empty';
                grid.appendChild(blank);
            }

            const daysInMonth = new Date(s.year, s.month + 1, 0).getDate();

            // Get from/to selections for range highlight
            const selFrom = state.from.selected;
            const selTo = state.to.selected;

            for (let d = 1; d <= daysInMonth; d++) {
                const cell = document.createElement('div');
                cell.className = 'cal-day';
                cell.textContent = d;
                const thisDate = new Date(s.year, s.month, d);

                // today dot
                if (thisDate.getTime() === today.getTime()) cell.classList.add('today');

                // range highlight
                if (selFrom && selTo) {
                    const lo = selFrom < selTo ? selFrom : selTo;
                    const hi = selFrom < selTo ? selTo : selFrom;
                    if (thisDate > lo && thisDate < hi) cell.classList.add('in-range');
                    if (thisDate.getTime() === lo.getTime()) cell.classList.add('range-start');
                    if (thisDate.getTime() === hi.getTime()) cell.classList.add('range-end');
                } else if (selFrom && thisDate.getTime() === selFrom.getTime()) {
                    cell.classList.add('range-start');
                } else if (selTo && thisDate.getTime() === selTo.getTime()) {
                    cell.classList.add('range-end');
                }

                cell.addEventListener('click', () => selectDay(which, thisDate));
                grid.appendChild(cell);
            }
        }

        function selectDay(which, date) {
            state[which].selected = date;
            // Update hidden input & display
            document.getElementById(`${which === 'from' ? 'start' : 'end'}_hidden`).value = fmtISO(date);
            document.getElementById(`${which}-display`).textContent = fmtID(date);
            renderCal('from'); renderCal('to');
        }

        function changeMonth(which, delta) {
            const s = state[which];
            s.month += delta;
            if (s.month > 11) { s.month = 0; s.year++; }
            if (s.month < 0) { s.month = 11; s.year--; }
            renderCal(which);
        }

        function toggleCal(which) {
            const calEl = document.getElementById(`${which}-cal`);
            const btnEl = document.getElementById(`${which}-btn`);
            const isOpen = calEl.classList.contains('open');
            // close all first
            document.querySelectorAll('.drp-calendar').forEach(c => c.classList.remove('open'));
            document.querySelectorAll('.drp-btn').forEach(b => b.classList.remove('focused'));
            if (!isOpen) {
                calEl.classList.add('open');
                btnEl.classList.add('focused');
            }
        }

        function closeCal(which) {
            document.getElementById(`${which}-cal`).classList.remove('open');
            document.getElementById(`${which}-btn`).classList.remove('focused');
        }

        function clearDate(which) {
            state[which].selected = null;
            document.getElementById(`${which === 'from' ? 'start' : 'end'}_hidden`).value = '';
            document.getElementById(`${which}-display`).textContent = 'Pilih tanggal…';
            renderCal('from'); renderCal('to');
        }

        // Close calendars when clicking outside
        document.addEventListener('click', e => {
            document.querySelectorAll('.drp-calendar-wrap').forEach(wrap => {
                if (!wrap.contains(e.target)) {
                    wrap.querySelector('.drp-calendar').classList.remove('open');
                    wrap.querySelector('.drp-btn').classList.remove('focused');
                }
            });
        });

        // ===========================================================
        //  Shortcut chips
        // ===========================================================
        function applyShortcut(type, chipEl) {
            const today = new Date(); today.setHours(0, 0, 0, 0);
            let start, end;

            if (type === 'today') {
                start = end = new Date(today);
            } else if (type === 'week') {
                const day = today.getDay() || 7;
                start = new Date(today); start.setDate(today.getDate() - day + 1);
                end = new Date(today);
            } else if (type === 'month') {
                start = new Date(today.getFullYear(), today.getMonth(), 1);
                end = new Date(today);
            } else if (type === 'lastmonth') {
                start = new Date(today.getFullYear(), today.getMonth() - 1, 1);
                end = new Date(today.getFullYear(), today.getMonth(), 0);
            } else if (type === 'quarter') {
                start = new Date(today); start.setMonth(today.getMonth() - 3);
                end = new Date(today);
            } else if (type === 'year') {
                start = new Date(today.getFullYear(), 0, 1);
                end = new Date(today);
            }

            selectDay('from', start);
            selectDay('to', end);

            // Update calendar views
            state.from.year = start.getFullYear(); state.from.month = start.getMonth();
            state.to.year = end.getFullYear(); state.to.month = end.getMonth();
            renderCal('from'); renderCal('to');

            // Chip highlight
            document.querySelectorAll('.shortcut-chip').forEach(c => c.classList.remove('active'));
            chipEl.classList.add('active');

            setTimeout(() => document.getElementById('filterForm').submit(), 200);
        }

        // ===========================================================
        //  Export HTML to PDF via html2pdf.js
        // ===========================================================
        function unduhPDF() {
            // Sembunyikan elemen topbar dan filter header agar tidak ikut ter-PDF
            const topbar = document.querySelector('.topbar');
            const pageHeader = document.querySelector('.page-header');
            const filterCard = document.querySelector('.filter-card');
            const printHeader = document.querySelector('.print-header');

            topbar.style.display = 'none';
            pageHeader.style.display = 'none';
            filterCard.style.display = 'none';
            printHeader.style.display = 'block'; // tampilkan header khusus cetak ke pdf

            // Reset background colors untuk kualitas dokumen cerah (putih)
            const backupBodyBg = document.body.style.background;
            const backupColor = document.body.style.color;
            document.body.style.background = 'white';
            document.body.style.color = 'black';
            document.querySelector('.dashboard-content').style.padding = '10px';

            const elementTarget = document.querySelector('.dashboard-content');

            // Konfigurasi PDF Layout
            const opt = {
                margin: [10, 10, 10, 10], // top, left, bottom, right in mm
                filename: 'Laporan_Perpustakaan_<?= $startDate ?>_sampai_<?= $endDate ?>.pdf',
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { scale: 2, useCORS: true, backgroundColor: "#ffffff" },
                jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
            };

            // Memanggil PDF Generator Script Promise
            html2pdf().set(opt).from(elementTarget).save().then(() => {
                // Tampilkan kembali elemen UI setelah sukses merekam gambar
                topbar.style.display = '';
                pageHeader.style.display = 'flex';
                filterCard.style.display = 'block';
                printHeader.style.display = 'none';

                // Kembalikan tema darkmode
                document.body.style.background = backupBodyBg;
                document.body.style.color = backupColor;
                document.querySelector('.dashboard-content').style.padding = '';
            });
        }
    </script>
</body>

</html>
<?php
/**
 * Dashboard Admin
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
checkRole('admin');

// Hitung statistik
$totalBuku = $conn->query("SELECT COUNT(*) as total FROM buku")->fetch_assoc()['total'] ?? 0;
$totalUsers = $conn->query("SELECT COUNT(*) as total FROM users")->fetch_assoc()['total'] ?? 0;

$stmtActive = $conn->query("SELECT COUNT(*) as total FROM peminjaman WHERE status = 'dipinjam'");
$peminjamanAktif = $stmtActive->fetch_assoc()['total'] ?? 0;

$stmtReturn = $conn->query("SELECT COUNT(*) as total FROM peminjaman WHERE status = 'dikembalikan' AND DATE(tanggal_kembali) = CURDATE()");
$pengembalianHariIni = $stmtReturn->fetch_assoc()['total'] ?? 0;

// Peringatan Jatuh Tempo: Terlambat & Segera (H-2 sampai Hari H)
$queryAlerts = "
    SELECT 
        SUM(CASE WHEN DATEDIFF(tanggal_kembali, CURDATE()) < 0 THEN 1 ELSE 0 END) as total_terlambat,
        SUM(CASE WHEN DATEDIFF(tanggal_kembali, CURDATE()) BETWEEN 0 AND 2 THEN 1 ELSE 0 END) as total_segera
    FROM peminjaman 
    WHERE status = 'dipinjam'
";
$alertData = $conn->query($queryAlerts)->fetch_assoc();
$totalTerlambat = (int) ($alertData['total_terlambat'] ?? 0);
$totalSegera = (int) ($alertData['total_segera'] ?? 0);

// Aktivitas Terbaru
$aktivitasTerbaru = $conn->query("
    SELECT p.*, b.judul, u.nama 
    FROM peminjaman p 
    JOIN buku b ON p.buku_id = b.id 
    JOIN users u ON p.user_id = u.id 
    ORDER BY p.id DESC 
    LIMIT 5
");

// -------------------------------------------------------------------
// DATA UNTUK GRAFIK CHART.JS
// -------------------------------------------------------------------

// 1. Data Trend Peminjaman (6 Bulan Terakhir)
$trendBulan = [];
$trendJumlah = [];

// Buat array 6 bulan terakhir dengan nilai default 0
for ($i = 5; $i >= 0; $i--) {
    $bulanTahun = date('Y-m', strtotime("-$i months"));
    $namaBulan = date('M', strtotime("-$i months")); // Jan, Feb, dst
    $trendBulan[$bulanTahun] = $namaBulan;
    $trendJumlah[$bulanTahun] = 0;
}

$queryTrend = "
    SELECT DATE_FORMAT(tanggal_pinjam, '%Y-%m') as bulan, COUNT(*) as jumlah 
    FROM peminjaman 
    WHERE tanggal_pinjam >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY bulan
    ORDER BY bulan ASC
";
$resTrend = $conn->query($queryTrend);
if ($resTrend) {
    while ($row = $resTrend->fetch_assoc()) {
        $b = $row['bulan'];
        if (isset($trendJumlah[$b])) {
            $trendJumlah[$b] = (int) $row['jumlah'];
        }
    }
}
// Ekstrak nilai final (values) untuk dilempar ke JS
$labelBulanJs = array_values($trendBulan);
$dataTrendJs = array_values($trendJumlah);

// 2. Data 5 Buku Paling Sering Dipinjam (Terpopuler)
$bukuPopulerLabels = [];
$bukuPopulerData = [];

$queryPopuler = "
    SELECT b.judul, COUNT(p.id) as total_pinjam
    FROM peminjaman p
    JOIN buku b ON p.buku_id = b.id
    GROUP BY b.id
    ORDER BY total_pinjam DESC
    LIMIT 5
";
$resPopuler = $conn->query($queryPopuler);
if ($resPopuler) {
    while ($row = $resPopuler->fetch_assoc()) {
        $bukuPopulerLabels[] = substr($row['judul'], 0, 20) . (strlen($row['judul']) > 20 ? '...' : '');
        $bukuPopulerData[] = (int) $row['total_pinjam'];
    }
}

// 3. Data Persentase Kategori Buku (Pie Chart)
$kategoriLabels = [];
$kategoriData = [];
$kategoriWarna = ['#14b8a6', '#d4af37', '#f59e0b', '#3b82f6', '#ef4444', '#8b5cf6', '#10b981', '#f43f5e']; // Aesthetic colors

$queryKategori = "
    SELECT k.nama_kategori, COUNT(b.id) as total_buku
    FROM kategori k
    LEFT JOIN buku b ON k.id = b.kategori_id
    GROUP BY k.id
    ORDER BY total_buku DESC
";
$resKategori = $conn->query($queryKategori);
if ($resKategori) {
    while ($row = $resKategori->fetch_assoc()) {
        if ($row['total_buku'] > 0) { // Only show categories that have books
            $kategoriLabels[] = $row['nama_kategori'];
            $kategoriData[] = (int) $row['total_buku'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin — Perpustakaan Digital MAN Kapuas</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Poppins:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css?v=<?= filemtime(__DIR__ . '/../assets/css/dashboard.css') ?>">
    <script src="../assets/js/transitions.js" defer></script>
</head>

<body class="has-sidebar">
    <?php include 'sidebar.php'; ?>


    <!-- Topbar -->
    <nav class="topbar">
        <button class="menu-toggle" onclick="toggleAdminSidebar()">
            <span class="material-icons-outlined">menu</span>
        </button>
        <div class="topbar-brand">
            <div class="topbar-logo"><span class="material-icons-outlined">dashboard</span></div>
            <div class="topbar-title">Dashboard <span>Admin</span></div>
        </div>
        <div class="topbar-right">
            <div class="topbar-user">
                <div class="user-info">
                    <div class="user-name"><?= htmlspecialchars($_SESSION['nama']) ?></div>
                    <div class="user-role"><?= htmlspecialchars($_SESSION['role']) ?></div>
                </div>
                <div class="user-avatar"><?= strtoupper(substr($_SESSION['nama'], 0, 1)) ?></div>
            </div>
        </div>
    </nav>

    <!-- Dashboard Content -->
    <div class="dashboard-content">

        <div class="welcome-section">
            <h1 class="welcome-greeting">Selamat Datang, <span>
                    <?= htmlspecialchars($_SESSION['nama']) ?>
                </span></h1>
            <p class="welcome-subtitle">Panel Admin — Kelola seluruh sistem perpustakaan digital MAN Kapuas</p>
        </div>

        <?php if ($totalTerlambat > 0 || $totalSegera > 0): ?>
            <div class="due-alert">
                <div class="due-alert-icon">
                    <span class="material-icons-outlined">notification_important</span>
                </div>
                <div class="due-alert-content">
                    <h3 class="due-alert-title">Peringatan Jatuh Tempo!</h3>
                    <p class="due-alert-text">Terdapat peminjaman buku yang memerlukan perhatian:</p>
                    <ul class="due-alert-list">
                        <?php if ($totalTerlambat > 0): ?>
                            <li><strong style="color: #ef4444;"><?= $totalTerlambat ?> buku</strong> telah melewati batas waktu
                                pengembalian (Terlambat).</li>
                        <?php endif; ?>
                        <?php if ($totalSegera > 0): ?>
                            <li><strong style="color: #fbbf24;"><?= $totalSegera ?> buku</strong> akan jatuh tempo dalam waktu
                                dekat (H-2 hingga Hari H).</li>
                        <?php endif; ?>
                    </ul>
                    <a href="peminjaman.php" class="due-alert-link">
                        Lihat Data Peminjaman <span class="material-icons-outlined"
                            style="font-size: 14px;">arrow_forward</span>
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <!-- Statistics -->
        <div class="stats-grid">
            <a href="buku.php" class="stat-card" style="text-decoration: none; color: inherit;">
                <div class="stat-icon books"><span class="material-icons-outlined">menu_book</span></div>
                <div class="stat-info">
                    <h3><?= $totalBuku ?></h3>
                    <p>Total Buku (Kelola)</p>
                </div>
            </a>
            <a href="siswa.php" class="stat-card" style="text-decoration: none; color: inherit;">
                <div class="stat-icon users"><span class="material-icons-outlined">groups</span></div>
                <div class="stat-info">
                    <h3>
                        <?= $totalUsers ?>
                    </h3>
                    <p>Total Pengguna</p>
                </div>
            </a>
            <a href="peminjaman.php" class="stat-card" style="text-decoration: none; color: inherit;">
                <div class="stat-icon borrow"><span class="material-icons-outlined">shopping_cart</span></div>
                <div class="stat-info">
                    <h3><?= $peminjamanAktif ?></h3>
                    <p>Peminjaman Aktif</p>
                </div>
            </a>
            <a href="peminjaman.php" class="stat-card" style="text-decoration: none; color: inherit;">
                <div class="stat-icon return"><span class="material-icons-outlined">assignment_return</span></div>
                <div class="stat-info">
                    <h3><?= $pengembalianHariIni ?></h3>
                    <p>Pengembalian Hari Ini</p>
                </div>
            </a>
        </div>

        <!-- Charts Area -->
        <div class="charts-grid"
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 24px; margin-bottom: 24px;">
            <!-- Trend Peminjaman -->
            <div class="section-card" style="margin-bottom: 0; grid-column: 1 / -1;">
                <div class="section-header">
                    <h2 class="section-title">
                        <span class="material-icons-outlined">analytics</span>
                        Trend Peminjaman (6 Bulan Terakhir)
                    </h2>
                </div>
                <div style="position: relative; height: 300px; width: 100%;">
                    <canvas id="trendChart"></canvas>
                </div>
            </div>

            <!-- Top 5 Buku Terpopuler (Batang) -->
            <div class="section-card" style="margin-bottom: 0;">
                <div class="section-header">
                    <h2 class="section-title">
                        <span class="material-icons-outlined">bar_chart</span>
                        Top 5 Buku Terpopuler
                    </h2>
                </div>
                <div
                    style="position: relative; height: 300px; width: 100%; display: flex; justify-content: center; align-items: center;">
                    <?php if (empty($bukuPopulerData)): ?>
                        <p style="color: var(--text-muted); font-size: 13px;">Belum ada data peminjaman.</p>
                    <?php else: ?>
                        <canvas id="populerChart"></canvas>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Persentase Kategori Buku (Lingkaran) -->
            <div class="section-card" style="margin-bottom: 0;">
                <div class="section-header">
                    <h2 class="section-title">
                        <span class="material-icons-outlined">pie_chart</span>
                        Kategori Buku
                    </h2>
                </div>
                <div
                    style="position: relative; height: 300px; width: 100%; display: flex; justify-content: center; align-items: center;">
                    <?php if (empty($kategoriData)): ?>
                        <p style="color: var(--text-muted); font-size: 13px;">Belum ada data buku.</p>
                    <?php else: ?>
                        <canvas id="kategoriChart"></canvas>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="section-card">
            <div class="section-header">
                <h2 class="section-title">
                    <span class="material-icons-outlined">history</span>
                    Aktivitas Terbaru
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
                    <p>Belum ada aktivitas terbaru.</p>
                    <p style="margin-top:8px;font-size:12px;color:var(--text-muted);">Aktivitas peminjaman & pengembalian
                        akan muncul di sini.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Chart.js Setup -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        document.addEventListener("DOMContentLoaded", function () {
            // Tema Warna Dark Mode
            Chart.defaults.color = 'rgba(240, 237, 230, 0.65)';
            Chart.defaults.font.family = "'Inter', sans-serif";

            // Common Aesthetic Options
            const commonOptions = {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    tooltip: {
                        backgroundColor: 'rgba(15, 23, 42, 0.9)',
                        titleColor: '#d4af37',
                        bodyColor: 'rgba(255, 255, 255, 0.9)',
                        borderColor: 'rgba(212, 175, 55, 0.3)',
                        borderWidth: 1,
                        padding: 12,
                        cornerRadius: 8,
                        displayColors: true,
                        boxPadding: 6
                    }
                }
            };

            // 1. Render Trend Peminjaman (Line/Bar Chart)
            const trendCtx = document.getElementById('trendChart');
            if (trendCtx) {
                const ctxTrend = trendCtx.getContext('2d');
                const gradientTrend = ctxTrend.createLinearGradient(0, 0, 0, 300);
                gradientTrend.addColorStop(0, 'rgba(20, 184, 166, 0.5)');
                gradientTrend.addColorStop(1, 'rgba(20, 184, 166, 0.05)');

                new Chart(trendCtx, {
                    type: 'line', // Switched to line for better trend visualization
                    data: {
                        labels: <?= json_encode($labelBulanJs) ?>,
                        datasets: [{
                            label: 'Total Peminjaman',
                            data: <?= json_encode($dataTrendJs) ?>,
                            backgroundColor: gradientTrend,
                            borderColor: '#14b8a6',
                            borderWidth: 3,
                            fill: true,
                            tension: 0.4, // Smooth curves
                            pointBackgroundColor: '#0f172a',
                            pointBorderColor: '#14b8a6',
                            pointBorderWidth: 2,
                            pointRadius: 4,
                            pointHoverRadius: 6
                        }]
                    },
                    options: {
                        ...commonOptions,
                        animation: {
                            x: {
                                duration: 1500,
                                from: 0
                            },
                            y: {
                                type: 'number',
                                easing: 'easeOutExpo', // Lebih mulus dan elegan dari Elastic
                                duration: 1500,
                                from: 0,
                                delay(ctx) {
                                    if (ctx.type !== 'data' || ctx.xStarted) return 0;
                                    ctx.xStarted = true;
                                    return ctx.index * 100; // cascade effect lebih rapat
                                }
                            }
                        },
                        plugins: { ...commonOptions.plugins, legend: { display: false } },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: { precision: 0, color: 'rgba(255, 255, 255, 0.5)' },
                                grid: { color: 'rgba(255, 255, 255, 0.03)' },
                                border: { display: false }
                            },
                            x: {
                                ticks: { color: 'rgba(255, 255, 255, 0.5)' },
                                grid: { display: false },
                                border: { display: false }
                            }
                        }
                    }
                });
            }

            // 2. Render Buku Terpopuler (Horizontal Bar Chart)
            const populerCtx = document.getElementById('populerChart');
            if (populerCtx) {
                const ctxPop = populerCtx.getContext('2d');
                const gradientGold = ctxPop.createLinearGradient(0, 0, 300, 0);
                gradientGold.addColorStop(0, '#b38728');
                gradientGold.addColorStop(1, '#fcf6ba');

                const gradientGreen = ctxPop.createLinearGradient(0, 0, 300, 0);
                gradientGreen.addColorStop(0, '#094726');
                gradientGreen.addColorStop(1, '#14b8a6');

                const gradientBlue = ctxPop.createLinearGradient(0, 0, 300, 0);
                gradientBlue.addColorStop(0, '#1e3a8a');
                gradientBlue.addColorStop(1, '#3b82f6');

                const gradientOrange = ctxPop.createLinearGradient(0, 0, 300, 0);
                gradientOrange.addColorStop(0, '#9a3412');
                gradientOrange.addColorStop(1, '#f59e0b');

                const gradientRed = ctxPop.createLinearGradient(0, 0, 300, 0);
                gradientRed.addColorStop(0, '#7f1d1d');
                gradientRed.addColorStop(1, '#ef4444');

                // Custom Plugin: Menggambar atas tabung 3D (Cylinder Top) pada Bar Chart
                const draw3DTopPlugin = {
                    id: 'draw3DTop',
                    afterDatasetsDraw(chart) {
                        const { ctx, data, scales: { x, y } } = chart;
                        ctx.save();
                        chart.getDatasetMeta(0).data.forEach((bar, index) => {
                            const yVal = bar.y;
                            const xVal = bar.x;
                            const width = bar.width;
                            const height = bar.height;
                            const radius = width / 2;

                            // Warna tutup tabung (lebih terang untuk efek 3D cahaya dari atas)
                            const colorStart = data.datasets[0].backgroundColor[index] ? 'rgba(255,255,255,0.4)' : 'rgba(255,255,255,0.4)';
                            ctx.fillStyle = colorStart;

                            ctx.beginPath();
                            // Menggambar elips pipih di atas batang
                            ctx.ellipse(xVal, yVal + 1, radius, radius * 0.4, 0, 0, 2 * Math.PI);
                            ctx.fill();
                            ctx.closePath();
                        });
                        ctx.restore();
                    }
                };
                
                new Chart(populerCtx, {
                    type: 'bar',
                    data: {
                        labels: <?= json_encode($bukuPopulerLabels) ?>,
                        datasets: [{
                            label: 'Kali Dipinjam',
                            data: <?= json_encode($bukuPopulerData) ?>,
                            backgroundColor: [gradientGold, gradientGreen, gradientBlue, gradientOrange, gradientRed],
                            borderRadius: { topLeft: 0, topRight: 0, bottomLeft: 0, bottomRight: 0 }, // Tidak di-round karena akan diberi elips 3d
                            borderWidth: 0,
                            barThickness: 40, // Batang tebal untuk tabung
                            hoverBackgroundColor: 'rgba(255,255,255,0.2)' 
                        }]
                    },
                    options: {
                        ...commonOptions,
                        animation: {
                            duration: 1500,
                            easing: 'easeOutExpo', // Sangat halus tanpa pantulan patah-patah
                            delay: (context) => {
                                let delay = 0;
                                if (context.type === 'data' && context.mode === 'default' && !context.dropped) {
                                    delay = context.dataIndex * 150 + 200; // Efek domino lebih cepat
                                    context.dropped = true;
                                }
                                return delay;
                            },
                        },
                        plugins: { ...commonOptions.plugins, legend: { display: false } },
                        scales: {
                            x: {
                                grid: { display: false },
                                border: { display: false },
                                ticks: { 
                                    color: 'rgba(240, 237, 230, 0.8)', 
                                    font: {weight: '600', size: 12},
                                    maxRotation: 45, 
                                    minRotation: 0
                                }
                            },
                            y: {
                                beginAtZero: true,
                                ticks: { precision: 0, color: 'rgba(255, 255, 255, 0.5)' },
                                grid: { color: 'rgba(255, 255, 255, 0.05)', borderDash: [5, 5] },
                                border: { display: false }
                            }
                        }
                    },
                    plugins: [draw3DTopPlugin, {
                        beforeDraw: (chart) => {
                            const ctx = chart.canvas.getContext('2d');
                            ctx.save();
                            // Bayangan dalam (Glow & Depth) untuk menonjolkan tabung 3D
                            ctx.shadowColor = 'rgba(0, 0, 0, 0.6)'; 
                            ctx.shadowBlur = 15;
                            ctx.shadowOffsetX = 8;
                            ctx.shadowOffsetY = 8;
                        },
                        afterDraw: (chart) => {
                            chart.canvas.getContext('2d').restore();
                        }
                    }]
                });
            }

            // 3. Render Persentase Kategori (3D Embossed Doughnut Chart)
            const kategoriCtx = document.getElementById('kategoriChart');
            if (kategoriCtx) {
                // Konfigurasi Gradien Radial untuk efek cembung (Emboss/3D Sphere) kepingan donat
                const get3DGradient = (ctx, startColor, endColor) => {
                    // Karena chart merotasi, linear gradient standar sudah cukup memberi efek cahaya mengkilap
                    const gradient = ctx.createLinearGradient(0, 0, 200, 200);
                    gradient.addColorStop(0, startColor); 
                    gradient.addColorStop(1, endColor);
                    return gradient;
                };

                const kCtx = kategoriCtx.getContext('2d');
                const colors3D = [
                    get3DGradient(kCtx, '#fcf6ba', '#b38728'), // Gold 3D
                    get3DGradient(kCtx, '#2dd4bf', '#0f766e'), // Teal 3D
                    get3DGradient(kCtx, '#c084fc', '#6b21a8'), // Purple 3D
                    get3DGradient(kCtx, '#fb7185', '#be123c'), // Pink 3D
                    get3DGradient(kCtx, '#60a5fa', '#1d4ed8'), // Blue 3D
                    get3DGradient(kCtx, '#34d399', '#047857'), // Emerald 3D
                    get3DGradient(kCtx, '#fb923c', '#9a3412')  // Orange 3D
                ];

                new Chart(kategoriCtx, {
                    type: 'doughnut',
                    data: {
                        labels: <?= json_encode($kategoriLabels) ?>,
                        datasets: [{
                            data: <?= json_encode($kategoriData) ?>,
                            backgroundColor: colors3D,
                            borderWidth: 6, // Jarak super tebal antar kepingan
                            borderColor: '#0b1d16', // Latar gelap agar seperti terbelah
                            hoverOffset: 20, // Loncat jauh (Popup 3D effect) saat di-hover
                        }]
                    },
                    options: {
                        ...commonOptions,
                        animation: {
                            animateScale: true, 
                            animateRotate: true, 
                            duration: 1500,
                            easing: 'easeOutExpo' // Sangat mulus
                        },
                        cutout: '65%', // Ruang tengah pas
                        plugins: {
                            ...commonOptions.plugins,
                            legend: {
                                position: 'right',
                                align: 'center',
                                labels: {
                                    color: 'rgba(255, 255, 255, 0.9)',
                                    boxWidth: 16,
                                    usePointStyle: true,
                                    padding: 22,
                                    font: { size: 14, family: "'Poppins', sans-serif", weight: '600' }
                                }
                            }
                        },
                        layout: {
                            padding: { left: 10, right: 30, top: 20, bottom: 20 }
                        }
                    },
                    plugins: [{
                        beforeDraw: (chart) => {
                            const ctx = chart.canvas.getContext('2d');
                            ctx.save();
                            // Bayangan 3D Ekstrusi Pejal (Hard Shadow)
                            ctx.shadowColor = 'rgba(0, 0, 0, 0.8)'; 
                            ctx.shadowBlur = 20;
                            ctx.shadowOffsetX = -8; // Bayangan jatuh serong 
                            ctx.shadowOffsetY = 15;
                        },
                        afterDraw: (chart) => {
                            chart.canvas.getContext('2d').restore();
                        }
                    }]
                });
            }
        });
    </script>
</body>

</html>

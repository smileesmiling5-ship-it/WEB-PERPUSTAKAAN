<?php

/**
 * Peminjaman Saya — Siswa Dashboard
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
checkRole('siswa');

$pageTitle = 'Peminjaman Saya';
$userId = $_SESSION['user_id'];

// Statistik peminjaman
$stmtStats = $conn->prepare("
    SELECT 
        SUM(CASE WHEN status = 'dipinjam' THEN 1 ELSE 0 END) as aktif,
        SUM(CASE WHEN status = 'dipinjam' AND tanggal_kembali < CURDATE() THEN 1 ELSE 0 END) as terlambat,
        SUM(CASE WHEN status = 'dikembalikan' THEN 1 ELSE 0 END) as selesai,
        COUNT(*) as total,
        SUM(denda) as total_denda
    FROM peminjaman WHERE user_id = ?
");
$stmtStats->bind_param("i", $userId);
$stmtStats->execute();
$stats = $stmtStats->get_result()->fetch_assoc();

$jumlahDipinjam = (int) $stats['aktif'];

// Ambil peminjaman aktif & booking
$stmtAktif = $conn->prepare("
    SELECT p.*, b.judul, b.penulis, b.isbn, b.rak_id, b.kategori_id, b.penerbit, b.cover, b.file_ebook, k.nama_kategori, r.nama_rak
    FROM peminjaman p
    JOIN buku b ON p.buku_id = b.id
    LEFT JOIN kategori k ON b.kategori_id = k.id
    LEFT JOIN rak r ON b.rak_id = r.id
    WHERE p.user_id = ? AND (p.status = 'dipinjam' OR p.status = 'booking')
    ORDER BY p.tanggal_kembali ASC
");
$stmtAktif->bind_param("i", $userId);
$stmtAktif->execute();
$pinjamanAktif = $stmtAktif->get_result();

// Ambil riwayat selesai (dikembalikan)
$stmtSelesai = $conn->prepare("
    SELECT p.*, b.judul, b.penulis, b.kategori_id, b.cover, k.nama_kategori
    FROM peminjaman p
    JOIN buku b ON p.buku_id = b.id
    LEFT JOIN kategori k ON b.kategori_id = k.id
    WHERE p.user_id = ? AND p.status = 'dikembalikan'
    ORDER BY p.tanggal_dikembalikan DESC
    LIMIT 5
");
$stmtSelesai->bind_param("i", $userId);
$stmtSelesai->execute();
$pinjamanSelesai = $stmtSelesai->get_result();
$loanFlash = $_SESSION['loan_flash'] ?? null;
unset($_SESSION['loan_flash']);

// Warna kategori
$catColors = [
    1 => ['#059669', '#10b981'],
    2 => ['#2563eb', '#3b82f6'],
    3 => ['#7c3aed', '#8b5cf6'],
    4 => ['#dc2626', '#ef4444'],
    5 => ['#d97706', '#f59e0b'],
    6 => ['#0891b2', '#06b6d4'],
    7 => ['#4338ca', '#6366f1'],
    8 => ['#be185d', '#ec4899'],
];
?>
<!DOCTYPE html>
<html lang="id" class="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Peminjaman Saya — Perpustakaan Digital</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Poppins:wght@600;700;800&display=swap"
        rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet">
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            corePlugins: {
                preflight: false,
            }
        }
    </script>
    <style>
        .glass-card {
            background: rgba(30, 41, 59, 0.45);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(148, 163, 184, 0.18);
            box-shadow: 0 6px 20px rgba(15, 23, 42, 0.35);
        }

        .animate-fade-in-up {
            animation: fadeInUp 0.5s ease-out forwards;
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(10px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .progress-glow-safe {
            box-shadow: 0 0 10px rgba(16, 185, 129, 0.2);
        }

        .progress-glow-warning {
            box-shadow: 0 0 10px rgba(245, 158, 11, 0.2);
        }

        .progress-glow-danger {
            box-shadow: 0 0 10px rgba(239, 68, 68, 0.2);
        }

        .line-clamp-2 {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        @media (max-width: 768px) {
            .glass-card {
                backdrop-filter: blur(8px);
            }

            .loan-hero {
                border-radius: 1.5rem;
                padding: 1.25rem;
            }

            .loan-stats {
                gap: 0.75rem;
            }

            .loan-tabs {
                width: 100%;
                display: flex;
            }

            .loan-tabs .tab-btn {
                flex: 1;
                justify-content: center;
                padding: 0.65rem 0.8rem;
                font-size: 11px;
            }

            .loan-card {
                border-radius: 1.6rem;
                padding: 1rem;
                gap: 1rem;
            }
        }
    </style>
</head>

<body class="bg-slate-900 text-slate-300 font-['Inter']">
    <?php include 'sidebar.php'; ?>

    <main class="lg:ml-[240px] min-h-screen">
        <div class="max-w-7xl mx-auto px-4 lg:px-6 pt-20 pb-16">
            <?php if ($loanFlash): ?>
                <div
                    class="mb-6 rounded-2xl border px-4 py-3 text-sm font-semibold <?= $loanFlash['type'] === 'warning'
                        ? 'bg-amber-500/10 border-amber-400/40 text-amber-200'
                        : 'bg-slate-800 border-slate-600 text-slate-200' ?>">
                    <?= htmlspecialchars($loanFlash['msg']) ?>
                </div>
            <?php endif; ?>

            <!-- Page Header -->
            <header class="loan-hero mb-6 animate-fade-in-up glass-card rounded-2xl p-5 lg:p-6">
                <div class="flex items-center gap-2 mb-1">
                    <div class="w-6 h-1 bg-teal-500 rounded-full"></div>
                    <span class="text-[9px] font-black text-teal-400 uppercase tracking-[2px]">Manajemen
                        Digital</span>
                </div>
                <h1 class="text-2xl lg:text-4xl font-black text-slate-50 tracking-tight leading-none mb-2">Peminjaman
                    <span class="text-transparent bg-clip-text bg-gradient-to-r from-teal-400 to-cyan-400">Saya</span>
                </h1>
                <p class="text-xs lg:text-sm text-slate-400 font-medium lg:max-w-3xl leading-relaxed italic">Kelola
                    daftar buku yang sedang kamu pinjam dan pantau batas waktu pengembalian tepat waktu.</p>
            </header>

            <!-- Stats Grid -->
            <div class="loan-stats grid grid-cols-2 sm:grid-cols-4 gap-3 mb-6 animate-fade-in-up"
                style="animation-delay: 0.1s">
                <!-- Stat 1: Aktif -->
                <div class="glass-card p-4 rounded-2xl border border-slate-700 relative overflow-hidden group">
                    <div
                        class="absolute -right-4 -bottom-4 w-20 h-20 bg-amber-500/10 rounded-full blur-2xl group-hover:bg-amber-500/20 transition-all">
                    </div>
                    <div
                        class="w-8 h-8 rounded-xl bg-amber-500/10 flex items-center justify-center text-amber-400 mb-3 ring-1 ring-amber-500/20">
                        <span class="material-icons-outlined text-lg">auto_stories</span>
                    </div>
                    <div class="text-2xl font-black text-slate-100 leading-none relative z-10">
                        <?= $stats['aktif'] ?? 0 ?>
                    </div>
                    <div class="text-[9px] font-bold text-slate-400 uppercase tracking-wide mt-1 italic relative z-10">
                        Sedang Pinjam</div>
                </div>

                <!-- Stat 2: Terlambat -->
                <div class="glass-card p-4 rounded-2xl border border-slate-700 relative overflow-hidden group">
                    <div
                        class="absolute -right-4 -bottom-4 w-20 h-20 bg-red-500/10 rounded-full blur-2xl group-hover:bg-red-500/20 transition-all">
                    </div>
                    <div
                        class="w-8 h-8 rounded-xl bg-red-500/10 flex items-center justify-center text-red-400 mb-3 ring-1 ring-red-500/20">
                        <span class="material-icons-outlined text-lg">notification_important</span>
                    </div>
                    <div class="text-2xl font-black text-red-500 leading-none relative z-10">
                        <?= $stats['terlambat'] ?? 0 ?>
                    </div>
                    <div class="text-[9px] font-bold text-slate-400 uppercase tracking-wide mt-1 italic relative z-10">
                        Terlambat
                    </div>
                </div>

                <!-- Stat 3: Total -->
                <div class="glass-card p-4 rounded-2xl border border-slate-700 relative overflow-hidden group">
                    <div
                        class="absolute -right-4 -bottom-4 w-20 h-20 bg-teal-500/10 rounded-full blur-2xl group-hover:bg-teal-500/20 transition-all">
                    </div>
                    <div
                        class="w-8 h-8 rounded-xl bg-teal-500/10 flex items-center justify-center text-teal-400 mb-3 ring-1 ring-teal-500/20">
                        <span class="material-icons-outlined text-lg">receipt_long</span>
                    </div>
                    <div class="text-2xl font-black text-slate-100 leading-none relative z-10">
                        <?= $stats['total'] ?? 0 ?>
                    </div>
                    <div class="text-[9px] font-bold text-slate-400 uppercase tracking-wide mt-1 italic relative z-10">
                        Total Pinjam</div>
                </div>

                <!-- Stat 4: Denda -->
                <div class="glass-card p-4 rounded-2xl border border-slate-700 relative overflow-hidden group">
                    <div
                        class="absolute -right-4 -bottom-4 w-20 h-20 bg-violet-500/10 rounded-full blur-2xl group-hover:bg-violet-500/20 transition-all">
                    </div>
                    <div
                        class="w-8 h-8 rounded-xl bg-violet-500/10 flex items-center justify-center text-violet-400 mb-3 ring-1 ring-violet-500/20">
                        <span class="material-icons-outlined text-lg">payments</span>
                    </div>
                    <div class="text-xl font-black text-slate-100 leading-none relative z-10 truncate mt-1">Rp
                        <?= number_format($stats['total_denda'] ?? 0, 0, ',', '.') ?>
                    </div>
                    <div class="text-[9px] font-bold text-slate-400 uppercase tracking-wide mt-1 italic relative z-10">
                        Total Denda</div>
                </div>
            </div>

            <!-- Flash Messages -->
            <?php if (isset($_SESSION['flash_success'])): ?>
                <div
                    class="mb-10 p-5 bg-teal-500/10 border border-teal-500/20 rounded-3xl flex items-center gap-4 animate-fade-in-up">
                    <div class="w-10 h-10 rounded-full bg-teal-500/20 flex items-center justify-center text-teal-400">
                        <span class="material-icons-outlined">check_circle</span>
                    </div>
                    <div class="text-sm font-medium text-teal-100"><?= htmlspecialchars($_SESSION['flash_success']) ?>
                    </div>
                </div>
                <?php unset($_SESSION['flash_success']); ?>
            <?php endif; ?>

            <!-- Late Warning Banner -->
            <?php if ((int) ($stats['terlambat'] ?? 0) > 0): ?>
                <div
                    class="mb-6 p-4 bg-red-500/10 border border-red-500/20 rounded-2xl flex flex-col md:flex-row items-center gap-4 animate-pulse shadow-sm">
                    <div class="w-10 h-10 rounded-xl bg-red-500/20 flex items-center justify-center text-red-500 shrink-0">
                        <span class="material-icons-outlined text-xl">warning</span>
                    </div>
                    <div class="flex-1 text-center md:text-left">
                        <h4 class="text-red-500 font-black text-sm leading-tight mb-0.5">Peringatan Keterlambatan!</h4>
                        <p class="text-[10px] text-red-200 font-medium italic">Kamu memiliki <?= $stats['terlambat'] ?> buku
                            yang lewat jatuh tempo. Harap segera dikembalikan ke petugas.</p>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Navigation Tabs -->
            <div
                class="loan-tabs flex flex-wrap p-1.5 bg-slate-800/80 backdrop-blur-md shadow-sm border border-slate-700 rounded-2xl mb-6 inline-flex group gap-1.5">
                <button onclick="switchTab('aktif', this)"
                    class="tab-btn px-5 py-2.5 rounded-xl text-[10px] font-black uppercase tracking-wide flex items-center gap-2 transition-all cursor-pointer active bg-teal-500 text-slate-900 shadow-sm shadow-teal-500/20">
                    <span class="material-icons-outlined text-sm">hourglass_empty</span>
                    Aktif
                    <span
                        class="min-w-[1.25rem] h-5 px-1 rounded-full bg-slate-900/20 flex items-center justify-center text-[9px] font-black"><?= $stats['aktif'] ?? 0 ?></span>
                </button>
                <button onclick="switchTab('selesai', this)"
                    class="tab-btn px-5 py-2.5 rounded-xl text-[10px] font-black uppercase tracking-wide flex items-center gap-2 transition-all cursor-pointer text-slate-400 hover:text-slate-200 hover:bg-slate-700/50">
                    <span class="material-icons-outlined text-sm">history</span>
                    Riwayat
                </button>
            </div>

            <!-- Tab: Aktif -->
            <div id="tab-aktif" class="tab-content block space-y-6">
                <?php if ($pinjamanAktif->num_rows > 0): ?>
                    <?php while ($row = $pinjamanAktif->fetch_assoc()):
                        $tglPinjam = new DateTime($row['tanggal_pinjam']);
                        $tglKembali = new DateTime($row['tanggal_kembali']);
                        $today = new DateTime();
                        $diff = $today->diff($tglKembali);
                        $isLate = $today > $tglKembali;

                        $totalDays = max(1, $tglPinjam->diff($tglKembali)->days);
                        $elapsedDays = $tglPinjam->diff($today)->days;
                        $progress = min(100, ($elapsedDays / $totalDays) * 100);

                        if ($isLate) {
                            $status = 'danger';
                            $color = 'text-red-500';
                            $bg = 'bg-red-500';
                            $glow = 'shadow-md shadow-red-500/20';
                        } elseif ($diff->days <= 2) {
                            $status = 'warning';
                            $color = 'text-amber-400';
                            $bg = 'bg-amber-500';
                            $glow = 'shadow-md shadow-amber-500/20';
                        } else {
                            $status = 'safe';
                            $color = 'text-teal-400';
                            $bg = 'bg-teal-500';
                            $glow = 'shadow-md shadow-teal-500/20';
                        }
                        ?>
                        <div
                            class="loan-card glass-card rounded-2xl p-4 lg:p-5 flex flex-col md:flex-row gap-5 relative overflow-hidden group hover:border-slate-500 hover:shadow-md transition-all duration-500 animate-fade-in-up">
                            <!-- Book Cover -->
                            <div class="w-full md:w-24 lg:w-28 shrink-0">
                                <div class="aspect-[2/3] rounded-xl overflow-hidden shadow-sm border border-slate-700 relative">
                                    <?php if (!empty($row['cover']) && file_exists('../uploads/covers/' . $row['cover'])): ?>
                                        <img src="../uploads/covers/<?= htmlspecialchars($row['cover']) ?>"
                                            class="w-full h-full object-cover">
                                    <?php else: ?>
                                        <div class="w-full h-full bg-slate-900 flex items-center justify-center">
                                            <span class="material-icons-outlined text-3xl text-slate-600">book</span>
                                        </div>
                                    <?php endif; ?>
                                    <div
                                        class="absolute inset-0 bg-gradient-to-t from-slate-900/80 to-transparent flex items-end p-2 pb-2">
                                        <span
                                            class="px-2 py-0.5 rounded flex-wrap bg-slate-800/80 backdrop-blur border border-slate-600 text-[8px] font-black text-slate-200 tracking-widest uppercase">
                                            <?= htmlspecialchars(mb_strimwidth($row['nama_kategori'] ?? '', 0, 15, '...')) ?>
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Book Content -->
                            <div class="flex-1 min-w-0 flex flex-col justify-between py-0.5">
                                <div>
                                    <h3
                                        class="text-base lg:text-lg font-black text-slate-100 leading-tight mb-1 line-clamp-2 group-hover:text-teal-400 transition-colors">
                                        <?= htmlspecialchars($row['judul']) ?>
                                    </h3>
                                    <p class="text-[10px] lg:text-xs text-slate-400 font-bold uppercase tracking-wide mb-4">
                                        <?= htmlspecialchars($row['penulis']) ?>
                                    </p>

                                    <div class="flex flex-wrap gap-3 lg:gap-4 mb-4">
                                        <div class="flex items-center gap-2">
                                            <div
                                                class="w-7 h-7 rounded-lg bg-slate-900 flex items-center justify-center text-slate-400 border border-slate-700">
                                                <span class="material-icons-outlined text-xs">calendar_today</span>
                                            </div>
                                            <div class="flex flex-col">
                                                <span
                                                    class="text-[8px] font-black text-slate-500 uppercase tracking-wide italic">Pinjam</span>
                                                <span
                                                    class="text-[10px] font-bold text-slate-200"><?= date('d M Y', strtotime($row['tanggal_pinjam'])) ?></span>
                                            </div>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <div
                                                class="w-7 h-7 rounded-lg bg-red-500/10 flex items-center justify-center text-red-400 border border-red-500/20">
                                                <span class="material-icons-outlined text-xs">event_busy</span>
                                            </div>
                                            <div class="flex flex-col">
                                                <span
                                                    class="text-[8px] font-black text-red-400/80 uppercase tracking-wide italic">Batas</span>
                                                <span
                                                    class="text-[10px] font-bold text-red-400"><?= date('d M Y', strtotime($row['tanggal_kembali'])) ?></span>
                                            </div>
                                        </div>
                                        <?php if ($row['nama_rak']): ?>
                                            <div class="flex items-center gap-2">
                                                <div
                                                    class="w-7 h-7 rounded-lg bg-slate-900 flex items-center justify-center text-slate-400 border border-slate-700">
                                                    <span class="material-icons-outlined text-xs">room</span>
                                                </div>
                                                <div class="flex flex-col">
                                                    <span
                                                        class="text-[8px] font-black text-slate-500 uppercase tracking-wide italic">Rak</span>
                                                    <span
                                                        class="text-[10px] font-bold text-slate-200"><?= htmlspecialchars($row['nama_rak']) ?></span>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="mb-1">
                                    <div class="flex justify-between items-end mb-2">
                                        <span class="text-[9px] font-black text-slate-400 uppercase tracking-[1px] italic">Waktu
                                            Pinjam</span>
                                        <span class="text-[10px] font-black <?= $color ?> uppercase tracking-widest">
                                            <?php if ($isLate): ?> Terlambat <?= $diff->days ?> Hari
                                            <?php elseif ($diff->days == 0): ?> Terakhir Hari Ini!
                                            <?php else: ?>             <?= $diff->days ?> Hari Tersisa
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                    <div class="h-1.5 w-full bg-slate-900 rounded-full overflow-hidden border border-slate-800">
                                        <div class="h-full <?= $bg ?> rounded-full transition-all duration-1000 <?= $glow ?>"
                                            style="width: <?= $progress ?>%"></div>
                                    </div>
                                </div>
                            </div>

                            <!-- Actions -->
                            <div
                                class="w-full md:w-40 lg:w-44 shrink-0 flex flex-col items-stretch md:items-end justify-center gap-2.5 md:pl-5 md:border-l md:border-slate-700">
                                <?php if ($row['status'] === 'dipinjam'): ?>
                                    <?php if (!empty($row['file_ebook']) && file_exists('../uploads/ebooks/' . $row['file_ebook'])): ?>
                                        <a href="baca.php?id=<?= $row['id'] ?>"
                                            class="w-full flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-teal-500/10 border border-teal-500/20 text-teal-400 hover:bg-teal-500 hover:text-slate-900 transition-all group/btn text-[10px] font-black uppercase tracking-wide no-underline">
                                            <span class="material-icons-outlined text-sm">menu_book</span>
                                            Baca E-Book
                                        </a>
                                    <?php else: ?>
                                        <button type="button" disabled
                                            class="w-full flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-slate-900 border border-slate-700 text-slate-500 text-[10px] font-black uppercase tracking-wide cursor-not-allowed"
                                            title="E-Book belum tersedia">
                                            <span class="material-icons-outlined text-sm">block</span>
                                            Tidak Ada Ebook
                                        </button>
                                    <?php endif; ?>
                                <?php elseif ($row['status'] === 'booking'): ?>
                                    <div
                                        class="w-full flex flex-col items-center justify-center p-2.5 rounded-xl bg-slate-900 border border-slate-700 text-slate-400">
                                        <span class="material-icons-outlined text-xl mb-1.5 animate-bounce">hourglass_top</span>
                                        <span class="text-[9px] font-black uppercase tracking-widest text-center mt-0.5">Menunggu
                                            Konfirmasi</span>
                                    </div>
                                <?php endif; ?>

                                <form action="kembalikan_buku.php" method="POST" class="w-full">
                                    <input type="hidden" name="peminjaman_id" value="<?= $row['id'] ?>">
                                    <button type="submit"
                                        class="w-full flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-slate-900 border border-slate-700 text-slate-400 hover:bg-red-500/10 hover:text-red-400 hover:border-red-500/30 transition-all text-[10px] font-black uppercase tracking-wide cursor-pointer"
                                        onclick="return confirm('Kembalikan buku ini sekarang?')">
                                        <span class="material-icons-outlined text-sm">assignment_return</span>
                                        Kembalikan
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div
                        class="py-16 flex flex-col items-center justify-center text-center bg-slate-800 border-2 border-slate-700 shadow-sm rounded-[2rem] border-dashed">
                        <div
                            class="w-16 h-16 rounded-2xl bg-slate-900 flex items-center justify-center text-slate-600 mb-5 border border-slate-700">
                            <span class="material-icons-outlined text-3xl">inbox</span>
                        </div>
                        <h4 class="text-lg font-black text-slate-100 mb-2 italic">Belum Ada Peminjaman</h4>
                        <p class="text-xs text-slate-400 font-medium max-w-xs leading-relaxed italic">Ayo cari buku menarik
                            di katalog dan mulai membaca!</p>
                        <a href="katalog.php"
                            class="mt-6 px-6 py-3 bg-teal-500 rounded-xl text-slate-900 text-[10px] font-black uppercase tracking-widest no-underline shadow-md shadow-teal-500/20 hover:bg-teal-400 hover:-translate-y-0.5 transition-all">Jelajahi
                            Katalog</a>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Tab: Riwayat -->
            <div id="tab-selesai" class="tab-content hidden space-y-4">
                <?php if ($pinjamanSelesai->num_rows > 0): ?>
                    <div class="bg-slate-800 border border-slate-700 shadow-sm rounded-2xl overflow-hidden">
                        <?php while ($row = $pinjamanSelesai->fetch_assoc()): ?>
                            <div
                                class="p-4 border-b border-slate-700 last:border-0 hover:bg-slate-700/50 transition-colors flex flex-col md:flex-row items-center gap-4">
                                <div
                                    class="w-10 h-14 rounded-lg overflow-hidden shrink-0 shadow-sm border border-slate-600 relative">
                                    <?php if (!empty($row['cover']) && file_exists('../uploads/covers/' . $row['cover'])): ?>
                                        <img src="../uploads/covers/<?= htmlspecialchars($row['cover']) ?>"
                                            class="w-full h-full object-cover grayscale opacity-70">
                                    <?php else: ?>
                                        <div class="w-full h-full bg-slate-900 flex items-center justify-center text-slate-600">
                                            <span class="material-icons-outlined text-base">book</span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="flex-1 text-center md:text-left min-w-0">
                                    <h4 class="text-xs lg:text-sm font-black text-slate-100 truncate mb-0.5">
                                        <?= htmlspecialchars($row['judul']) ?>
                                    </h4>
                                    <p class="text-[9px] text-slate-400 font-bold uppercase tracking-widest italic truncate">
                                        <?= htmlspecialchars($row['penulis']) ?>
                                    </p>
                                </div>
                                <div class="flex flex-col items-center md:items-end shrink-0">
                                    <span
                                        class="text-[9px] font-black text-teal-400 uppercase tracking-widest mb-0.5 italic">Dikembalikan
                                        Pada</span>
                                    <span
                                        class="text-[10px] lg:text-xs font-bold text-slate-400"><?= date('d M Y', strtotime($row['tanggal_dikembalikan'])) ?></span>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </div>
                    <div class="text-center mt-8">
                        <a href="riwayat.php"
                            class="text-xs font-black text-teal-400 hover:text-teal-300 uppercase tracking-[4px] no-underline transition-all inline-flex items-center gap-4 italic group">
                            Lihat Semua Riwayat
                            <span
                                class="w-10 h-10 rounded-full bg-teal-500/10 flex items-center justify-center text-teal-400 group-hover:bg-teal-500 group-hover:text-slate-900 transition-all border border-teal-500/20 group-hover:border-transparent">
                                <span class="material-icons-outlined text-sm">arrow_forward</span>
                            </span>
                        </a>
                    </div>
                <?php else: ?>
                    <div
                        class="py-20 flex flex-col items-center justify-center text-center bg-slate-800 shadow-sm border border-slate-700 rounded-[3rem]">
                        <span class="material-icons-outlined text-5xl text-slate-600 mb-4 font-thin">history</span>
                        <p class="text-slate-500 font-bold tracking-widest uppercase text-[10px] italic">Tidak ada riwayat
                            penyelesaian baru</p>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </main>

    <script>
        function switchTab(tab, btn) {
            // Hide all contents
            document.querySelectorAll('.tab-content').forEach(c => c.classList.add('hidden'));
            document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('block'));

            // Show targeted
            const target = document.getElementById('tab-' + tab);
            target.classList.remove('hidden');
            target.classList.add('block');

            // Update buttons
            document.querySelectorAll('.tab-btn').forEach(b => {
                b.classList.remove('bg-teal-500', 'text-slate-900', 'shadow-lg', 'shadow-teal-500/20');
                b.classList.add('text-slate-400', 'hover:text-slate-200', 'hover:bg-slate-700/50');
            });
            btn.classList.add('bg-teal-500', 'text-slate-900', 'shadow-lg', 'shadow-teal-500/20');
            btn.classList.remove('text-slate-400', 'hover:text-slate-200', 'hover:bg-slate-700/50');
        }
    </script>
</body>

</html>
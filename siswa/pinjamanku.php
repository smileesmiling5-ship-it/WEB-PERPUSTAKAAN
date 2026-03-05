<?php
/**
 * Pinjamanku (Physical Book Deadlines Tracker) — Siswa Dashboard
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
checkRole('siswa');

$pageTitle = 'Pinjamanku (Tracker)';
$userId = $_SESSION['user_id'];

// Ambil data buku yang SEDANG DIPINJAM aktif (status='dipinjam')
// Bisa physical atau digital, namun kita fokuskan ke deadline pengembalian
$stmtAktif = $conn->prepare("
    SELECT p.*, b.judul, b.penulis, b.cover, b.file_ebook
    FROM peminjaman p
    JOIN buku b ON p.buku_id = b.id
    WHERE p.user_id = ? AND p.status = 'dipinjam'
    ORDER BY p.tanggal_kembali ASC
");
$stmtAktif->bind_param("i", $userId);
$stmtAktif->execute();
$pinjamanAktif = $stmtAktif->get_result();

?>
<!DOCTYPE html>
<html lang="id" class="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pinjamanku — Perpustakaan Digital MAN Kapuas</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=Poppins:wght@600;700;800;900&display=swap"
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
            box-shadow: 0 0 10px rgba(20, 184, 166, 0.3);
        }

        .progress-glow-warning {
            box-shadow: 0 0 10px rgba(245, 158, 11, 0.3);
        }

        .progress-glow-danger {
            box-shadow: 0 0 10px rgba(239, 68, 68, 0.4);
        }

        .line-clamp-2 {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
    </style>
</head>

<body class="bg-slate-900 text-slate-300 font-['Inter']">
    <div class="layout">
        <!-- Sidebar & Topbar (Reusable) -->
        <?php include 'sidebar.php'; ?>

        <main class="main-content min-h-screen pt-[64px] lg:ml-[240px] pb-16 transition-all duration-300">
            <div class="max-w-7xl mx-auto px-4 lg:px-6 pt-6 mt-8">
                <!-- Page Header -->
                <header class="mb-8 animate-fade-in-up glass-card rounded-2xl p-5 lg:p-6 relative overflow-hidden">
                    <div
                        class="absolute -top-24 -right-24 w-48 h-48 bg-teal-500/10 rounded-full blur-3xl pointer-events-none">
                    </div>
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 relative z-10">
                        <div>
                            <div class="flex items-center gap-2 mb-2">
                                <div
                                    class="w-8 h-8 rounded-xl bg-teal-500/20 flex items-center justify-center text-teal-400 border border-teal-500/30">
                                    <span class="material-icons-outlined text-sm">timer</span>
                                </div>
                                <span class="text-[9px] font-black text-teal-400 uppercase tracking-[2px]">Deadlines
                                    Tracker</span>
                            </div>
                            <h1 class="text-2xl lg:text-3xl font-black text-slate-50 tracking-tight leading-none mb-2">
                                Waktu <span
                                    class="text-transparent bg-clip-text bg-gradient-to-r from-teal-400 to-cyan-400">Pinjamanku</span>
                            </h1>
                            <p class="text-xs md:text-sm text-slate-400 font-medium max-w-2xl leading-relaxed italic">
                                Pantau sisa
                                waktu pengembalian buku fisik maupun digital Anda agar terhindar dari denda
                                keterlambatan.</p>
                        </div>
                    </div>
                </header>

                <?php if ($pinjamanAktif->num_rows > 0): ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 lg:gap-5">
                        <?php while ($row = $pinjamanAktif->fetch_assoc()):
                            // Kalkulasi Tanggal
                            $tglPinjam = new DateTime($row['tanggal_pinjam']);
                            $tglKembali = new DateTime($row['tanggal_kembali']);
                            $today = new DateTime();

                            $isLate = $today > $tglKembali;
                            $diffLate = $isLate ? $tglKembali->diff($today)->days : 0;
                            $liveFine = $diffLate * 1000;

                            $sisaHari = $isLate ? 0 : $today->diff($tglKembali)->days;

                            // Visual properties
                            if ($isLate) {
                                $cardBorder = 'border-red-500/40';
                                $cardShadow = 'shadow-md shadow-red-900/20';
                                $statusColor = 'text-red-400';
                                $statusBg = 'bg-red-500';
                                $statusGlow = 'progress-glow-danger';
                                $badgeIcon = 'warning';
                            } elseif ($sisaHari <= 2) {
                                $cardBorder = 'border-amber-500/40';
                                $cardShadow = 'shadow-md shadow-amber-900/10';
                                $statusColor = 'text-amber-400';
                                $statusBg = 'bg-amber-500';
                                $statusGlow = 'progress-glow-warning';
                                $badgeIcon = 'schedule';
                            } else {
                                $cardBorder = 'border-slate-700';
                                $cardShadow = 'shadow-sm hover:shadow-md hover:shadow-teal-900/10';
                                $statusColor = 'text-teal-400';
                                $statusBg = 'bg-teal-500';
                                $statusGlow = 'progress-glow-safe';
                                $badgeIcon = 'check_circle';
                            }

                            // Progress Calculation (Assuming 7 days max loan for visual meter)
                            $maxDays = max(1, $tglPinjam->diff($tglKembali)->days);
                            $elapsedDays = $tglPinjam->diff($today)->days;
                            $progressPct = min(100, max(0, ($elapsedDays / $maxDays) * 100));
                            ?>
                            <div
                                class="glass-card rounded-2xl p-4 lg:p-5 transition-all duration-300 border <?= $cardBorder ?> <?= $cardShadow ?> group hover:-translate-y-0.5 relative overflow-hidden animate-fade-in-up">

                                <!-- Background Glow for Late Items -->
                                <?php if ($isLate): ?>
                                    <div
                                        class="absolute -top-16 -right-16 w-32 h-32 bg-red-500/10 rounded-full blur-3xl pointer-events-none animate-pulse">
                                    </div>
                                <?php endif; ?>

                                <!-- Upper: Book Info -->
                                <div class="flex gap-3.5 mb-5 relative z-10">
                                    <div
                                        class="w-16 h-24 lg:w-16 lg:h-24 rounded-lg overflow-hidden shadow-sm shrink-0 border border-slate-700 relative group-hover:border-slate-500 transition-colors">
                                        <?php if ($row['cover'] && file_exists('../uploads/covers/' . $row['cover'])): ?>
                                            <img src="../uploads/covers/<?= htmlspecialchars($row['cover']) ?>"
                                                class="w-full h-full object-cover">
                                        <?php else: ?>
                                            <div class="w-full h-full bg-slate-800 flex items-center justify-center">
                                                <span class="material-icons-outlined text-slate-600 text-2xl">menu_book</span>
                                            </div>
                                        <?php endif; ?>
                                        <div class="absolute inset-0 bg-gradient-to-t from-slate-900/80 to-transparent">
                                        </div>
                                    </div>

                                    <div class="flex-1 min-w-0 flex flex-col justify-center">
                                        <div
                                            class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[8px] font-black uppercase tracking-wider mb-1.5 w-max <?= !empty($row['file_ebook']) ? 'bg-teal-500/10 text-teal-400 border border-teal-500/20' : 'bg-slate-800 text-slate-400 border border-slate-700' ?>">
                                            <span
                                                class="material-icons-outlined text-[10px]"><?= !empty($row['file_ebook']) ? 'picture_as_pdf' : 'menu_book' ?></span>
                                            <?= !empty($row['file_ebook']) ? 'E-Book & Fisik' : 'Buku Fisik' ?>
                                        </div>
                                        <h3
                                            class="text-sm lg:text-base font-black text-slate-100 mb-0.5 line-clamp-2 group-hover:text-teal-400 transition-colors leading-tight">
                                            <?= htmlspecialchars($row['judul']) ?>
                                        </h3>
                                        <p
                                            class="text-[9px] lg:text-[10px] font-bold text-slate-400 uppercase tracking-widest truncate">
                                            <?= htmlspecialchars($row['penulis']) ?>
                                        </p>
                                    </div>
                                </div>

                                <!-- Middle: Time Status Module -->
                                <div class="bg-slate-900/80 rounded-[1.25rem] p-3 lg:p-4 border border-slate-800 relative z-10">
                                    <div class="flex items-center justify-between mb-3">
                                        <div class="flex items-center gap-2">
                                            <span
                                                class="material-icons-outlined text-lg <?= $statusColor ?>"><?= $badgeIcon ?></span>
                                            <div class="flex flex-col">
                                                <span
                                                    class="text-[9px] font-black text-slate-500 uppercase tracking-widest italic">Status
                                                    Saat Ini</span>
                                                <span class="text-xs font-black <?= $statusColor ?>">
                                                    <?php if ($isLate): ?>
                                                        Terlambat <?= $diffLate ?> Hari
                                                    <?php elseif ($sisaHari == 0): ?>
                                                        Terakhir Hari Ini!
                                                    <?php else: ?>
                                                        Sisa <?= $sisaHari ?> Hari
                                                    <?php endif; ?>
                                                </span>
                                            </div>
                                        </div>
                                        <div class="text-right">
                                            <span
                                                class="block text-[7px] font-black text-slate-600 uppercase tracking-[2px] italic mb-0.5">Batas
                                                Kembali</span>
                                            <span
                                                class="block text-[10px] font-bold text-slate-300"><?= date('d M Y', strtotime($row['tanggal_kembali'])) ?></span>
                                        </div>
                                    </div>

                                    <!-- Horizontal Progress Bar -->
                                    <div class="h-1.5 w-full bg-slate-950 rounded-full overflow-hidden border border-slate-800">
                                        <div class="h-full <?= $statusBg ?> rounded-full transition-all duration-1000 <?= $statusGlow ?>"
                                            style="width: <?= $progressPct ?>%"></div>
                                    </div>
                                </div>

                                <!-- Lower: Fine Alert (if Late) -->
                                <?php if ($isLate): ?>
                                    <div
                                        class="mt-3 bg-red-500/10 border border-red-500/20 rounded-xl p-3 flex items-center justify-between relative z-10 animate-fade-in-up">
                                        <div class="flex items-center gap-2.5">
                                            <div
                                                class="w-7 h-7 rounded-full bg-red-500/20 flex items-center justify-center text-red-500 shrink-0">
                                                <span class="material-icons-outlined text-xs">payments</span>
                                            </div>
                                            <div class="flex flex-col">
                                                <span
                                                    class="text-[8px] font-black text-red-400/80 uppercase tracking-widest italic">Perkiraan
                                                    Denda</span>
                                                <span class="text-[7px] font-medium text-red-300/70">Rp 1.000 / Hari</span>
                                            </div>
                                        </div>
                                        <span
                                            class="text-xs font-black text-red-400 bg-red-500/20 px-2.5 py-1 rounded-md border border-red-500/20">Rp
                                            <?= number_format($liveFine, 0, ',', '.') ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <div
                        class="py-16 flex flex-col items-center justify-center text-center bg-slate-800/50 backdrop-blur-md shadow-sm border-2 border-slate-700 rounded-[2rem] border-dashed mt-6">
                        <div
                            class="w-16 h-16 rounded-2xl bg-slate-900 flex items-center justify-center text-teal-500/50 mb-5 border border-slate-800 shadow-inner">
                            <span class="material-icons-outlined text-3xl">task_alt</span>
                        </div>
                        <h2 class="text-xl font-black text-slate-100 mb-2 tracking-tight">Semua Aman!</h2>
                        <p class="text-[11px] md:text-xs font-medium text-slate-400 max-w-sm italic leading-relaxed">Kamu
                            tidak memiliki
                            pinjaman buku aktif saat ini, bebas dari rasa khawatir deadline.</p>
                        <a href="katalog.php"
                            class="mt-6 px-6 py-3 rounded-xl bg-teal-500 text-slate-900 text-[10px] font-black uppercase tracking-widest hover:bg-teal-400 hover:-translate-y-0.5 hover:shadow-md hover:shadow-teal-500/20 transition-all">Mulai
                            Meminjam</a>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
</body>

</html>
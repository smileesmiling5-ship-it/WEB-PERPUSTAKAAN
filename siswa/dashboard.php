<?php
/**
 * Dashboard Siswa
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
checkRole('siswa');

$userId = $_SESSION['user_id'];
$pageTitle = 'Dashboard';

// Ambil tarif denda per hari (default 1000)
$dendaPerHari = 1000;
$resDenda = $conn->query("SELECT nilai FROM pengaturan WHERE nama_pengaturan = 'denda_per_hari'");
if ($resDenda && $resDenda->num_rows > 0) {
    $dendaPerHari = (int) $resDenda->fetch_assoc()['nilai'];
}

// Statistik
$stmtDipinjam = $conn->prepare("SELECT COUNT(*) as total FROM peminjaman WHERE user_id = ? AND status = 'dipinjam'");
$stmtDipinjam->bind_param("i", $userId);
$stmtDipinjam->execute();
$jumlahDipinjam = $stmtDipinjam->get_result()->fetch_assoc()['total'];

$stmtSelesai = $conn->prepare("SELECT COUNT(*) as total FROM peminjaman WHERE user_id = ? AND status = 'dikembalikan'");
$stmtSelesai->bind_param("i", $userId);
$stmtSelesai->execute();
$jumlahSelesai = $stmtSelesai->get_result()->fetch_assoc()['total'];

$stmtTerlambat = $conn->prepare("SELECT COUNT(*) as total FROM peminjaman WHERE user_id = ? AND status = 'dipinjam' AND tanggal_kembali < CURDATE()");
$stmtTerlambat->bind_param("i", $userId);
$stmtTerlambat->execute();
$jumlahTerlambat = $stmtTerlambat->get_result()->fetch_assoc()['total'];

$totalBuku = $conn->query("SELECT COUNT(*) as total FROM buku")->fetch_assoc()['total'];

// Buku yang sedang dipinjam
$stmtPinjaman = $conn->prepare("
    SELECT p.*, b.judul, b.penulis, b.cover, b.file_ebook, b.kategori_id, k.nama_kategori
    FROM peminjaman p
    JOIN buku b ON p.buku_id = b.id
    LEFT JOIN kategori k ON b.kategori_id = k.id
    WHERE p.user_id = ? AND (p.status = 'dipinjam' OR p.status = 'booking')
    ORDER BY p.tanggal_kembali ASC
");
$stmtPinjaman->bind_param("i", $userId);
$stmtPinjaman->execute();
$pinjamanAktif = $stmtPinjaman->get_result();

// Peringatan Peminjaman (Siswa): Terlambat atau H-2
$stmtAlertSiswa = $conn->prepare("
    SELECT p.*, b.judul, DATEDIFF(p.tanggal_kembali, CURDATE()) as sisa_hari 
    FROM peminjaman p 
    JOIN buku b ON p.buku_id = b.id 
    WHERE p.user_id = ? AND p.status = 'dipinjam' AND DATEDIFF(p.tanggal_kembali, CURDATE()) <= 2
    ORDER BY sisa_hari ASC
");
$stmtAlertSiswa->bind_param("i", $userId);
$stmtAlertSiswa->execute();
$alertsSiswa = $stmtAlertSiswa->get_result();

// Buku terbaru di perpustakaan
$bukuTerbaru = $conn->query("
    SELECT b.*, k.nama_kategori 
    FROM buku b 
    LEFT JOIN kategori k ON b.kategori_id = k.id 
    ORDER BY b.created_at DESC 
    LIMIT 4
");
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Siswa — Perpustakaan Digital</title>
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
            corePlugins: {
                preflight: false,
            }
        }
    </script>
    <style>
        .glass-card {
            background: rgba(30, 41, 59, 0.4);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.05);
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

        .welcome-gradient {
            background: radial-gradient(circle at top right, rgba(20, 184, 166, 0.15), transparent 60%),
                radial-gradient(circle at bottom left, rgba(59, 130, 246, 0.1), transparent 60%);
        }
    </style>
</head>

<body class="bg-slate-900 text-slate-300 font-['Inter']">
    <?php include 'sidebar.php'; ?>

    <main class="lg:ml-[240px] min-h-screen pt-[64px]">
        <div class="max-w-7xl mx-auto p-4 lg:p-6 pb-24">

            <!-- Welcome Banner -->
            <div
                class="bg-slate-800 rounded-2xl p-6 lg:p-8 mb-8 overflow-hidden relative group animate-fade-in-up border border-slate-700 shadow-sm hover:shadow-md transition-all">
                <div
                    class="absolute inset-0 welcome-gradient opacity-10 group-hover:opacity-20 transition-opacity duration-700">
                </div>
                <div class="relative z-10">
                    <div class="flex items-center gap-2 mb-3">
                        <div class="w-6 h-1 bg-teal-500 rounded-full"></div>
                        <span class="text-[9px] font-black text-teal-400 uppercase tracking-[2px]">Beranda
                            Aktif</span>
                    </div>
                    <h1 class="text-2xl lg:text-4xl font-black text-slate-50 tracking-tight leading-none mb-4">
                        Halo, <span
                            class="text-transparent bg-clip-text bg-gradient-to-r from-teal-400 to-cyan-400"><?= explode(' ', trim($_SESSION['nama'] ?? 'Siswa'))[0] ?></span>
                        👋
                    </h1>
                    <p class="text-xs lg:text-sm text-slate-400 font-medium max-w-xl leading-relaxed italic">
                        Selamat datang kembali di portal pustaka digital. Ingin membaca apa hari ini? Cari koleksi
                        terbaik kami sekarang.
                    </p>
                    <div class="mt-6 flex flex-wrap gap-3">
                        <a href="katalog.php"
                            class="px-6 py-3 bg-teal-500 rounded-xl text-slate-900 text-[10px] font-black uppercase tracking-widest no-underline shadow-md shadow-teal-500/20 hover:-translate-y-0.5 transition-all">Jelajahi
                            Katalog</a>
                        <a href="peminjaman.php"
                            class="px-6 py-3 bg-slate-800 rounded-xl text-slate-300 text-[10px] font-black uppercase tracking-widest no-underline border border-slate-700 hover:bg-slate-700 hover:text-white transition-all shadow-sm">Pinjaman
                            Saya</a>
                    </div>
                </div>
                <span
                    class="material-icons-outlined absolute -right-4 -bottom-4 text-[10rem] text-teal-500/5 select-none rotate-12 group-hover:rotate-6 transition-transform duration-700">auto_stories</span>
            </div>

            <!-- Jatuh Tempo Alert -->
            <?php if ($alertsSiswa->num_rows > 0): ?>
                <div class="space-y-4 mb-10 animate-fade-in-up" style="animation-delay: 0.1s">
                    <?php while ($alert = $alertsSiswa->fetch_assoc()):
                        $sisaHari = (int) $alert['sisa_hari'];
                        $isOverdue = $sisaHari < 0;
                        $isToday = $sisaHari === 0;

                        $themeColor = $isOverdue ? 'red' : ($isToday ? 'orange' : 'amber');
                        $icon = $isOverdue ? 'warning' : ($isToday ? 'history' : 'watch_later');
                        $statusText = $isOverdue ? 'Sudah Terlambat' : ($isToday ? 'Terakhir Hari Ini' : "Batas $sisaHari Hari");
                        ?>
                        <div
                            class="p-6 bg-<?= $themeColor ?>-500/10 border border-<?= $themeColor ?>-500/20 rounded-[2rem] flex items-center gap-6 group hover:border-<?= $themeColor ?>-500/40 transition-all">
                            <div
                                class="w-12 h-12 rounded-2xl bg-<?= $themeColor ?>-500/20 flex items-center justify-center text-<?= $themeColor ?>-400 shrink-0">
                                <span
                                    class="material-icons-outlined text-2xl group-hover:scale-110 transition-transform"><?= $icon ?></span>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center gap-3 mb-1">
                                    <span
                                        class="text-[10px] font-black text-<?= $themeColor ?>-400 uppercase tracking-widest italic"><?= $statusText ?></span>
                                    <div class="w-1 h-1 rounded-full bg-<?= $themeColor ?>-500/40"></div>
                                    <h4 class="text-sm font-black text-white truncate"><?= htmlspecialchars($alert['judul']) ?>
                                    </h4>
                                </div>
                                <p class="text-[11px] text-slate-400 font-medium italic">Harap segera lakukan pengembalian buku
                                    untuk menghindari denda.</p>
                            </div>
                            <a href="peminjaman.php"
                                class="shrink-0 w-10 h-10 rounded-full bg-<?= $themeColor ?>-500/10 flex items-center justify-center text-<?= $themeColor ?>-400 hover:bg-<?= $themeColor ?>-500 hover:text-white transition-all">
                                <span class="material-icons-outlined text-sm">arrow_forward</span>
                            </a>
                        </div>
                    <?php endwhile; ?>
                </div>
            <?php endif; ?>

            <!-- Stats Grid -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-8 animate-fade-in-up" style="animation-delay: 0.2s">
                <div
                    class="bg-slate-800 p-4 justify-between flex flex-col rounded-2xl group hover:border-teal-400/30 border border-slate-700 shadow-sm transition-all">
                    <div class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-3 italic">Buku
                        Populer</div>
                    <div class="flex items-end justify-between">
                        <div class="text-2xl font-black text-slate-100 leading-none"><?= $totalBuku ?></div>
                        <div class="w-8 h-8 rounded-xl bg-teal-500/10 flex items-center justify-center text-teal-400">
                            <span class="material-icons-outlined text-lg">menu_book</span>
                        </div>
                    </div>
                </div>

                <div
                    class="bg-slate-800 p-4 justify-between flex flex-col rounded-2xl group hover:border-blue-400/30 border border-slate-700 shadow-sm transition-all">
                    <div class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-3 italic">Pinjaman
                        Aktif</div>
                    <div class="flex items-end justify-between">
                        <div class="text-2xl font-black text-slate-100 leading-none"><?= $jumlahDipinjam ?></div>
                        <div class="w-8 h-8 rounded-xl bg-blue-500/10 flex items-center justify-center text-blue-400">
                            <span class="material-icons-outlined text-lg">timer</span>
                        </div>
                    </div>
                </div>

                <div
                    class="bg-slate-800 p-4 justify-between flex flex-col rounded-2xl group hover:border-amber-400/30 border border-slate-700 shadow-sm transition-all">
                    <div class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-3 italic">Wishlist
                        Saya</div>
                    <div class="flex items-end justify-between">
                        <div class="text-2xl font-black text-slate-100 leading-none"><?= $wlCount ?? 0 ?></div>
                        <div class="w-8 h-8 rounded-xl bg-amber-500/10 flex items-center justify-center text-amber-400">
                            <span class="material-icons-outlined text-lg">favorite</span>
                        </div>
                    </div>
                </div>

                <div
                    class="bg-slate-800 p-4 justify-between flex flex-col rounded-2xl group hover:border-violet-400/30 border border-slate-700 shadow-sm transition-all">
                    <div class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-3 italic">Total
                        Ulasan</div>
                    <div class="flex items-end justify-between">
                        <div class="text-2xl font-black text-slate-100 leading-none"><?= $revCount ?? 0 ?></div>
                        <div
                            class="w-8 h-8 rounded-xl bg-violet-500/10 flex items-center justify-center text-violet-400">
                            <span class="material-icons-outlined text-lg">reviews</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Content Grid -->
            <div class="grid lg:grid-cols-3 gap-6 animate-fade-in-up" style="animation-delay: 0.3s">
                <!-- Sedang Dipinjam Section -->
                <div class="lg:col-span-2 space-y-6">
                    <div class="flex items-center justify-between px-2">
                        <h2 class="text-lg font-black text-slate-100 tracking-tight uppercase">Buku <span
                                class="text-teal-400">Dipinjam</span></h2>
                        <a href="peminjaman.php"
                            class="text-[10px] font-black text-slate-400 hover:text-teal-400 uppercase tracking-[3px] transition-all no-underline italic">Lihat
                            Semua</a>
                    </div>

                    <?php if ($pinjamanAktif->num_rows > 0): ?>
                        <div class="space-y-4">
                            <?php while ($row = $pinjamanAktif->fetch_assoc()):
                                $batasKembali = new DateTime($row['tanggal_kembali']);
                                $today = new DateTime();
                                $isLate = $today > $batasKembali;
                                $diff = $today->diff($batasKembali);
                                ?>
                                <div
                                    class="bg-slate-800 rounded-2xl border border-slate-700 shadow-sm p-4 group hover:shadow-md hover:border-teal-400/30 transition-all duration-300 flex items-center gap-4 relative overflow-hidden">
                                    <div class="w-12 h-16 rounded-xl overflow-hidden shrink-0 shadow-sm relative">
                                        <?php if ($row['cover'] && file_exists('../uploads/covers/' . $row['cover'])): ?>
                                            <img src="../uploads/covers/<?= htmlspecialchars($row['cover']) ?>"
                                                class="w-full h-full object-cover">
                                        <?php else: ?>
                                            <div class="w-full h-full bg-slate-700 flex items-center justify-center text-slate-500">
                                                <span class="material-icons-outlined text-xl">book</span>
                                            </div>
                                        <?php endif; ?>
                                        <div class="absolute inset-0 bg-gradient-to-t from-slate-900/50 to-transparent"></div>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <h4
                                            class="text-xs font-black text-slate-100 truncate mb-1 group-hover:text-teal-400 transition-colors">
                                            <?= htmlspecialchars($row['judul']) ?>
                                        </h4>
                                        <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest italic mb-3">
                                            <?= htmlspecialchars($row['penulis']) ?>
                                        </p>

                                        <div class="flex items-center gap-3">
                                            <div
                                                class="flex items-center gap-1.5 px-2 py-1 rounded-md bg-slate-900/50 border border-slate-700">
                                                <span
                                                    class="material-icons-outlined text-[10px] <?= $isLate ? 'text-red-400' : 'text-amber-400' ?>">history</span>
                                                <span
                                                    class="text-[9px] font-black <?= $isLate ? 'text-red-400' : 'text-slate-200' ?> uppercase tracking-widest italic">
                                                    <?= $isLate ? 'Terlambat ' . (abs($diff->days)) . ' Hari' : 'Sisa ' . $diff->days . ' Hari' ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="flex flex-col gap-2">
                                        <?php if ($row['status'] === 'dipinjam'): ?>
                                            <?php if (!empty($row['file_ebook']) && file_exists('../uploads/ebooks/' . $row['file_ebook'])): ?>
                                                <a href="baca.php?id=<?= $row['id'] ?>"
                                                    class="w-8 h-8 rounded-lg bg-teal-500/10 flex items-center justify-center text-teal-400 hover:bg-teal-500 hover:text-white transition-all shadow-sm border border-teal-500/20">
                                                    <span class="material-icons-outlined text-xs">menu_book</span>
                                                </a>
                                            <?php else: ?>
                                                <button type="button" disabled
                                                    class="w-8 h-8 rounded-lg bg-slate-900/60 flex items-center justify-center text-slate-500 border border-slate-700 cursor-not-allowed"
                                                    title="E-Book belum tersedia">
                                                    <span class="material-icons-outlined text-xs">block</span>
                                                </button>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <a href="detail_buku.php?id=<?= $row['buku_id'] ?>"
                                            class="w-8 h-8 rounded-lg bg-slate-900/50 flex items-center justify-center text-slate-400 hover:bg-slate-700 hover:text-slate-100 transition-all border border-slate-700">
                                            <span class="material-icons-outlined text-xs">visibility</span>
                                        </a>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <div class="py-16 flex flex-col items-center justify-center text-center opacity-70 relative">
                            <span class="material-icons-outlined text-[6rem] mb-4 text-slate-700">inbox</span>
                            <p class="text-[10px] font-black uppercase tracking-[3px] text-slate-500 italic">Antrian Masih
                                Kosong</p>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Recent Collections / Sidebar Right -->
                <div class="space-y-6">
                    <div class="flex items-center justify-between px-2">
                        <h2 class="text-lg font-black text-slate-100 tracking-tight uppercase">Koleksi <span
                                class="text-blue-400">Terbaru</span></h2>
                    </div>

                    <div class="grid gap-3">
                        <?php while ($buku = $bukuTerbaru->fetch_assoc()): ?>
                            <a href="detail_buku.php?id=<?= $buku['id'] ?>"
                                class="bg-slate-800 border border-slate-700 rounded-2xl p-3 flex items-center gap-3 group hover:shadow-md hover:border-slate-600 transition-all no-underline">
                                <div class="w-12 h-16 rounded-xl overflow-hidden shrink-0 shadow-sm relative">
                                    <?php if ($buku['cover'] && file_exists('../uploads/covers/' . $buku['cover'])): ?>
                                        <img src="../uploads/covers/<?= htmlspecialchars($buku['cover']) ?>"
                                            class="w-full h-full object-cover">
                                    <?php else: ?>
                                        <div class="w-full h-full bg-slate-700 flex items-center justify-center text-slate-500">
                                            <span class="material-icons-outlined text-sm">book</span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="flex-1 min-w-0">
                                    <h4
                                        class="text-xs font-black text-slate-100 truncate mb-1 group-hover:text-blue-400 transition-colors">
                                        <?= htmlspecialchars($buku['judul']) ?>
                                    </h4>
                                    <p class="text-[9px] text-slate-400 font-bold uppercase tracking-widest italic">
                                        <?= htmlspecialchars($buku['nama_kategori']) ?>
                                    </p>
                                </div>
                                <span
                                    class="material-icons-outlined text-slate-500 group-hover:text-slate-300 transition-colors">chevron_right</span>
                            </a>
                        <?php endwhile; ?>
                    </div>

                    <a href="katalog.php"
                        class="w-full py-4 bg-slate-800 border border-slate-700 rounded-2xl flex items-center justify-center gap-2 text-[10px] font-black text-slate-400 uppercase tracking-widest hover:text-teal-400 hover:bg-slate-700 transition-all no-underline italic shadow-sm">
                        Cari Koleksi Lainnya
                        <span class="material-icons-outlined text-sm">arrow_forward</span>
                    </a>
                </div>
            </div>

        </div>
    </main>
</body>

</html>
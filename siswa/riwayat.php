<?php
/**
 * Riwayat Peminjaman — Siswa Dashboard
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
checkRole('siswa');

$pageTitle = 'Riwayat Peminjaman';
$userId = $_SESSION['user_id'];

// Hitung peminjaman aktif (untuk sidebar badge)
$stmtBadge = $conn->prepare("SELECT COUNT(*) as total FROM peminjaman WHERE user_id = ? AND status = 'dipinjam'");
$stmtBadge->bind_param("i", $userId);
$stmtBadge->execute();
$jumlahDipinjam = $stmtBadge->get_result()->fetch_assoc()['total'];

// Filter status
$statusFilter = isset($_GET['status']) ? $_GET['status'] : '';

$query = "
    SELECT p.*, b.judul, b.penulis, k.nama_kategori
    FROM peminjaman p
    JOIN buku b ON p.buku_id = b.id
    LEFT JOIN kategori k ON b.kategori_id = k.id
    WHERE p.user_id = ?
";
$params = [$userId];
$types = 'i';

if (!empty($statusFilter) && in_array($statusFilter, ['dipinjam', 'dikembalikan', 'terlambat'])) {
    $query .= " AND p.status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}

$query .= " ORDER BY p.created_at DESC";

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$riwayat = $stmt->get_result();

// Hitung statistik riwayat
$stmtTotal = $conn->prepare("SELECT COUNT(*) as total FROM peminjaman WHERE user_id = ?");
$stmtTotal->bind_param("i", $userId);
$stmtTotal->execute();
$totalPinjam = $stmtTotal->get_result()->fetch_assoc()['total'];
?>
<!DOCTYPE html>
<html lang="id" class="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat — Perpustakaan Digital MAN Kapuas</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Poppins:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/siswa.css">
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

        .no-scrollbar::-webkit-scrollbar {
            display: none;
        }

        .no-scrollbar {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }

        @media (max-width: 768px) {
            .glass-card {
                backdrop-filter: blur(8px);
            }

            .history-hero {
                border-radius: 1.5rem;
                padding: 1.25rem;
                gap: 0.9rem;
            }

            .history-filter {
                width: 100%;
                justify-content: flex-start;
            }

            .history-mobile-card {
                border-radius: 1.2rem;
                padding: 0.875rem;
            }
        }
    </style>
</head>

<body class="bg-slate-900 text-slate-300 font-['Inter']">
    <?php include 'sidebar.php'; ?>

    <main class="lg:ml-[240px] min-h-screen pt-[64px]">
        <div class="max-w-7xl mx-auto px-4 lg:px-6 pt-6 pb-16">

            <!-- Page Header -->
            <div
                class="history-hero glass-card rounded-2xl p-5 lg:p-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-6">
                <div>
                    <h1
                        class="text-2xl lg:text-3xl font-extrabold text-slate-100 flex items-center gap-2.5 leading-none">
                        Riwayat Pinjaman <span
                            class="material-icons-outlined text-teal-400 text-xl lg:text-2xl">history</span>
                    </h1>
                    <p class="text-slate-400 text-xs lg:text-sm mt-1.5">Total pencatatan: <span
                            class="text-slate-100 font-bold"><?= $totalPinjam ?> peminjaman</span></p>
                </div>

                <div
                    class="history-filter flex items-center gap-2 bg-slate-900/60 border border-slate-700 shadow-sm p-1.5 rounded-xl self-start lg:self-auto overflow-x-auto no-scrollbar max-w-full">
                    <a href="riwayat.php"
                        class="px-3.5 py-1.5 rounded-lg text-[9px] font-black uppercase tracking-wide transition-all whitespace-nowrap <?= $statusFilter === '' ? 'bg-teal-500 text-slate-900 shadow-sm shadow-teal-500/20' : 'text-slate-400 hover:text-teal-400' ?>">
                        Semua
                    </a>
                    <a href="riwayat.php?status=dipinjam"
                        class="px-3.5 py-1.5 rounded-lg text-[9px] font-black uppercase tracking-wide transition-all whitespace-nowrap <?= $statusFilter === 'dipinjam' ? 'bg-amber-500 text-slate-900 shadow-sm shadow-amber-500/20' : 'text-slate-400 hover:text-amber-400' ?>">
                        Dipinjam
                    </a>
                    <a href="riwayat.php?status=dikembalikan"
                        class="px-3.5 py-1.5 rounded-lg text-[9px] font-black uppercase tracking-wide transition-all whitespace-nowrap <?= $statusFilter === 'dikembalikan' ? 'bg-emerald-500 text-slate-900 shadow-sm shadow-emerald-500/20' : 'text-slate-400 hover:text-emerald-400' ?>">
                        Kembali
                    </a>
                    <a href="riwayat.php?status=terlambat"
                        class="px-3.5 py-1.5 rounded-lg text-[9px] font-black uppercase tracking-wide transition-all whitespace-nowrap <?= $statusFilter === 'terlambat' ? 'bg-red-500 text-slate-100 shadow-sm shadow-red-500/20' : 'text-slate-400 hover:text-red-400' ?>">
                        Terlambat
                    </a>
                </div>
            </div>

            <?php if ($riwayat->num_rows > 0): ?>
                <!-- Desktop Table View -->
                <div class="hidden lg:block glass-card rounded-2xl overflow-hidden shadow-sm">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-900 border-b border-slate-700">
                                    <th class="px-5 py-3.5 text-[9px] font-black text-slate-400 uppercase tracking-[2px]">
                                        Buku</th>
                                    <th class="px-5 py-3.5 text-[9px] font-black text-slate-400 uppercase tracking-[2px]">
                                        Tanggal Pinjam</th>
                                    <th class="px-5 py-3.5 text-[9px] font-black text-slate-400 uppercase tracking-[2px]">
                                        Batas Kembali</th>
                                    <th class="px-5 py-3.5 text-[9px] font-black text-slate-400 uppercase tracking-[2px]">
                                        Pengembalian</th>
                                    <th class="px-5 py-3.5 text-[9px] font-black text-slate-400 uppercase tracking-[2px]">
                                        Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-700/50">
                                <?php while ($row = $riwayat->fetch_assoc()):
                                    $statusColor = 'text-slate-400';
                                    $statusBg = 'bg-slate-800 border-slate-700';
                                    if ($row['status'] === 'dipinjam') {
                                        $statusColor = 'text-amber-400';
                                        $statusBg = 'bg-amber-500/10 border-amber-500/20';
                                    } elseif ($row['status'] === 'dikembalikan') {
                                        $statusColor = 'text-emerald-400';
                                        $statusBg = 'bg-emerald-500/10 border-emerald-500/20';
                                    } elseif ($row['status'] === 'terlambat') {
                                        $statusColor = 'text-red-400';
                                        $statusBg = 'bg-red-500/10 border-red-500/20';
                                    }
                                    ?>
                                    <tr class="hover:bg-slate-700/30 transition-colors group">
                                        <td class="px-5 py-3.5">
                                            <div class="flex items-center gap-3.5">
                                                <div
                                                    class="w-8 h-12 rounded-md bg-slate-900 ring-1 ring-slate-700 overflow-hidden shrink-0">
                                                    <div class="w-full h-full flex items-center justify-center">
                                                        <span
                                                            class="material-icons-outlined text-slate-500 text-base">book</span>
                                                    </div>
                                                </div>
                                                <div class="min-w-0">
                                                    <h4
                                                        class="text-xs lg:text-sm font-bold text-slate-100 truncate group-hover:text-teal-400 transition-colors">
                                                        <?= htmlspecialchars($row['judul']) ?>
                                                    </h4>
                                                    <p class="text-[9px] text-slate-400 mt-0.5 truncate">
                                                        <?= htmlspecialchars($row['penulis']) ?>
                                                    </p>
                                                    <span
                                                        class="inline-block mt-1.5 px-2 py-0.5 rounded border border-slate-700 bg-slate-800/80 text-[7px] font-black text-slate-300 uppercase tracking-wider"><?= htmlspecialchars($row['nama_kategori'] ?? 'Umum') ?></span>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-5 py-3.5">
                                            <span
                                                class="text-[10px] lg:text-[11px] font-semibold text-slate-300"><?= date('d M Y', strtotime($row['tanggal_pinjam'])) ?></span>
                                        </td>
                                        <td class="px-5 py-3.5">
                                            <span
                                                class="text-[10px] lg:text-[11px] font-semibold text-slate-300"><?= date('d M Y', strtotime($row['tanggal_kembali'])) ?></span>
                                        </td>
                                        <td class="px-5 py-3.5">
                                            <?php if ($row['tanggal_dikembalikan']): ?>
                                                <span
                                                    class="text-[10px] lg:text-[11px] font-semibold text-emerald-400"><?= date('d M Y', strtotime($row['tanggal_dikembalikan'])) ?></span>
                                            <?php else: ?>
                                                <span
                                                    class="text-[9px] font-black text-slate-500 uppercase tracking-widest italic">Belum
                                                    Kembali</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-5 py-3.5">
                                            <span
                                                class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md border <?= $statusBg ?> <?= $statusColor ?> text-[8px] font-black uppercase tracking-widest">
                                                <span class="w-1 h-1 rounded-full bg-current"></span>
                                                <?= ucfirst($row['status']) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endwhile;
                                mysqli_data_seek($riwayat, 0); ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Mobile Card View -->
                <div class="block lg:hidden space-y-3">
                    <?php while ($row = $riwayat->fetch_assoc()):
                        $statusColor = 'text-slate-400';
                        $statusBg = 'bg-slate-800 border-slate-700';
                        if ($row['status'] === 'dipinjam') {
                            $statusColor = 'text-amber-400';
                            $statusBg = 'bg-amber-500/10 border-amber-500/20';
                        } elseif ($row['status'] === 'dikembalikan') {
                            $statusColor = 'text-emerald-400';
                            $statusBg = 'bg-emerald-500/10 border-emerald-500/20';
                        } elseif ($row['status'] === 'terlambat') {
                            $statusColor = 'text-red-400';
                            $statusBg = 'bg-red-500/10 border-red-500/20';
                        }
                        ?>
                        <div class="history-mobile-card glass-card rounded-xl p-3.5 space-y-3.5">
                            <div class="flex gap-3.5">
                                <div
                                    class="w-12 h-16 rounded-lg bg-slate-900 ring-1 ring-slate-700 overflow-hidden shrink-0 flex items-center justify-center">
                                    <span class="material-icons-outlined text-slate-500 text-xl">book</span>
                                </div>
                                <div class="min-w-0 flex-1 flex flex-col justify-center">
                                    <span
                                        class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md border <?= $statusBg ?> <?= $statusColor ?> text-[7px] font-black uppercase tracking-widest self-start mb-1.5">
                                        <span class="w-1 h-1 rounded-full bg-current"></span>
                                        <?= ucfirst($row['status']) ?>
                                    </span>
                                    <h4 class="text-xs font-bold text-slate-100 leading-tight break-words">
                                        <?= htmlspecialchars($row['judul']) ?>
                                    </h4>
                                    <p class="text-[9px] text-slate-400 mt-0.5 italic"><?= htmlspecialchars($row['penulis']) ?>
                                    </p>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-3 pt-3 border-t border-slate-700">
                                <div>
                                    <p class="text-[7px] font-black text-slate-500 uppercase tracking-widest mb-0.5">Pinjam</p>
                                    <p class="text-[10px] font-bold text-slate-100">
                                        <?= date('d/m/Y', strtotime($row['tanggal_pinjam'])) ?>
                                    </p>
                                </div>
                                <div>
                                    <p class="text-[7px] font-black text-slate-500 uppercase tracking-widest mb-0.5">
                                        Pengembalian
                                    </p>
                                    <?php if ($row['tanggal_dikembalikan']): ?>
                                        <p class="text-[10px] font-bold text-emerald-400">
                                            <?= date('d/m/Y', strtotime($row['tanggal_dikembalikan'])) ?>
                                        </p>
                                    <?php else: ?>
                                        <p class="text-[10px] font-bold text-amber-400">
                                            <?= date('d/m/Y', strtotime($row['tanggal_kembali'])) ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>

            <?php else: ?>
                <!-- Empty State -->
                <div class="glass-card rounded-[2rem] p-10 text-center border-dashed border-2 border-slate-700">
                    <div
                        class="w-16 h-16 rounded-2xl bg-slate-900 flex items-center justify-center mx-auto mb-5 border border-slate-700">
                        <span class="material-icons-outlined text-slate-500 text-3xl opacity-50">history</span>
                    </div>
                    <h3 class="text-lg font-black text-slate-100 mb-1.5">Belum ada riwayat</h3>
                    <p class="text-xs text-slate-400 max-w-xs mx-auto mb-6">Riwayat peminjaman dan pengembalian buku kamu
                        akan ditampilkan di sini.</p>
                    <a href="katalog.php"
                        class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-teal-600 text-white text-[10px] font-black uppercase tracking-widest hover:bg-teal-500 transition-all shadow-md shadow-teal-500/30 hover:shadow-lg">
                        <span class="material-icons-outlined text-sm">auto_stories</span> Jelajahi Buku
                    </a>
                </div>
            <?php endif; ?>

        </div>
    </main>
</body>

</html>
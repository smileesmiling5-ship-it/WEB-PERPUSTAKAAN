<?php

/**
 * Detail Buku — Siswa Dashboard
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
checkRole('siswa');

$pageTitle = 'Detail Buku';
$userId = $_SESSION['user_id'];

// Hitung peminjaman aktif (untuk sidebar badge)
$stmtBadge = $conn->prepare("SELECT COUNT(*) as total FROM peminjaman WHERE user_id = ? AND status = 'dipinjam'");
$stmtBadge->bind_param("i", $userId);
$stmtBadge->execute();
$jumlahDipinjam = $stmtBadge->get_result()->fetch_assoc()['total'];

// Ambil ID buku
$bukuId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($bukuId <= 0) {
    header("Location: katalog.php");
    exit();
}

// Ambil data buku
$stmtBuku = $conn->prepare("
    SELECT b.*, k.nama_kategori, k.keterangan as kategori_desc, r.nama_rak 
    FROM buku b 
    LEFT JOIN kategori k ON b.kategori_id = k.id 
    LEFT JOIN rak r ON b.rak_id = r.id
    WHERE b.id = ?
");
$stmtBuku->bind_param("i", $bukuId);
$stmtBuku->execute();
$buku = $stmtBuku->get_result()->fetch_assoc();

if (!$buku) {
    header("Location: katalog.php");
    exit();
}

// Cek apakah siswa sedang meminjam buku ini
$stmtCekPinjam = $conn->prepare("SELECT * FROM peminjaman WHERE user_id = ? AND buku_id = ? AND status = 'dipinjam'");
$stmtCekPinjam->bind_param("ii", $userId, $bukuId);
$stmtCekPinjam->execute();
$sedangDipinjam = $stmtCekPinjam->get_result()->fetch_assoc();

// Riwayat peminjaman buku ini oleh siswa
$stmtRiwayat = $conn->prepare("
    SELECT * FROM peminjaman 
    WHERE user_id = ? AND buku_id = ? 
    ORDER BY created_at DESC 
    LIMIT 5
");
$stmtRiwayat->bind_param("ii", $userId, $bukuId);
$stmtRiwayat->execute();
$riwayatPinjam = $stmtRiwayat->get_result();

// Total peminjam buku ini
$stmtTotalPinjam = $conn->prepare("SELECT COUNT(DISTINCT user_id) as total FROM peminjaman WHERE buku_id = ?");
$stmtTotalPinjam->bind_param("i", $bukuId);
$stmtTotalPinjam->execute();
$totalPeminjam = $stmtTotalPinjam->get_result()->fetch_assoc()['total'];

// Total kali dipinjam
$stmtKaliPinjam = $conn->prepare("SELECT COUNT(*) as total FROM peminjaman WHERE buku_id = ?");
$stmtKaliPinjam->bind_param("i", $bukuId);
$stmtKaliPinjam->execute();
$totalKaliPinjam = $stmtKaliPinjam->get_result()->fetch_assoc()['total'];

// Buku terkait (kategori sama)
$stmtRelated = $conn->prepare("
    SELECT b.*, k.nama_kategori 
    FROM buku b 
    LEFT JOIN kategori k ON b.kategori_id = k.id 
    WHERE b.kategori_id = ? AND b.id != ? 
    ORDER BY RAND() 
    LIMIT 4
");
$stmtRelated->bind_param("ii", $buku['kategori_id'], $bukuId);
$stmtRelated->execute();
$bukuRelated = $stmtRelated->get_result();

// --- Fitur Ulasan Buku ---
// 1. Cek apakah user sudah pernah meminjam buku ini (syarat bisa mengulas)
$stmtPernahPinjam = $conn->prepare("SELECT id FROM peminjaman WHERE user_id = ? AND buku_id = ? LIMIT 1");
$stmtPernahPinjam->bind_param("ii", $userId, $bukuId);
$stmtPernahPinjam->execute();
$pernahPinjam = $stmtPernahPinjam->get_result()->num_rows > 0;

// 2. Handle form submit ulasan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_ulasan'])) {
    $rating = (int) $_POST['rating'];
    $komentar = trim($_POST['komentar']);

    if ($rating >= 1 && $rating <= 5) {
        // Cek apakah sudah pernah ngereview
        $stmtCekReview = $conn->prepare("SELECT id FROM ulasan_buku WHERE user_id = ? AND buku_id = ?");
        $stmtCekReview->bind_param("ii", $userId, $bukuId);
        $stmtCekReview->execute();

        if ($stmtCekReview->get_result()->num_rows > 0) {
            // Update ulasan
            $stmtUpdateUlasan = $conn->prepare("UPDATE ulasan_buku SET rating = ?, komentar = ?, created_at = CURRENT_TIMESTAMP WHERE user_id = ? AND buku_id = ?");
            $stmtUpdateUlasan->bind_param("isii", $rating, $komentar, $userId, $bukuId);
            $stmtUpdateUlasan->execute();
            $_SESSION['flash_success'] = "Ulasan berhasil diperbarui!";
        } else {
            // Insert ulasan baru
            $stmtInsertUlasan = $conn->prepare("INSERT INTO ulasan_buku (user_id, buku_id, rating, komentar) VALUES (?, ?, ?, ?)");
            $stmtInsertUlasan->bind_param("iiis", $userId, $bukuId, $rating, $komentar);
            $stmtInsertUlasan->execute();
            $_SESSION['flash_success'] = "Ulasan berhasil dikirimkan!";
        }
    } else {
        $_SESSION['flash_error'] = "Rating harus antara 1 sampai 5.";
    }
    header("Location: detail_buku.php?id=" . $bukuId);
    exit();
}

// 3. Ambil rata-rata rating dan total ulasan
$stmtAvgRating = $conn->prepare("SELECT AVG(rating) as avg_rating, COUNT(id) as total_ulasan FROM ulasan_buku WHERE buku_id = ?");
$stmtAvgRating->bind_param("i", $bukuId);
$stmtAvgRating->execute();
$ratingData = $stmtAvgRating->get_result()->fetch_assoc();
$avgRating = $ratingData['avg_rating'] ? round($ratingData['avg_rating'], 1) : 0;
$totalUlasan = $ratingData['total_ulasan'] ?? 0;

// 4. Ambil ulasan dari user login (jika ada)
$ulasanSaya = null;
$stmtMyReview = $conn->prepare("SELECT * FROM ulasan_buku WHERE user_id = ? AND buku_id = ?");
$stmtMyReview->bind_param("ii", $userId, $bukuId);
$stmtMyReview->execute();
$ulasanSaya = $stmtMyReview->get_result()->fetch_assoc();

// 5. Ambil semua ulasan untuk ditampilkan
$stmtAllReviews = $conn->prepare("
    SELECT u.*, us.nama, us.foto_profil 
    FROM ulasan_buku u 
    JOIN users us ON u.user_id = us.id 
    WHERE u.buku_id = ? 
    ORDER BY u.created_at DESC
");
$stmtAllReviews->bind_param("i", $bukuId);
$stmtAllReviews->execute();
$semuaUlasan = $stmtAllReviews->get_result();

// Category color mapping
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

// Cek apakah buku ini ada di wishlist
$stmtCekWishlist = $conn->prepare("SELECT id FROM wishlist WHERE user_id = ? AND buku_id = ?");
$stmtCekWishlist->bind_param("ii", $userId, $bukuId);
$stmtCekWishlist->execute();
$isWishlisted = $stmtCekWishlist->get_result()->num_rows > 0;

$colors = $catColors[$buku['kategori_id']] ?? ['#475569', '#64748b'];
?>
<!DOCTYPE html>
<html lang="id" class="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($buku['judul']) ?> — Digital Library</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Poppins:wght@600;700;800&display=swap"
        rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons|Material+Icons+Outlined" rel="stylesheet">
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            corePlugins: {
                preflight: false
            }
        }
    </script>
    <style>
        .glass-card {
            background: #1e293b;
            border: 1px solid #334155;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.3);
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

        .star-rating {
            display: flex;
            flex-direction: row-reverse;
            justify-content: flex-end;
            gap: 4px;
        }

        .star-rating input {
            display: none;
        }

        .star-rating label {
            cursor: pointer;
            color: #475569;
            transition: all 0.2s;
        }

        .star-rating label:hover,
        .star-rating label:hover~label,
        .star-rating input:checked~label {
            color: #fbbf24;
            transform: scale(1.1);
        }

        .book-detail-cover {
            transition: all 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        }

        .book-detail-cover:hover {
            transform: translateY(-5px) scale(1.02);
            box-shadow: 0 30px 60px rgba(0, 0, 0, 0.5);
        }
    </style>
</head>

<body class="bg-slate-900 text-slate-300 font-['Inter']">
    <?php include 'sidebar.php'; ?>

    <main class="lg:ml-[240px] min-h-screen pt-[64px]">
        <div class="max-w-7xl mx-auto p-4 lg:p-6 pb-24">

            <!-- Breadcrumb -->
            <nav
                class="flex items-center gap-3 mb-10 text-[10px] font-black uppercase tracking-[2px] italic animate-fade-in-up">
                <a href="dashboard.php"
                    class="text-slate-500 hover:text-teal-400 transition-colors no-underline flex items-center gap-2">
                    <span class="material-icons-outlined text-sm">home</span>
                    Dashboard
                </a>
                <span class="text-slate-500">/</span>
                <a href="katalog.php"
                    class="text-slate-500 hover:text-teal-400 transition-colors no-underline">Katalog</a>
                <span class="text-slate-500">/</span>
                <span class="text-teal-400"><?= htmlspecialchars(mb_strimwidth($buku['judul'], 0, 30, '...')) ?></span>
            </nav>

            <!-- Alerts -->
            <?php if (isset($_SESSION['flash_success'])): ?>
                <div
                    class="bg-emerald-500/10 rounded-2xl p-4 border border-emerald-500/20 shadow-sm mb-8 flex items-center gap-4 animate-fade-in-up">
                    <div class="w-10 h-10 rounded-xl bg-emerald-500/20 text-emerald-400 flex items-center justify-center">
                        <span class="material-icons-outlined">check_circle</span>
                    </div>
                    <p class="text-xs font-bold text-emerald-100"><?= htmlspecialchars($_SESSION['flash_success']) ?></p>
                </div>
                <?php unset($_SESSION['flash_success']); ?>
            <?php endif; ?>
            <?php if (isset($_SESSION['flash_error'])): ?>
                <div
                    class="bg-red-500/10 rounded-2xl p-4 border border-red-500/20 shadow-sm mb-8 flex items-center gap-4 animate-fade-in-up">
                    <div class="w-10 h-10 rounded-xl bg-red-500/20 text-red-400 flex items-center justify-center">
                        <span class="material-icons-outlined">error</span>
                    </div>
                    <p class="text-xs font-bold text-red-100"><?= htmlspecialchars($_SESSION['flash_error']) ?></p>
                </div>
                <?php unset($_SESSION['flash_error']); ?>
            <?php endif; ?>

            <div class="flex flex-col xl:flex-row gap-8 lg:gap-12 mb-16">
                <!-- Left Column: Hero Cover -->
                <div class="w-full xl:w-[320px] shrink-0 animate-fade-in-up" style="animation-delay: 0.1s">
                    <div class="relative group">
                        <!-- Book Cover Card -->
                        <div
                            class="aspect-[3/4.2] rounded-[3rem] overflow-hidden shadow-lg bg-slate-800 border border-slate-700 relative book-detail-cover group/cover">
                            <?php if ($buku['cover'] && file_exists('../uploads/covers/' . $buku['cover'])): ?>
                                <img src="../uploads/covers/<?= htmlspecialchars($buku['cover']) ?>"
                                    class="w-full h-full object-cover transition-transform duration-1000 group-hover/cover:scale-110">
                            <?php else: ?>
                                <div
                                    class="w-full h-full bg-slate-800 flex items-center justify-center text-slate-600 group-hover/cover:scale-110 transition-transform duration-1000 italic">
                                    <span class="material-icons-outlined text-[10rem]">menu_book</span>
                                </div>
                            <?php endif; ?>

                            <!-- Category Overlay -->
                            <div class="absolute top-8 left-8 z-10">
                                <span
                                    class="px-5 py-2.5 rounded-2xl bg-teal-500/20 text-teal-400 text-[10px] font-black uppercase tracking-widest italic border border-teal-500/30 backdrop-blur-xl shadow-sm">
                                    <?= htmlspecialchars($buku['nama_kategori']) ?>
                                </span>
                            </div>

                            <!-- Wishlist Toggle -->
                            <button onclick="toggleWishlist(this, <?= $bukuId ?>)"
                                class="absolute top-8 right-8 w-14 h-14 rounded-full bg-slate-900/80 hover:bg-slate-800 hover:text-red-500 shadow-md backdrop-blur-md flex items-center justify-center transition-all duration-500 group/heart z-20 cursor-pointer <?= $isWishlisted ? 'text-red-500 bg-red-500/10 shadow-lg border border-red-500/20' : 'text-slate-400 border border-slate-700' ?>">
                                <span
                                    class="material-icons icon-heart text-2xl"><?= $isWishlisted ? 'favorite' : 'favorite_border' ?></span>
                            </button>

                            <!-- Availability Badge -->
                            <div
                                class="absolute bottom-8 left-8 right-8 z-10 translate-y-4 opacity-0 group-hover/cover:translate-y-0 group-hover/cover:opacity-100 transition-all duration-500">
                                <div
                                    class="bg-slate-900/95 backdrop-blur-md shadow-xl rounded-2xl p-4 flex items-center justify-between border border-slate-700">
                                    <div class="flex items-center gap-3">
                                        <div
                                            class="w-2 h-2 rounded-full <?= $buku['jumlah_tersedia'] > 0 ? 'bg-emerald-500 animate-pulse' : 'bg-red-500' ?>">
                                        </div>
                                        <p
                                            class="text-[10px] font-black <?= $buku['jumlah_tersedia'] > 0 ? 'text-emerald-400' : 'text-red-400' ?> uppercase tracking-widest italic">
                                            <?= $buku['jumlah_tersedia'] > 0 ? 'Koleksi Tersedia' : 'Sedang Dipinjam' ?>
                                        </p>
                                    </div>
                                    <span
                                        class="text-[10px] font-black text-slate-400 italic"><?= $buku['jumlah_tersedia'] ?>
                                        / <?= $buku['jumlah_total'] ?></span>
                                </div>
                            </div>
                        </div>

                        <!-- Shelf Location -->
                        <div class="mt-8 flex items-center gap-4 px-8 py-5 bg-slate-800 border border-slate-700 shadow-sm rounded-[2rem] animate-fade-in-up"
                            style="animation-delay: 0.2s">
                            <div
                                class="w-12 h-12 rounded-2xl bg-blue-500/10 text-blue-400 flex items-center justify-center">
                                <span class="material-icons-outlined text-xl">location_on</span>
                            </div>
                            <div>
                                <p class="text-[9px] font-black text-slate-400 uppercase tracking-[2px] mb-0.5">Lokasi
                                    Rak</p>
                                <p class="text-sm font-black text-slate-300 italic">
                                    <?= $buku['nama_rak'] ? 'Rak ' . $buku['nama_rak'] : 'Belum Ditentukan' ?>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Info & Actions -->
                <div class="flex-1 animate-fade-in-up" style="animation-delay: 0.2s">
                    <div class="mb-10 lg:mb-12">
                        <div class="flex items-center gap-2 mb-3">
                            <div class="w-6 h-1 bg-teal-500 rounded-full"></div>
                            <span class="text-[9px] font-black text-teal-400 uppercase tracking-[2px]">Buku Digital &
                                Cetak</span>
                        </div>
                        <h1 class="text-3xl lg:text-5xl font-black text-slate-50 tracking-tight leading-none mb-5">
                            <?= htmlspecialchars($buku['judul']) ?>
                        </h1>

                        <div class="flex flex-wrap items-center gap-6 lg:gap-10">
                            <div class="flex items-center gap-4 group/author">
                                <div
                                    class="w-12 h-12 rounded-2xl bg-teal-500/10 flex items-center justify-center text-teal-400 group-hover/author:bg-teal-500/20 transition-colors">
                                    <span class="material-icons-outlined">person</span>
                                </div>
                                <div>
                                    <p class="text-[9px] font-black text-slate-400 uppercase tracking-[2px] mb-0.5">
                                        Penulis Utama</p>
                                    <p class="text-base font-black text-slate-200 italic">
                                        <?= htmlspecialchars($buku['penulis']) ?>
                                    </p>
                                </div>
                            </div>

                            <div class="w-px h-10 bg-slate-700 hidden md:block"></div>

                            <div class="flex items-center gap-4">
                                <div
                                    class="flex items-center gap-2 px-4 py-2.5 bg-amber-500/10 rounded-2xl border border-amber-500/20">
                                    <span class="material-icons text-amber-500 text-xl">star</span>
                                    <span class="text-lg font-black text-amber-500 italic"><?= $avgRating ?></span>
                                </div>
                                <div class="text-left">
                                    <p class="text-[9px] font-black text-slate-400 uppercase tracking-[2px] mb-0.5">
                                        Rating Pembaca</p>
                                    <p class="text-[10px] font-bold text-slate-500 italic"><?= $totalUlasan ?> Ulasan
                                        Masuk</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Meta Details Grid -->
                    <div class="grid grid-cols-2 md:grid-cols-3 gap-6 mb-12 lg:mb-16">
                        <div
                            class="bg-slate-800 border border-slate-700 shadow-sm rounded-3xl p-6 group/meta transition-all hover:shadow-md hover:border-slate-600">
                            <div
                                class="w-10 h-10 rounded-xl bg-slate-900 border border-slate-700 flex items-center justify-center text-slate-400 mb-4 group-hover/meta:text-blue-400 group-hover/meta:border-blue-500/30 transition-colors">
                                <span class="material-icons-outlined text-lg">business</span>
                            </div>
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-[2px] mb-1">Penerbit</p>
                            <p class="text-sm font-black text-slate-300 italic truncate">
                                <?= htmlspecialchars($buku['penerbit'] ?: '-') ?>
                            </p>
                        </div>
                        <div
                            class="bg-slate-800 border border-slate-700 shadow-sm rounded-3xl p-6 group/meta transition-all hover:shadow-md hover:border-slate-600">
                            <div
                                class="w-10 h-10 rounded-xl bg-slate-900 border border-slate-700 flex items-center justify-center text-slate-400 mb-4 group-hover/meta:text-emerald-400 group-hover/meta:border-emerald-500/30 transition-colors">
                                <span class="material-icons-outlined text-lg">event</span>
                            </div>
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-[2px] mb-1">Tahun Terbit
                            </p>
                            <p class="text-sm font-black text-slate-300 italic"><?= $buku['tahun_terbit'] ?: '-' ?></p>
                        </div>
                        <div
                            class="bg-slate-800 border border-slate-700 shadow-sm rounded-3xl p-6 group/meta transition-all hover:shadow-md hover:border-slate-600">
                            <div
                                class="w-10 h-10 rounded-xl bg-slate-900 border border-slate-700 flex items-center justify-center text-slate-400 mb-4 group-hover/meta:text-amber-400 group-hover/meta:border-amber-500/30 transition-colors">
                                <span class="material-icons-outlined text-lg">qr_code</span>
                            </div>
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-[2px] mb-1">ISBN</p>
                            <p class="text-sm font-black text-slate-300 italic truncate tracking-wider">
                                <?= htmlspecialchars($buku['isbn'] ?: '-') ?>
                            </p>
                        </div>
                    </div>

                    <!-- Action Banner -->
                    <?php if ($sedangDipinjam): ?>
                        <div
                            class="bg-amber-500/10 border border-amber-500/20 shadow-sm rounded-[2.5rem] p-8 mb-8 animate-fade-in-up">
                            <div class="flex items-center gap-6">
                                <div
                                    class="w-16 h-16 rounded-2xl bg-amber-500/20 border border-amber-500/30 text-amber-500 flex items-center justify-center shadow-sm">
                                    <span class="material-icons-outlined text-3xl">info</span>
                                </div>
                                <div>
                                    <h4 class="text-sm font-black text-slate-100 uppercase tracking-widest italic mb-1">Buku
                                        Sedang Kamu Pinjam</h4>
                                    <p class="text-xs text-slate-400 font-medium">Harap kembalikan buku ini sebelum <span
                                            class="text-amber-500 font-black italic"><?= date('d F Y', strtotime($sedangDipinjam['tanggal_kembali'])) ?></span>
                                    </p>
                                </div>
                            </div>
                        </div>
                    <?php elseif ($buku['jumlah_tersedia'] > 0): ?>
                        <div class="bg-slate-800 border border-slate-700 shadow-sm rounded-[2rem] p-6 mb-8">
                            <h3
                                class="text-[9px] font-black text-slate-400 uppercase tracking-[2px] italic mb-6 flex items-center gap-2">
                                <span class="w-1.5 h-1.5 rounded-full bg-teal-500"></span>
                                Tentukan Durasi Peminjaman
                            </h3>
                            <form action="pinjam_buku.php" method="POST" id="formPinjam">
                                <input type="hidden" name="buku_id" value="<?= $bukuId ?>">
                                <div class="grid grid-cols-3 gap-3 mb-6">
                                    <?php foreach ([3, 7, 14] as $durasi): ?>
                                        <label class="relative group/chip cursor-pointer">
                                            <input type="radio" name="durasi" value="<?= $durasi ?>" class="peer hidden"
                                                <?= $durasi == 7 ? 'checked' : '' ?>>
                                            <div
                                                class="p-4 rounded-2xl bg-slate-900 border border-slate-700 transition-all text-center peer-checked:bg-teal-500/10 peer-checked:border-teal-500/50 group-hover/chip:border-slate-600 group-hover/chip:bg-slate-700/50">
                                                <p
                                                    class="text-2xl font-black text-slate-200 mb-1 leading-none peer-checked:text-teal-400 transition-colors">
                                                    <?= $durasi ?>
                                                </p>
                                                <p
                                                    class="text-[8px] font-black text-slate-500 uppercase tracking-widest italic peer-checked:text-teal-400 transition-colors">
                                                    Hari</p>
                                                <div class="w-full h-px bg-slate-700 my-2"></div>
                                                <p
                                                    class="text-[7px] font-bold text-slate-500 uppercase peer-checked:text-teal-500 transition-colors italic">
                                                    <?= date('d M', strtotime("+$durasi days")) ?>
                                                </p>
                                            </div>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <button type="submit"
                                    class="w-full py-4 bg-teal-500 rounded-2xl text-slate-900 text-[10px] font-black uppercase tracking-[3px] shadow-lg shadow-teal-500/20 hover:-translate-y-1 transition-all active:scale-[0.98] flex items-center justify-center gap-3 italic border-none cursor-pointer hover:bg-teal-400">
                                    <span class="material-icons-outlined text-base">local_mall</span>
                                    Booking & Pinjam Buku
                                </button>
                            </form>
                        </div>
                    <?php else: ?>
                        <div
                            class="bg-red-500/10 border border-red-500/20 shadow-sm rounded-[2.5rem] p-8 mb-8 text-center animate-fade-in-up">
                            <span class="material-icons-outlined text-red-500 text-4xl mb-4">block</span>
                            <h4 class="text-base font-black text-slate-100 uppercase tracking-widest mb-2 italic">Persediaan
                                Sedang Kosong</h4>
                            <p class="text-xs text-slate-400 font-medium max-w-xs mx-auto italic">Maaf, semua eksemplar buku
                                ini sedang dipinjam oleh siswa lain. Silakan cek lagi secara berkala.</p>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($buku['file_ebook'])): ?>
                        <div class="bg-slate-800 border border-slate-700 shadow-sm rounded-[2.5rem] p-8 flex flex-col md:flex-row items-center justify-between gap-8 animate-fade-in-up"
                            style="animation-delay: 0.3s">
                            <div class="flex items-center gap-6">
                                <div
                                    class="w-14 h-14 rounded-2xl bg-blue-500/10 text-blue-400 flex items-center justify-center border border-blue-500/20">
                                    <span class="material-icons-outlined text-2xl">auto_stories</span>
                                </div>
                                <div>
                                    <h4 class="text-sm font-black text-slate-100 uppercase tracking-widest italic mb-1">
                                        E-Book
                                        Tersedia</h4>
                                    <p class="text-xs text-slate-400 font-medium">Kamu bisa membaca versi digital sekarang.
                                    </p>
                                </div>
                            </div>
                            <a href="baca_buku.php?id=<?= $bukuId ?>" target="_blank"
                                class="px-8 py-4 bg-blue-600 rounded-2xl text-slate-50 text-[10px] font-black uppercase tracking-widest shadow-lg shadow-blue-500/20 hover:-translate-y-1 hover:bg-blue-500 transition-all flex items-center gap-3 no-underline">
                                Baca Sekarang
                                <span class="material-icons-outlined text-sm">open_in_new</span>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <a href="katalog.php"
                class="inline-flex items-center gap-3 text-slate-500 group hover:text-teal-400 transition-all no-underline animate-fade-in-up"
                style="animation-delay: 0.4s">
                <div
                    class="w-10 h-10 rounded-full border border-slate-700 flex items-center justify-center group-hover:bg-slate-800 group-hover:border-teal-500/50 transition-colors">
                    <span class="material-icons-outlined text-sm">arrow_back</span>
                </div>
                <span class="text-[10px] font-black uppercase tracking-[2px] italic">Balik ke Katalog</span>
            </a>
        </div>
        </div>

        <!-- Main Detailed Section -->
        <div class="max-w-7xl mx-auto px-4 lg:px-10 pb-32">

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-12 lg:gap-20">
                <!-- Description (Left 2 Columns) -->
                <div class="lg:col-span-2 space-y-20">
                    <!-- Deskripsi -->
                    <div class="animate-fade-in-up" style="animation-delay: 0.2s">
                        <div class="flex items-center gap-4 mb-10">
                            <div
                                class="w-12 h-12 rounded-2xl bg-teal-500/10 text-teal-400 flex items-center justify-center border border-teal-500/20">
                                <span class="material-icons-outlined">subject</span>
                            </div>
                            <h2 class="text-2xl font-black text-slate-50 tracking-tight uppercase italic">Sinopsis
                                <span class="text-slate-500">&</span> Deskripsi
                            </h2>
                        </div>
                        <div
                            class="bg-slate-800 shadow-sm border border-slate-700 rounded-[2rem] p-6 relative overflow-hidden group">
                            <?php if ($buku['deskripsi']): ?>
                                <p
                                    class="text-slate-300 text-sm lg:text-base leading-relaxed lg:leading-[1.8] font-medium animate-fade-in-up italic relative z-10">
                                    <?= nl2br(htmlspecialchars($buku['deskripsi'])) ?>
                                </p>
                            <?php else: ?>
                                <div
                                    class="py-10 flex flex-col items-center justify-center text-center opacity-40 italic relative z-10">
                                    <span class="material-icons-outlined text-5xl mb-3 text-slate-500">description</span>
                                    <p class="text-xs font-black uppercase tracking-widest text-slate-400">Belum ada
                                        deskripsi</p>
                                </div>
                            <?php endif; ?>
                            <span
                                class="material-icons-outlined absolute -right-4 -bottom-4 text-[8rem] text-slate-700/50 select-none rotate-12 z-0">format_quote</span>
                        </div>
                    </div>

                    <!-- Reviews Section -->
                    <div class="animate-fade-in-up" style="animation-delay: 0.3s">
                        <div class="flex items-center justify-between mb-10">
                            <div class="flex items-center gap-4">
                                <div
                                    class="w-12 h-12 rounded-2xl bg-amber-500/10 border border-amber-500/20 text-amber-500 flex items-center justify-center">
                                    <span class="material-icons-outlined text-xl">forum</span>
                                </div>
                                <h2 class="text-2xl font-black text-slate-50 tracking-tight uppercase italic">Ulasan
                                    <span class="text-slate-500">Siswa</span>
                                </h2>
                            </div>
                            <div class="text-[10px] font-black text-slate-500 uppercase tracking-widest italic">
                                <?= $totalUlasan ?> Review
                            </div>
                        </div>

                        <!-- Review Form -->
                        <div
                            class="bg-slate-800 border border-slate-700 shadow-sm rounded-[2rem] p-6 mb-8 hover:shadow-md hover:border-slate-600 transition-all">
                            <h3
                                class="text-xs font-black text-slate-100 uppercase tracking-widest italic mb-4 flex items-center gap-2">
                                <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>
                                <?= $ulasanSaya ? 'Sunting Ulasan Kamu' : 'Bagikan Pendapatmu' ?>
                            </h3>
                            <form method="POST" class="space-y-4">
                                <input type="hidden" name="submit_ulasan" value="1">
                                <div class="star-rating">
                                    <?php $myRating = $ulasanSaya['rating'] ?? 5; ?>
                                    <?php for ($i = 5; $i >= 1; $i--): ?>
                                        <input type="radio" id="star<?= $i ?>" name="rating" value="<?= $i ?>"
                                            class="hidden" <?= $myRating == $i ? 'checked' : '' ?>>
                                        <label for="star<?= $i ?>" class="cursor-pointer">
                                            <span
                                                class="material-icons text-2xl"><?= $myRating >= $i ? 'star' : 'star_outline' ?></span>
                                        </label>
                                    <?php endfor; ?>
                                </div>
                                <textarea name="komentar" placeholder="Apa yang kamu suka dari buku ini?"
                                    class="w-full bg-slate-900 border border-slate-700 rounded-2xl p-4 md:p-5 text-slate-200 text-xs lg:text-sm focus:outline-none focus:border-teal-400 focus:bg-slate-800 transition-all min-h-[100px] italic placeholder:text-slate-500"><?= htmlspecialchars($ulasanSaya['komentar'] ?? '') ?></textarea>
                                <button type="submit"
                                    class="w-full sm:w-auto px-8 py-3 bg-blue-600 rounded-xl text-slate-50 text-[10px] font-black uppercase tracking-widest shadow-md shadow-blue-500/20 hover:-translate-y-0.5 hover:bg-blue-500 transition-all italic border-none cursor-pointer">
                                    Kirim Ulasan Digital
                                </button>
                            </form>
                        </div>

                        <!-- Review List -->
                        <div class="space-y-6">
                            <?php if ($semuaUlasan->num_rows > 0): ?>
                                <?php while ($review = $semuaUlasan->fetch_assoc()): ?>
                                    <div
                                        class="bg-slate-800 border border-slate-700 shadow-sm rounded-3xl p-6 flex gap-6 hover:shadow-md hover:border-slate-600 transition-all group">
                                        <div
                                            class="w-14 h-14 rounded-2xl overflow-hidden shadow-sm shrink-0 border border-slate-700">
                                            <?php if ($review['foto_profil'] && file_exists(dirname(__DIR__) . '/uploads/avatars/' . $review['foto_profil'])): ?>
                                                <img src="../uploads/avatars/<?= htmlspecialchars($review['foto_profil']) ?>"
                                                    class="w-full h-full object-cover">
                                            <?php else: ?>
                                                <div
                                                    class="w-full h-full bg-gradient-to-br from-teal-500 to-blue-500 flex items-center justify-center text-white font-black text-xl italic uppercase font-black">
                                                    <?= substr($review['nama'], 0, 1) ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <div class="flex items-center justify-between gap-4 mb-2">
                                                <h4
                                                    class="text-sm font-black text-slate-100 italic truncate tracking-tight uppercase">
                                                    <?= htmlspecialchars($review['nama']) ?>
                                                </h4>
                                                <span
                                                    class="text-[9px] font-black text-slate-500 uppercase tracking-widest italic"><?= date('d M Y', strtotime($review['created_at'])) ?></span>
                                            </div>
                                            <div class="flex gap-0.5 text-amber-500 mb-3">
                                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                                    <span
                                                        class="material-icons text-[14px]"><?= $i <= $review['rating'] ? 'star' : 'star_outline' ?></span>
                                                <?php endfor; ?>
                                            </div>
                                            <p class="text-sm text-slate-400 font-medium leading-relaxed italic">
                                                <?= nl2br(htmlspecialchars($review['komentar'])) ?>
                                            </p>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <div class="py-20 flex flex-col items-center justify-center opacity-40 italic">
                                    <span class="material-icons-outlined text-6xl mb-4 text-slate-500">rate_review</span>
                                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Ayo jadi
                                        siswa pertama yang
                                        mengulas!</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Right Sidebar: Stats & Related (1 Column) -->
                <div class="space-y-16 animate-fade-in-up" style="animation-delay: 0.4s">
                    <!-- Global Stats -->
                    <div>
                        <div class="flex items-center gap-3 mb-8">
                            <div class="w-2 h-2 rounded-full bg-cyan-500"></div>
                            <h2
                                class="text-sm font-black text-slate-100 uppercase tracking-widest italic tracking-widest">
                                Metrik Koleksi</h2>
                        </div>
                        <div class="space-y-4">
                            <div
                                class="bg-slate-800 shadow-sm border border-slate-700 rounded-3xl p-6 flex items-center justify-between group-hover:shadow-md transition-all hover:border-slate-600">
                                <div class="flex items-center gap-4">
                                    <div
                                        class="w-10 h-10 rounded-xl bg-cyan-500/10 text-cyan-400 flex items-center justify-center">
                                        <span class="material-icons-outlined text-lg">visibility</span>
                                    </div>
                                    <p
                                        class="text-[9px] font-black text-slate-400 uppercase tracking-widest italic tracking-widest">
                                        Total Peminjam</p>
                                </div>
                                <span class="text-lg font-black text-slate-100 italic"><?= $totalPeminjam ?></span>
                            </div>
                            <div
                                class="bg-slate-800 shadow-sm border border-slate-700 rounded-3xl p-6 flex items-center justify-between group-hover:shadow-md transition-all hover:border-slate-600">
                                <div class="flex items-center gap-4">
                                    <div
                                        class="w-10 h-10 rounded-xl bg-purple-500/10 text-purple-400 flex items-center justify-center">
                                        <span class="material-icons-outlined text-lg">auto_stories</span>
                                    </div>
                                    <p
                                        class="text-[9px] font-black text-slate-400 uppercase tracking-widest italic tracking-widest">
                                        Kali Dipinjam</p>
                                </div>
                                <span class="text-lg font-black text-slate-100 italic"><?= $totalKaliPinjam ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Related Books -->
                    <?php if ($bukuRelated->num_rows > 0): ?>
                        <div>
                            <div class="flex items-center justify-between mb-8">
                                <div class="flex items-center gap-3">
                                    <div class="w-2 h-2 rounded-full bg-teal-500"></div>
                                    <h2
                                        class="text-sm font-black text-slate-100 uppercase tracking-widest italic tracking-widest">
                                        Terkait</h2>
                                </div>
                                <a href="katalog.php?kategori=<?= $buku['kategori_id'] ?>"
                                    class="text-[9px] font-black text-teal-400 uppercase tracking-widest italic no-underline hover:text-teal-300 transition-colors">Semua</a>
                            </div>
                            <div class="space-y-6">
                                <?php while ($rel = $bukuRelated->fetch_assoc()): ?>
                                    <a href="detail_buku.php?id=<?= $rel['id'] ?>" class="flex gap-4 group no-underline">
                                        <div
                                            class="w-16 h-20 rounded-xl overflow-hidden shadow-sm bg-slate-800 shrink-0 border border-slate-700 group-hover:border-teal-500/50 transition-all">
                                            <?php if (!empty($rel['cover']) && file_exists('../uploads/covers/' . $rel['cover'])): ?>
                                                <img src="../uploads/covers/<?= htmlspecialchars($rel['cover']) ?>"
                                                    class="w-full h-full object-cover grayscale opacity-80 group-hover:opacity-100 group-hover:grayscale-0 transition-all duration-700">
                                            <?php else: ?>
                                                <div
                                                    class="w-full h-full bg-slate-900 flex items-center justify-center text-slate-600">
                                                    <span class="material-icons-outlined text-xl">menu_book</span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="flex flex-col justify-center min-w-0">
                                            <h4
                                                class="text-xs font-black text-slate-200 tracking-tight uppercase italic truncate group-hover:text-teal-400 transition-colors">
                                                <?= htmlspecialchars($rel['judul']) ?>
                                            </h4>
                                            <p
                                                class="text-[9px] font-black text-slate-500 uppercase tracking-widest italic truncate">
                                                <?= htmlspecialchars($rel['penulis']) ?>
                                            </p>
                                        </div>
                                    </a>
                                <?php endwhile; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        function toggleWishlist(element, bukuId) {
            const icon = element.querySelector('.icon-heart');
            const isSaved = element.classList.contains('text-red-500');

            fetch('toggle_wishlist.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    buku_id: bukuId
                })
            })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        if (data.action === 'added') {
                            element.classList.add('text-red-500', 'bg-red-500/10', 'shadow-xl');
                            element.classList.remove('text-white');
                            icon.textContent = 'favorite';

                            Swal.fire({
                                icon: 'success',
                                title: 'Tersimpan',
                                text: 'Koleksi ini ditambahkan ke favoritmu!',
                                toast: true,
                                position: 'top-end',
                                showConfirmButton: false,
                                timer: 3000,
                                background: '#1e293b',
                                color: '#ffffff'
                            });
                        } else {
                            element.classList.remove('text-red-500', 'bg-red-500/10', 'shadow-xl');
                            element.classList.add('text-white');
                            icon.textContent = 'favorite_border';
                        }
                    }
                })
                .catch(err => console.error(err));
        }

        // Star rating interactivity
        document.querySelectorAll('.star-rating label').forEach(label => {
            label.addEventListener('click', function () {
                const radioId = this.getAttribute('for');
                const rating = parseInt(radioId.replace('star', ''));

                document.querySelectorAll('.star-rating label span').forEach((span, index) => {
                    const currentStar = 5 - index;
                    if (currentStar <= rating) {
                        span.textContent = 'star';
                        span.classList.add('text-amber-500');
                        span.classList.remove('text-slate-600');
                    } else {
                        span.textContent = 'star_outline';
                        span.classList.remove('text-amber-500');
                        span.classList.add('text-slate-600');
                    }
                });
            });
        });
    </script>
</body>

</html>
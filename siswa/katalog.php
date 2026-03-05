<?php
/**
 * Katalog Buku — Siswa Dashboard
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
checkRole('siswa');

$pageTitle = 'Katalog Buku';
$userId = $_SESSION['user_id'];

// Hitung peminjaman aktif (untuk sidebar badge)
$stmtBadge = $conn->prepare("SELECT COUNT(*) as total FROM peminjaman WHERE user_id = ? AND status = 'dipinjam'");
$stmtBadge->bind_param("i", $userId);
$stmtBadge->execute();
$jumlahDipinjam = $stmtBadge->get_result()->fetch_assoc()['total'];

// Ambil semua kategori + hitung buku per kategori
$kategoriList = $conn->query("
    SELECT k.*, COUNT(b.id) as jumlah_buku 
    FROM kategori k 
    LEFT JOIN buku b ON k.id = b.kategori_id 
    GROUP BY k.id 
    ORDER BY k.nama_kategori ASC
");

// Total buku
$totalBuku = $conn->query("SELECT COUNT(*) as total FROM buku")->fetch_assoc()['total'];

// Filter & Search
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$kategoriFilter = isset($_GET['kategori']) ? (int) $_GET['kategori'] : 0;
$sortBy = isset($_GET['sort']) ? $_GET['sort'] : 'judul_asc';

$query = "SELECT b.*, k.nama_kategori, r.nama_rak,
            (SELECT AVG(rating) FROM ulasan_buku u WHERE u.buku_id = b.id) as rating_avg,
            (SELECT COUNT(id) FROM ulasan_buku u WHERE u.buku_id = b.id) as ulasan_count
          FROM buku b 
          LEFT JOIN kategori k ON b.kategori_id = k.id 
          LEFT JOIN rak r ON b.rak_id = r.id 
          WHERE 1=1";
$params = [];
$types = '';

if (!empty($search)) {
    $query .= " AND (b.judul LIKE ? OR b.penulis LIKE ? OR b.isbn LIKE ? OR b.penerbit LIKE ?)";
    $searchParam = "%$search%";
    $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam]);
    $types .= 'ssss';
}

if ($kategoriFilter > 0) {
    $query .= " AND b.kategori_id = ?";
    $params[] = $kategoriFilter;
    $types .= 'i';
}

// Sorting
switch ($sortBy) {
    case 'judul_desc':
        $query .= " ORDER BY b.judul DESC";
        break;
    case 'terbaru':
        $query .= " ORDER BY b.created_at DESC";
        break;
    case 'terlama':
        $query .= " ORDER BY b.created_at ASC";
        break;
    case 'penulis':
        $query .= " ORDER BY b.penulis ASC";
        break;
    default:
        $query .= " ORDER BY b.judul ASC";
        break;
}

$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$bukuList = $stmt->get_result();

// Simpan semua buku ke array untuk detail modal
$allBooks = [];
// Array of saved book IDs for wishlist heart icons
$wishlistBukuIds = [];
$stmtWishlist = $conn->prepare("SELECT buku_id FROM wishlist WHERE user_id = ?");
$stmtWishlist->bind_param("i", $userId);
$stmtWishlist->execute();
$resW = $stmtWishlist->get_result();
while ($wRow = $resW->fetch_assoc()) {
    $wishlistBukuIds[] = $wRow['buku_id'];
}

while ($row = $bukuList->fetch_assoc()) {
    $allBooks[] = $row;
}

// Detail buku (jika ada parameter id)
$detailBuku = null;
if (isset($_GET['detail'])) {
    $detailId = (int) $_GET['detail'];
    $stmtDetail = $conn->prepare("SELECT b.*, k.nama_kategori, k.keterangan as kategori_desc FROM buku b LEFT JOIN kategori k ON b.kategori_id = k.id WHERE b.id = ?");
    $stmtDetail->bind_param("i", $detailId);
    $stmtDetail->execute();
    $detailBuku = $stmtDetail->get_result()->fetch_assoc();
}
?>
<!DOCTYPE html>
<html lang="id" class="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Katalog Perpustakaan — Digital Library</title>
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
                preflight: false,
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

        .category-chip {
            background: #1e293b;
            transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            border: 1px solid #334155;
            text-decoration: none;
            color: #94a3b8;
        }

        .category-chip:hover {
            background: #0f766e;
            border-color: #14b8a6;
            color: #f8fafc;
            transform: translateY(-2px);
        }

        .category-chip.active {
            background: #14b8a6;
            border-color: #14b8a6;
            color: white;
            box-shadow: 0 4px 15px rgba(20, 184, 166, 0.2);
        }

        .book-card-hover {
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        }

        .book-card-hover:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.08), 0 0 20px rgba(20, 184, 166, 0.1);
            border-color: rgba(20, 184, 166, 0.3);
        }

        .no-scrollbar::-webkit-scrollbar {
            display: none;
        }

        .no-scrollbar {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
    </style>
</head>

<body class="bg-slate-900 text-slate-300 font-['Inter']">
    <?php include 'sidebar.php'; ?>

    <main class="lg:ml-[240px] min-h-screen pt-[64px]">
        <div class="max-w-7xl mx-auto p-4 lg:p-6 pb-24">

            <!-- Header Section -->
            <div
                class="bg-slate-800 border border-slate-700 shadow-sm rounded-2xl p-6 lg:p-8 mb-8 overflow-hidden relative group animate-fade-in-up">
                <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-6">
                    <div class="space-y-2">
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-6 h-1 bg-teal-500 rounded-full"></div>
                            <span class="text-[9px] font-black text-teal-400 uppercase tracking-[2px]">Pustaka
                                Digital</span>
                        </div>
                        <h1 class="text-2xl lg:text-4xl font-black text-slate-50 tracking-tight leading-none">
                            Katalog <span
                                class="text-transparent bg-clip-text bg-gradient-to-r from-teal-400 to-cyan-400">Pustaka</span>
                        </h1>
                        <p class="text-xs lg:text-sm text-slate-400 font-medium italic">
                            Temukan ribuan koleksi buku terbaik untuk menunjang belajarmu.
                        </p>
                    </div>
                    <div class="flex gap-4 lg:gap-6">
                        <div class="text-center group/stat">
                            <div
                                class="text-2xl lg:text-3xl font-black text-slate-100 leading-none mb-1 group-hover/stat:text-teal-400 transition-colors">
                                <?= $totalBuku ?>
                            </div>
                            <div
                                class="text-[9px] font-black text-slate-400 uppercase tracking-widest italic tracking-widest">
                                Total Buku</div>
                        </div>
                        <div class="w-px h-10 bg-slate-700"></div>
                        <div class="text-center group/stat">
                            <div
                                class="text-2xl lg:text-3xl font-black text-slate-100 leading-none mb-1 group-hover/stat:text-blue-400 transition-colors">
                                <?= $kategoriList->num_rows ?>
                            </div>
                            <div
                                class="text-[9px] font-black text-slate-400 uppercase tracking-widest italic tracking-widest">
                                Kategori</div>
                        </div>
                    </div>
                </div>
                <span
                    class="material-icons-outlined absolute -right-4 -bottom-4 text-[12rem] text-teal-500/5 select-none rotate-12 group-hover:rotate-6 transition-transform duration-700">library_books</span>
            </div>

            <!-- Search & Filter Controls -->
            <div class="animate-fade-in-up" style="animation-delay: 0.1s">
                <form action="" method="GET" class="mb-8 group">
                    <div class="relative flex items-center">
                        <span
                            class="material-icons-outlined absolute left-5 text-slate-500 group-focus-within:text-teal-400 transition-colors">search</span>
                        <input type="text" name="search" placeholder="Cari judul, penulis, atau ISBN..."
                            value="<?= htmlspecialchars($search) ?>"
                            class="w-full bg-slate-800 border border-slate-700 rounded-2xl py-4 pl-14 pr-6 text-slate-200 text-xs font-medium focus:outline-none focus:border-teal-400/50 focus:ring-4 focus:ring-teal-400/10 transition-all placeholder:text-slate-500 placeholder:italic shadow-sm">

                        <div class="absolute right-2.5 flex items-center gap-2">
                            <?php if (!empty($search) || $kategoriFilter > 0): ?>
                                <a href="katalog.php"
                                    class="p-2 text-slate-500 hover:text-slate-300 transition-colors no-underline">
                                    <span class="material-icons-outlined text-sm">close</span>
                                </a>
                            <?php endif; ?>
                            <button type="submit"
                                class="px-6 py-2 bg-[#14b8a6] rounded-xl text-slate-900 text-[10px] font-black uppercase tracking-widest shadow-md shadow-[#14b8a6]/20 hover:-translate-y-0.5 transition-all">Cari
                                Pustaka</button>
                        </div>
                    </div>
                </form>

                <!-- Category Chips -->
                <div class="flex items-center gap-2 mb-10 overflow-x-auto no-scrollbar pb-3 -mx-1 px-1">
                    <a href="katalog.php<?= !empty($search) ? '?search=' . urlencode($search) : '' ?>"
                        class="category-chip shrink-0 px-4 py-2 rounded-xl text-[10px] font-black uppercase tracking-widest flex items-center gap-1.5 <?= $kategoriFilter === 0 ? 'active' : 'text-slate-400' ?>">
                        <span class="material-icons-outlined text-xs">apps</span>
                        Semua
                    </a>
                    <?php $kategoriList->data_seek(0);
                    while ($kat = $kategoriList->fetch_assoc()): ?>
                        <a href="katalog.php?kategori=<?= $kat['id'] ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>"
                            class="category-chip shrink-0 px-4 py-2 rounded-xl text-[10px] font-black uppercase tracking-widest flex items-center gap-1.5 <?= $kategoriFilter == $kat['id'] ? 'active' : 'text-slate-400' ?>">
                            <?= htmlspecialchars($kat['nama_kategori']) ?>
                            <span class="text-[8px] opacity-40"><?= $kat['jumlah_buku'] ?></span>
                        </a>
                    <?php endwhile; ?>
                </div>
            </div>

            <!-- Results Legend -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-6 mb-10 animate-fade-in-up"
                style="animation-delay: 0.2s">
                <div class="flex items-center gap-4">
                    <div class="text-[10px] font-black text-slate-500 uppercase tracking-[3px] italic">
                        Menampilkan <span class="text-slate-300"><?= count($allBooks) ?></span> Koleksi
                    </div>
                </div>

                <div class="flex items-center gap-4">
                    <div
                        class="flex items-center gap-2 p-1.5 bg-slate-800 border border-slate-700 shadow-sm rounded-2xl">
                        <button onclick="updateSort('judul_asc')"
                            class="w-10 h-10 rounded-xl flex items-center justify-center transition-all <?= $sortBy === 'judul_asc' ? 'bg-teal-500 text-slate-900 shadow-md' : 'text-slate-400 hover:text-slate-100 hover:bg-slate-700' ?> border-none cursor-pointer"
                            title="Sort A-Z">
                            <span class="material-icons-outlined text-sm">sort_by_alpha</span>
                        </button>
                        <button onclick="updateSort('terbaru')"
                            class="w-10 h-10 rounded-xl flex items-center justify-center transition-all <?= $sortBy === 'terbaru' ? 'bg-blue-500 text-slate-900 shadow-md' : 'text-slate-400 hover:text-slate-100 hover:bg-slate-700' ?> border-none cursor-pointer"
                            title="Terbaru">
                            <span class="material-icons-outlined text-sm">new_releases</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Book Grid -->
            <?php if (count($allBooks) > 0): ?>
                <div class="grid grid-cols-2 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6 gap-4 lg:gap-6" id="booksGrid">
                    <?php foreach ($allBooks as $i => $buku):
                        $isSaved = in_array($buku['id'], $wishlistBukuIds);
                        $delay = ($i % 20) * 0.05;
                        ?>
                        <div class="group relative flex flex-col h-full animate-fade-in-up"
                            style="animation-delay: <?= $delay ?>s"
                            onclick="if(!event.target.closest('.wish-toggle')){ window.location.href='detail_buku.php?id=<?= $buku['id'] ?>'; }">

                            <!-- Wishlist Toggle -->
                            <button onclick="toggleWishlist(event, <?= $buku['id'] ?>, this)"
                                class="wish-toggle absolute top-4 right-4 w-10 h-10 rounded-full flex items-center justify-center transition-all z-20 cursor-pointer border-none shadow-md <?= $isSaved ? 'bg-red-500 text-white shadow-red-500/30' : 'bg-slate-900/80 backdrop-blur-md text-slate-400 hover:text-red-500 hover:bg-slate-800' ?>">
                                <span class="material-icons text-lg"><?= $isSaved ? 'favorite' : 'favorite_border' ?></span>
                            </button>

                            <!-- Cover Image -->
                            <div
                                class="relative aspect-[3/4] rounded-[2.5rem] overflow-hidden mb-6 shadow-md border border-slate-700 group-hover:border-teal-400/50 transition-all duration-500 book-card-hover bg-slate-800 group-hover:shadow-lg group-hover:shadow-teal-500/20">
                                <?php if (!empty($buku['cover']) && file_exists(dirname(__DIR__) . '/uploads/covers/' . $buku['cover'])): ?>
                                    <img src="../uploads/covers/<?= htmlspecialchars($buku['cover']) ?>"
                                        class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-110">
                                <?php else: ?>
                                    <div
                                        class="w-full h-full bg-slate-800 flex items-center justify-center text-slate-600 group-hover:scale-110 transition-transform duration-700">
                                        <span class="material-icons-outlined text-[4rem]">menu_book</span>
                                    </div>
                                <?php endif; ?>

                                <!-- Category Overlay -->
                                <div
                                    class="absolute bottom-4 left-4 z-10 transition-transform duration-500 group-hover:translate-x-1">
                                    <span
                                        class="px-2.5 py-1 rounded-lg bg-teal-500/20 text-teal-400 text-[8px] font-black uppercase tracking-widest italic border border-teal-500/30 backdrop-blur-xl">
                                        <?= htmlspecialchars($buku['nama_kategori'] ?? 'Umum') ?>
                                    </span>
                                </div>
                            </div>

                            <!-- Book Info -->
                            <div class="flex-1 px-1">
                                <h3
                                    class="text-xs lg:text-sm font-black text-slate-100 mb-1.5 line-clamp-1 group-hover:text-teal-400 transition-colors leading-tight">
                                    <?= htmlspecialchars($buku['judul']) ?>
                                </h3>
                                <div class="flex items-center gap-2 mb-4">
                                    <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest italic truncate">
                                        <?= htmlspecialchars($buku['penulis']) ?>
                                    </p>
                                </div>

                                <div class="flex items-center justify-between pt-4 border-t border-slate-800">
                                    <div class="flex items-center gap-1.5">
                                        <span class="material-icons text-amber-500 text-[12px]">star</span>
                                        <span
                                            class="text-[11px] font-black text-slate-300 italic"><?= number_format((float) ($buku['rating_avg'] ?? 0), 1) ?></span>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <span
                                            class="w-1.5 h-1.5 rounded-full <?= $buku['jumlah_tersedia'] > 0 ? 'bg-emerald-500' : 'bg-red-500' ?>"></span>
                                        <span
                                            class="text-[9px] font-black uppercase tracking-widest italic <?= $buku['jumlah_tersedia'] > 0 ? 'text-emerald-400' : 'text-slate-500' ?>">
                                            <?= $buku['jumlah_tersedia'] > 0 ? 'Tersedia' : 'Habis' ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <!-- Empty State -->
                <div
                    class="bg-slate-800 border border-slate-700 shadow-sm rounded-3xl p-16 lg:p-24 flex flex-col items-center text-center animate-fade-in-up">
                    <div
                        class="w-24 h-24 rounded-full bg-slate-900 flex items-center justify-center text-slate-600 mb-8 animate-bounce">
                        <span class="material-icons-outlined text-4xl">search_off</span>
                    </div>
                    <h2 class="text-2xl lg:text-3xl font-black text-slate-100 mb-4 uppercase tracking-tight leading-none">
                        Buku
                        Tidak Ditemukan</h2>
                    <p class="text-sm lg:text-base text-slate-400 font-medium italic max-w-sm mb-12 leading-relaxed">
                        Maaf, kami tidak dapat menemukan buku yang kamu cari. Coba gunakan kata kunci lain atau pilih
                        kategori yang berbeda.
                    </p>
                    <a href="katalog.php"
                        class="px-10 py-5 bg-teal-500 rounded-[2rem] text-slate-900 text-xs font-black uppercase tracking-[3px] shadow-lg shadow-teal-500/20 hover:-translate-y-1 transition-all no-underline">
                        Reset Pencarian
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- Detail Modal Wrapper -->
    <div id="bookModal"
        class="fixed inset-0 z-50 invisible opacity-0 transition-all duration-500 flex items-center justify-center p-4">
        <!-- Backdrop -->
        <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="closeDetail()"></div>

        <!-- Modal Content -->
        <div id="modalContent"
            class="bg-slate-800 w-full max-w-2xl rounded-3xl overflow-hidden relative shadow-2xl translate-y-20 transition-all duration-500 border border-slate-700 group/modal">
            <button onclick="closeDetail()"
                class="absolute top-6 right-6 w-10 h-10 rounded-full bg-slate-900 border border-slate-700 text-slate-400 flex items-center justify-center hover:bg-slate-700 hover:text-slate-200 transition-all duration-300 z-50 cursor-pointer">
                <span class="material-icons-outlined text-sm">close</span>
            </button>
            <div id="modalBody" class="relative">
                <!-- Filled by JavaScript -->
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        // Book data for modal
        const books = <?= json_encode($allBooks, JSON_HEX_TAG | JSON_HEX_APOS) ?>;

        function openDetail(id) {
            const book = books.find(b => b.id == id);
            if (!book) return;

            const isAvailable = book.jumlah_tersedia > 0;
            const modal = document.getElementById('bookModal');
            const content = document.getElementById('modalContent');

            document.getElementById('modalBody').innerHTML = `
                <div class="flex flex-col md:flex-row">
                    <!-- Left: Cover -->
                    <div class="w-full md:w-1/2 aspect-[3/4] p-8 bg-slate-900">
                        <div class="w-full h-full rounded-2xl overflow-hidden shadow-md relative group/cover border border-slate-800 bg-slate-800">
                            ${book.cover ?
                    `<img src="../uploads/covers/${book.cover}" class="w-full h-full object-cover group-hover/cover:scale-110 transition-transform duration-1000">` :
                    `<div class="w-full h-full bg-slate-800 flex items-center justify-center text-slate-600 group-hover/cover:scale-110 transition-transform duration-1000"><span class="material-icons-outlined text-[6rem]">menu_book</span></div>`
                }
                            <div class="absolute bottom-6 left-6 z-10">
                                <span class="px-4 py-2 rounded-2xl bg-teal-500/20 text-teal-400 border border-teal-500/30 text-[10px] font-black uppercase tracking-widest italic shadow-sm backdrop-blur-xl">
                                    ${book.nama_kategori || 'Umum'}
                                </span>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Right: Info -->
                    <div class="w-full md:w-1/2 p-6 lg:p-8 pl-4">
                        <div class="mb-6">
                            <h2 class="text-xl font-black text-slate-100 leading-tight mb-2 group-hover/modal:text-teal-400 transition-colors">${book.judul}</h2>
                            <p class="text-[10px] font-black text-teal-500 uppercase tracking-[2px] italic mb-4">${book.penulis}</p>
                            <div class="flex items-center gap-3">
                                <div class="flex items-center gap-1.5 p-1.5 px-2 bg-amber-500/10 rounded-lg border border-amber-500/20 text-amber-500">
                                    <span class="material-icons text-xs">star</span>
                                    <span class="text-[10px] font-black italic">${parseFloat(book.rating_avg || 0).toFixed(1)}</span>
                                </div>
                                <span class="text-[9px] font-bold text-slate-500 uppercase tracking-widest italic">Review: ${book.ulasan_count || 0}</span>
                            </div>
                        </div>

                        <div class="space-y-4 mb-10">
                            <div class="flex items-center gap-4 group/item">
                                <div class="w-10 h-10 rounded-xl bg-slate-900 flex items-center justify-center text-slate-400 border border-slate-700 group-hover/item:text-blue-400 group-hover/item:border-blue-500/30 transition-all">
                                    <span class="material-icons-outlined text-sm">business</span>
                                </div>
                                <div>
                                    <p class="text-[9px] font-black text-slate-500 uppercase tracking-[2px] mb-0.5">Penerbit</p>
                                    <p class="text-xs font-bold text-slate-300">${book.penerbit || '-'}</p>
                                </div>
                            </div>
                            <div class="flex items-center gap-4 group/item">
                                <div class="w-10 h-10 rounded-xl bg-slate-900 flex items-center justify-center text-slate-400 border border-slate-700 group-hover/item:text-emerald-400 group-hover/item:border-emerald-500/30 transition-all">
                                    <span class="material-icons-outlined text-sm">event</span>
                                </div>
                                <div>
                                    <p class="text-[9px] font-black text-slate-500 uppercase tracking-[2px] mb-0.5">Tahun</p>
                                    <p class="text-xs font-bold text-slate-300">${book.tahun_terbit || '-'}</p>
                                </div>
                            </div>
                            <div class="flex items-center gap-4 group/item">
                                <div class="w-10 h-10 rounded-xl bg-slate-900 flex items-center justify-center text-slate-400 border border-slate-700 group-hover/item:text-amber-400 group-hover/item:border-amber-500/30 transition-all">
                                    <span class="material-icons-outlined text-sm">qr_code</span>
                                </div>
                                <div>
                                    <p class="text-[9px] font-black text-slate-500 uppercase tracking-[2px] mb-0.5">ISBN</p>
                                    <p class="text-xs font-bold text-slate-300 italic tracking-wider">${book.isbn || '-'}</p>
                                </div>
                            </div>
                        </div>

                        <div class="bg-slate-900 rounded-2xl p-5 mb-8 border border-${isAvailable ? 'emerald-500/20' : 'red-500/20'}">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <span class="w-2 h-2 rounded-full ${isAvailable ? 'bg-emerald-500 animate-pulse' : 'bg-red-500'}"></span>
                                    <p class="text-[10px] font-black uppercase tracking-[2px] italic ${isAvailable ? 'text-emerald-400' : 'text-red-400'}">${isAvailable ? 'Koleksi Tersedia' : 'Sedang Dipinjam'}</p>
                                </div>
                                <p class="text-xs font-black text-slate-300 italic tracking-tighter">${book.jumlah_tersedia} / ${book.jumlah_total}</p>
                            </div>
                        </div>

                        <a href="detail_buku.php?id=${book.id}" class="w-full py-4 bg-teal-500 rounded-2xl text-slate-900 text-[10px] font-black uppercase tracking-[3px] shadow-lg shadow-teal-500/20 hover:-translate-y-1 transition-all flex items-center justify-center gap-3 no-underline">
                            Lihat Detail & Pinjam
                            <span class="material-icons-outlined text-sm">arrow_forward</span>
                        </a>
                    </div>
                </div>
            `;

            modal.classList.remove('invisible', 'opacity-0');
            modal.querySelector('.absolute').classList.add('opacity-100');
            setTimeout(() => {
                content.classList.remove('translate-y-20');
            }, 10);
            document.body.style.overflow = 'hidden';
        }

        function closeDetail() {
            const modal = document.getElementById('bookModal');
            const content = document.getElementById('modalContent');
            content.classList.add('translate-y-20');
            setTimeout(() => {
                modal.classList.add('invisible', 'opacity-0');
                document.body.style.overflow = '';
            }, 300);
        }

        function toggleWishlist(e, bukuId, element) {
            e.preventDefault();
            e.stopPropagation();

            const icon = element.querySelector('.material-icons');
            const isSaved = element.classList.contains('bg-red-500');

            fetch('toggle_wishlist.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ buku_id: bukuId })
            })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        if (data.action === 'added') {
                            element.classList.remove('bg-white/5', 'text-white/40');
                            element.classList.add('bg-red-500', 'text-white', 'shadow-red-500/20');
                            icon.textContent = 'favorite';

                            Swal.fire({
                                icon: 'success',
                                title: 'Tersimpan',
                                text: 'Buku ditambahkan ke koleksi favoritmu!',
                                toast: true,
                                position: 'top-end',
                                showConfirmButton: false,
                                timer: 3000,
                                background: '#1e293b',
                                color: '#fff'
                            });
                        } else {
                            element.classList.add('bg-white/5', 'text-white/40');
                            element.classList.remove('bg-red-500', 'text-white', 'shadow-red-500/20');
                            icon.textContent = 'favorite_border';
                        }
                    }
                })
                .catch(err => console.error(err));
        }

        function updateSort(value) {
            const url = new URL(window.location.href);
            url.searchParams.set('sort', value);
            window.location.href = url.toString();
        }

        // Drag-to-scroll Category Chips
        (function () {
            const el = document.querySelector('.overflow-x-auto');
            if (!el) return;
            let startX, scrollLeft, isDown = false;
            el.addEventListener('mousedown', (e) => {
                isDown = true;
                startX = e.pageX - el.offsetLeft;
                scrollLeft = el.scrollLeft;
            });
            el.addEventListener('mouseleave', () => isDown = false);
            el.addEventListener('mouseup', () => isDown = false);
            el.addEventListener('mousemove', (e) => {
                if (!isDown) return;
                e.preventDefault();
                const x = e.pageX - el.offsetLeft;
                const walk = (x - startX) * 2;
                el.scrollLeft = scrollLeft - walk;
            });
        })();

        <?php if ($detailBuku): ?>
            setTimeout(() => openDetail(<?= $detailBuku['id'] ?>), 500);
        <?php endif; ?>
    </script>
</body>

</html>
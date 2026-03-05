<?php


/**
 * Wishlist (Keranjang Buku) — Siswa Dashboard
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
checkRole('siswa');

$pageTitle = 'Wishlist Saya';
$userId = $_SESSION['user_id'];

// Ambil data buku yang telah di-wishlist oleh siswa saat ini
$stmtWishlist = $conn->prepare("
    SELECT w.id as wishlist_id, w.created_at, b.*, k.nama_kategori, r.nama_rak,
           (SELECT AVG(rating) FROM ulasan_buku u WHERE u.buku_id = b.id) as rating_avg,
           (SELECT COUNT(id) FROM ulasan_buku u WHERE u.buku_id = b.id) as ulasan_count
    FROM wishlist w
    JOIN buku b ON w.buku_id = b.id
    LEFT JOIN kategori k ON b.kategori_id = k.id
    LEFT JOIN rak r ON b.rak_id = r.id
    WHERE w.user_id = ?
    ORDER BY w.created_at DESC
");
$stmtWishlist->bind_param("i", $userId);
$stmtWishlist->execute();
$wishlistBooks = $stmtWishlist->get_result();

// Data Kategori untuk Warna Card
$catColors = [
    1 => ['#059669', '#10b981'], // Agama - Emerald
    2 => ['#2563eb', '#3b82f6'], // Fiksi - Blue
    3 => ['#7c3aed', '#8b5cf6'], // Sains - Violet
    4 => ['#dc2626', '#ef4444'], // Sejarah - Red
    5 => ['#d97706', '#f59e0b'], // Biografi - Amber
    6 => ['#0891b2', '#06b6d4'], // Teknologi - Cyan
    7 => ['#4338ca', '#6366f1'], // Seni - Indigo
    8 => ['#be185d', '#ec4899'], // Bahasa - Pink
];

// Fungsi Helper Rating
function renderRatingStars($rating, $count)
{
    $html = '<div class="rating-stars" style="display:flex; align-items:center;">';

    $full = floor($rating);
    $half = ($rating - $full >= 0.5) ? 1 : 0;
    $empty = 5 - $full - $half;

    for ($i = 0; $i < $full; $i++) {
        $html .= '<span class="material-icons-outlined" style="color: #fbbf24; font-size: 14px;">star</span>';
    }
    if ($half) {
        $html .= '<span class="material-icons-outlined" style="color: #fbbf24; font-size: 14px;">star_half</span>';
    }
    for ($i = 0; $i < $empty; $i++) {
        $html .= '<span class="material-icons-outlined" style="color: rgba(0,0,0,0.1); font-size: 14px;">star_border</span>';
    }

    $html .= '<span style="font-size: 12px; color: #cbd5e1; margin-left: 4px; font-weight: 500;">' . number_format($rating, 1) . '</span>';
    $html .= '<span style="font-size: 10px; color: #94a3b8; margin-left: 4px;">(' . $count . ')</span>';
    $html .= '</div>';
    return $html;
}

?>
<!DOCTYPE html>
<html lang="id" class="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?> — Perpustakaan Digital</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Poppins:wght@600;700;800&display=swap"
        rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons|Material+Icons+Outlined" rel="stylesheet">
    <!-- SweetAlert2 Plugin -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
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
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.2), 0 2px 4px -1px rgba(0, 0, 0, 0.1);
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

        .heart-button {
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.2);
            color: #ef4444;
            transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        }

        .heart-button:hover {
            background: #ef4444;
            color: white;
            transform: scale(1.1) rotate(5deg);
            box-shadow: 0 0 20px rgba(239, 68, 68, 0.4);
        }

        .line-clamp-1 {
            display: -webkit-box;
            -webkit-line-clamp: 1;
            -webkit-box-orient: vertical;
            overflow: hidden;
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

            .wishlist-hero {
                border-radius: 1.5rem;
                padding: 1.25rem;
                margin-bottom: 1.5rem;
            }

            #wishlistContainer {
                gap: 0.875rem;
            }

            #wishlistContainer>div {
                border-radius: 1.5rem;
                padding: 0.875rem;
            }

            .heart-button {
                width: 2.2rem !important;
                height: 2.2rem !important;
                top: 1rem !important;
                right: 1rem !important;
            }

            .wishlist-empty {
                border-radius: 1.8rem;
                padding: 2.25rem 1.25rem;
            }
        }
    </style>
</head>

<body class="bg-slate-900 text-slate-300 font-['Inter']">
    <div class="layout">
        <?php include 'sidebar.php'; ?>

        <main class="lg:ml-[240px] min-h-screen pt-[64px]">
            <div class="max-w-7xl mx-auto px-4 lg:px-6 pt-6 pb-16">

                <!-- Page Header -->
                <div
                    class="wishlist-hero glass-card rounded-[2rem] p-6 flex flex-col md:flex-row md:items-center justify-between gap-5 mb-8 animate-fade-in-up">
                    <div class="space-y-1.5">
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-6 h-1 bg-red-500 rounded-full"></div>
                            <span class="text-[9px] font-black text-red-500 uppercase tracking-widest">Koleksi
                                Favorit</span>
                        </div>
                        <h1 class="text-2xl lg:text-4xl font-black text-slate-100 tracking-tight leading-none">
                            Keranjang <span
                                class="text-transparent bg-clip-text bg-gradient-to-r from-red-500 to-pink-500">Bukuku</span>
                            <span class="animate-pulse">❤️</span>
                        </h1>
                        <p class="text-xs lg:text-sm text-slate-400 font-medium italic">
                            Daftar buku incaran yang telah kamu simpan untuk dibaca nanti.
                        </p>
                    </div>
                    <div class="shrink-0">
                        <a href="katalog.php"
                            class="px-5 py-2.5 bg-cyan-500/10 rounded-xl text-cyan-400 text-[10px] font-black uppercase tracking-widest no-underline border border-cyan-500/20 hover:bg-cyan-500 hover:text-white hover:border-cyan-500 shadow-sm transition-all flex items-center justify-center gap-2 group">
                            <span
                                class="material-icons-outlined text-[13px] group-hover:rotate-180 transition-transform duration-500">add</span>
                            Cari Buku Lagi
                        </a>
                    </div>
                </div>

                <?php if ($wishlistBooks->num_rows > 0): ?>
                    <div class="grid grid-cols-2 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6 gap-4 lg:gap-5"
                        id="wishlistContainer">
                        <?php
                        $idx = 0;
                        while ($row = $wishlistBooks->fetch_assoc()):
                            $delay = $idx * 0.05;
                            ?>
                            <div class="group relative glass-card rounded-2xl p-3 hover:border-slate-500 hover:shadow-lg transition-all duration-500 flex flex-col h-full animate-fade-in-up"
                                id="card-<?= $row['id'] ?>" style="animation-delay: <?= $delay ?>s"
                                onclick="if(!event.target.closest('.heart-button')){ window.location.href='detail_buku.php?id=<?= $row['id'] ?>'; }">

                                <!-- Heart Remove Button -->
                                <button
                                    class="heart-button absolute top-4 right-4 w-8 h-8 rounded-full flex items-center justify-center transition-all z-20 shadow-md cursor-pointer border-none"
                                    onclick="toggleWishlist(event, <?= $row['id'] ?>)" title="Hapus dari Keranjang">
                                    <span class="material-icons text-base" id="heart-<?= $row['id'] ?>">favorite</span>
                                </button>

                                <div
                                    class="relative aspect-[3/4] rounded-xl overflow-hidden mb-3 shrink-0 shadow-sm group-hover:shadow-teal-500/20 transition-shadow duration-500 bg-slate-800">
                                    <?php if ($row['cover'] && file_exists('../uploads/covers/' . $row['cover'])): ?>
                                        <img src="../uploads/covers/<?= htmlspecialchars($row['cover']) ?>"
                                            class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-110">
                                    <?php else: ?>
                                        <div
                                            class="w-full h-full flex items-center justify-center text-slate-600 group-hover:scale-110 transition-transform duration-700">
                                            <span class="material-icons-outlined text-4xl">menu_book</span>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($row['nama_kategori']): ?>
                                        <div class="absolute bottom-2 left-2 z-10">
                                            <span
                                                class="bg-teal-500/20 text-teal-300 text-[8px] font-black px-2 py-1 rounded-lg border border-teal-500/30 backdrop-blur-md uppercase tracking-widest italic shadow-sm">
                                                <?= htmlspecialchars($row['nama_kategori']) ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Overlay hover effect -->
                                    <div
                                        class="absolute inset-0 bg-gradient-to-t from-slate-900 via-slate-900/20 to-transparent opacity-0 group-hover:opacity-80 transition-opacity duration-500 z-0">
                                    </div>
                                </div>

                                <div class="flex-1 flex flex-col px-1 z-10">
                                    <h3
                                        class="text-xs font-black text-slate-100 mb-1 line-clamp-2 min-h-[2rem] group-hover:text-teal-400 transition-colors leading-tight">
                                        <?= htmlspecialchars($row['judul']) ?>
                                    </h3>
                                    <p
                                        class="text-[9px] text-slate-400 font-bold uppercase tracking-widest italic mb-3 line-clamp-1 min-h-[1rem]">
                                        <?= htmlspecialchars($row['penulis']) ?>
                                    </p>

                                    <div class="mt-auto pt-3 border-t border-slate-700/50 flex items-center justify-between">
                                        <div class="flex items-center gap-1">
                                            <span class="material-icons text-amber-400 text-[10px]">star</span>
                                            <span
                                                class="text-[10px] font-black text-slate-300 italic"><?= number_format((float) ($row['rating_avg'] ?? 0), 1) ?></span>
                                            <span
                                                class="text-[9px] font-bold text-slate-500">(<?= $row['ulasan_count'] ?: 0 ?>)</span>
                                        </div>
                                        <span
                                            class="text-[8px] font-black uppercase tracking-widest italic <?= $row['jumlah_tersedia'] > 0 ? 'text-emerald-400' : 'text-red-400' ?>">
                                            <?= $row['jumlah_tersedia'] > 0 ? 'Tersedia' : 'Habis stok' ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <?php
                            $idx++;
                        endwhile;
                        ?>
                    </div>
                <?php else: ?>
                    <div
                        class="wishlist-empty glass-card rounded-3xl p-10 lg:p-16 flex flex-col items-center text-center animate-fade-in-up">
                        <div
                            class="w-16 h-16 rounded-full bg-slate-800 ring-1 ring-slate-700 flex items-center justify-center text-slate-500 mb-6 animate-bounce">
                            <span class="material-icons-outlined text-3xl">favorite_border</span>
                        </div>
                        <h2
                            class="text-xl lg:text-2xl font-black text-slate-100 mb-3 uppercase tracking-tight leading-none">
                            Keranjang Anda Kosong</h2>
                        <p class="text-xs lg:text-sm text-slate-400 font-medium italic max-w-sm mb-8 leading-relaxed">
                            Anda belum menyimpan buku apapun ke dalam keranjang favorit. Jelajahi katalog sekarang dan
                            temukan buku menarik!
                        </p>
                        <a href="katalog.php"
                            class="px-6 py-3 bg-teal-600 rounded-xl text-white text-[11px] font-black uppercase tracking-widest shadow-lg shadow-teal-500/30 hover:bg-teal-500 hover:-translate-y-1 transition-all no-underline">
                            Jelajahi Katalog Buku
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script>
        function toggleWishlist(e, bukuId) {
            e.stopPropagation();

            Swal.fire({
                title: 'Hapus dari keranjang?',
                text: "Buku ini akan dihapus dari koleksi favorit Anda.",
                icon: 'warning',
                background: '#1e293b',
                color: '#f1f5f9',
                showCancelButton: true,
                confirmButtonColor: '#ef4444',
                cancelButtonColor: '#475569',
                confirmButtonText: 'Ya, Hapus!',
                cancelButtonText: 'Batal',
                customClass: {
                    popup: 'rounded-[2rem] border border-slate-700 glass-card'
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    fetch('toggle_wishlist.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({
                            buku_id: bukuId
                        })
                    })
                        .then(response => response.json())
                        .then(data => {
                            if (data.status === 'success' && data.action === 'removed') {
                                const card = document.getElementById(`card-${bukuId}`);
                                if (card) {
                                    card.style.transition = 'all 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275)';
                                    card.style.transform = 'scale(0.8) rotate(-5deg)';
                                    card.style.opacity = '0';
                                    setTimeout(() => {
                                        card.remove();
                                        const container = document.getElementById('wishlistContainer');
                                        if (container && container.children.length === 0) {
                                            location.reload();
                                        }
                                    }, 500);
                                }

                                Swal.fire({
                                    icon: 'success',
                                    title: 'Terhapus!',
                                    text: 'Buku telah dihapus dari favorit.',
                                    toast: true,
                                    position: 'bottom-end',
                                    showConfirmButton: false,
                                    timer: 3000,
                                    background: '#1e293b',
                                    color: '#f1f5f9'
                                });
                            }
                        })
                        .catch(error => {
                            console.error('Error toggling wishlist:', error);
                        });
                }
            });
        }
    </script>
</body>

</html>
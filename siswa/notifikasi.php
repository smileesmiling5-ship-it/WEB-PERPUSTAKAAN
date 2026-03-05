<?php

/**
 * Notifikasi Siswa
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
checkRole('siswa');

$pageTitle = 'Notifikasi';
$userId = $_SESSION['user_id'];

// Handle Mark as Read
if (isset($_GET['action']) && $_GET['action'] == 'read' && isset($_GET['key']) && isset($_GET['url'])) {
    $stmt = $conn->prepare("INSERT IGNORE INTO notifikasi_read (user_id, notif_key) VALUES (?, ?)");
    $stmt->bind_param("is", $userId, $_GET['key']);
    $stmt->execute();
    header("Location: " . $_GET['url']);
    exit;
}

// Badge for sidebar
$stmtBadge = $conn->prepare("SELECT COUNT(*) as total FROM peminjaman WHERE user_id = ? AND status = 'dipinjam'");
$stmtBadge->bind_param("i", $userId);
$stmtBadge->execute();
$jumlahDipinjam = $stmtBadge->get_result()->fetch_assoc()['total'];

// Get Dismissed Keys
$dismissed = [];
$stmtDis = $conn->prepare("SELECT notif_key FROM notifikasi_read WHERE user_id=?");
$stmtDis->bind_param('i', $userId);
$stmtDis->execute();
$resDis = $stmtDis->get_result();
while ($row = $resDis->fetch_assoc()) {
    $dismissed[] = $row['notif_key'];
}

// -------------------------------------------------------
// Build dynamic notifications for this student
// -------------------------------------------------------
$notifications = [];

// 0. Antrean Booking (Pengingat)
$stmtBooking = $conn->prepare("
    SELECT p.id, b.judul, p.tanggal_pinjam
    FROM peminjaman p JOIN buku b ON p.buku_id = b.id
    WHERE p.user_id = ? AND p.status = 'booking'
    ORDER BY p.tanggal_pinjam ASC
");
$stmtBooking->bind_param("i", $userId);
$stmtBooking->execute();
$bookingRes = $stmtBooking->get_result();
while ($r = $bookingRes->fetch_assoc()) {
    $notifKey = 'booking_' . $r['id'];
    if (in_array($notifKey, $dismissed))
        continue;

    $notifications[] = [
        'type' => 'info',
        'icon' => 'fact_check',
        'title' => 'Pengingat Booking Buku!',
        'body' => "Kamu telah mem-booking buku «<em>{$r['judul']}</em>». Silakan segera ke perpustakaan untuk persetujuan admin & pengambilan buku fisik.",
        'link' => '?action=read&key=' . $notifKey . '&url=peminjaman.php',
        'time' => 'Dibooking: ' . date('d M Y, H:i', strtotime($r['tanggal_pinjam'])),
        'new' => true,
    ];
}

// 1. Buku yang sudah terlambat (MERAH)
$stmtLate = $conn->prepare("
    SELECT p.id, b.judul, p.tanggal_kembali,
           DATEDIFF(CURDATE(), p.tanggal_kembali) AS telat_hari
    FROM peminjaman p JOIN buku b ON p.buku_id = b.id
    WHERE p.user_id = ? AND p.status = 'dipinjam' AND p.tanggal_kembali < CURDATE()
    ORDER BY telat_hari DESC
");
$stmtLate->bind_param("i", $userId);
$stmtLate->execute();
$late = $stmtLate->get_result();
while ($r = $late->fetch_assoc()) {
    $notifKey = 'late_' . $r['id'];
    if (in_array($notifKey, $dismissed))
        continue;

    $denda = $r['telat_hari'] * 1000;
    $notifications[] = [
        'type' => 'danger',
        'icon' => 'alarm_off',
        'title' => 'Buku Terlambat Dikembalikan!',
        'body' => "Kamu sudah terlambat <strong>{$r['telat_hari']} hari</strong> mengembalikan «<em>{$r['judul']}</em>». Denda berjalan: <strong>Rp " . number_format($denda, 0, ',', '.') . "</strong>. Segera kembalikan!",
        'link' => '?action=read&key=' . $notifKey . '&url=peminjaman.php',
        'time' => 'Jatuh tempo: ' . date('d M Y', strtotime($r['tanggal_kembali'])),
        'new' => true,
    ];
}

// 2. Buku hampir jatuh tempo ≤ 2 hari (KUNING)
$stmtSoon = $conn->prepare("
    SELECT p.id, b.judul, p.tanggal_kembali,
           DATEDIFF(p.tanggal_kembali, CURDATE()) AS sisa
    FROM peminjaman p JOIN buku b ON p.buku_id = b.id
    WHERE p.user_id = ? AND p.status = 'dipinjam'
      AND p.tanggal_kembali BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 2 DAY)
    ORDER BY sisa ASC
");
$stmtSoon->bind_param("i", $userId);
$stmtSoon->execute();
$soon = $stmtSoon->get_result();
while ($r = $soon->fetch_assoc()) {
    $notifKey = 'soon_' . $r['id'];
    if (in_array($notifKey, $dismissed))
        continue;

    $sisaTxt = $r['sisa'] == 0 ? '<strong>hari ini!</strong>' : "dalam <strong>{$r['sisa']} hari</strong>";
    $notifications[] = [
        'type' => 'warning',
        'icon' => 'schedule',
        'title' => 'Segera Kembalikan Buku',
        'body' => "Buku «<em>{$r['judul']}</em>» harus dikembalikan {$sisaTxt} Jangan sampai kena denda!",
        'link' => '?action=read&key=' . $notifKey . '&url=peminjaman.php',
        'time' => 'Deadline: ' . date('d M Y', strtotime($r['tanggal_kembali'])),
        'new' => true,
    ];
}

// 3. Buku yang sedang dipinjam (aktif, masih aman)
$stmtActive = $conn->prepare("
    SELECT b.judul, p.tanggal_pinjam, p.tanggal_kembali,
           DATEDIFF(p.tanggal_kembali, CURDATE()) AS sisa
    FROM peminjaman p JOIN buku b ON p.buku_id = b.id
    WHERE p.user_id = ? AND p.status = 'dipinjam'
      AND p.tanggal_kembali > DATE_ADD(CURDATE(), INTERVAL 2 DAY)
    ORDER BY p.tanggal_kembali ASC
");
$stmtActive->bind_param("i", $userId);
$stmtActive->execute();
$active = $stmtActive->get_result();
while ($r = $active->fetch_assoc()) {
    $notifications[] = [
        'type' => 'info',
        'icon' => 'menu_book',
        'title' => 'Buku Sedang Dipinjam',
        'body' => "Kamu sedang meminjam «<em>{$r['judul']}</em>». Sisa waktu: <strong>{$r['sisa']} hari</strong>.",
        'link' => 'peminjaman.php',
        'time' => 'Harus dikembalikan: ' . date('d M Y', strtotime($r['tanggal_kembali'])),
        'new' => false,
    ];
}

// 4. Notifikasi Sistem (Pesan Admin/Otomatis Barcode)
$stmtSys = $conn->prepare("
    SELECT id, judul, pesan, tipe, created_at
    FROM notifikasi_sistem
    WHERE user_id = ?
    ORDER BY created_at DESC LIMIT 10
");
$stmtSys->bind_param("i", $userId);
$stmtSys->execute();
$sysRes = $stmtSys->get_result();
while ($r = $sysRes->fetch_assoc()) {
    $notifKey = 'nosys_' . $r['id'];
    if (in_array($notifKey, $dismissed))
        continue;

    // Tentukan icon berdasarkan tipe
    $icon = 'info';
    if ($r['tipe'] == 'success')
        $icon = 'check_circle';
    if ($r['tipe'] == 'warning')
        $icon = 'warning';

    // Highlight text between asterisks if any
    $formattedMsg = preg_replace('/\*(.*?)\*/', '<strong>$1</strong>', htmlspecialchars($r['pesan']));

    $notifications[] = [
        'type' => $r['tipe'], // 'info', 'warning', 'success', 'danger'
        'icon' => $icon,
        'title' => htmlspecialchars($r['judul']),
        'body' => $formattedMsg,
        'link' => '?action=read&key=' . $notifKey . '&url=notifikasi.php',
        'time' => date('d M Y, H:i', strtotime($r['created_at'])),
        'new' => true,
    ];
}

// 5. Riwayat pengembalian (7 hari terakhir)
$stmtDone = $conn->prepare("
    SELECT b.judul, p.tanggal_dikembalikan, p.denda
    FROM peminjaman p JOIN buku b ON p.buku_id = b.id
    WHERE p.user_id = ? AND p.status = 'dikembalikan'
      AND p.tanggal_dikembalikan >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ORDER BY p.tanggal_dikembalikan DESC LIMIT 5
");
$stmtDone->bind_param("i", $userId);
$stmtDone->execute();
$done = $stmtDone->get_result();
while ($r = $done->fetch_assoc()) {
    $dendaTxt = $r['denda'] > 0
        ? " dengan denda <strong>Rp " . number_format($r['denda'], 0, ',', '.') . "</strong>"
        : " tanpa denda ✓";
    $notifications[] = [
        'type' => $r['denda'] > 0 ? 'warning' : 'success',
        'icon' => $r['denda'] > 0 ? 'receipt_long' : 'check_circle',
        'title' => $r['denda'] > 0 ? 'Pengembalian + Denda' : 'Buku Berhasil Dikembalikan',
        'body' => "Kamu telah mengembalikan «<em>{$r['judul']}</em>»{$dendaTxt}.",
        'link' => 'riwayat.php',
        'time' => date('d M Y, H:i', strtotime($r['tanggal_dikembalikan'])),
        'new' => false,
    ];
}

// 6. Buku baru di perpustakaan (menarik untuk dipinjam)
$stmtNewBooks = $conn->query("
    SELECT id, judul, penulis, created_at
    FROM buku WHERE created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
    ORDER BY created_at DESC, id DESC LIMIT 3
");
while ($r = $stmtNewBooks->fetch_assoc()) {
    $notifKey = 'newbook_' . $r['id'];
    if (in_array($notifKey, $dismissed))
        continue;

    $notifications[] = [
        'type' => 'info',
        'icon' => 'auto_stories',
        'title' => 'Buku Baru Tersedia!',
        'body' => "Buku baru «<em>{$r['judul']}</em>» oleh <strong>{$r['penulis']}</strong> baru saja ditambahkan ke koleksi perpustakaan.",
        'link' => '?action=read&key=' . $notifKey . '&url=katalog.php',
        'time' => 'Ditambahkan: ' . date('d M Y', strtotime($r['created_at'])),
        'new' => true,
    ];
}

$totalNew = count(array_filter($notifications, fn($n) => $n['new']));
$totalAll = count($notifications);
?>
<!DOCTYPE html>
<html lang="id" class="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> — Perpustakaan Digital</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Poppins:wght@300;400;500;600;700;800&display=swap"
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

        .no-scrollbar::-webkit-scrollbar {
            display: none;
        }

        .no-scrollbar {
            -ms-overflow-style: none;
            scrollbar-width: none;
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

            .notif-hero {
                border-radius: 1.5rem;
                padding: 1.2rem;
                margin-bottom: 1.25rem;
            }

            .notif-chips {
                margin-bottom: 1.15rem;
            }

            .notif-chips .chip-filter {
                padding: 0.55rem 0.85rem;
                font-size: 9px;
            }

            .notif-card {
                border-radius: 1rem;
                padding: 0.85rem;
                gap: 0.75rem;
            }
        }
    </style>
</head>

<body class="bg-slate-900 text-slate-300 font-['Inter']">
    <?php include 'sidebar.php'; ?>

    <main class="lg:ml-[240px] min-h-screen pt-[64px]">
        <div class="max-w-7xl mx-auto px-4 lg:px-6 pt-6 pb-16">

            <!-- Hero Section -->
            <div class="notif-hero relative overflow-hidden glass-card rounded-2xl p-5 lg:p-6 mb-6">
                <div class="relative z-10 flex flex-col md:flex-row items-center gap-4">
                    <div
                        class="w-12 h-12 rounded-xl bg-gradient-to-br from-teal-400 to-teal-600 flex items-center justify-center shrink-0 shadow-lg shadow-teal-500/20">
                        <span class="material-icons-outlined text-white text-2xl">notifications_active</span>
                    </div>
                    <div class="text-center md:text-left">
                        <h2
                            class="text-xl lg:text-2xl font-black text-slate-100 flex items-center justify-center md:justify-start gap-2.5 leading-none">
                            Notifikasi Kamu
                            <?php if ($totalNew > 0): ?>
                                <span
                                    class="px-2.5 py-0.5 bg-red-500 text-white text-[9px] font-black uppercase tracking-widest rounded-full shadow-lg shadow-red-500/20">
                                    <?= $totalNew ?> Baru
                                </span>
                            <?php endif; ?>
                        </h2>
                        <p class="text-slate-400 text-xs lg:text-sm mt-1.5 font-medium italic">
                            <?php if ($totalAll === 0): ?>
                                Tidak ada notifikasi saat ini. Semua aman! 🎉
                            <?php else: ?>
                                Kamu punya <span class="text-slate-100 font-bold"><?= $totalAll ?></span> notifikasi,
                                <span class="text-teal-400 font-bold"><?= $totalNew ?> di antaranya baru</span>.
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
                <!-- Decorative element -->
                <div class="absolute -right-8 -bottom-8 w-32 h-32 bg-teal-500/10 rounded-full blur-3xl"></div>
            </div>

            <!-- Filter Chips -->
            <div class="notif-chips flex items-center gap-1.5 mb-5 overflow-x-auto no-scrollbar pb-2">
                <button
                    class="chip-filter active whitespace-nowrap px-4 py-2 rounded-lg bg-teal-500 text-slate-900 text-[9px] font-black uppercase tracking-wide transition-all shadow-md shadow-teal-500/20 flex items-center gap-1.5"
                    onclick="filterNotif('all', this)">
                    <span class="material-icons-outlined text-[13px]">all_inbox</span> Semua
                </button>
                <?php
                $types = [
                    'danger' => ['alarm_off', 'Terlambat'],
                    'warning' => ['schedule', 'Peringatan'],
                    'success' => ['check_circle', 'Selesai'],
                    'info' => ['info', 'Info'],
                ];
                foreach ($types as $t => [$ico, $lbl]):
                    $cnt = count(array_filter($notifications, fn($n) => $n['type'] === $t));
                    if ($cnt === 0)
                        continue;
                    ?>
                    <button
                        class="chip-filter whitespace-nowrap px-4 py-2 rounded-lg bg-slate-800 border border-slate-700 shadow-sm text-slate-400 text-[9px] font-black uppercase tracking-wide hover:text-teal-400 hover:bg-slate-700 transition-all flex items-center gap-1.5"
                        data-type="<?= $t ?>" onclick="filterNotif('<?= $t ?>', this)">
                        <span class="material-icons-outlined text-[13px]"><?= $ico ?></span> <?= $lbl ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <!-- Notification List -->
            <?php if (empty($notifications)): ?>
                <div class="glass-card rounded-2xl p-8 text-center shadow-sm">
                    <div
                        class="w-16 h-16 rounded-full bg-slate-900 flex items-center justify-center mx-auto mb-4 ring-1 ring-slate-700">
                        <span class="material-icons-outlined text-slate-500 text-3xl opacity-50">notifications_none</span>
                    </div>
                    <h3 class="text-lg font-black text-slate-100 mb-1.5">Semua Beres!</h3>
                    <p class="text-xs font-medium text-slate-400 max-w-xs mx-auto italic">Tidak ada notifikasi penting untuk
                        saat ini.
                    </p>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 gap-3" id="notifList">
                    <?php foreach ($notifications as $idx => $n):
                        $borderColor = 'border-l-slate-700';
                        $iconColor = 'text-slate-400';
                        $iconBg = 'bg-slate-900';
                        if ($n['type'] === 'danger') {
                            $borderColor = 'border-l-red-500';
                            $iconColor = 'text-red-400';
                            $iconBg = 'bg-red-500/10';
                        } elseif ($n['type'] === 'warning') {
                            $borderColor = 'border-l-amber-500';
                            $iconColor = 'text-amber-400';
                            $iconBg = 'bg-amber-500/10';
                        } elseif ($n['type'] === 'success') {
                            $borderColor = 'border-l-emerald-500';
                            $iconColor = 'text-emerald-400';
                            $iconBg = 'bg-emerald-500/10';
                        } elseif ($n['type'] === 'info') {
                            $borderColor = 'border-l-blue-500';
                            $iconColor = 'text-blue-400';
                            $iconBg = 'bg-blue-500/10';
                        }
                        ?>
                        <a href="<?= $n['link'] ?>"
                            class="notif-card flex gap-3.5 p-3.5 lg:p-4 rounded-xl glass-card border-l-4 <?= $borderColor ?> hover:shadow-md hover:border-slate-500 transition-all group relative animate-in slide-in-from-bottom-2 duration-300"
                            style="animation-delay: <?= $idx * 50 ?>ms;" data-type="<?= $n['type'] ?>">

                            <div
                                class="w-10 h-10 rounded-lg <?= $iconBg ?> <?= $iconColor ?> flex items-center justify-center shrink-0 ring-1 ring-slate-700 transition-transform group-hover:scale-110">
                                <span class="material-icons-outlined text-xl"><?= $n['icon'] ?></span>
                            </div>

                            <div class="min-w-0 flex-1 relative pr-6">
                                <?php if ($n['new']): ?>
                                    <span
                                        class="absolute -top-1 -right-2 w-2 h-2 rounded-full bg-teal-500 shadow-[0_0_10px_rgba(20,184,166,0.5)]"></span>
                                <?php endif; ?>
                                <h4
                                    class="text-xs lg:text-sm font-black text-slate-100 group-hover:text-teal-400 transition-colors line-clamp-2 pr-2">
                                    <?= $n['title'] ?>
                                </h4>
                                <div class="text-[10px] lg:text-xs text-slate-400 mt-1 leading-relaxed font-medium">
                                    <?= $n['body'] ?>
                                </div>
                                <div class="flex items-center gap-2.5 mt-2.5">
                                    <div
                                        class="flex items-center gap-1.5 text-[8px] font-black text-slate-500 uppercase tracking-wider italic">
                                        <span class="material-icons-outlined text-[10px]">access_time</span>
                                        <?= $n['time'] ?>
                                    </div>
                                    <?php if ($n['new']): ?>
                                        <span
                                            class="px-1.5 py-0.5 rounded-md bg-teal-500/10 border border-teal-500/20 text-teal-400 text-[7px] font-black uppercase tracking-widest">Baru</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        </div>
    </main>

    <script>
        function filterNotif(type, btn) {
            // Update chip styles
            document.querySelectorAll('.chip-filter').forEach(c => {
                c.classList.remove('active', 'bg-teal-500', 'text-slate-900', 'shadow-lg', 'shadow-teal-500/20');
                c.classList.add('bg-slate-800', 'border', 'border-slate-700', 'text-slate-400', 'shadow-sm');
            });
            btn.classList.add('active', 'bg-teal-500', 'text-slate-900', 'shadow-lg', 'shadow-teal-500/20');
            btn.classList.remove('bg-slate-800', 'border', 'border-slate-700', 'text-slate-400', 'shadow-sm');

            // Filter cards
            const cards = document.querySelectorAll('.notif-card');
            cards.forEach(card => {
                if (type === 'all' || card.dataset.type === type) {
                    card.classList.remove('hidden');
                    card.style.display = 'flex';
                } else {
                    card.classList.add('hidden');
                    card.style.display = 'none';
                }
            });
        }
    </script>
</body>

</html>
<?php

/**
 * Profil & Pengaturan — Siswa
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
require_once '../upload_helper.php';
checkRole('siswa');

$pageTitle = 'Profil & Pengaturan';
$userId = $_SESSION['user_id'];

// Ambil tarif denda per hari (default 1000)
$dendaPerHari = 1000;
$resDenda = $conn->query("SELECT nilai FROM pengaturan WHERE nama_pengaturan = 'denda_per_hari'");
if ($resDenda && $resDenda->num_rows > 0) {
    $dendaPerHari = (int) $resDenda->fetch_assoc()['nilai'];
}

// Sinkronisasi foto_profil ke session jika belum ada
if (!isset($_SESSION['foto_profil'])) {
    $stmtSync = $conn->prepare("SELECT foto_profil FROM users WHERE id=?");
    $stmtSync->bind_param("i", $userId);
    $stmtSync->execute();
    $_SESSION['foto_profil'] = $stmtSync->get_result()->fetch_assoc()['foto_profil'] ?? null;
    $stmtSync->close();
}

// Badge count for sidebar
$stmtBadge = $conn->prepare("SELECT COUNT(*) as total FROM peminjaman WHERE user_id = ? AND status = 'dipinjam'");
$stmtBadge->bind_param("i", $userId);
$stmtBadge->execute();
$jumlahDipinjam = $stmtBadge->get_result()->fetch_assoc()['total'];

// -------------------------------------------------------
// POST Handlers
// -------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // --- Upload / Hapus Foto Profil ---
    if ($action === 'upload_foto') {
        if (isset($_FILES['foto_profil']) && $_FILES['foto_profil']['error'] !== UPLOAD_ERR_NO_FILE) {
            $result = fpUploadFoto($conn, $userId, $_FILES['foto_profil']);
            if ($result['success']) {
                $_SESSION['foto_profil'] = $result['filename'];
                $_SESSION['flash'] = ['type' => 'success', 'msg' => $result['msg']];
            } else {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => $result['msg']];
            }
        } elseif (isset($_POST['hapus_foto']) && $_POST['hapus_foto'] == '1') {
            $result = fpHapusFotoProfil($conn, $userId);
            $_SESSION['foto_profil'] = null;
            $_SESSION['flash'] = ['type' => 'success', 'msg' => $result['msg']];
        }
        header("Location: profil.php");
        exit();
    }

    // --- Update Profil ---
    if ($action === 'update_profile') {
        $nama = trim($_POST['nama']);
        $email = trim($_POST['email']);

        if (empty($nama) || empty($email)) {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Nama dan email harus diisi!'];
        } else {
            $cek = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $cek->bind_param("si", $email, $userId);
            $cek->execute();
            if ($cek->get_result()->num_rows > 0) {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Email sudah digunakan oleh pengguna lain!'];
            } else {
                $upd = $conn->prepare("UPDATE users SET nama = ?, email = ?, updated_at = NOW() WHERE id = ?");
                $upd->bind_param("ssi", $nama, $email, $userId);
                if ($upd->execute()) {
                    $_SESSION['nama'] = $nama;
                    $_SESSION['email'] = $email;
                    $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Profil berhasil diperbarui!'];
                } else {
                    $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal memperbarui profil.'];
                }
            }
        }
        header("Location: profil.php");
        exit();
    }

    // --- Ganti Password ---
    if ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        if (!password_verify($current, $row['password'])) {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Password saat ini salah!'];
        } elseif (strlen($new) < 6) {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Password baru minimal 6 karakter!'];
        } elseif ($new !== $confirm) {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Konfirmasi password tidak cocok!'];
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $upd = $conn->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?");
            $upd->bind_param("si", $hash, $userId);
            $_SESSION['flash'] = $upd->execute()
                ? ['type' => 'success', 'msg' => 'Password berhasil diubah!']
                : ['type' => 'danger', 'msg' => 'Gagal mengubah password.'];
        }
        header("Location: profil.php#tab-password");
        exit();
    }
}

// -------------------------------------------------------
// Ambil data
// -------------------------------------------------------
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

$stmtStats = $conn->prepare("
    SELECT
        COUNT(*) as total_pinjam,
        SUM(CASE WHEN status='dipinjam'     THEN 1 ELSE 0 END) as aktif,
        SUM(CASE WHEN status='dikembalikan' THEN 1 ELSE 0 END) as selesai,
        COALESCE(SUM(denda), 0) as total_denda
    FROM peminjaman WHERE user_id = ?
");
$stmtStats->bind_param("i", $userId);
$stmtStats->execute();
$stats = $stmtStats->get_result()->fetch_assoc();

// Buku favorit (paling sering dipinjam)
$stmtFav = $conn->prepare("
    SELECT b.judul, b.penulis, COUNT(p.id) as total
    FROM peminjaman p JOIN buku b ON p.buku_id = b.id
    WHERE p.user_id = ?
    GROUP BY p.buku_id ORDER BY total DESC LIMIT 3
");
$stmtFav->bind_param("i", $userId);
$stmtFav->execute();
$favorites = $stmtFav->get_result();

// Data Pinjaman Aktif untuk Tab Baru
$stmtActive = $conn->prepare("
    SELECT p.*, b.judul, b.penulis, b.cover, k.nama_kategori
    FROM peminjaman p
    JOIN buku b ON p.buku_id = b.id
    LEFT JOIN kategori k ON b.kategori_id = k.id
    WHERE p.user_id = ? AND (p.status = 'dipinjam' OR p.status = 'booking')
    ORDER BY p.tanggal_kembali ASC
");
$stmtActive->bind_param("i", $userId);
$stmtActive->execute();
$activeLoans = $stmtActive->get_result();

// Riwayat Membaca (Buku yang sudah dikembalikan)
$stmtHistory = $conn->prepare("
    SELECT p.*, b.judul, b.penulis, b.cover, k.nama_kategori
    FROM peminjaman p
    JOIN buku b ON p.buku_id = b.id
    LEFT JOIN kategori k ON b.kategori_id = k.id
    WHERE p.user_id = ? AND p.status = 'dikembalikan'
    ORDER BY p.tanggal_dikembalikan DESC
");
$stmtHistory->bind_param("i", $userId);
$stmtHistory->execute();
$readingHistory = $stmtHistory->get_result();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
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
    <link rel="stylesheet" href="../assets/css/siswa.css">
    <style>
        /* =============================================
           PROFIL PAGE — Premium Glassmorphism
        ============================================= */
        .profil-layout {
            display: grid;
            grid-template-columns: 290px 1fr;
            gap: 24px;
            align-items: start;
        }

        @media (max-width: 900px) {
            .profil-layout {
                grid-template-columns: 1fr;
            }
        }

        /* --- Identity Card --- */
        .id-card {
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius);
            padding: 28px 20px 24px;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            position: sticky;
            top: 80px;
        }

        .id-avatar {
            width: 90px;
            height: 90px;
            border-radius: 50%;
            background: linear-gradient(135deg, #0d9488, #14b8a6, #2dd4bf);
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Poppins', sans-serif;
            font-size: 34px;
            font-weight: 800;
            color: white;
            margin-bottom: 16px;
            box-shadow: 0 0 0 4px rgba(20, 184, 166, 0.15), 0 8px 24px rgba(20, 184, 166, 0.25);
            position: relative;
        }

        .id-avatar .online-dot {
            position: absolute;
            bottom: 5px;
            right: 5px;
            width: 13px;
            height: 13px;
            background: #22c55e;
            border-radius: 50%;
            border: 2px solid var(--bg-card, #ffffff);
        }

        .id-name {
            font-family: 'Poppins', sans-serif;
            font-size: 17px;
            font-weight: 700;
            margin-bottom: 3px;
            color: var(--text-primary);
        }

        .id-username {
            font-size: 12px;
            color: var(--text-muted);
            margin-bottom: 12px;
        }

        .id-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 14px;
            background: rgba(20, 184, 166, 0.12);
            border: 1px solid rgba(20, 184, 166, 0.25);
            border-radius: 20px;
            color: var(--primary-light, #14b8a6);
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 20px;
        }

        .id-sep {
            width: 100%;
            height: 1px;
            background: var(--glass-border);
            margin: 4px 0 16px;
        }

        .id-meta {
            width: 100%;
        }

        .id-meta-row {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 9px 0;
            border-bottom: 1px solid var(--border-color);
            font-size: 13px;
            text-align: left;
            color: var(--text-primary);
        }

        .id-meta-row:last-child {
            border-bottom: none;
        }

        .id-meta-row .material-icons-outlined {
            font-size: 17px;
            color: var(--primary-light, #14b8a6);
            flex-shrink: 0;
            margin-top: 1px;
        }

        .id-meta-lbl {
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--text-muted);
            display: block;
            margin-bottom: 1px;
        }

        .id-meta-val {
            font-weight: 500;
            word-break: break-all;
        }

        .id-mini-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 8px;
            width: 100%;
            margin-top: 18px;
        }

        .id-mini-stat {
            background: var(--bg-main);
            border: 1px solid var(--glass-border);
            border-radius: 10px;
            padding: 10px 6px;
            text-align: center;
        }

        .id-mini-stat h4 {
            font-family: 'Poppins', sans-serif;
            font-size: 18px;
            font-weight: 700;
            color: var(--primary-light, #14b8a6);
        }

        .id-mini-stat p {
            font-size: 9px;
            color: var(--text-muted);
            margin-top: 2px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        /* --- Tabs --- */
        .ptabs {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            background: rgba(15, 23, 42, 0.85);
            border: 1px solid rgba(71, 85, 105, 0.65);
            backdrop-filter: none;
            border-radius: 14px;
            padding: 6px;
            margin-bottom: 20px;
            width: 100%;
        }

        .ptab {
            padding: 10px 16px;
            background: transparent;
            border: none;
            border-radius: 10px;
            color: var(--text-muted);
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 7px;
            font-family: 'Inter', sans-serif;
            white-space: nowrap;
        }

        .ptab:hover {
            color: var(--text-primary, #f1f5f9);
        }

        .ptab.active {
            background: rgba(20, 184, 166, 0.22);
            color: #2dd4bf;
            font-weight: 600;
        }

        .ptab .material-icons-outlined {
            font-size: 17px;
        }

        .ptab-panel {
            display: none;
        }

        .ptab-panel.active {
            display: block;
            animation: tabIn 0.2s ease;
        }

        @keyframes tabIn {
            from {
                opacity: 0;
                transform: translateY(5px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* --- Setting Cards --- */
        .pcard {
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius);
            overflow: hidden;
            margin-bottom: 18px;
        }

        .pcard:last-child {
            margin-bottom: 0;
        }

        .pcard-head {
            padding: 16px 22px;
            border-bottom: 1px solid var(--glass-border);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .pcard-head .material-icons-outlined {
            color: var(--primary-light, #14b8a6);
            font-size: 20px;
        }

        .pcard-head h3 {
            font-size: 14px;
            font-weight: 600;
        }

        .pcard-head p {
            font-size: 11px;
            color: var(--text-muted);
            margin-top: 1px;
        }

        .pcard-body {
            padding: 22px;
        }

        /* Form styles */
        .fgrid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        @media (max-width: 640px) {
            .fgrid {
                grid-template-columns: 1fr;
            }
        }

        .fgrid .full {
            grid-column: 1 / -1;
        }

        .fgroup {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .flabel {
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: var(--text-muted);
        }

        .finput {
            padding: 11px 14px;
            background: var(--bg-main);
            border: 1px solid var(--glass-border);
            border-radius: 8px;
            color: var(--text-primary);
            font-family: 'Inter', sans-serif;
            font-size: 14px;
            transition: border-color .2s, box-shadow .2s;
        }

        .finput:focus {
            border-color: var(--primary-light, #14b8a6);
            box-shadow: 0 0 0 3px rgba(20, 184, 166, 0.1);
            outline: none;
        }

        .finput[disabled] {
            opacity: 0.4;
            cursor: not-allowed;
        }

        .fhint {
            font-size: 11px;
            color: var(--text-muted);
        }

        /* Password input with toggle */
        .pw-wrap {
            position: relative;
        }

        .pw-wrap .finput {
            padding-right: 42px;
        }

        .pw-toggle {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            width: 30px;
            height: 30px;
            border-radius: 8px;
            background: rgba(15, 23, 42, 0.9);
            border: 1px solid rgba(71, 85, 105, 0.75);
            cursor: pointer;
            color: #94a3b8;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
        }

        .pw-toggle:hover {
            color: #2dd4bf;
            border-color: rgba(45, 212, 191, 0.45);
            background: rgba(15, 23, 42, 1);
        }

        /* Strength bar */
        .str-bar {
            height: 4px;
            border-radius: 4px;
            background: var(--glass-border);
            overflow: hidden;
            margin: 6px 0 3px;
        }

        .str-fill {
            height: 100%;
            border-radius: 4px;
            transition: width .3s, background .3s;
            width: 0%;
        }

        .str-lbl {
            font-size: 11px;
            color: var(--text-muted);
        }

        /* Match hint */
        .match-hint {
            font-size: 11px;
            min-height: 16px;
        }

        /* Form actions */
        .f-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            border-top: 1px solid var(--glass-border);
            padding-top: 18px;
            margin-top: 20px;
        }

        .btn-prim {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            background: linear-gradient(135deg, #0d9488, #14b8a6);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all .2s;
            font-family: 'Inter', sans-serif;
        }

        .btn-prim:hover {
            box-shadow: 0 4px 14px rgba(20, 184, 166, 0.35);
            transform: translateY(-1px);
        }

        .btn-ghost {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            background: transparent;
            border: 1px solid var(--glass-border);
            border-radius: 8px;
            font-size: 13px;
            font-weight: 500;
            color: var(--text-secondary, #94a3b8);
            cursor: pointer;
            transition: all .2s;
            font-family: 'Inter', sans-serif;
            text-decoration: none;
        }

        .btn-ghost:hover {
            background: var(--glass);
            color: var(--text-primary, #f1f5f9);
        }

        /* Flash */
        .pf-flash {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 16px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .pf-flash.success {
            background: rgba(34, 197, 94, 0.1);
            color: #4ade80;
            border: 1px solid rgba(34, 197, 94, 0.2);
        }

        .pf-flash.danger {
            background: rgba(239, 68, 68, 0.1);
            color: #f87171;
            border: 1px solid rgba(239, 68, 68, 0.2);
        }

        /* Favorites */
        .fav-item {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px 0;
            border-bottom: 1px solid var(--border-color);
        }

        .fav-item:last-child {
            border-bottom: none;
        }

        .fav-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: rgba(20, 184, 166, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary-light, #14b8a6);
            flex-shrink: 0;
        }

        .fav-title {
            font-size: 13px;
            font-weight: 500;
            margin-bottom: 2px;
        }

        .fav-author {
            font-size: 11px;
            color: var(--text-muted);
        }

        .fav-count {
            margin-left: auto;
            font-family: 'Poppins', sans-serif;
            font-size: 15px;
            font-weight: 700;
            color: var(--primary-light, #14b8a6);
        }
    </style>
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
</head>

<body class="bg-slate-900 text-slate-300 font-['Inter']">
    <?php include 'sidebar.php'; ?>

    <main class="lg:ml-[240px] min-h-screen pt-[64px]">
        <div class="max-w-7xl mx-auto px-4 lg:px-6 pt-6 pb-16">

            <?php if ($flash): ?>
                <div
                    class="mb-6 flex items-center gap-2.5 p-3.5 rounded-xl border <?= $flash['type'] === 'success' ? 'bg-emerald-500/10 border-emerald-500/20 text-emerald-400' : 'bg-red-500/10 border-red-500/20 text-red-400' ?>">
                    <span
                        class="material-icons-outlined text-sm"><?= $flash['type'] === 'success' ? 'check_circle' : 'error' ?></span>
                    <span class="text-xs font-semibold"><?= htmlspecialchars($flash['msg']) ?></span>
                </div>
            <?php endif; ?>

            <!-- Page Header -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
                <div>
                    <h1 class="text-2xl lg:text-3xl font-extrabold text-white flex items-center gap-2.5">
                        Profil & Pengaturan <span
                            class="material-icons-outlined text-[#14b8a6] text-xl lg:text-2xl">manage_accounts</span>
                    </h1>
                    <p class="text-[#94a3b8] text-xs lg:text-sm mt-1">Kelola informasi pribadi, keamanan akun, dan
                        pantau aktivitas membaca kamu.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-[280px_1fr] gap-5 lg:gap-6 items-start">
                <div
                    class="bg-slate-900/85 border border-slate-700 rounded-3xl p-6 flex flex-col items-center text-center sticky top-24 shadow-lg shadow-black/20">
                    <div
                        class="w-20 h-20 rounded-full bg-gradient-to-br from-[#0d9488] to-[#14b8a6] flex items-center justify-center text-white font-black text-2xl mb-4 shadow-lg shadow-[#14b8a6]/25 overflow-hidden">
                        <?php if (!empty($user['foto_profil']) && file_exists(dirname(__FILE__, 2) . '/uploads/avatars/' . $user['foto_profil'])): ?>
                            <img src="../uploads/avatars/<?= htmlspecialchars($user['foto_profil']) ?>" alt="Avatar"
                                class="w-full h-full object-cover">
                        <?php else: ?>
                            <?= strtoupper(substr($user['nama'], 0, 1)) ?>
                        <?php endif; ?>
                    </div>
                    <h3 class="text-sm font-black text-white mb-0.5"><?= htmlspecialchars($user['nama']) ?></h3>
                    <p class="text-[11px] text-[#94a3b8] mb-3">@<?= htmlspecialchars($user['username']) ?></p>
                    <span
                        class="px-2.5 py-1 rounded-full bg-[#14b8a6]/15 border border-[#14b8a6]/30 text-[#14b8a6] text-[9px] font-black uppercase tracking-widest mb-5"><?= htmlspecialchars($user['role']) ?></span>
                    <div class="w-full border-t border-white/10 pt-4 space-y-3 text-left">
                        <div>
                            <p class="text-[8px] uppercase tracking-widest text-[#64748b] font-black">Email</p>
                            <p class="text-[11px] text-white break-all"><?= htmlspecialchars($user['email']) ?></p>
                        </div>
                        <div>
                            <p class="text-[8px] uppercase tracking-widest text-[#64748b] font-black">Bergabung</p>
                            <p class="text-[11px] text-white"><?= date('d M Y', strtotime($user['created_at'])) ?></p>
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-2 w-full mt-5">
                        <div class="bg-black/20 border border-white/10 rounded-xl py-1.5 text-center">
                            <p class="text-xs font-black text-[#14b8a6]"><?= (int) ($stats['aktif'] ?? 0) ?></p>
                            <p class="text-[7px] text-[#94a3b8] uppercase tracking-widest mt-0.5">Aktif</p>
                        </div>
                        <div class="bg-black/20 border border-white/10 rounded-xl py-1.5 text-center">
                            <p class="text-xs font-black text-[#14b8a6]"><?= (int) ($stats['selesai'] ?? 0) ?></p>
                            <p class="text-[7px] text-[#94a3b8] uppercase tracking-widest mt-0.5">Selesai</p>
                        </div>
                        <div class="bg-black/20 border border-white/10 rounded-xl py-1.5 text-center">
                            <p class="text-xs font-black text-[#14b8a6]"><?= (int) ($stats['total_pinjam'] ?? 0) ?></p>
                            <p class="text-[7px] text-[#94a3b8] uppercase tracking-widest mt-0.5">Total</p>
                        </div>
                    </div>
                    <form method="POST" enctype="multipart/form-data" class="w-full mt-5 space-y-2.5">
                        <input type="hidden" name="action" value="upload_foto">
                        <label
                            class="w-full flex items-center justify-center gap-2 px-3 py-2 rounded-xl bg-black/20 border border-white/10 text-[9px] font-black uppercase tracking-widest text-[#94a3b8] hover:text-white hover:border-[#14b8a6]/40 cursor-pointer transition-all">
                            <span class="material-icons-outlined text-[13px]">photo_camera</span>
                            Pilih Foto Profil
                            <input type="file" name="foto_profil" accept="image/*" class="hidden"
                                onchange="this.form.submit()">
                        </label>
                        <?php if (!empty($user['foto_profil'])): ?>
                            <button type="submit" name="hapus_foto" value="1"
                                class="w-full flex items-center justify-center gap-2 px-3 py-2 rounded-xl bg-red-500/10 border border-red-500/30 text-[9px] font-black uppercase tracking-widest text-red-300 hover:bg-red-500/20 transition-all">
                                <span class="material-icons-outlined text-[13px]">delete</span>
                                Hapus Foto
                            </button>
                        <?php endif; ?>
                    </form>
                </div>

                <div>
                    <div class="ptabs max-w-full overflow-x-auto no-scrollbar">
                        <button type="button" class="ptab active" data-tab="profil" onclick="switchTab('profil', this)">
                            <span class="material-icons-outlined">person</span> Edit Profil
                        </button>
                        <button type="button" class="ptab" data-tab="password" onclick="switchTab('password', this)">
                            <span class="material-icons-outlined">lock</span> Keamanan
                        </button>
                        <button type="button" class="ptab" data-tab="favorit" onclick="switchTab('favorit', this)">
                            <span class="material-icons-outlined">favorite</span> Favorit
                        </button>
                    </div>

                    <div class="ptab-panel active" id="panel-profil">
                        <div
                            class="bg-slate-900/85 border border-slate-700 rounded-3xl overflow-hidden shadow-lg shadow-black/20">
                            <div class="p-5 border-b border-slate-700 flex items-center gap-3">
                                <span class="material-icons-outlined text-[#14b8a6] text-xl font-black">badge</span>
                                <div>
                                    <h3 class="text-xs font-black text-white uppercase tracking-widest">Informasi Dasar
                                    </h3>
                                    <p class="text-[10px] text-[#64748b]">Pastikan data diri kamu selalu terbaru dan
                                        valid.</p>
                                </div>
                            </div>
                            <div class="p-6">
                                <form method="POST" class="space-y-5">
                                    <input type="hidden" name="action" value="update_profile">
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                        <div class="flex flex-col gap-1.5">
                                            <label
                                                class="text-[9px] font-black text-[#64748b] uppercase tracking-widest ml-1">Nama
                                                Lengkap</label>
                                            <input type="text" name="nama"
                                                value="<?= htmlspecialchars($user['nama']) ?>"
                                                class="w-full bg-slate-950/70 border border-slate-700 rounded-xl px-3.5 py-2.5 text-xs lg:text-sm text-slate-100 focus:border-[#14b8a6] focus:ring-1 focus:ring-[#14b8a6] outline-none transition-all"
                                                required>
                                        </div>
                                        <div class="flex flex-col gap-1.5">
                                            <label
                                                class="text-[9px] font-black text-[#64748b] uppercase tracking-widest ml-1">Alamat
                                                Email</label>
                                            <input type="email" name="email"
                                                value="<?= htmlspecialchars($user['email']) ?>"
                                                class="w-full bg-slate-950/70 border border-slate-700 rounded-xl px-3.5 py-2.5 text-xs lg:text-sm text-slate-100 focus:border-[#14b8a6] focus:ring-1 focus:ring-[#14b8a6] outline-none transition-all"
                                                required>
                                        </div>
                                        <div class="flex flex-col gap-1.5">
                                            <label
                                                class="text-[9px] font-black text-[#64748b] uppercase tracking-widest ml-1">Username</label>
                                            <input type="text" value="<?= htmlspecialchars($user['username']) ?>"
                                                disabled
                                                class="w-full bg-slate-950/40 border border-slate-700 rounded-xl px-3.5 py-2.5 text-xs lg:text-sm text-[#64748b] cursor-not-allowed">
                                            <p class="text-[8px] text-[#64748b] ml-1">* Username tidak dapat diubah.</p>
                                        </div>
                                    </div>
                                    <div class="flex items-center justify-end gap-3 pt-5 border-t border-white/5">
                                        <button type="submit"
                                            class="flex items-center gap-2 px-6 py-2.5 rounded-xl bg-[#14b8a6] text-white text-[10px] uppercase font-black tracking-widest hover:bg-[#0d9488] transition-all shadow-md shadow-[#14b8a6]/20">
                                            <span class="material-icons-outlined text-[13px]">save</span> Simpan
                                            Perubahan
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="ptab-panel hidden" id="panel-favorit">
                        <div class="bg-slate-800 border border-slate-700 shadow-sm rounded-[2rem] overflow-hidden">
                            <div class="p-5 border-b border-slate-700 flex items-center gap-3">
                                <span
                                    class="material-icons-outlined text-teal-400 text-xl font-black">auto_stories</span>
                                <div>
                                    <h3 class="text-xs font-black text-slate-100 uppercase tracking-widest">Buku Favorit
                                    </h3>
                                    <p class="text-[10px] text-slate-400">Buku yang paling sering kamu pinjam.</p>
                                </div>
                            </div>
                            <div class="p-5">
                                <?php if ($favorites->num_rows > 0): ?>
                                    <div class="space-y-3.5">
                                        <?php while ($fav = $favorites->fetch_assoc()): ?>
                                            <div
                                                class="flex items-center gap-3 p-3.5 rounded-2xl bg-slate-900 border border-slate-800 hover:bg-slate-800 transition-all border-l-4 border-l-teal-500 hover:shadow-md">
                                                <div
                                                    class="w-8 h-8 rounded-lg bg-teal-500/10 flex items-center justify-center shrink-0">
                                                    <span
                                                        class="material-icons-outlined text-teal-400 text-[18px]">menu_book</span>
                                                </div>
                                                <div class="min-w-0 flex-1">
                                                    <h4 class="text-[11px] font-bold text-slate-100 truncate">
                                                        <?= htmlspecialchars($fav['judul']) ?>
                                                    </h4>
                                                    <p class="text-[9px] text-slate-400">
                                                        <?= htmlspecialchars($fav['penulis']) ?></p>
                                                </div>
                                                <div class="text-right">
                                                    <span
                                                        class="block text-xs lg:text-sm font-black text-teal-400"><?= $fav['total'] ?>×</span>
                                                    <span
                                                        class="block text-[7px] font-bold text-slate-500 uppercase">Pinjam</span>
                                                </div>
                                            </div>
                                        <?php endwhile; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center py-8">
                                        <span class="material-icons-outlined text-slate-600 text-4xl">history</span>
                                        <p class="text-xs font-medium text-slate-400 mt-3">Belum ada riwayat peminjaman.</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="ptab-panel hidden" id="panel-password">
                        <div class="bg-slate-800 border border-slate-700 shadow-sm rounded-[2rem] overflow-hidden">
                            <div class="p-5 border-b border-slate-700 flex items-center gap-3">
                                <span class="material-icons-outlined text-teal-400 text-xl font-black">security</span>
                                <div>
                                    <h3 class="text-xs font-black text-slate-100 uppercase tracking-widest">Keamanan
                                        Akun</h3>
                                    <p class="text-[10px] text-slate-400">Gunakan password yang kuat untuk melindungi
                                        akun kamu.</p>
                                </div>
                            </div>
                            <div class="p-6">
                                <form method="POST" class="max-w-md space-y-5">
                                    <input type="hidden" name="action" value="change_password">
                                    <div class="flex flex-col gap-1.5">
                                        <label
                                            class="text-[9px] font-black text-slate-400 uppercase tracking-widest ml-1">Password
                                            Saat Ini</label>
                                        <div class="relative group">
                                            <input type="password" name="current_password" id="pw-cur"
                                                class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-xs lg:text-sm text-slate-100 focus:border-teal-500 focus:ring-1 focus:ring-teal-500 outline-none transition-all pr-12 shadow-sm"
                                                required>
                                            <button type="button" class="pw-toggle right-2.5 h-7 w-7"
                                                onclick="togglePw('pw-cur',this)">
                                                <span class="material-icons-outlined text-base">visibility</span>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="flex flex-col gap-1.5">
                                        <label
                                            class="text-[9px] font-black text-slate-400 uppercase tracking-widest ml-1">Password
                                            Baru</label>
                                        <div class="relative group">
                                            <input type="password" name="new_password" id="pw-new"
                                                oninput="checkStr(this.value)"
                                                class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-xs lg:text-sm text-slate-100 focus:border-teal-500 focus:ring-1 focus:ring-teal-500 outline-none transition-all pr-12 shadow-sm"
                                                required minlength="6">
                                            <button type="button" class="pw-toggle right-2.5 h-7 w-7"
                                                onclick="togglePw('pw-new',this)">
                                                <span class="material-icons-outlined text-base">visibility</span>
                                            </button>
                                        </div>
                                        <div class="mt-1.5">
                                            <div class="h-1 w-full bg-slate-700 rounded-full overflow-hidden">
                                                <div id="str-fill"
                                                    class="h-full w-0 transition-all duration-500 border-x border-slate-600">
                                                </div>
                                            </div>
                                            <p id="str-lbl"
                                                class="text-[8px] font-bold text-slate-500 mt-1 uppercase tracking-wider">
                                                Minimal
                                                6 karakter</p>
                                        </div>
                                    </div>
                                    <div class="flex flex-col gap-1.5">
                                        <label
                                            class="text-[9px] font-black text-slate-400 uppercase tracking-widest ml-1">Konfirmasi
                                            Password Baru</label>
                                        <div class="relative group">
                                            <input type="password" name="confirm_password" id="pw-cfm"
                                                oninput="checkMatch()"
                                                class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-xs lg:text-sm text-slate-100 focus:border-teal-500 focus:ring-1 focus:ring-teal-500 outline-none transition-all pr-12 shadow-sm"
                                                required>
                                            <button type="button" class="pw-toggle right-2.5 h-7 w-7"
                                                onclick="togglePw('pw-cfm',this)">
                                                <span class="material-icons-outlined text-base">visibility</span>
                                            </button>
                                        </div>
                                        <p id="match-hint"
                                            class="text-[8px] font-bold mt-1 uppercase tracking-wider h-3"></p>
                                    </div>
                                    <div class="flex items-center justify-end gap-3 pt-5 border-t border-slate-700">
                                        <button type="submit"
                                            class="flex items-center gap-2 px-6 py-2.5 rounded-xl bg-teal-600 text-white text-[10px] font-black uppercase tracking-widest hover:bg-teal-700 transition-all shadow-md shadow-teal-500/30">
                                            <span class="material-icons-outlined text-[13px]">lock_reset</span>
                                            Perbarui Password
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
        function switchTab(name, btn) {
            document.querySelectorAll('.ptab').forEach(b => {
                b.classList.remove('active');
            });
            document.querySelectorAll('.ptab-panel').forEach(p => {
                p.classList.remove('active');
                p.classList.add('hidden');
            });

            btn.classList.add('active');
            const panel = document.getElementById('panel-' + name);
            if (!panel) return;
            panel.classList.remove('hidden');
            panel.classList.add('active');
        }

        // Show/hide password
        function togglePw(id, btn) {
            const el = document.getElementById(id);
            const ico = btn.querySelector('.material-icons-outlined');
            if (el.type === 'password') {
                el.type = 'text';
                ico.textContent = 'visibility_off';
            } else {
                el.type = 'password';
                ico.textContent = 'visibility';
            }
        }

        // Password strength
        function checkStr(val) {
            let s = 0;
            if (val.length >= 6) s++;
            if (val.length >= 10) s++;
            if (/[A-Z]/.test(val)) s++;
            if (/[0-9]/.test(val)) s++;
            if (/[^a-zA-Z0-9]/.test(val)) s++;
            const lvls = [{
                w: '0%',
                c: '',
                l: 'Minimal 6 karakter'
            },
            {
                w: '25%',
                c: '#ef4444',
                l: 'Sangat Lemah'
            },
            {
                w: '40%',
                c: '#f97316',
                l: 'Lemah'
            },
            {
                w: '60%',
                c: '#eab308',
                l: 'Sedang'
            },
            {
                w: '80%',
                c: '#22c55e',
                l: 'Kuat'
            },
            {
                w: '100%',
                c: '#14b8a6',
                l: 'Sangat Kuat 💪'
            },
            ];
            const lv = lvls[Math.min(s, 5)];
            const fill = document.getElementById('str-fill');
            const lbl = document.getElementById('str-lbl');
            fill.style.width = lv.w;
            fill.style.background = lv.c;
            lbl.textContent = lv.l;
            lbl.style.color = lv.c || 'var(--text-muted)';
        }

        // Match check
        function checkMatch() {
            const nv = document.getElementById('pw-new').value;
            const cv = document.getElementById('pw-cfm').value;
            const h = document.getElementById('match-hint');
            if (!cv) {
                h.textContent = '';
                return;
            }
            if (cv === nv) {
                h.textContent = '✓ Password cocok';
                h.style.color = '#4ade80';
            } else {
                h.textContent = '✗ Tidak cocok';
                h.style.color = '#f87171';
            }
        }

        // Jump to password tab if redirected from password form
        if (location.hash === '#tab-password') {
            const passwordBtn = document.querySelector('.ptab[data-tab="password"]');
            if (passwordBtn) switchTab('password', passwordBtn);
        }
    </script>
</body>

</html>
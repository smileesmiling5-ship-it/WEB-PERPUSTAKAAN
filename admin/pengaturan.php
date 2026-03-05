<?php
/**
 * Pengaturan Sistem - Manajemen Aturan
 * Sistem Informasi Perpustakaan Digital MAN Kapuas (Admin Panel)
 */

require_once '../config.php';
checkRole('admin');

$pageTitle = 'Pengaturan Sistem';

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$csrfToken = $_SESSION['csrf_token'];

// Proses form Update Pengaturan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_settings') {
    $tokenPost = $_POST['csrf_token'] ?? '';
    if (!hash_equals($csrfToken, $tokenPost)) {
        $_SESSION['flash_msg'] = 'Sesi tidak valid! Silakan muat ulang halaman.';
        $_SESSION['flash_type'] = 'danger';
    } else {
        $max_hari = (int) ($_POST['max_hari_pinjam'] ?? 7);
        $denda = (int) ($_POST['denda_per_hari'] ?? 1000);

        $sukses = true;

        // Update maksimal hari
        $stmt = $conn->prepare("UPDATE pengaturan SET nilai = ? WHERE nama_pengaturan = 'max_hari_pinjam'");
        $strMaxHari = (string) $max_hari;
        $stmt->bind_param("s", $strMaxHari);
        if (!$stmt->execute())
            $sukses = false;

        // Update denda
        $stmt2 = $conn->prepare("UPDATE pengaturan SET nilai = ? WHERE nama_pengaturan = 'denda_per_hari'");
        $strDenda = (string) $denda;
        $stmt2->bind_param("s", $strDenda);
        if (!$stmt2->execute())
            $sukses = false;

        if ($sukses) {
            $_SESSION['flash_msg'] = '✨ Pengaturan Aturan Peminjaman berhasil diperbarui!';
            $_SESSION['flash_type'] = 'success';
        } else {
            $_SESSION['flash_msg'] = 'Terjadi kesalahan saat menyimpan pengaturan.';
            $_SESSION['flash_type'] = 'danger';
        }
    }
    header("Location: pengaturan.php");
    exit();
}

// Ambil setelan saat ini 
$max_hari_pinjam = 7;
$denda_per_hari = 1000;

$resConfig = $conn->query("SELECT nama_pengaturan, nilai FROM pengaturan");
if ($resConfig && $resConfig->num_rows > 0) {
    while ($row = $resConfig->fetch_assoc()) {
        if ($row['nama_pengaturan'] === 'max_hari_pinjam') {
            $max_hari_pinjam = (int) $row['nilai'];
        }
        if ($row['nama_pengaturan'] === 'denda_per_hari') {
            $denda_per_hari = (int) $row['nilai'];
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?= $pageTitle ?> — Perpustakaan Digital
    </title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Poppins:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <script src="../assets/js/transitions.js" defer></script>
    <style>
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }

        .config-card {
            background: var(--bg-dark);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius);
            padding: 30px;
            max-width: 600px;
            margin: 0 auto;
            position: relative;
            overflow: hidden;
        }

        .config-card::after {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            bottom: 0;
            width: 200px;
            background-image: radial-gradient(circle at center, rgba(201, 168, 76, 0.1) 1px, transparent 1px);
            background-size: 16px 16px;
            pointer-events: none;
        }

        .form-group {
            margin-bottom: 24px;
        }

        .form-label {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: 8px;
        }

        .form-label .material-icons-outlined {
            color: var(--gold-light);
            font-size: 18px;
        }

        .form-hint {
            font-size: 12px;
            color: var(--text-muted);
            margin-bottom: 8px;
            display: block;
        }

        .input-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }

        .input-wrapper .suffix {
            position: absolute;
            right: 14px;
            color: var(--text-muted);
            font-size: 13px;
            font-weight: 500;
            pointer-events: none;
        }

        .input-wrapper .prefix {
            position: absolute;
            left: 14px;
            color: var(--text-muted);
            font-size: 13px;
            font-weight: 500;
            pointer-events: none;
        }

        .form-control {
            width: 100%;
            padding: 12px 14px;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-sm);
            color: white;
            font-size: 15px;
            transition: all 0.2s;
        }

        .form-control.has-suffix {
            padding-right: 50px;
        }

        .form-control.has-prefix {
            padding-left: 36px;
        }

        .form-control:focus {
            border-color: var(--primary-light);
            outline: none;
            box-shadow: 0 0 0 3px rgba(20, 184, 166, 0.15);
        }

        .btn-submit {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            padding: 14px;
            margin-top: 30px;
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: white;
            border: none;
            border-radius: var(--radius-sm);
            font-size: 15px;
            font-weight: 600;
            font-family: 'Inter', sans-serif;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-submit:hover {
            box-shadow: 0 4px 15px rgba(20, 184, 166, 0.3);
            transform: translateY(-2px);
        }
    </style>
</head>

<body class="has-sidebar">
    <?php include 'sidebar.php'; ?>

    <nav class="topbar">
        <button class="menu-toggle" onclick="toggleAdminSidebar()"><span
                class="material-icons-outlined">menu</span></button>
        <div class="topbar-brand">
            <div class="topbar-logo"><img src="../assets/images/logo.png" alt="Logo"
                    style="width:100%;height:100%;object-fit:contain;border-radius:50%;"></div>
            <div class="topbar-title">Perpustakaan <span>Digital</span></div>
        </div>
        <div class="topbar-right">
            <a href="dashboard.php" class="btn-logout"
                style="background:transparent; border:1px solid var(--glass-border); color:var(--text-primary);">
                <span class="material-icons-outlined" style="font-size:18px;">dashboard</span> Dashboard
            </a>
            <a href="../logout.php" class="btn-logout"><span class="material-icons-outlined"
                    style="font-size:18px;">logout</span> Keluar</a>
        </div>
    </nav>

    <div class="dashboard-content">
        <?php if (isset($_SESSION['flash_msg'])): ?>
            <div class="flash-<?= $_SESSION['flash_type'] ?>"
                style="max-width: 600px; margin: 0 auto 20px; border-radius: var(--radius-sm); padding: 12px 16px; display:flex; align-items:center; gap:8px;">
                <span class="material-icons-outlined">
                    <?= $_SESSION['flash_type'] === 'success' ? 'check_circle' : 'error' ?>
                </span>
                <?= $_SESSION['flash_msg'] ?>
            </div>
            <?php unset($_SESSION['flash_msg']);
            unset($_SESSION['flash_type']); ?>
        <?php endif; ?>

        <div class="page-header" style="max-width: 600px; margin: 0 auto 24px;">
            <div>
                <h1 style="font-size: 24px; font-weight: 700;">Pengaturan Sistem</h1>
                <p style="color: var(--text-muted); font-size: 14px;">Kontrol aturan umum peminjaman perpustakaan.</p>
            </div>
        </div>

        <div class="config-card">
            <div class="section-header" style="margin-bottom: 24px;">
                <h2 class="section-title"><span class="material-icons-outlined">admin_panel_settings</span> Aturan
                    Peminjaman Buku</h2>
            </div>

            <form action="pengaturan.php" method="POST">
                <input type="hidden" name="action" value="update_settings">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">

                <div class="form-group">
                    <label class="form-label">
                        <span class="material-icons-outlined">event_available</span>
                        Maksimal Masa Pinjam
                    </label>
                    <span class="form-hint">Standar batas waktu seorang siswa/peminjam boleh menahan buku.</span>
                    <div class="input-wrapper">
                        <input type="number" name="max_hari_pinjam" class="form-control has-suffix" required min="1"
                            max="365" value="<?= htmlspecialchars((string) $max_hari_pinjam) ?>">
                        <span class="suffix">Hari</span>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <span class="material-icons-outlined">payments</span>
                        Denda Keterlambatan
                    </label>
                    <span class="form-hint">Besaran denda tunai (Rupiah) yang dibebankan per jumlah hari telat
                        mengembalikan buku.</span>
                    <div class="input-wrapper">
                        <span class="prefix">Rp</span>
                        <input type="number" name="denda_per_hari" class="form-control has-prefix" required min="0"
                            value="<?= htmlspecialchars((string) $denda_per_hari) ?>">
                    </div>
                </div>

                <button type="submit" class="btn-submit">
                    <span class="material-icons-outlined">save</span> Simpan Perubahan Aturan
                </button>
            </form>
        </div>
    </div>
</body>

</html>
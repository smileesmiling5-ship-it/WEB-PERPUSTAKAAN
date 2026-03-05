<?php
/**
 * Profil & Pengaturan Admin
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
require_once '../upload_helper.php';
checkRole('admin');

$pageTitle = 'Profil & Pengaturan';
$userId = $_SESSION['user_id'];

// Sinkronisasi foto_profil ke session jika belum ada
if (!isset($_SESSION['foto_profil'])) {
    $stmtSync = $conn->prepare("SELECT foto_profil FROM users WHERE id=?");
    $stmtSync->bind_param("i", $userId);
    $stmtSync->execute();
    $_SESSION['foto_profil'] = $stmtSync->get_result()->fetch_assoc()['foto_profil'] ?? null;
    $stmtSync->close();
}

// ---------------------------------------------------------
// Handle form actions
// ---------------------------------------------------------
// Helper: hapus foto profil lama
function hapusFotoProfil($foto)
{
    if (!empty($foto)) {
        $f = dirname(__DIR__) . '/uploads/avatars/' . basename($foto);
        if (file_exists($f))
            @unlink($f);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ---- Upload / Hapus Foto Profil ----
    if ($action === 'upload_foto') {
        if (isset($_FILES['foto_profil']) && $_FILES['foto_profil']['error'] !== UPLOAD_ERR_NO_FILE) {
            $result = fpUploadFoto($conn, $userId, $_FILES['foto_profil']);
            if ($result['success']) {
                $_SESSION['foto_profil'] = $result['filename'];
                $_SESSION['flash_msg'] = $result['msg'];
                $_SESSION['flash_type'] = 'success';
            } else {
                $_SESSION['flash_msg'] = $result['msg'];
                $_SESSION['flash_type'] = 'danger';
            }
        } elseif (isset($_POST['hapus_foto']) && $_POST['hapus_foto'] == '1') {
            $result = fpHapusFotoProfil($conn, $userId);
            $_SESSION['foto_profil'] = null;
            $_SESSION['flash_msg'] = $result['msg'];
            $_SESSION['flash_type'] = 'success';
        }
        header("Location: profil.php");
        exit();
    }

    // ---- Update Profil ----
    if ($action === 'update_profil') {
        $nama = trim($_POST['nama']);
        $username = trim($_POST['username']);
        $email = trim($_POST['email']);

        // Cek duplikasi username/email (kecuali milik sendiri)
        $cek = $conn->prepare("SELECT id FROM users WHERE (username=? OR email=?) AND id != ?");
        $cek->bind_param("ssi", $username, $email, $userId);
        $cek->execute();

        if ($cek->get_result()->num_rows > 0) {
            $_SESSION['flash_msg'] = 'Username atau Email sudah digunakan akun lain!';
            $_SESSION['flash_type'] = 'danger';
        } else {
            $stmt = $conn->prepare("UPDATE users SET nama=?, username=?, email=?, updated_at=NOW() WHERE id=?");
            $stmt->bind_param("sssi", $nama, $username, $email, $userId);
            if ($stmt->execute()) {
                $_SESSION['nama'] = $nama;
                $_SESSION['username'] = $username;
                $_SESSION['flash_msg'] = 'Profil berhasil diperbarui!';
                $_SESSION['flash_type'] = 'success';
            } else {
                $_SESSION['flash_msg'] = 'Gagal memperbarui profil.';
                $_SESSION['flash_type'] = 'danger';
            }
        }
        header("Location: profil.php");
        exit();
    }

    // ---- Ganti Password ----
    if ($action === 'ganti_password') {
        $current = $_POST['current_password'];
        $new = $_POST['new_password'];
        $confirm = $_POST['confirm_password'];

        // Ambil password lama
        $stmt = $conn->prepare("SELECT password FROM users WHERE id=?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        if (!password_verify($current, $user['password'])) {
            $_SESSION['flash_msg'] = 'Password saat ini tidak tepat!';
            $_SESSION['flash_type'] = 'danger';
        } elseif (strlen($new) < 6) {
            $_SESSION['flash_msg'] = 'Password baru minimal 6 karakter!';
            $_SESSION['flash_type'] = 'danger';
        } elseif ($new !== $confirm) {
            $_SESSION['flash_msg'] = 'Konfirmasi password tidak cocok!';
            $_SESSION['flash_type'] = 'danger';
        } else {
            $hashed = password_hash($new, PASSWORD_DEFAULT);
            $upd = $conn->prepare("UPDATE users SET password=?, updated_at=NOW() WHERE id=?");
            $upd->bind_param("si", $hashed, $userId);
            if ($upd->execute()) {
                $_SESSION['flash_msg'] = 'Password berhasil diubah!';
                $_SESSION['flash_type'] = 'success';
            } else {
                $_SESSION['flash_msg'] = 'Gagal mengubah password.';
                $_SESSION['flash_type'] = 'danger';
            }
        }
        header("Location: profil.php");
        exit();
    }
}

// ---------------------------------------------------------
// Ambil data user saat ini
// ---------------------------------------------------------
$stmt = $conn->prepare("SELECT * FROM users WHERE id=?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// Hitung aktivitas admin
$totalBuku = $conn->query("SELECT COUNT(*) as c FROM buku")->fetch_assoc()['c'];
$totalSiswa = $conn->query("SELECT COUNT(*) as c FROM users WHERE role='siswa'")->fetch_assoc()['c'];
$totalLoan = $conn->query("SELECT COUNT(*) as c FROM peminjaman")->fetch_assoc()['c'];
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
        /* ============================================
           Profile Page Styles
        ============================================ */
        .profile-layout {
            display: grid;
            grid-template-columns: 320px 1fr;
            gap: 24px;
            align-items: start;
        }

        @media (max-width: 900px) {
            .profile-layout {
                grid-template-columns: 1fr;
            }
        }

        /* --- Identity Card (left column) --- */
        .identity-card {
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius);
            padding: 32px 24px;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            gap: 0;
        }

        .avatar-ring {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: linear-gradient(135deg, #0d9488, #14b8a6, #2dd4bf);
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Poppins', sans-serif;
            font-size: 38px;
            font-weight: 700;
            color: white;
            margin-bottom: 20px;
            box-shadow: 0 0 0 4px rgba(20, 184, 166, 0.15), 0 8px 24px rgba(20, 184, 166, 0.25);
            position: relative;
        }

        .online-dot {
            position: absolute;
            bottom: 6px;
            right: 6px;
            width: 14px;
            height: 14px;
            background: #22c55e;
            border-radius: 50%;
            border: 2px solid var(--bg-darker);
        }

        .identity-name {
            font-family: 'Poppins', sans-serif;
            font-size: 20px;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 4px;
        }

        .identity-username {
            font-size: 13px;
            color: var(--text-muted);
            margin-bottom: 8px;
        }

        .identity-role-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 14px;
            background: rgba(20, 184, 166, 0.12);
            border: 1px solid rgba(20, 184, 166, 0.25);
            border-radius: 20px;
            color: var(--primary-light);
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 24px;
        }

        .divider {
            width: 100%;
            height: 1px;
            background: var(--glass-border);
            margin: 8px 0 20px;
        }

        .identity-meta {
            width: 100%;
        }

        .meta-row {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.04);
            font-size: 13px;
        }

        .meta-row:last-child {
            border-bottom: none;
        }

        .meta-row .material-icons-outlined {
            font-size: 18px;
            color: var(--primary-light);
            flex-shrink: 0;
        }

        .meta-label {
            color: var(--text-muted);
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: block;
        }

        .meta-value {
            color: var(--text-primary);
            font-weight: 500;
            word-break: break-all;
        }

        /* Activity mini-stat */
        .identity-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            width: 100%;
            margin-top: 20px;
        }

        .identity-stat {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--glass-border);
            border-radius: 10px;
            padding: 12px 8px;
            text-align: center;
        }

        .identity-stat h4 {
            font-family: 'Poppins', sans-serif;
            font-size: 20px;
            font-weight: 700;
            color: var(--primary-light);
        }

        .identity-stat p {
            font-size: 10px;
            color: var(--text-muted);
            margin-top: 2px;
        }

        /* --- Right column: forms --- */
        .settings-tabs {
            display: flex;
            gap: 4px;
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-sm);
            padding: 4px;
            margin-bottom: 20px;
            width: fit-content;
        }

        .settings-tab {
            padding: 9px 18px;
            background: transparent;
            border: none;
            border-radius: 7px;
            color: var(--text-muted);
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .settings-tab:hover {
            color: var(--text-primary);
        }

        .settings-tab.active {
            background: rgba(20, 184, 166, 0.12);
            color: var(--primary-light);
            font-weight: 600;
        }

        .settings-tab .material-icons-outlined {
            font-size: 18px;
        }

        .tab-panel {
            display: none;
        }

        .tab-panel.active {
            display: block;
            animation: fadeSlideUp 0.25s ease;
        }

        @keyframes fadeSlideUp {
            from {
                opacity: 0;
                transform: translateY(6px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .settings-card {
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius);
            overflow: hidden;
        }

        .settings-card-header {
            padding: 18px 24px;
            border-bottom: 1px solid var(--glass-border);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .settings-card-header .material-icons-outlined {
            color: var(--primary-light);
            font-size: 20px;
        }

        .settings-card-header h3 {
            font-size: 15px;
            font-weight: 600;
        }

        .settings-card-body {
            padding: 24px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        @media (max-width: 600px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .form-group.full {
            grid-column: 1 / -1;
        }

        .form-label {
            font-size: 12px;
            color: var(--text-muted);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .form-control {
            padding: 11px 14px;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-sm);
            color: var(--text-primary);
            font-family: 'Inter', sans-serif;
            font-size: 14px;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        .form-control:focus {
            border-color: var(--primary-light);
            box-shadow: 0 0 0 3px rgba(20, 184, 166, 0.1);
            outline: none;
        }

        .form-control[readonly] {
            background: rgba(255, 255, 255, 0.02);
            color: var(--text-muted);
            cursor: not-allowed;
        }

        .form-hint {
            font-size: 11px;
            color: var(--text-muted);
            margin-top: 3px;
        }

        .password-wrap {
            position: relative;
        }

        .password-wrap .form-control {
            padding-right: 42px;
        }

        .toggle-pw {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: var(--text-muted);
            display: flex;
            align-items: center;
        }

        .toggle-pw:hover {
            color: var(--primary-light);
        }

        /* Strength bar */
        .pw-strength {
            margin-top: 8px;
        }

        .pw-strength-bar {
            height: 4px;
            border-radius: 4px;
            background: var(--glass-border);
            overflow: hidden;
            margin-bottom: 4px;
        }

        .pw-strength-fill {
            height: 100%;
            border-radius: 4px;
            transition: width 0.3s ease, background 0.3s ease;
            width: 0%;
        }

        .pw-strength-label {
            font-size: 11px;
            color: var(--text-muted);
        }

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 11px 20px;
            border: none;
            border-radius: var(--radius-sm);
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            font-family: 'Inter', sans-serif;
            text-decoration: none;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: white;
        }

        .btn-primary:hover {
            box-shadow: 0 4px 14px rgba(20, 184, 166, 0.35);
            transform: translateY(-1px);
        }

        .btn-ghost {
            background: transparent;
            border: 1px solid var(--glass-border);
            color: var(--text-secondary);
        }

        .btn-ghost:hover {
            background: var(--glass);
            color: var(--text-primary);
        }

        /* Flash */
        .flash {
            padding: 13px 16px;
            border-radius: var(--radius-sm);
            margin-bottom: 20px;
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .flash-success {
            background: rgba(34, 197, 94, 0.1);
            color: #4ade80;
            border: 1px solid rgba(34, 197, 94, 0.2);
        }

        .flash-danger {
            background: rgba(239, 68, 68, 0.1);
            color: #f87171;
            border: 1px solid rgba(239, 68, 68, 0.2);
        }

        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 24px;
            border-top: 1px solid var(--glass-border);
            padding-top: 20px;
        }
    </style>
</head>

<body class="has-sidebar">
    <?php include 'sidebar.php'; ?>

    <!-- Topbar -->
    <nav class="topbar">
        <button class="menu-toggle" onclick="toggleAdminSidebar()">
            <span class="material-icons-outlined">menu</span>
        </button>
        <div class="topbar-brand">
            <div class="topbar-logo"><img src="../assets/images/logo.png" alt="Logo MAN Kapuas" style="width:100%;height:100%;object-fit:contain;border-radius:50%;"></div>
            <div class="topbar-title">Perpustakaan <span>Digital</span></div>
        </div>
        <div class="topbar-right">
            <div class="topbar-user">
                <div class="user-info">
                    <div class="user-name">
                        <?= htmlspecialchars($_SESSION['nama']) ?>
                    </div>
                    <div class="user-role">
                        <?= htmlspecialchars($_SESSION['role']) ?>
                    </div>
                </div>
                <div class="user-avatar"
                    style="<?= !empty($_SESSION['foto_profil']) ? 'padding:0; overflow:hidden;' : '' ?>">
                    <?php if (!empty($_SESSION['foto_profil']) && file_exists(dirname(__DIR__) . '/uploads/avatars/' . $_SESSION['foto_profil'])): ?>
                        <img src="../uploads/avatars/<?= htmlspecialchars($_SESSION['foto_profil']) ?>" alt=""
                            style="width:100%; height:100%; object-fit:cover; border-radius:50%;">
                    <?php else: ?>
                        <?= strtoupper(substr($_SESSION['nama'], 0, 1)) ?>
                    <?php endif; ?>
                </div>
            </div>
            <a href="dashboard.php" class="btn-logout"
                style="background:transparent; border:1px solid var(--glass-border); color:var(--text-primary);">
                <span class="material-icons-outlined" style="font-size:18px;">dashboard</span> Beranda
            </a>
            <a href="../logout.php" class="btn-logout">
                <span class="material-icons-outlined" style="font-size:18px;">logout</span> Keluar
            </a>
        </div>
    </nav>

    <div class="dashboard-content">

        <?php if (isset($_SESSION['flash_msg'])): ?>
            <div class="flash flash-<?= $_SESSION['flash_type'] ?>">
                <span class="material-icons-outlined">
                    <?= $_SESSION['flash_type'] === 'success' ? 'check_circle' : 'error' ?>
                </span>
                <?= $_SESSION['flash_msg'] ?>
            </div>
            <?php unset($_SESSION['flash_msg'], $_SESSION['flash_type']); ?>
        <?php endif; ?>

        <!-- Page Header -->
        <div style="margin-bottom: 24px;">
            <h1 style="font-size: 24px; font-weight: 700;">Profil & Pengaturan</h1>
            <p style="color: var(--text-muted); font-size: 14px; margin-top: 4px;">Kelola informasi akun dan keamanan
                Anda.</p>
        </div>

        <div class="profile-layout">

            <!-- =====================
                 LEFT: Identity Card
            ===================== -->
            <div class="identity-card">
                <!-- Avatar dengan foto profil -->
                <?php
                $fotoAdmin = $user['foto_profil'] ?? null;
                $hasPhotAdmin = $fotoAdmin && file_exists(dirname(__DIR__) . '/uploads/avatars/' . $fotoAdmin);
                ?>
                <div class="avatar-ring"
                    style="<?= $hasPhotAdmin ? 'background:none; padding:0; overflow:hidden;' : '' ?>">
                    <?php if ($hasPhotAdmin): ?>
                        <img src="../uploads/avatars/<?= htmlspecialchars($fotoAdmin) ?>"
                            alt="Foto <?= htmlspecialchars($user['nama']) ?>"
                            style="width:100%; height:100%; object-fit:cover; border-radius:50%;">
                    <?php else: ?>
                        <?= strtoupper(substr($user['nama'], 0, 1)) ?>
                    <?php endif; ?>
                    <div class="online-dot"></div>
                </div>

                <!-- Form Upload Foto -->
                <form method="POST" enctype="multipart/form-data" style="width:100%; margin-bottom:12px;">
                    <input type="hidden" name="action" value="upload_foto">
                    <input type="hidden" name="hapus_foto" id="admin_hapus_foto" value="0">
                    <label for="admin_foto_input" style="display:inline-flex; align-items:center; gap:5px; margin-top:10px; padding:6px 14px;
                               background:rgba(20,184,166,0.1); border:1px solid rgba(20,184,166,0.25);
                               border-radius:20px; color:var(--primary-light); font-size:12px; font-weight:600;
                               cursor:pointer; transition:all .2s;"
                        onmouseover="this.style.background='rgba(20,184,166,0.2)'"
                        onmouseout="this.style.background='rgba(20,184,166,0.1)'">
                        <span class="material-icons-outlined" style="font-size:14px;">photo_camera</span>
                        <?= $hasPhotAdmin ? 'Ganti Foto' : 'Upload Foto' ?>
                    </label>
                    <input type="file" id="admin_foto_input" name="foto_profil" accept="image/*" style="display:none;"
                        onchange="this.form.submit()">
                    <?php if ($hasPhotAdmin): ?>
                        <button type="submit"
                            onclick="document.getElementById('admin_hapus_foto').value='1'; return confirm('Hapus foto profil?');"
                            style="display:inline-flex; align-items:center; gap:4px; margin-left:6px; padding:6px 10px;
                                   background:rgba(239,68,68,0.08); border:1px solid rgba(239,68,68,0.2);
                                   border-radius:20px; color:#ef4444; font-size:11px; cursor:pointer;">
                            <span class="material-icons-outlined" style="font-size:13px;">delete</span>
                        </button>
                    <?php endif; ?>
                </form>

                <div class="identity-name">
                    <?= htmlspecialchars($user['nama']) ?>
                </div>
                <div class="identity-username">@
                    <?= htmlspecialchars($user['username']) ?>
                </div>

                <div class="identity-role-badge">
                    <span class="material-icons-outlined" style="font-size:14px;">verified</span>
                    <?= ucfirst($user['role']) ?>
                </div>

                <div class="divider"></div>

                <div class="identity-meta">
                    <div class="meta-row">
                        <span class="material-icons-outlined">email</span>
                        <div>
                            <span class="meta-label">Email</span>
                            <span class="meta-value">
                                <?= htmlspecialchars($user['email']) ?>
                            </span>
                        </div>
                    </div>
                    <div class="meta-row">
                        <span class="material-icons-outlined">badge</span>
                        <div>
                            <span class="meta-label">Status Akun</span>
                            <span class="meta-value" style="color: #4ade80;">
                                <?= ucfirst($user['status']) ?>
                            </span>
                        </div>
                    </div>
                    <div class="meta-row">
                        <span class="material-icons-outlined">calendar_today</span>
                        <div>
                            <span class="meta-label">Bergabung</span>
                            <span class="meta-value">
                                <?= date('d F Y', strtotime($user['created_at'])) ?>
                            </span>
                        </div>
                    </div>
                    <div class="meta-row">
                        <span class="material-icons-outlined">update</span>
                        <div>
                            <span class="meta-label">Terakhir Diperbarui</span>
                            <span class="meta-value">
                                <?= date('d M Y, H:i', strtotime($user['updated_at'])) ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="identity-stats">
                    <div class="identity-stat">
                        <h4>
                            <?= $totalBuku ?>
                        </h4>
                        <p>Buku</p>
                    </div>
                    <div class="identity-stat">
                        <h4>
                            <?= $totalSiswa ?>
                        </h4>
                        <p>Siswa</p>
                    </div>
                    <div class="identity-stat">
                        <h4>
                            <?= $totalLoan ?>
                        </h4>
                        <p>Pinjaman</p>
                    </div>
                </div>
            </div>

            <!-- =====================
                 RIGHT: Settings Form
            ===================== -->
            <div>
                <!-- Tabs -->
                <div class="settings-tabs">
                    <button class="settings-tab active" onclick="switchTab('profil', this)">
                        <span class="material-icons-outlined">person</span> Edit Profil
                    </button>
                    <button class="settings-tab" onclick="switchTab('password', this)">
                        <span class="material-icons-outlined">lock</span> Ganti Password
                    </button>
                </div>

                <!-- Tab: Edit Profil -->
                <div class="tab-panel active" id="panel-profil">
                    <div class="settings-card">
                        <div class="settings-card-header">
                            <span class="material-icons-outlined">manage_accounts</span>
                            <div>
                                <h3>Informasi Pribadi</h3>
                                <p style="font-size:12px; color:var(--text-muted);">Perbarui nama tampilan, username,
                                    dan email Anda.</p>
                            </div>
                        </div>
                        <div class="settings-card-body">
                            <form method="POST">
                                <input type="hidden" name="action" value="update_profil">
                                <div class="form-grid">
                                    <div class="form-group full">
                                        <label class="form-label">Nama Lengkap</label>
                                        <input type="text" name="nama" class="form-control"
                                            value="<?= htmlspecialchars($user['nama']) ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Username</label>
                                        <input type="text" name="username" class="form-control"
                                            value="<?= htmlspecialchars($user['username']) ?>" required>
                                        <span class="form-hint">Digunakan untuk login.</span>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Email</label>
                                        <input type="email" name="email" class="form-control"
                                            value="<?= htmlspecialchars($user['email']) ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Role</label>
                                        <input type="text" class="form-control" value="<?= ucfirst($user['role']) ?>"
                                            readonly>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Status</label>
                                        <input type="text" class="form-control" value="<?= ucfirst($user['status']) ?>"
                                            readonly>
                                    </div>
                                </div>
                                <div class="form-actions">
                                    <a href="dashboard.php" class="btn btn-ghost">Batal</a>
                                    <button type="submit" class="btn btn-primary">
                                        <span class="material-icons-outlined">save</span> Simpan Perubahan
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Tab: Ganti Password -->
                <div class="tab-panel" id="panel-password">
                    <div class="settings-card">
                        <div class="settings-card-header">
                            <span class="material-icons-outlined">security</span>
                            <div>
                                <h3>Keamanan Akun</h3>
                                <p style="font-size:12px; color:var(--text-muted);">Gunakan password yang kuat dan unik.
                                </p>
                            </div>
                        </div>
                        <div class="settings-card-body">
                            <form method="POST" id="pw-form">
                                <input type="hidden" name="action" value="ganti_password">
                                <div style="display: flex; flex-direction: column; gap: 16px; max-width: 480px;">
                                    <div class="form-group">
                                        <label class="form-label">Password Saat Ini</label>
                                        <div class="password-wrap">
                                            <input type="password" name="current_password" id="pw-current"
                                                class="form-control" required>
                                            <button type="button" class="toggle-pw"
                                                onclick="togglePw('pw-current', this)">
                                                <span class="material-icons-outlined"
                                                    style="font-size:18px;">visibility</span>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Password Baru</label>
                                        <div class="password-wrap">
                                            <input type="password" name="new_password" id="pw-new" class="form-control"
                                                required minlength="6" oninput="checkStrength(this.value)">
                                            <button type="button" class="toggle-pw" onclick="togglePw('pw-new', this)">
                                                <span class="material-icons-outlined"
                                                    style="font-size:18px;">visibility</span>
                                            </button>
                                        </div>
                                        <div class="pw-strength">
                                            <div class="pw-strength-bar">
                                                <div class="pw-strength-fill" id="strength-fill"></div>
                                            </div>
                                            <span class="pw-strength-label" id="strength-label">Minimal 6
                                                karakter</span>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Konfirmasi Password Baru</label>
                                        <div class="password-wrap">
                                            <input type="password" name="confirm_password" id="pw-confirm"
                                                class="form-control" required>
                                            <button type="button" class="toggle-pw"
                                                onclick="togglePw('pw-confirm', this)">
                                                <span class="material-icons-outlined"
                                                    style="font-size:18px;">visibility</span>
                                            </button>
                                        </div>
                                        <span class="form-hint" id="match-hint"></span>
                                    </div>
                                </div>
                                <div class="form-actions">
                                    <button type="reset" class="btn btn-ghost">Reset</button>
                                    <button type="submit" class="btn btn-primary">
                                        <span class="material-icons-outlined">lock_reset</span> Ubah Password
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div><!-- /tab-panel password -->

            </div><!-- /right column -->
        </div><!-- /profile-layout -->
    </div><!-- /dashboard-content -->

    <script>
        // ---- Tab switching ----
        function switchTab(name, btn) {
            document.querySelectorAll('.settings-tab').forEach(b => b.classList.remove('active'));
            document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
            btn.classList.add('active');
            document.getElementById('panel-' + name).classList.add('active');
        }

        // ---- Show/hide password ----
        function togglePw(id, btn) {
            const input = document.getElementById(id);
            const icon = btn.querySelector('.material-icons-outlined');
            if (input.type === 'password') {
                input.type = 'text';
                icon.textContent = 'visibility_off';
            } else {
                input.type = 'password';
                icon.textContent = 'visibility';
            }
        }

        // ---- Password strength meter ----
        function checkStrength(val) {
            const fill = document.getElementById('strength-fill');
            const label = document.getElementById('strength-label');
            let score = 0;
            if (val.length >= 6) score++;
            if (val.length >= 10) score++;
            if (/[A-Z]/.test(val)) score++;
            if (/[0-9]/.test(val)) score++;
            if (/[^a-zA-Z0-9]/.test(val)) score++;

            const levels = [
                { pct: '0%', color: '', text: 'Minimal 6 karakter' },
                { pct: '25%', color: '#ef4444', text: 'Sangat Lemah' },
                { pct: '40%', color: '#f97316', text: 'Lemah' },
                { pct: '60%', color: '#eab308', text: 'Sedang' },
                { pct: '80%', color: '#22c55e', text: 'Kuat' },
                { pct: '100%', color: '#14b8a6', text: 'Sangat Kuat 💪' },
            ];
            const lv = levels[Math.min(score, 5)];
            fill.style.width = lv.pct;
            fill.style.background = lv.color;
            label.textContent = lv.text;
            label.style.color = lv.color || 'var(--text-muted)';
        }

        // ---- Match hint ----
        document.getElementById('pw-confirm').addEventListener('input', function () {
            const hint = document.getElementById('match-hint');
            const newPw = document.getElementById('pw-new').value;
            if (this.value === '') { hint.textContent = ''; return; }
            if (this.value === newPw) {
                hint.textContent = '✓ Password cocok';
                hint.style.color = '#4ade80';
            } else {
                hint.textContent = '✗ Password tidak cocok';
                hint.style.color = '#f87171';
            }
        });

        // ---- Open correct tab if flash came from password form ----
        <?php if (isset($_SESSION['_last_tab'])): ?>
            switchTab('<?= $_SESSION['_last_tab'] ?>', document.querySelectorAll('.settings-tab')[<?= $_SESSION['_last_tab'] === 'password' ? 1 : 0 ?>]);
        <?php endif; ?>
    </script>
</body>

</html>
<?php
/**
 * Profil & Pengaturan — Petugas
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
require_once '../upload_helper.php';
checkRole('petugas');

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
    if ($action === 'update_profil') {
        $nama = trim($_POST['nama']);
        $email = trim($_POST['email']);

        if (empty($nama) || empty($email)) {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Nama dan email harus diisi!'];
        } else {
            $cek = $conn->prepare("SELECT id FROM users WHERE email=? AND id!=?");
            $cek->bind_param("si", $email, $userId);
            $cek->execute();
            if ($cek->get_result()->num_rows > 0) {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Email sudah digunakan pengguna lain!'];
            } else {
                $upd = $conn->prepare("UPDATE users SET nama=?, email=?, updated_at=NOW() WHERE id=?");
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
    if ($action === 'ganti_password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $stmt = $conn->prepare("SELECT password FROM users WHERE id=?");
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
            $upd = $conn->prepare("UPDATE users SET password=?, updated_at=NOW() WHERE id=?");
            $upd->bind_param("si", $hash, $userId);
            $_SESSION['flash'] = $upd->execute()
                ? ['type' => 'success', 'msg' => 'Password berhasil diubah!']
                : ['type' => 'danger', 'msg' => 'Gagal mengubah password.'];
        }
        header("Location: profil.php");
        exit();
    }
}

// -------------------------------------------------------
// Ambil data user
// -------------------------------------------------------
$stmt = $conn->prepare("SELECT * FROM users WHERE id=?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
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
    <style>
        .profil-layout {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 24px;
            align-items: start;
        }

        @media (max-width: 900px) {
            .profil-layout {
                grid-template-columns: 1fr;
            }
        }

        .id-card {
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius);
            padding: 28px 20px 24px;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }

        .id-avatar {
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
            margin-bottom: 14px;
            box-shadow: 0 0 0 4px rgba(20, 184, 166, 0.15), 0 8px 24px rgba(20, 184, 166, 0.25);
            position: relative;
            overflow: hidden;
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

        .id-name {
            font-family: 'Poppins', sans-serif;
            font-size: 18px;
            font-weight: 700;
            margin-bottom: 4px;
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
            letter-spacing: .5px;
            margin-bottom: 20px;
        }

        .id-sep {
            width: 100%;
            height: 1px;
            background: var(--glass-border);
            margin: 4px 0 16px;
        }

        .id-meta-row {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 9px 0;
            border-bottom: 1px solid rgba(255, 255, 255, .04);
            font-size: 13px;
            text-align: left;
            width: 100%;
        }

        .id-meta-row:last-child {
            border-bottom: none;
        }

        .id-meta-row .material-icons-outlined {
            font-size: 17px;
            color: var(--primary-light);
            flex-shrink: 0;
            margin-top: 1px;
        }

        .id-meta-lbl {
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: .5px;
            color: var(--text-muted);
            display: block;
            margin-bottom: 1px;
        }

        .id-meta-val {
            font-weight: 500;
            word-break: break-all;
        }

        /* Form styles */
        .pcard {
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius);
            overflow: hidden;
            margin-bottom: 18px;
        }

        .pcard-head {
            padding: 16px 22px;
            border-bottom: 1px solid var(--glass-border);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .pcard-head .material-icons-outlined {
            color: var(--primary-light);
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

        .ptabs {
            display: flex;
            gap: 4px;
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: 10px;
            padding: 4px;
            margin-bottom: 18px;
            width: fit-content;
        }

        .ptab {
            padding: 9px 18px;
            background: transparent;
            border: none;
            border-radius: 7px;
            color: var(--text-muted);
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            transition: all .2s;
            display: flex;
            align-items: center;
            gap: 7px;
            font-family: 'Inter', sans-serif;
        }

        .ptab:hover {
            color: var(--text-primary);
        }

        .ptab.active {
            background: rgba(20, 184, 166, 0.12);
            color: var(--primary-light);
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
            animation: tabIn .2s ease;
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

        .fgrid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        @media (max-width:640px) {
            .fgrid {
                grid-template-columns: 1fr;
            }
        }

        .fgrid .full {
            grid-column: 1/-1;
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
            letter-spacing: .6px;
            color: var(--text-muted);
        }

        .finput {
            padding: 11px 14px;
            background: rgba(255, 255, 255, .03);
            border: 1px solid var(--glass-border);
            border-radius: 8px;
            color: var(--text-primary);
            font-family: 'Inter', sans-serif;
            font-size: 14px;
            transition: border-color .2s, box-shadow .2s;
        }

        .finput:focus {
            border-color: var(--primary-light);
            box-shadow: 0 0 0 3px rgba(20, 184, 166, .1);
            outline: none;
        }

        .finput[disabled] {
            opacity: .4;
            cursor: not-allowed;
        }

        .fhint {
            font-size: 11px;
            color: var(--text-muted);
        }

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
            background: none;
            border: none;
            cursor: pointer;
            color: var(--text-muted);
            display: flex;
            align-items: center;
        }

        .pw-toggle:hover {
            color: var(--primary-light);
        }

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
            box-shadow: 0 4px 14px rgba(20, 184, 166, .35);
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
            color: var(--text-secondary);
            cursor: pointer;
            transition: all .2s;
            font-family: 'Inter', sans-serif;
            text-decoration: none;
        }

        .btn-ghost:hover {
            background: var(--glass);
            color: var(--text-primary);
        }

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
            background: rgba(34, 197, 94, .1);
            color: #4ade80;
            border: 1px solid rgba(34, 197, 94, .2);
        }

        .pf-flash.danger {
            background: rgba(239, 68, 68, .1);
            color: #f87171;
            border: 1px solid rgba(239, 68, 68, .2);
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            border: none;
            border-radius: var(--radius-sm);
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            transition: all .3s;
            font-family: 'Inter', sans-serif;
            text-decoration: none;
        }

        .btn-logout {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 14px;
            border-radius: var(--radius-sm);
            font-size: 13px;
            font-weight: 500;
            color: white;
            text-decoration: none;
            transition: all .2s;
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.2);
            color: #ef4444;
        }

        .btn-logout:hover {
            background: rgba(239, 68, 68, 0.2);
        }
    </style>
</head>

<body class="has-sidebar">

    <!-- Topbar -->
    <nav class="topbar">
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
                <?php
                $avatarPath = $_SESSION['foto_profil'] ?? null;
                $hasAvatar = $avatarPath && file_exists(dirname(__DIR__) . '/uploads/avatars/' . $avatarPath);
                ?>
                <div class="user-avatar" style="<?= $hasAvatar ? 'padding:0; overflow:hidden;' : '' ?>">
                    <?php if ($hasAvatar): ?>
                        <img src="../uploads/avatars/<?= htmlspecialchars($avatarPath) ?>" alt=""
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

        <?php if ($flash): ?>
            <div class="pf-flash <?= $flash['type'] ?>">
                <span class="material-icons-outlined">
                    <?= $flash['type'] === 'success' ? 'check_circle' : 'error' ?>
                </span>
                <?= htmlspecialchars($flash['msg']) ?>
            </div>
        <?php endif; ?>

        <div style="margin-bottom:22px;">
            <h1 style="font-size:22px; font-weight:700;">Profil &amp; Pengaturan</h1>
            <p style="font-size:13px; color:var(--text-muted); margin-top:3px;">Kelola informasi dan keamanan akun Anda.
            </p>
        </div>

        <div class="profil-layout">

            <!-- Identity Card -->
            <div class="id-card">
                <?php
                $foto = $user['foto_profil'] ?? null;
                $hasPhoto = $foto && file_exists(dirname(__DIR__) . '/uploads/avatars/' . $foto);
                ?>
                <div class="id-avatar" style="<?= $hasPhoto ? 'background:none; padding:0;' : '' ?>">
                    <?php if ($hasPhoto): ?>
                        <img src="../uploads/avatars/<?= htmlspecialchars($foto) ?>"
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
                    <input type="hidden" name="hapus_foto" id="pgs_hapus_foto" value="0">
                    <label for="pgs_foto_input" style="display:inline-flex; align-items:center; gap:5px; margin-top:10px; padding:6px 14px;
                               background:rgba(20,184,166,0.1); border:1px solid rgba(20,184,166,0.25);
                               border-radius:20px; color:var(--primary-light); font-size:12px; font-weight:600;
                               cursor:pointer; transition:all .2s;"
                        onmouseover="this.style.background='rgba(20,184,166,0.2)'"
                        onmouseout="this.style.background='rgba(20,184,166,0.1)'">
                        <span class="material-icons-outlined" style="font-size:14px;">photo_camera</span>
                        <?= $hasPhoto ? 'Ganti Foto' : 'Upload Foto' ?>
                    </label>
                    <input type="file" id="pgs_foto_input" name="foto_profil" accept="image/*" style="display:none;"
                        onchange="this.form.submit()">
                    <?php if ($hasPhoto): ?>
                        <button type="submit"
                            onclick="document.getElementById('pgs_hapus_foto').value='1'; return confirm('Hapus foto profil?');"
                            style="display:inline-flex; align-items:center; gap:4px; margin-left:6px; padding:6px 10px;
                                   background:rgba(239,68,68,0.08); border:1px solid rgba(239,68,68,0.2);
                                   border-radius:20px; color:#ef4444; font-size:11px; cursor:pointer;">
                            <span class="material-icons-outlined" style="font-size:13px;">delete</span>
                        </button>
                    <?php endif; ?>
                </form>

                <div class="id-name">
                    <?= htmlspecialchars($user['nama']) ?>
                </div>
                <div class="id-username">@
                    <?= htmlspecialchars($user['username']) ?>
                </div>
                <div class="id-badge">
                    <span class="material-icons-outlined" style="font-size:13px;">badge</span>
                    Petugas
                </div>

                <div class="id-sep"></div>

                <div style="width:100%;">
                    <div class="id-meta-row">
                        <span class="material-icons-outlined">email</span>
                        <div>
                            <span class="id-meta-lbl">Email</span>
                            <span class="id-meta-val">
                                <?= htmlspecialchars($user['email']) ?>
                            </span>
                        </div>
                    </div>
                    <div class="id-meta-row">
                        <span class="material-icons-outlined">badge</span>
                        <div>
                            <span class="id-meta-lbl">Status</span>
                            <span class="id-meta-val" style="color:#4ade80;">
                                <?= ucfirst($user['status']) ?>
                            </span>
                        </div>
                    </div>
                    <div class="id-meta-row">
                        <span class="material-icons-outlined">calendar_today</span>
                        <div>
                            <span class="id-meta-lbl">Bergabung</span>
                            <span class="id-meta-val">
                                <?= date('d F Y', strtotime($user['created_at'])) ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right: Settings -->
            <div>
                <div class="ptabs">
                    <button class="ptab active" onclick="switchTab('profil', this)">
                        <span class="material-icons-outlined">person</span> Edit Profil
                    </button>
                    <button class="ptab" onclick="switchTab('password', this)">
                        <span class="material-icons-outlined">lock</span> Ganti Password
                    </button>
                </div>

                <!-- Tab: Edit Profil -->
                <div class="ptab-panel active" id="panel-profil">
                    <div class="pcard">
                        <div class="pcard-head">
                            <span class="material-icons-outlined">manage_accounts</span>
                            <div>
                                <h3>Informasi Pribadi</h3>
                                <p>Perbarui nama dan email akun Anda.</p>
                            </div>
                        </div>
                        <div class="pcard-body">
                            <form method="POST">
                                <input type="hidden" name="action" value="update_profil">
                                <div class="fgrid">
                                    <div class="fgroup full">
                                        <label class="flabel">Nama Lengkap</label>
                                        <input type="text" name="nama" class="finput"
                                            value="<?= htmlspecialchars($user['nama']) ?>" required>
                                    </div>
                                    <div class="fgroup">
                                        <label class="flabel">Username</label>
                                        <input type="text" class="finput"
                                            value="<?= htmlspecialchars($user['username']) ?>" disabled>
                                        <span class="fhint">Username tidak bisa diubah.</span>
                                    </div>
                                    <div class="fgroup">
                                        <label class="flabel">Email</label>
                                        <input type="email" name="email" class="finput"
                                            value="<?= htmlspecialchars($user['email']) ?>" required>
                                    </div>
                                    <div class="fgroup">
                                        <label class="flabel">Role</label>
                                        <input type="text" class="finput" value="Petugas" disabled>
                                    </div>
                                </div>
                                <div class="f-actions">
                                    <a href="dashboard.php" class="btn-ghost">Batal</a>
                                    <button type="submit" class="btn-prim">
                                        <span class="material-icons-outlined">save</span> Simpan
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Tab: Ganti Password -->
                <div class="ptab-panel" id="panel-password">
                    <div class="pcard">
                        <div class="pcard-head">
                            <span class="material-icons-outlined">security</span>
                            <div>
                                <h3>Keamanan Akun</h3>
                                <p>Gunakan password yang kuat dan unik.</p>
                            </div>
                        </div>
                        <div class="pcard-body">
                            <form method="POST" style="max-width:480px;">
                                <input type="hidden" name="action" value="ganti_password">
                                <div style="display:flex; flex-direction:column; gap:16px;">
                                    <div class="fgroup">
                                        <label class="flabel">Password Saat Ini</label>
                                        <div class="pw-wrap">
                                            <input type="password" name="current_password" id="pw-cur" class="finput"
                                                required>
                                            <button type="button" class="pw-toggle" onclick="togglePw('pw-cur',this)">
                                                <span class="material-icons-outlined"
                                                    style="font-size:18px;">visibility</span>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="fgroup">
                                        <label class="flabel">Password Baru</label>
                                        <div class="pw-wrap">
                                            <input type="password" name="new_password" id="pw-new" class="finput"
                                                required minlength="6" oninput="checkStr(this.value)">
                                            <button type="button" class="pw-toggle" onclick="togglePw('pw-new',this)">
                                                <span class="material-icons-outlined"
                                                    style="font-size:18px;">visibility</span>
                                            </button>
                                        </div>
                                        <div class="str-bar">
                                            <div class="str-fill" id="str-fill"></div>
                                        </div>
                                        <span class="str-lbl" id="str-lbl">Minimal 6 karakter</span>
                                    </div>
                                    <div class="fgroup">
                                        <label class="flabel">Konfirmasi Password Baru</label>
                                        <div class="pw-wrap">
                                            <input type="password" name="confirm_password" id="pw-confirm"
                                                class="finput" required oninput="checkMatch()">
                                            <button type="button" class="pw-toggle"
                                                onclick="togglePw('pw-confirm',this)">
                                                <span class="material-icons-outlined"
                                                    style="font-size:18px;">visibility</span>
                                            </button>
                                        </div>
                                        <span id="match-hint" style="font-size:11px; min-height:16px;"></span>
                                    </div>
                                </div>
                                <div class="f-actions">
                                    <button type="reset" class="btn-ghost">Reset</button>
                                    <button type="submit" class="btn-prim">
                                        <span class="material-icons-outlined">lock_reset</span> Ubah Password
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function switchTab(name, btn) {
            document.querySelectorAll('.ptab-panel').forEach(p => p.classList.remove('active'));
            document.querySelectorAll('.ptab').forEach(b => b.classList.remove('active'));
            document.getElementById('panel-' + name).classList.add('active');
            btn.classList.add('active');
        }

        function togglePw(id, btn) {
            const el = document.getElementById(id);
            const ic = btn.querySelector('.material-icons-outlined');
            if (el.type === 'password') { el.type = 'text'; ic.textContent = 'visibility_off'; }
            else { el.type = 'password'; ic.textContent = 'visibility'; }
        }

        function checkStr(v) {
            const fill = document.getElementById('str-fill');
            const lbl = document.getElementById('str-lbl');
            let score = 0;
            if (v.length >= 6) score++;
            if (v.length >= 10) score++;
            if (/[A-Z]/.test(v)) score++;
            if (/[0-9]/.test(v)) score++;
            if (/[^A-Za-z0-9]/.test(v)) score++;
            const w = ['0%', '20%', '40%', '60%', '80%', '100%'][score];
            const c = ['#ef4444', '#f97316', '#eab308', '#84cc16', '#22c55e'][score - 1] || '#ef4444';
            const t = ['', 'Sangat Lemah', 'Lemah', 'Cukup', 'Kuat', 'Sangat Kuat'][score] || '';
            fill.style.width = w; fill.style.background = c; lbl.textContent = t || 'Minimal 6 karakter';
        }

        function checkMatch() {
            const nw = document.getElementById('pw-new').value;
            const cf = document.getElementById('pw-confirm').value;
            const hint = document.getElementById('match-hint');
            if (!cf) { hint.textContent = ''; return; }
            hint.textContent = (nw === cf) ? '✓ Password cocok' : '✗ Password tidak cocok';
            hint.style.color = (nw === cf) ? '#4ade80' : '#f87171';
        }
    </script>
</body>

</html>
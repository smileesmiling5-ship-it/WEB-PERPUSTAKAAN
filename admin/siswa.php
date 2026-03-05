<?php
/**
 * Kelola Siswa
 * Sistem Informasi Perpustakaan Digital MAN Kapuas (Admin Panel)
 */

require_once '../config.php';
checkRole('admin');

$pageTitle = 'Kelola Siswa';

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$csrfToken = $_SESSION['csrf_token'];

// ---------------------------------------------------------
// Setujui (Approve) Siswa Pending via GET
// ---------------------------------------------------------
if (isset($_GET['do']) && $_GET['do'] === 'approve') {
    $approveId = (int) ($_GET['id'] ?? 0);
    $tokenGet = $_GET['token'] ?? '';

    if ($approveId > 0 && hash_equals($csrfToken, $tokenGet)) {
        if ($conn->query("UPDATE users SET status = 'aktif' WHERE id = $approveId AND role = 'siswa'")) {
            $_SESSION['flash_msg'] = 'Pendaftaran akun siswa berhasil disetujui (Aktif)!';
            $_SESSION['flash_type'] = 'success';
        } else {
            $_SESSION['flash_msg'] = 'Gagal menyetujui siswa! Error: ' . $conn->error;
            $_SESSION['flash_type'] = 'danger';
        }
    } else {
        $_SESSION['flash_msg'] = 'Permintaan tidak valid atau token salah!';
        $_SESSION['flash_type'] = 'danger';
    }
    header("Location: siswa.php");
    exit();
}

// ---------------------------------------------------------
// Hapus Siswa via GET
// ---------------------------------------------------------
if (isset($_GET['do']) && $_GET['do'] === 'hapus') {
    $hapusId = (int) ($_GET['id'] ?? 0);
    $tokenGet = $_GET['token'] ?? '';

    if ($hapusId > 0 && hash_equals($csrfToken, $tokenGet)) {
        // Cek peminjaman aktif
        $cekPinjam = $conn->query("SELECT id FROM peminjaman WHERE user_id = $hapusId AND status = 'dipinjam' LIMIT 1");
        if ($cekPinjam && $cekPinjam->num_rows > 0) {
            $_SESSION['flash_msg'] = 'Gagal menghapus! Siswa ini masih memiliki peminjaman aktif.';
            $_SESSION['flash_type'] = 'danger';
        } else {
            // Hapus riwayat peminjaman dulu
            $conn->query("DELETE FROM peminjaman WHERE user_id = $hapusId");
            // Hapus siswa
            if ($conn->query("DELETE FROM users WHERE id = $hapusId AND role = 'siswa'")) {
                $_SESSION['flash_msg'] = 'Siswa berhasil dihapus!';
                $_SESSION['flash_type'] = 'success';
            } else {
                $_SESSION['flash_msg'] = 'Gagal menghapus siswa! Error: ' . $conn->error;
                $_SESSION['flash_type'] = 'danger';
            }
        }
    } else {
        $_SESSION['flash_msg'] = 'Permintaan tidak valid!';
        $_SESSION['flash_type'] = 'danger';
    }
    header("Location: siswa.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $action = $_POST['action'];

        if ($action === 'add') {
            $nama = trim($_POST['nama']);
            $username = trim($_POST['username']);
            $email = trim($_POST['email']);
            $passwordRaw = trim($_POST['password']);
            $status = $_POST['status'] ?? 'aktif';

            // Cek username / email ganda
            $stmtCek = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
            $stmtCek->bind_param("ss", $username, $email);
            $stmtCek->execute();
            if ($stmtCek->get_result()->num_rows > 0) {
                $_SESSION['flash_msg'] = 'Username atau Email sudah terdaftar!';
                $_SESSION['flash_type'] = 'danger';
            } else {
                $passwordObj = password_hash($passwordRaw, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO users (nama, username, email, password, role, status) VALUES (?, ?, ?, ?, 'siswa', ?)");
                $stmt->bind_param("sssss", $nama, $username, $email, $passwordObj, $status);

                if ($stmt->execute()) {
                    $_SESSION['flash_msg'] = 'Siswa baru berhasil ditambahkan!';
                    $_SESSION['flash_type'] = 'success';
                } else {
                    $_SESSION['flash_msg'] = 'Gagal menambahkan data siswa!';
                    $_SESSION['flash_type'] = 'danger';
                }
            }
            header("Location: siswa.php");
            exit();

        } elseif ($action === 'edit') {
            $id = (int) $_POST['id'];
            $nama = trim($_POST['nama']);
            $username = trim($_POST['username']);
            $email = trim($_POST['email']);
            $passwordRaw = trim($_POST['password']); // Opsional
            $status = $_POST['status'] ?? 'aktif';

            // Cek duplikasi (kecuali punya sendiri)
            $stmtCek = $conn->prepare("SELECT id FROM users WHERE (username = ? OR email = ?) AND id != ?");
            $stmtCek->bind_param("ssi", $username, $email, $id);
            $stmtCek->execute();

            if ($stmtCek->get_result()->num_rows > 0) {
                $_SESSION['flash_msg'] = 'Username atau Email sudah dipakai pengguna lain!';
                $_SESSION['flash_type'] = 'danger';
            } else {
                if (!empty($passwordRaw)) {
                    // Update dengan password baru
                    $passwordObj = password_hash($passwordRaw, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE users SET nama=?, username=?, email=?, password=?, status=? WHERE id=? AND role='siswa'");
                    $stmt->bind_param("sssssi", $nama, $username, $email, $passwordObj, $status, $id);
                } else {
                    // Update tanpa mengubah password
                    $stmt = $conn->prepare("UPDATE users SET nama=?, username=?, email=?, status=? WHERE id=? AND role='siswa'");
                    $stmt->bind_param("ssssi", $nama, $username, $email, $status, $id);
                }

                if ($stmt->execute()) {
                    $_SESSION['flash_msg'] = 'Data siswa berhasil diperbarui!';
                    $_SESSION['flash_type'] = 'success';
                } else {
                    $_SESSION['flash_msg'] = 'Gagal memperbarui data!';
                    $_SESSION['flash_type'] = 'danger';
                }
            }
            header("Location: siswa.php");
            exit();

        } elseif ($action === 'import_excel') {
            // Terima data JSON dari request frontend
            $jsonData = $_POST['excel_data'] ?? '[]';
            $rows = json_decode($jsonData, true);

            if (!is_array($rows) || empty($rows)) {
                $_SESSION['flash_msg'] = 'Data kosong atau format Excel tidak valid.';
                $_SESSION['flash_type'] = 'danger';
            } else {
                $sukses = 0;
                $gagal = 0;

                // Siapkan statement cek duplikat & eksekusi insert
                $stmtCek = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
                $stmtInsert = $conn->prepare("INSERT INTO users (nama, username, email, password, role, status) VALUES (?, ?, ?, ?, 'siswa', 'aktif')");

                foreach ($rows as $r) {
                    $rnama = trim($r['Nama'] ?? '');
                    $ruser = trim($r['Username'] ?? '');
                    $remail = trim($r['Email'] ?? '');
                    $rpass = trim($r['Password'] ?? '');

                    if (empty($rnama) || empty($ruser) || empty($rpass)) {
                        $gagal++;
                        continue;
                    }

                    // Cek duplikasi
                    $stmtCek->bind_param("ss", $ruser, $remail);
                    $stmtCek->execute();
                    if ($stmtCek->get_result()->num_rows > 0) {
                        $gagal++; // Lewati duplikat
                        continue;
                    }

                    // Insert array valid
                    $hash = password_hash($rpass, PASSWORD_DEFAULT);
                    $stmtInsert->bind_param("ssss", $rnama, $ruser, $remail, $hash);
                    if ($stmtInsert->execute()) {
                        $sukses++;
                    } else {
                        $gagal++;
                    }
                }

                if ($sukses > 0) {
                    $_SESSION['flash_msg'] = "Berhasil mengimpor $sukses data siswa! " . ($gagal > 0 ? "($gagal data gagal/duplikat disaikan)" : "");
                    $_SESSION['flash_type'] = 'success';
                } else {
                    $_SESSION['flash_msg'] = "Gagal mengimpor. Semua $gagal data duplikat atau tidak valid.";
                    $_SESSION['flash_type'] = 'warning';
                }
            }
            header("Location: siswa.php");
            exit();
        }
    }
}

// ---------------------------------------------------------
// Ambil Data Siswa (Pending di atas)
// ---------------------------------------------------------
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$statusFilter = isset($_GET['status']) ? trim($_GET['status']) : '';
$query = "SELECT * FROM users WHERE role = 'siswa'";

if (!empty($search)) {
    $searchTerm = "%$search%";
    $query .= " AND (nama LIKE ? OR username LIKE ? OR email LIKE ?)";
    if (!empty($statusFilter) && in_array($statusFilter, ['aktif', 'nonaktif', 'pending'])) {
        $query .= " AND status = '$statusFilter'";
    }
    $stmt = $conn->prepare($query . " ORDER BY CASE WHEN status = 'pending' THEN 1 ELSE 2 END, created_at DESC");
    $stmt->bind_param("sss", $searchTerm, $searchTerm, $searchTerm);
    $stmt->execute();
    $dataSiswa = $stmt->get_result();
} else {
    if (!empty($statusFilter) && in_array($statusFilter, ['aktif', 'nonaktif', 'pending'])) {
        $query .= " AND status = '$statusFilter'";
    }
    $query .= " ORDER BY CASE WHEN status = 'pending' THEN 1 ELSE 2 END, created_at DESC";
    $dataSiswa = $conn->query($query);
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

        .search-form {
            display: flex;
            gap: 12px;
            width: 100%;
            max-width: 400px;
        }

        .search-input {
            flex: 1;
            padding: 10px 16px;
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-sm);
            color: var(--text-primary);
            outline: none;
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
            transition: all 0.3s;
            font-family: 'Inter', sans-serif;
            text-decoration: none;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: white;
        }

        .btn-primary:hover {
            box-shadow: 0 4px 15px rgba(20, 184, 166, 0.3);
            transform: translateY(-1px);
        }

        .btn-danger {
            background: rgba(239, 68, 68, 0.1);
            color: #ef4444;
            border: 1px solid rgba(239, 68, 68, 0.2);
            padding: 6px 12px;
        }

        .btn-danger:hover {
            background: rgba(239, 68, 68, 0.2);
        }

        .btn-success {
            background: rgba(34, 197, 94, 0.1);
            color: #22c55e;
            border: 1px solid rgba(34, 197, 94, 0.2);
            padding: 6px 12px;
        }

        .btn-success:hover {
            background: rgba(34, 197, 94, 0.2);
        }

        .btn-warning {
            background: rgba(245, 158, 11, 0.1);
            color: #f59e0b;
            border: 1px solid rgba(245, 158, 11, 0.2);
            padding: 6px 12px;
        }

        .btn-warning:hover {
            background: rgba(245, 158, 11, 0.2);
        }

        .actions {
            display: flex;
            gap: 6px;
        }

        /* Modal Styles */
        .modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.7);
            backdrop-filter: blur(5px);
            z-index: 1000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal-overlay.active {
            display: flex;
        }

        .modal-content {
            background: var(--bg-dark);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius);
            width: 100%;
            max-width: 500px;
            max-height: 90vh;
            overflow-y: auto;
        }

        .modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid var(--glass-border);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-title {
            font-size: 18px;
            font-weight: 600;
        }

        .modal-close {
            background: transparent;
            border: none;
            color: var(--text-muted);
            cursor: pointer;
            font-size: 20px;
        }

        .modal-body {
            padding: 24px;
        }

        .form-group {
            margin-bottom: 16px;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            font-size: 13px;
            color: var(--text-secondary);
        }

        .form-control {
            width: 100%;
            padding: 10px 14px;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-sm);
            color: white;
        }

        .form-control:focus {
            border-color: var(--primary-light);
            outline: none;
        }

        /* Style for select options to match dark theme */
        select.form-control option {
            background-color: var(--bg-dark);
            color: var(--text-primary);
        }

        .flash-msg {
            padding: 12px 16px;
            border-radius: var(--radius-sm);
            margin-bottom: 20px;
            font-size: 13px;
        }

        .flash-success {
            background: rgba(34, 197, 94, 0.1);
            color: #4ade80;
            border: 1px solid rgba(34, 197, 94, 0.2);
        }

        .flash-danger {
            background: rgba(239, 68, 68, 0.1);
            color: #ef4444;
            border: 1px solid rgba(239, 68, 68, 0.2);
        }

        /* Member Card Modal UI */
        #printCardModal .modal-content {
            max-width: 550px;
        }

        .member-card {
            width: 460px;
            height: 290px;
            background: linear-gradient(135deg, #0e3b23 0%, #041a0e 100%);
            border-radius: 16px;
            padding: 20px 24px;
            box-sizing: border-box;
            position: relative;
            overflow: hidden;
            color: white;
            font-family: 'Poppins', sans-serif;
            box-shadow: 0 0 0 2px #d4af37, 0 10px 30px rgba(0,0,0,0.5);
            margin: 0 auto;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .member-card::after {
            content: '';
            position: absolute;
            top: 6px;
            left: 6px;
            right: 6px;
            bottom: 6px;
            border: 1px solid rgba(212, 175, 55, 0.4);
            border-radius: 12px;
            pointer-events: none;
            z-index: 3;
        }

        .mc-pattern {
            position: absolute;
            top: 0; left: 0; right: 0; bottom: 0;
            opacity: 0.1;
            background-image: radial-gradient(#d4af37 1.5px, transparent 1.5px);
            background-size: 18px 18px;
            z-index: 1;
            pointer-events: none;
        }

        .mc-swoosh {
            position: absolute;
            top: 55%;
            left: -20%;
            width: 140%;
            height: 50px;
            border-top: 1px dotted rgba(212, 175, 55, 0.5);
            border-bottom: 1px dotted rgba(212, 175, 55, 0.5);
            transform: rotate(-10deg);
            z-index: 1;
            pointer-events: none;
        }

        .mc-header {
            display: flex;
            align-items: center;
            gap: 16px;
            border-bottom: 1px solid rgba(212, 175, 55, 0.5);
            padding-bottom: 10px;
            margin-bottom: 16px;
            position: relative;
            z-index: 2;
        }

        .mc-logo-wrapper {
            width: 48px;
            height: 48px;
            background: linear-gradient(135deg, #fcf6ba, #b38728);
            padding: 2px;
            border-radius: 10px; 
            box-shadow: 0 2px 6px rgba(0,0,0,0.5);
            flex-shrink: 0;
        }

        .mc-logo {
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: 8px;
            background: #ffffff; 
        }

        .mc-header-text h2 {
            font-size: 14px;
            font-weight: 700;
            margin: 0;
            background: linear-gradient(to right, #fcf6ba, #d4af37);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            letter-spacing: 0.5px;
        }

        .mc-header-text p {
            font-size: 10px;
            margin: 2px 0 0 0;
            color: #a8d5ba;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .mc-body {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            position: relative;
            z-index: 2;
        }

        .mc-photo-section {
            width: 85px;
            flex-shrink: 0;
        }

        .mc-photo-frame {
            width: 100%;
            height: 110px;
            padding: 3px;
            background: linear-gradient(to bottom, #fcf6ba, #b38728);
            border-radius: 40px 40px 8px 8px; 
            box-shadow: 0 4px 10px rgba(0,0,0,0.5);
        }

        .mc-photo-frame img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 37px 37px 5px 5px;
        }

        .mc-details {
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
            min-width: 0; 
        }

        .mc-name {
            font-size: 14px;
            font-weight: 800;
            margin: 0 0 6px 0;
            color: #fcf6ba;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.8);
            line-height: 1.3;
            text-transform: uppercase;
            white-space: nowrap;
            overflow: visible; /* Prevent clipping */
        }

        .mc-nis {
            font-size: 11px;
            color: #e2f0e8;
            margin: 0 0 10px 0;
            letter-spacing: 0.5px;
        }

        .mc-badge {
            display: inline-block;
            align-self: flex-start;
            background: linear-gradient(to bottom, #118a4d, #094726);
            color: white;
            font-size: 10px;
            font-weight: 700;
            padding: 4px 14px;
            border-radius: 12px;
            border: 1px solid #23b56c;
            box-shadow: 0 2px 6px rgba(0,0,0,0.4);
            letter-spacing: 1px;
        }

        .mc-qr-section {
            width: 85px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .mc-qr-frame {
            width: 80px;
            height: 80px;
            padding: 4px;
            background: linear-gradient(135deg, #fcf6ba, #b38728, #fcf6ba);
            border-radius: 10px;
            box-shadow: 0 0 12px rgba(252, 246, 186, 0.4), inset 0 2px 5px rgba(0,0,0,0.5);
        }

        .mc-qr-wrapper {
            width: 100%;
            height: 100%;
            background: white;
            border-radius: 6px;
            display: block; 
            padding: 4px;
            box-sizing: border-box;
            position: relative;
        }

        .mc-qr-wrapper canvas, .mc-qr-wrapper img {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: calc(100% - 8px) !important;
            height: calc(100% - 8px) !important;
            object-fit: contain;
        }

        .mc-footer {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            position: absolute;
            bottom: 16px;
            left: 24px;
            right: 24px;
            z-index: 2;
            font-size: 11px;
            color: #a8d5ba;
            letter-spacing: 0.5px;
        }

        /* Print Specific Styles */
        @media print {
            body * {
                visibility: hidden;
            }
            #printCardModal, #printCardModal .member-card, #printCardModal .member-card * {
                visibility: visible;
            }
            #printCardModal {
                position: absolute;
                left: 0;
                top: 0;
                width: 100vw;
                height: 100vh;
                margin: 0;
                padding: 0;
                display: flex;
                align-items: center;
                justify-content: center;
                background: white !important;
            }
            .member-card {
                margin: 0;
                transform: scale(0.702); 
                transform-origin: center center;
            }
            .modal-close, .modal-footer-actions {
                display: none !important;
            }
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
            <div class="topbar-logo"><img src="../assets/images/logo.png" alt="Logo MAN Kapuas"
                    style="width:100%;height:100%;object-fit:contain;border-radius:50%;"></div>
            <div class="topbar-title">Perpustakaan <span>Digital</span></div>
        </div>
        <div class="topbar-right">
            <a href="dashboard.php" class="btn-logout"
                style="background:transparent; border:1px solid var(--glass-border); color:var(--text-primary);">
                <span class="material-icons-outlined" style="font-size:18px;">dashboard</span> Dashboard
            </a>
            <a href="../logout.php" class="btn-logout">
                <span class="material-icons-outlined" style="font-size:18px;">logout</span> Keluar
            </a>
        </div>
    </nav>

    <div class="dashboard-content">
        <?php if (isset($_SESSION['flash_msg'])): ?>
            <div class="flash-msg flash-<?= $_SESSION['flash_type'] ?>">
                <?= $_SESSION['flash_msg'] ?>
            </div>
            <?php unset($_SESSION['flash_msg']);
            unset($_SESSION['flash_type']); ?>
        <?php endif; ?>

        <div class="page-header">
            <div>
                <h1 style="font-size: 24px; font-weight: 700;">Kelola Siswa</h1>
                <p style="color: var(--text-muted); font-size: 14px;">Manajemen data pengguna (siswa).</p>
            </div>
            <div style="display: flex; gap: 10px;">
                <a href="export_siswa.php" class="btn"
                    style="background: rgba(34, 197, 94, 0.1); color: #22c55e; border: 1px solid rgba(34, 197, 94, 0.2);">
                    <span class="material-icons-outlined">file_download</span> Export ke Excel
                </a>
                <button class="btn btn-warning" onclick="openModal('importModal')">
                    <span class="material-icons-outlined">upload_file</span> Import dari Excel
                </button>
                <button class="btn btn-primary" onclick="openModal('addModal')">
                    <span class="material-icons-outlined">person_add</span> Tambah Siswa Baru
                </button>
            </div>
        </div>

        <div class="section-card" style="padding: 24px;">
            <form method="GET" class="search-form" id="filterForm" style="margin-bottom: 20px; flex-wrap: wrap;">
                <input type="text" name="search" class="search-input" placeholder="Cari nama, username..."
                    value="<?= htmlspecialchars($search) ?>">
                <select name="status" class="form-control" style="width:auto;"
                    onchange="document.getElementById('filterForm').submit()">
                    <option value="">Semua Status</option>
                    <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Menunggu Validasi</option>
                    <option value="aktif" <?= $statusFilter === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                    <option value="nonaktif" <?= $statusFilter === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                </select>
                <button type="submit" class="btn btn-primary" style="padding: 10px;">
                    <span class="material-icons-outlined">search</span>
                </button>
                <?php if (!empty($search) || !empty($statusFilter)): ?>
                    <a href="siswa.php" class="btn" style="background: var(--glass); color: white;">Reset</a>
                <?php endif; ?>
            </form>

            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Nama Siswa</th>
                            <th>Username</th>
                            <th>Status Akun</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $exportData = []; ?>
                        <?php if ($dataSiswa->num_rows > 0): ?>
                            <?php while ($row = $dataSiswa->fetch_assoc()):
                                $exportData[] = [
                                    "Nama" => $row['nama'],
                                    "Username" => $row['username'],
                                    "Email" => $row['email'],
                                    "Status" => ucfirst($row['status'])
                                ];
                                ?>
                                <tr>
                                    <td>
                                        <div style="font-weight: 500; color: var(--text-primary);">
                                            <?= htmlspecialchars($row['nama']) ?>
                                        </div>
                                        <div style="font-size: 11px; color: var(--text-muted);">
                                            <?= htmlspecialchars($row['email']) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($row['username']) ?>
                                    </td>
                                    <td>
                                        <?php if ($row['status'] === 'pending'): ?>
                                            <span class="status-badge terlambat"
                                                style="background:rgba(245, 158, 11, 0.1); color:#f59e0b;">Pending (Menunggu)</span>
                                        <?php elseif ($row['status'] === 'aktif'): ?>
                                            <span class="status-badge dikembalikan">Aktif</span>
                                        <?php else: ?>
                                            <span class="status-badge terlambat">Nonaktif</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="actions">
                                            <?php if ($row['status'] === 'pending'): ?>
                                                <a href="siswa.php?do=approve&id=<?= $row['id'] ?>&token=<?= $csrfToken ?>"
                                                    class="btn btn-success" title="Setujui Siswa">
                                                    <span class="material-icons-outlined"
                                                        style="font-size:14px;">check_circle</span>
                                                </a>
                                            <?php endif; ?>

                                            <?php if ($row['status'] === 'aktif'): ?>
                                                <button class="btn"
                                                    style="background: rgba(59, 130, 246, 0.1); color: #3b82f6; border: 1px solid rgba(59, 130, 246, 0.2); padding: 6px 12px;"
                                                    onclick='openPrintCardModal(<?= json_encode($row, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                                    title="Cetak Kartu Anggota">
                                                    <span class="material-icons-outlined" style="font-size:14px;">badge</span>
                                                </button>
                                            <?php endif; ?>

                                            <button class="btn btn-warning"
                                                onclick='openEditModal(<?= json_encode($row, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                                title="Edit Siswa">
                                                <span class="material-icons-outlined" style="font-size:14px;">edit</span>
                                            </button>
                                            <a href="#"
                                                class="btn btn-danger js-delete-siswa"
                                                data-delete-url="siswa.php?do=hapus&id=<?= $row['id'] ?>&token=<?= $csrfToken ?>"
                                                data-item-title="<?= htmlspecialchars($row['nama'], ENT_QUOTES, 'UTF-8') ?>">
                                                <span class="material-icons-outlined" style="font-size:14px;">delete</span>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" style="text-align: center; padding: 32px; color: var(--text-muted);">Tidak
                                    ada data siswa.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Siswa -->
    <div class="modal-overlay" id="addModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Tambah Siswa Baru</h3>
                <button class="modal-close" onclick="closeModal('addModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" action="siswa.php">
                    <input type="hidden" name="action" value="add">
                    <div class="form-group">
                        <label class="form-label">Nama Lengkap *</label>
                        <input type="text" name="nama" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Username *</label>
                        <input type="text" name="username" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email *</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Password *</label>
                        <input type="password" name="password" class="form-control" required minlength="6">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-control">
                            <option value="aktif">Aktif</option>
                            <option value="nonaktif">Nonaktif</option>
                        </select>
                    </div>
                    <div style="display:flex; justify-content:flex-end; gap:12px; margin-top: 24px;">
                        <button type="button" class="btn" style="background:var(--glass); color:white;"
                            onclick="closeModal('addModal')">Batal</button>
                        <button type="submit" class="btn btn-primary">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Edit Siswa -->
    <div class="modal-overlay" id="editModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Edit Data Siswa</h3>
                <button class="modal-close" onclick="closeModal('editModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" action="siswa.php">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" id="edit_id">

                    <div class="form-group">
                        <label class="form-label">Nama Lengkap *</label>
                        <input type="text" name="nama" id="edit_nama" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Username *</label>
                        <input type="text" name="username" id="edit_username" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email *</label>
                        <input type="email" name="email" id="edit_email" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Password Baru</label>
                        <input type="password" name="password" class="form-control"
                            placeholder="Kosongkan jika tidak ingin diubah">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Status</label>
                        <select name="status" id="edit_status" class="form-control">
                            <option value="pending">Pending (Menunggu Validasi)</option>
                            <option value="aktif">Aktif</option>
                            <option value="nonaktif">Nonaktif</option>
                        </select>
                    </div>
                    <div style="display:flex; justify-content:flex-end; gap:12px; margin-top: 24px;">
                        <button type="button" class="btn" style="background:var(--glass); color:white;"
                            onclick="closeModal('editModal')">Batal</button>
                        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Import Excel -->
    <div class="modal-overlay" id="importModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Import Data Siswa (Excel)</h3>
                <button class="modal-close" onclick="closeModal('importModal')">&times;</button>
            </div>
            <div class="modal-body">
                <p style="color:var(--text-muted); font-size:14px; margin-bottom:15px;">
                    Unggah file Excel (.xlsx atau .xls). Baris pertama harus berisi header: <strong>Nama</strong>,
                    <strong>Username</strong>, <strong>Email</strong>, dan <strong>Password</strong>.
                    <br>
                    <a href="../assets/templates/Template_Import_Siswa.xlsx" download="Template_Import_Siswa.xlsx"
                        style="display:inline-flex; align-items:center; gap:6px; background:rgba(20,184,166,0.1); border:1px solid rgba(20,184,166,0.3); color:var(--primary-light); font-weight:600; margin-top:10px; padding:7px 14px; border-radius:8px; text-decoration:none; font-size:13px;">
                        <span class="material-icons-outlined" style="font-size:16px;">file_download</span> Unduh Format
                        Template Excel (.xlsx)
                    </a>
                </p>
                <!-- Form untuk submit rahasia ke PHP -->
                <form id="formImport" method="POST" action="siswa.php">
                    <input type="hidden" name="action" value="import_excel">
                    <input type="hidden" name="excel_data" id="excelDataInput">

                    <div class="form-group">
                        <label class="form-label">Pilih File Excel</label>
                        <input type="file" id="fileExcel" class="form-control" accept=".xlsx, .xls, .csv" required>
                    </div>

                    <div class="form-actions">
                        <button type="button" class="btn" style="background:var(--glass); color:var(--text-primary);"
                            onclick="closeModal('importModal')">Batal</button>
                        <button type="button" class="btn btn-primary" id="btnProsesImport" onclick="prosesExcel()">
                            <span class="material-icons-outlined">publish</span> Proses & Import
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="deleteConfirmModal">
        <div class="modal-content" style="max-width:460px;">
            <div class="modal-header">
                <h3 class="modal-title">Konfirmasi Hapus Siswa</h3>
                <button class="modal-close" onclick="closeModal('deleteConfirmModal')">&times;</button>
            </div>
            <div class="modal-body" style="display:flex; flex-direction:column; gap:12px;">
                <p style="margin:0; color:var(--text-secondary); line-height:1.6;">
                    Siswa <strong id="deleteItemTitle" style="color:#fca5a5;"></strong> akan dihapus permanen.
                    Riwayat peminjaman terkait juga ikut terhapus.
                </p>
                <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:4px;">
                    <button type="button" class="btn" style="background:var(--glass); color:white;"
                        onclick="closeModal('deleteConfirmModal')">Batal</button>
                    <a id="confirmDeleteBtn" href="#" class="btn btn-danger">Ya, Hapus</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Cetak Kartu Anggota -->
    <div class="modal-overlay" id="printCardModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Kartu Anggota Digital</h3>
                <button class="modal-close" onclick="closeModal('printCardModal')">&times;</button>
            </div>
            <div class="modal-body">
                <div class="member-card" id="printableCard">
                    <div class="mc-pattern"></div>
                    <div class="mc-swoosh"></div>
                    
                    <div class="mc-header">
                        <div class="mc-logo-wrapper">
                            <img src="../assets/images/logo.png" alt="Logo" class="mc-logo">
                        </div>
                        <div class="mc-header-text">
                            <h2>KARTU ANGGOTA PERPUSTAKAAN DIGITAL</h2>
                            <p>MADRASAH TSANAWIYAH</p>
                        </div>
                    </div>
                    
                    <div class="mc-body">
                        <div class="mc-photo-section">
                            <div class="mc-photo-frame">
                                <img id="card_foto" src="../assets/images/default-avatar.png" alt="Foto Profil">
                            </div>
                        </div>
                        
                        <div class="mc-details">
                            <h3 id="card_nama" class="mc-name">-</h3>
                            <p id="card_username" class="mc-nis">-</p>
                            <div class="mc-badge">AKTIF</div>
                        </div>
                        
                        <div class="mc-qr-section">
                            <div class="mc-qr-frame">
                                <div id="qrcode_container" class="mc-qr-wrapper"></div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mc-footer">
                        <div class="mc-footer-left">Berlaku: Selamanya</div>
                        <div class="mc-footer-right">No. Kartu: <span id="card_no">000000</span></div>
                    </div>
                </div>

                <div class="modal-footer-actions"
                    style="display:flex; justify-content:flex-end; gap:12px; margin-top: 24px;">
                    <button type="button" class="btn" style="background:var(--glass); color:white;"
                        onclick="closeModal('printCardModal')">Tutup</button>
                    <button type="button" class="btn btn-primary" onclick="window.print()">
                        <span class="material-icons-outlined">print</span> Cetak Kartu
                    </button>
                </div>
            </div>
        </div>
    </div>


    <!-- Load Library SheetJS secara lokal untuk offline support -->
    <script src="../assets/js/xlsx.full.min.js"></script>
    <script src="../assets/js/qrcode.min.js"></script>

    <!-- Script Modals -->
    <script>
        function openModal(id) { document.getElementById(id).classList.add('active'); }
        function closeModal(id) {
            document.getElementById(id).classList.remove('active');
            if (id === 'deleteConfirmModal') {
                document.getElementById('confirmDeleteBtn').dataset.deleteUrl = '';
            }
        }

        function openDeleteModal(url, title) {
            const confirmBtn = document.getElementById('confirmDeleteBtn');
            confirmBtn.dataset.deleteUrl = url;
            document.getElementById('deleteItemTitle').textContent = `"${title}"`;
            openModal('deleteConfirmModal');
        }

        document.getElementById('confirmDeleteBtn').addEventListener('click', function (e) {
            e.preventDefault();
            const targetUrl = this.dataset.deleteUrl || '';
            if (targetUrl) {
                window.location.href = targetUrl;
            }
        });

        document.querySelectorAll('.js-delete-siswa').forEach(link => {
            link.addEventListener('click', function (e) {
                e.preventDefault();
                openDeleteModal(this.dataset.deleteUrl, this.dataset.itemTitle || 'siswa ini');
            });
        });

        // ============================================================
        // Generate template Excel (.xlsx) langsung di browser
        // ============================================================
        function downloadTemplate() {
            if (typeof XLSX === 'undefined') {
                alert('Library SheetJS belum dimuat. Coba refresh halaman.');
                return;
            }

            // Data template: header + 3 baris contoh
            const templateData = [
                { 'Nama': 'Nama Lengkap Siswa', 'Username': 'siswa01', 'Email': 'siswa01@sekolah.com', 'Password': 'password123' },
                { 'Nama': 'Contoh Siswa Dua', 'Username': 'siswa02', 'Email': 'siswa02@sekolah.com', 'Password': 'password456' },
                { 'Nama': 'Contoh Siswa Tiga', 'Username': 'siswa03', 'Email': 'siswa03@sekolah.com', 'Password': 'password789' },
            ];

            // Buat worksheet & workbook
            const ws = XLSX.utils.json_to_sheet(templateData, {
                header: ['Nama', 'Username', 'Email', 'Password']
            });
            ws['!cols'] = [{ wch: 28 }, { wch: 18 }, { wch: 28 }, { wch: 16 }];

            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, 'Format Import Siswa');

            // Generate binary array dan buat Blob .xlsx
            const wbout = XLSX.write(wb, { bookType: 'xlsx', type: 'array' });
            const blob = new Blob([wbout], {
                type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            });

            // Trigger download dengan nama file yang benar
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'Format_Import_Siswa.xlsx';
            document.body.appendChild(a);
            a.click();
            setTimeout(function () {
                document.body.removeChild(a);
                URL.revokeObjectURL(url);
            }, 100);
        }

        // Set data edit ke form
        function openEditModal(data) {
            document.getElementById('edit_id').value = data.id;
            document.getElementById('edit_nama').value = data.nama;
            document.getElementById('edit_username').value = data.username;
            document.getElementById('edit_email').value = data.email;
            document.getElementById('edit_status').value = data.status;
            openModal('editModal');
        }

        // Generate and Show Print Card
        let qrcodeInstance = null;
        function openPrintCardModal(data) {
            // Set Data
            const cardNama = document.getElementById('card_nama');
            cardNama.innerText = data.nama;
            
            // Aggressive Dynamic Font Sizing for strictly one-line Name
            if (data.nama.length > 30) {
                cardNama.style.fontSize = '8px';
            } else if (data.nama.length > 25) {
                cardNama.style.fontSize = '10px';
            } else if (data.nama.length > 20) {
                cardNama.style.fontSize = '12px';
            } else if (data.nama.length > 15) {
                cardNama.style.fontSize = '14px';
            } else {
                cardNama.style.fontSize = '16px';
            }

            document.getElementById('card_username').innerText = data.username + " / NIS: " + data.username; // Or just the username based on preference
            
            // Format ID for Card Number (0-padded to 6 digits)
            let cardNo = data.id.toString().padStart(6, '0');
            document.getElementById('card_no').innerText = cardNo;

            // Set Foto
            const defaultFoto = '../assets/images/default-avatar.png'; // Fallback
            let userFoto = defaultFoto;
            if (data.foto_profil && data.foto_profil.trim() !== '') {
                // Determine if 'foto_profil' already has path or just filename
                if (data.foto_profil.startsWith('../') || data.foto_profil.startsWith('uploads/')) {
                    userFoto = data.foto_profil;
                    // Fix if it starts with uploads/ but misses ../
                    if(userFoto.startsWith('uploads/')) userFoto = '../' + userFoto;
                } else {
                    userFoto = '../uploads/avatars/' + data.foto_profil; 
                }
            }
            document.getElementById('card_foto').src = userFoto;

            // Clear previous QR Code if exists
            const qrContainer = document.getElementById("qrcode_container");
            qrContainer.innerHTML = '';

            // Generate new QR Code
            qrcodeInstance = new QRCode(qrContainer, {
                text: data.username, // QR Code contains Username/NIS for easy scanning
                width: 128,
                height: 128,
                colorDark: "#000000",
                colorLight: "#ffffff",
                correctLevel: QRCode.CorrectLevel.H
            });

            // CSS handles canvas sizing directly now, no timeout needed


            openModal('printCardModal');
        }

        // Logika Import Excel ke JSON
        function prosesExcel() {
            const fileInput = document.getElementById('fileExcel');
            const btnProses = document.getElementById('btnProsesImport');

            if (fileInput.files.length === 0) {
                alert("Pilih file Excel terlebih dahulu!");
                return;
            }

            // Ubah tombol jadi loading
            btnProses.innerHTML = '<span class="material-icons-outlined" style="animation: spin 1s linear infinite;">autorenew</span> Memproses...';
            btnProses.disabled = true;

            const file = fileInput.files[0];
            const reader = new FileReader();

            reader.onload = function (e) {
                try {
                    const data = new Uint8Array(e.target.result);
                    const workbook = XLSX.read(data, { type: 'array' });

                    // Ambil sheet pertama
                    const firstSheetName = workbook.SheetNames[0];
                    const worksheet = workbook.Sheets[firstSheetName];

                    // Konversi ke JSON
                    const jsonData = XLSX.utils.sheet_to_json(worksheet, { defval: "" });

                    if (jsonData.length === 0) {
                        alert("File Excel kosong atau tidak valid!");
                        btnProses.innerHTML = '<span class="material-icons-outlined">publish</span> Proses & Import';
                        btnProses.disabled = false;
                        return;
                    }

                    // Masukkan string JSON ke input hidden dan submit form ke PHP
                    document.getElementById('excelDataInput').value = JSON.stringify(jsonData);
                    document.getElementById('formImport').submit();

                } catch (error) {
                    alert("Terjadi kesalahan saat membaca file Excel. Pastikan formatnya benar.");
                    console.error(error);
                    btnProses.innerHTML = '<span class="material-icons-outlined">publish</span> Proses & Import';
                    btnProses.disabled = false;
                }
            };

            reader.readAsArrayBuffer(file);
        }


        // Fitur Export Data ke Excel
        const dataSiswaExport = <?= json_encode($exportData ?? []) ?>;

        function exportToExcel() {
            if (dataSiswaExport.length === 0) {
                alert("Tidak ada data untuk diekspor!");
                return;
            }

            const ws = XLSX.utils.json_to_sheet(dataSiswaExport);

            ws['!cols'] = [
                { wch: 25 }, // Nama
                { wch: 15 }, // Username
                { wch: 25 }, // Email
                { wch: 15 }  // Status
            ];

            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, "Data Siswa");

            // Generate filename with timestamp
            const date = new Date();
            const timestamp = date.getFullYear() + ("0" + (date.getMonth() + 1)).slice(-2) + ("0" + date.getDate()).slice(-2);
            const fileName = `Export_Data_Siswa_${timestamp}.xlsx`;

            // Use XLSX.write to create array buffer and trigger manual download
            const wbout = XLSX.write(wb, { bookType: 'xlsx', type: 'array' });
            const blob = new Blob([wbout], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });

            if (navigator.msSaveBlob) {
                // For IE 10+
                navigator.msSaveBlob(blob, fileName);
            } else {
                const url = window.URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = fileName;
                document.body.appendChild(a);
                a.click();
                setTimeout(() => {
                    document.body.removeChild(a);
                    window.URL.revokeObjectURL(url);
                }, 0);
            }
        }

        /* Spinning animation for loading state */
        const style = document.createElement('style');
        style.innerHTML = `
            @keyframes spin { 100% { transform: rotate(360deg); } }
        `;
        document.head.appendChild(style);
    </script>
</body>

</html>

<?php
/**
 * Kelola Kategori Buku
 * Sistem Informasi Perpustakaan Digital MAN Kapuas (Admin Panel)
 */

require_once '../config.php';
checkRole('admin');

$pageTitle = 'Kelola Kategori';

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$csrfToken = $_SESSION['csrf_token'];

// ---------------------------------------------------------
// Hapus Kategori via GET
// ---------------------------------------------------------
if (isset($_GET['do']) && $_GET['do'] === 'hapus') {
    $hapusId = (int) ($_GET['id'] ?? 0);
    $tokenGet = $_GET['token'] ?? '';

    if ($hapusId > 0 && hash_equals($csrfToken, $tokenGet)) {
        // Karena ada FOREIGN KEY (`kategori_id`) REFERENCES `kategori`(`id`) ON DELETE SET NULL,
        // Buku-buku yang terhubung kategori ini akan menjadi NULL kategori_id-nya, BUKAN dihapus.
        // Tapi mari kita beri peringatan dulu jika ada buku yang memakainya.
        $stmtCek = $conn->prepare("SELECT COUNT(*) as jml FROM buku WHERE kategori_id = ?");
        $stmtCek->bind_param("i", $hapusId);
        $stmtCek->execute();
        $dipakai = $stmtCek->get_result()->fetch_assoc()['jml'];

        if ($conn->query("DELETE FROM kategori WHERE id = $hapusId")) {
            $msg = 'Kategori berhasil dihapus!';
            if ($dipakai > 0) {
                $msg .= " Kategori dari $dipakai buku telah dikosongkan (Uncategorized).";
                $_SESSION['flash_type'] = 'warning';
            } else {
                $_SESSION['flash_type'] = 'success';
            }
            $_SESSION['flash_msg'] = $msg;
        } else {
            $_SESSION['flash_msg'] = 'Gagal menghapus kategori! Error: ' . $conn->error;
            $_SESSION['flash_type'] = 'danger';
        }
    } else {
        $_SESSION['flash_msg'] = 'Permintaan tidak valid atau token salah!';
        $_SESSION['flash_type'] = 'danger';
    }
    header("Location: kategori.php");
    exit();
}

// ---------------------------------------------------------
// Proses Tambah / Edit Kategori
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $action = $_POST['action'];
        $nama_kategori = trim($_POST['nama_kategori']);
        $keterangan = trim($_POST['keterangan'] ?? '');

        if ($action === 'add') {
            $stmt = $conn->prepare("INSERT INTO kategori (nama_kategori, keterangan) VALUES (?, ?)");
            $stmt->bind_param("ss", $nama_kategori, $keterangan);

            if ($stmt->execute()) {
                $_SESSION['flash_msg'] = 'Kategori berhasil ditambahkan!';
                $_SESSION['flash_type'] = 'success';
            } else {
                $_SESSION['flash_msg'] = 'Gagal menambahkan kategori!';
                $_SESSION['flash_type'] = 'danger';
            }
        } elseif ($action === 'edit') {
            $id = (int) $_POST['id'];
            $stmt = $conn->prepare("UPDATE kategori SET nama_kategori=?, keterangan=? WHERE id=?");
            $stmt->bind_param("ssi", $nama_kategori, $keterangan, $id);

            if ($stmt->execute()) {
                $_SESSION['flash_msg'] = 'Kategori berhasil diperbarui!';
                $_SESSION['flash_type'] = 'success';
            } else {
                $_SESSION['flash_msg'] = 'Gagal memperbarui kategori!';
                $_SESSION['flash_type'] = 'danger';
            }
        }
        header("Location: kategori.php");
        exit();
    }
}

// ---------------------------------------------------------
// Ambil Data Kategori
// ---------------------------------------------------------
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$query = "SELECT k.*, (SELECT COUNT(id) FROM buku WHERE kategori_id = k.id) as jumlah_buku FROM kategori k";

if (!empty($search)) {
    $searchTerm = "%$search%";
    $query .= " WHERE k.nama_kategori LIKE ? OR k.keterangan LIKE ?";
    $stmt = $conn->prepare($query . " ORDER BY k.nama_kategori ASC");
    $stmt->bind_param("ss", $searchTerm, $searchTerm);
    $stmt->execute();
    $katList = $stmt->get_result();
} else {
    $query .= " ORDER BY k.nama_kategori ASC";
    $katList = $conn->query($query);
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

        .btn-warning {
            background: rgba(245, 158, 11, 0.1);
            color: #f59e0b;
            border: 1px solid rgba(245, 158, 11, 0.2);
            padding: 6px 12px;
        }

        .btn-warning:hover {
            background: rgba(245, 158, 11, 0.2);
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

        .flash-warning {
            background: rgba(245, 158, 11, 0.1);
            color: #f59e0b;
            border: 1px solid rgba(245, 158, 11, 0.2);
        }

        /* Modal */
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
            background: rgba(15, 43, 43, 0.85);
            border: 1px solid rgba(20, 184, 166, 0.3);
            border-radius: 16px;
            width: 100%;
            max-width: 500px;
            position: relative;
            box-shadow: 0 24px 48px rgba(0, 0, 0, 0.4);
            backdrop-filter: blur(20px);
        }

        .modal-header {
            padding: 24px 30px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-title {
            font-size: 18px;
            font-weight: 600;
            color: #fff;
        }

        .modal-close {
            background: rgba(255, 255, 255, 0.05);
            border: none;
            color: var(--text-secondary);
            cursor: pointer;
            font-size: 24px;
            line-height: 1;
        }

        .modal-body {
            padding: 30px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            font-size: 13px;
            font-weight: 500;
            color: var(--primary-light);
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            background: rgba(0, 0, 0, 0.25);
            border: 1px solid rgba(20, 184, 166, 0.2);
            border-radius: 10px;
            color: white;
            font-family: inherit;
            font-size: 14px;
            box-sizing: border-box;
            transition: all 0.3s ease;
        }

        .form-control:focus {
            border-color: var(--primary);
            background: rgba(0, 0, 0, 0.4);
            outline: none;
        }
    </style>
</head>

<body class="has-sidebar">
    <?php include 'sidebar.php'; ?>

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
            <div class="topbar-user">
                <div class="user-info">
                    <div class="user-name">
                        <?= htmlspecialchars($_SESSION['nama']) ?>
                    </div>
                    <div class="user-role">
                        <?= htmlspecialchars($_SESSION['role']) ?>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <div class="dashboard-content">
        <?php if (isset($_SESSION['flash_msg'])): ?>
            <div class="flash-msg flash-<?= $_SESSION['flash_type'] ?>">
                <?= $_SESSION['flash_msg'] ?>
            </div>
            <?php
            unset($_SESSION['flash_msg']);
            unset($_SESSION['flash_type']);
            ?>
        <?php endif; ?>

        <div class="page-header">
            <div>
                <h1 style="font-size: 24px; font-weight: 700;">Kelola Kategori Buku</h1>
                <p style="color: var(--text-muted); font-size: 14px;">Manajemen klasifikasi dan kategori buku.</p>
            </div>
            <button class="btn btn-primary" onclick="openModal('addModal')">
                <span class="material-icons-outlined">add</span> Tambah Kategori
            </button>
        </div>

        <div class="section-card" style="padding: 24px;">
            <form method="GET" class="search-form" style="margin-bottom: 20px;">
                <input type="text" name="search" class="search-input" placeholder="Cari kategori..."
                    value="<?= htmlspecialchars($search) ?>">
                <button type="submit" class="btn btn-primary" style="padding: 10px;">
                    <span class="material-icons-outlined">search</span>
                </button>
                <?php if (!empty($search)): ?>
                    <a href="kategori.php" class="btn" style="background: var(--glass); color: white;">Hapus</a>
                <?php endif; ?>
            </form>

            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th width="5%">No</th>
                            <th width="25%">Nama Kategori</th>
                            <th width="40%">Keterangan</th>
                            <th width="15%">Topik/Buku</th>
                            <th width="15%">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($katList->num_rows > 0): ?>
                            <?php $no = 1;
                            while ($row = $katList->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <?= $no++ ?>
                                    </td>
                                    <td style="font-weight: 500;">
                                        <?= htmlspecialchars($row['nama_kategori']) ?>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($row['keterangan'] ?: '-') ?>
                                    </td>
                                    <td>
                                        <span
                                            style="background: rgba(20,184,166,0.1); color: #14b8a6; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 600;">
                                            <?= $row['jumlah_buku'] ?> Buku
                                        </span>
                                    </td>
                                    <td>
                                        <div class="actions">
                                            <button class="btn btn-warning"
                                                onclick='openEditModal(<?= json_encode($row, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                                <span class="material-icons-outlined" style="font-size:16px;">edit</span>
                                            </button>
                                            <a href="#"
                                                class="btn btn-danger js-delete-kategori"
                                                data-delete-url="kategori.php?do=hapus&id=<?= $row['id'] ?>&token=<?= $csrfToken ?>"
                                                data-item-title="<?= htmlspecialchars($row['nama_kategori'], ENT_QUOTES, 'UTF-8') ?>">
                                                <span class="material-icons-outlined" style="font-size:16px;">delete</span>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 30px;">
                                    Belum ada data kategori.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Kategori -->
    <div class="modal-overlay" id="addModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Tambah Kategori</h3>
                <button class="modal-close" onclick="closeModal('addModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" action="kategori.php">
                    <input type="hidden" name="action" value="add">
                    <div class="form-group">
                        <label class="form-label">Nama Kategori *</label>
                        <input type="text" name="nama_kategori" class="form-control" required
                            placeholder="Contoh: Agama Islam">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Keterangan (Opsional)</label>
                        <textarea name="keterangan" class="form-control" rows="3"
                            placeholder="Penjelasan singkat kategori..."></textarea>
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

    <!-- Modal Edit Kategori -->
    <div class="modal-overlay" id="editModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Edit Kategori</h3>
                <button class="modal-close" onclick="closeModal('editModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" action="kategori.php">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" id="edit_id">

                    <div class="form-group">
                        <label class="form-label">Nama Kategori *</label>
                        <input type="text" name="nama_kategori" id="edit_nama_kategori" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Keterangan (Opsional)</label>
                        <textarea name="keterangan" id="edit_keterangan" class="form-control" rows="3"></textarea>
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

    <div class="modal-overlay" id="deleteConfirmModal">
        <div class="modal-content" style="max-width:460px;">
            <div class="modal-header">
                <h3 class="modal-title">Konfirmasi Hapus Kategori</h3>
                <button class="modal-close" onclick="closeModal('deleteConfirmModal')">&times;</button>
            </div>
            <div class="modal-body" style="display:flex; flex-direction:column; gap:12px;">
                <p style="margin:0; color:var(--text-secondary); line-height:1.6;">
                    Kategori <strong id="deleteItemTitle" style="color:#fca5a5;"></strong> akan dihapus.
                    Buku yang terhubung tidak dihapus, namun menjadi tanpa kategori.
                </p>
                <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:4px;">
                    <button type="button" class="btn" style="background:var(--glass); color:white;"
                        onclick="closeModal('deleteConfirmModal')">Batal</button>
                    <a id="confirmDeleteBtn" href="#" class="btn btn-danger">Ya, Hapus</a>
                </div>
            </div>
        </div>
    </div>

    <script>
        function openModal(id) {
            document.getElementById(id).classList.add('active');
        }
        function closeModal(id) {
            document.getElementById(id).classList.remove('active');
            if (id === 'deleteConfirmModal') {
                document.getElementById('confirmDeleteBtn').dataset.deleteUrl = '';
            }
        }
        function openEditModal(data) {
            document.getElementById('edit_id').value = data.id;
            document.getElementById('edit_nama_kategori').value = data.nama_kategori;
            document.getElementById('edit_keterangan').value = data.keterangan || '';
            openModal('editModal');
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

        document.querySelectorAll('.js-delete-kategori').forEach(link => {
            link.addEventListener('click', function (e) {
                e.preventDefault();
                openDeleteModal(this.dataset.deleteUrl, this.dataset.itemTitle || 'kategori ini');
            });
        });

        document.querySelectorAll('.modal-overlay').forEach(overlay => {
            overlay.addEventListener('click', function (e) {
                if (e.target === this) this.classList.remove('active');
            });
        });
    </script>
</body>

</html>

<?php
/**
 * Laporan Kualitas Buku (Ulasan Siswa)
 * Sistem Informasi Perpustakaan Digital MAN Kapuas (Admin Panel)
 */

require_once '../config.php';
checkRole('admin');

$pageTitle = 'Ulasan Buku';

// Handle Hapus Ulasan
if (isset($_GET['do']) && $_GET['do'] === 'hapus') {
    $hapusId = (int) ($_GET['id'] ?? 0);
    if ($hapusId > 0) {
        $stmt = $conn->prepare("DELETE FROM ulasan_buku WHERE id = ?");
        $stmt->bind_param("i", $hapusId);
        if ($stmt->execute()) {
            $_SESSION['flash_msg'] = 'Ulasan berhasil dihapus.';
            $_SESSION['flash_type'] = 'success';
        } else {
            $_SESSION['flash_msg'] = 'Gagal menghapus ulasan.';
            $_SESSION['flash_type'] = 'danger';
        }
    }
    header("Location: ulasan.php");
    exit();
}

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$queryStr = "
    SELECT u.*, us.nama as nama_siswa, us.username, b.judul, b.cover, b.penulis
    FROM ulasan_buku u
    JOIN users us ON u.user_id = us.id
    JOIN buku b ON u.buku_id = b.id
";

if (!empty($search)) {
    $searchTerm = "%$search%";
    $queryStr .= " WHERE b.judul LIKE ? OR us.nama LIKE ? OR u.komentar LIKE ?";
    $stmt = $conn->prepare($queryStr . " ORDER BY u.created_at DESC");
    $stmt->bind_param("sss", $searchTerm, $searchTerm, $searchTerm);
    $stmt->execute();
    $ulasanList = $stmt->get_result();
} else {
    $queryStr .= " ORDER BY u.created_at DESC";
    $ulasanList = $conn->query($queryStr);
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

        .btn-danger {
            background: rgba(239, 68, 68, 0.1);
            color: #ef4444;
            border: 1px solid rgba(239, 68, 68, 0.2);
            padding: 6px 12px;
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

        /* Review Styles in Table */
        .book-info-col {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .book-cover-thumb {
            width: 40px;
            height: 54px;
            object-fit: cover;
            border-radius: 4px;
            background: var(--glass);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .stars-col {
            display: flex;
            color: #fbbf24;
            gap: 2px;
        }

        .stars-col .material-icons-outlined {
            font-size: 14px;
        }

        .comment-text {
            font-size: 12px;
            color: var(--text-secondary);
            max-width: 300px;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.4;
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
                    <div class="user-name"><?= htmlspecialchars($_SESSION['nama'] ?? 'Admin') ?></div>
                    <div class="user-role"><?= htmlspecialchars($_SESSION['role'] ?? 'Administrator') ?></div>
                </div>
                <div class="user-avatar">
                    <?= strtoupper(substr($_SESSION['nama'] ?? 'A', 0, 1)) ?>
                </div>
            </div>
            <a href="dashboard.php" class="btn-logout"
                style="background:transparent; border:1px solid var(--glass-border); color:var(--text-primary);">
                <span class="material-icons-outlined" style="font-size:18px;">dashboard</span>
                Beranda
            </a>
            <a href="../logout.php" class="btn-logout">
                <span class="material-icons-outlined" style="font-size:18px;">logout</span>
                Keluar
            </a>
        </div>
    </nav>

    <div class="dashboard-content">
        <?php if (isset($_SESSION['flash_msg'])): ?>
            <div class="flash-msg flash-<?= $_SESSION['flash_type'] ?>">
                <?= $_SESSION['flash_msg'] ?>
            </div>
            <?php unset($_SESSION['flash_msg'], $_SESSION['flash_type']); ?>
        <?php endif; ?>

        <div class="page-header">
            <div>
                <h1 class="page-title">Ulasan Buku</h1>
                <p class="page-subtitle">Pantau tingkat kualitas buku berdasarkan ulasan langsung dari siswa.</p>
            </div>

            <form class="search-form" method="GET">
                <input type="text" name="search" class="search-input"
                    placeholder="Cari judul buku, nama siswa, ulasan..." value="<?= htmlspecialchars($search) ?>">
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons-outlined">search</span> Cari
                </button>
                <?php if (!empty($search)): ?>
                    <a href="ulasan.php" class="btn btn-warning"
                        style="background: rgba(245, 158, 11, 0.1); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.2);">Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Buku</th>
                        <th>Siswa</th>
                        <th>Rating</th>
                        <th>Komentar</th>
                        <th>Tanggal</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($ulasanList->num_rows > 0): ?>
                        <?php $no = 1;
                        while ($row = $ulasanList->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <?= $no++ ?>
                                </td>
                                <td>
                                    <div class="book-info-col">
                                        <?php if ($row['cover'] && file_exists(dirname(__DIR__) . '/uploads/covers/' . $row['cover'])): ?>
                                            <img src="../uploads/covers/<?= htmlspecialchars($row['cover']) ?>"
                                                class="book-cover-thumb">
                                        <?php else: ?>
                                            <div class="book-cover-thumb"><span class="material-icons-outlined"
                                                    style="font-size:20px;opacity:0.5;">menu_book</span></div>
                                        <?php endif; ?>
                                        <div>
                                            <div style="font-weight: 500; font-size: 13px;">
                                                <?= htmlspecialchars($row['judul']) ?>
                                            </div>
                                            <div style="font-size: 11px; color: var(--text-muted);">
                                                <?= htmlspecialchars($row['penulis']) ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div style="font-weight: 500; font-size: 13px;">
                                        <?= htmlspecialchars($row['nama_siswa']) ?>
                                    </div>
                                    <div style="font-size: 11px; color: var(--text-muted);">@
                                        <?= htmlspecialchars($row['username']) ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="stars-col">
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <span class="material-icons-outlined"
                                                style="<?= $i <= $row['rating'] ? '' : 'color:rgba(255,255,255,0.1);' ?>">star</span>
                                        <?php endfor; ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="comment-text" title="<?= htmlspecialchars($row['komentar']) ?>">
                                        <?= htmlspecialchars($row['komentar'] ?: '-') ?>
                                    </div>
                                </td>
                                <td style="font-size: 12px; color: var(--text-muted);">
                                    <?= date('d M Y H:i', strtotime($row['created_at'])) ?>
                                </td>
                                <td>
                                    <a href="ulasan.php?do=hapus&id=<?= $row['id'] ?>" class="btn btn-danger"
                                        onclick="return confirm('Hapus ulasan ini secara permanen?')">
                                        <span class="material-icons-outlined" style="font-size:16px;">delete</span>
                                    </a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center">Belum ada ulasan buku yang ditemukan.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </div>
</body>

</html>
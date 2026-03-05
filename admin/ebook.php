<?php

/**
 * Kelola E-Book
 * Sistem Informasi Perpustakaan Digital MAN Kapuas (Admin Panel)
 */

require_once '../config.php';
checkRole('admin');

$pageTitle = 'Kelola E-Book';

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$csrfToken = $_SESSION['csrf_token'];

// Helper: Hapus file cover lama
function hapusCoverLama($coverPath)
{
    if (!empty($coverPath)) {
        $fullPath = dirname(__DIR__) . '/uploads/covers/' . basename($coverPath);
        if (file_exists($fullPath)) {
            @unlink($fullPath);
        }
    }
}

// Helper: Hapus file ebook lama
function hapusEbookLama($ebookPath)
{
    if (!empty($ebookPath)) {
        $fullPath = dirname(__DIR__) . '/uploads/ebooks/' . basename($ebookPath);
        if (file_exists($fullPath)) {
            @unlink($fullPath);
        }
    }
}

// Helper: Upload cover buku
function uploadCover($fileInput)
{
    if (!isset($_FILES[$fileInput]) || $_FILES[$fileInput]['error'] === UPLOAD_ERR_NO_FILE) {
        return null; // Tidak ada file diupload
    }

    $file = $_FILES[$fileInput];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['error' => 'Terjadi kesalahan saat mengupload file.'];
    }

    // Validasi ukuran (maks 2MB)
    if ($file['size'] > 2 * 1024 * 1024) {
        return ['error' => 'Ukuran foto tidak boleh lebih dari 2MB.'];
    }

    // Validasi tipe file
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mimeType, $allowedMimes)) {
        return ['error' => 'Format foto tidak valid. Gunakan JPG, PNG, WebP, atau GIF.'];
    }

    // Generate nama file unik
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $fileName = 'cover_' . time() . '_' . mt_rand(1000, 9999) . '.' . strtolower($ext);
    $uploadDir = dirname(__DIR__) . '/uploads/covers/';

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $fileName)) {
        return ['error' => 'Gagal menyimpan foto.'];
    }

    return ['filename' => $fileName];
}

// Helper: Upload file E-Book (PDF/EPUB)
function uploadEbook($fileInput)
{
    if (!isset($_FILES[$fileInput]) || $_FILES[$fileInput]['error'] === UPLOAD_ERR_NO_FILE) {
        return null; // Tidak ada file diupload
    }

    $file = $_FILES[$fileInput];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['error' => 'Terjadi kesalahan saat mengupload E-Book.'];
    }

    // Validasi ukuran (maks 10MB)
    if ($file['size'] > 10 * 1024 * 1024) {
        return ['error' => 'Ukuran E-Book tidak boleh lebih dari 10MB.'];
    }

    // Validasi tipe file
    $allowedMimes = ['application/pdf', 'application/epub+zip'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    // Fallback: cek ekstensi string jika epub+zip kadang terbaca beda
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if (!in_array($mimeType, $allowedMimes) && !in_array($ext, ['pdf', 'epub'])) {
        return ['error' => 'Format E-Book tidak valid. Hanya PDF atau EPUB.'];
    }

    // Generate nama file unik
    $fileName = 'ebook_' . time() . '_' . mt_rand(1000, 9999) . '.' . $ext;
    $uploadDir = dirname(__DIR__) . '/uploads/ebooks/';

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    // Hindari eksekusi script
    if (in_array($ext, ['php', 'phtml', 'html', 'js'])) {
        return ['error' => 'Format file dilarang.'];
    }

    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $fileName)) {
        return ['error' => 'Gagal menyimpan E-Book.'];
    }

    return ['filename' => $fileName];
}

// ---------------------------------------------------------
// Hapus Buku via GET (lebih reliable dari POST di dalam tabel)
// ---------------------------------------------------------
if (isset($_GET['do']) && $_GET['do'] === 'hapus') {
    $hapusId = (int) ($_GET['id'] ?? 0);
    $tokenGet = $_GET['token'] ?? '';

    if ($hapusId > 0 && hash_equals($csrfToken, $tokenGet)) {
        // Ambil info cover
        $stmtCover = $conn->prepare("SELECT cover FROM buku WHERE id = ?");
        $stmtCover->bind_param("i", $hapusId);
        $stmtCover->execute();
        $resultCover = $stmtCover->get_result();
        $oldCover = $resultCover->fetch_assoc();

        // Hapus peminjaman terkait dulu
        $conn->query("DELETE FROM peminjaman WHERE buku_id = $hapusId");

        // Ambil info ebook (ambil lagi dari $oldCover sekalian karena di query pakai select *)
        $stmtCover = $conn->prepare("SELECT cover, file_ebook FROM buku WHERE id = ?");
        $stmtCover->bind_param("i", $hapusId);
        $stmtCover->execute();
        $oldFiles = $stmtCover->get_result()->fetch_assoc();

        // Hapus buku
        if ($conn->query("DELETE FROM buku WHERE id = $hapusId")) {
            if ($oldFiles && !empty($oldFiles['cover'])) {
                hapusCoverLama($oldFiles['cover']);
            }
            if ($oldFiles && !empty($oldFiles['file_ebook'])) {
                hapusEbookLama($oldFiles['file_ebook']);
            }
            $_SESSION['flash_msg'] = 'E-Book berhasil dihapus!';
            $_SESSION['flash_type'] = 'success';
        } else {
            $_SESSION['flash_msg'] = 'Gagal menghapus E-Book! Error: ' . $conn->error;
            $_SESSION['flash_type'] = 'danger';
        }
    } else {
        $_SESSION['flash_msg'] = 'Permintaan tidak valid atau token salah!';
        $_SESSION['flash_type'] = 'danger';
    }
    header("Location: ebook.php");
    exit();
}

// ---------------------------------------------------------
// Proses Form POST (Tambah/Edit)
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $action = $_POST['action'];

        if ($action === 'add') {
            $judul = trim($_POST['judul']);
            $penulis = trim($_POST['penulis']);
            $penerbit = trim($_POST['penerbit']);
            $tahun_terbit = (int) $_POST['tahun_terbit'];
            $isbn = trim($_POST['isbn']);
            $jumlah_total = (int) $_POST['jumlah_total'];
            $deskripsi = trim($_POST['deskripsi']);
            $rak = trim($_POST['rak']);
            $jumlah_tersedia = $jumlah_total;

            // Jika user mengetik kategori baru, buat dulu di tabel kategori
            $namaBaru = trim($_POST['kategori_baru'] ?? '');
            if (!empty($namaBaru)) {
                $stmtKat = $conn->prepare("INSERT INTO kategori (nama_kategori) VALUES (?)");
                $stmtKat->bind_param("s", $namaBaru);
                $stmtKat->execute();
                $kategori_id = (int) $conn->insert_id;
            } else {
                $kategori_id = (int) $_POST['kategori_id'];
            }

            // Rak (jika ada)
            $rak_id = !empty($_POST['rak_id']) ? (int) $_POST['rak_id'] : null;

            // Upload cover
            $coverResult = uploadCover('cover');
            if (is_array($coverResult) && isset($coverResult['error'])) {
                $_SESSION['flash_msg'] = $coverResult['error'];
                $_SESSION['flash_type'] = 'danger';
                header("Location: ebook.php");
                exit();
            }
            $cover = $coverResult ? $coverResult['filename'] : null;

            // Upload E-book
            $ebookResult = uploadEbook('file_ebook');
            if (is_array($ebookResult) && isset($ebookResult['error'])) {
                hapusCoverLama($cover); // Hapus cover jika ebook gagal diupload
                $_SESSION['flash_msg'] = $ebookResult['error'];
                $_SESSION['flash_type'] = 'danger';
                header("Location: ebook.php");
                exit();
            }
            $file_ebook = $ebookResult ? $ebookResult['filename'] : null;

            $stmt = $conn->prepare("INSERT INTO buku (judul, kategori_id, penulis, penerbit, tahun_terbit, isbn, jumlah_total, jumlah_tersedia, deskripsi, rak_id, cover, file_ebook) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sissssiisiss", $judul, $kategori_id, $penulis, $penerbit, $tahun_terbit, $isbn, $jumlah_total, $jumlah_tersedia, $deskripsi, $rak_id, $cover, $file_ebook);

            if ($stmt->execute()) {
                $_SESSION['flash_msg'] = 'E-Book berhasil ditambahkan!';
                $_SESSION['flash_type'] = 'success';
            } else {
                hapusCoverLama($cover);
                hapusEbookLama($file_ebook);
                $_SESSION['flash_msg'] = 'Gagal menambahkan E-Book!';
                $_SESSION['flash_type'] = 'danger';
            }
            header("Location: ebook.php");
            exit();
        } elseif ($action === 'edit') {
            $id = (int) $_POST['id'];
            $judul = trim($_POST['judul']);
            $penulis = trim($_POST['penulis']);
            $penerbit = trim($_POST['penerbit']);
            $tahun_terbit = (int) $_POST['tahun_terbit'];
            $isbn = trim($_POST['isbn']);
            $jumlah_total = (int) $_POST['jumlah_total'];
            $deskripsi = trim($_POST['deskripsi']);
            $rak = trim($_POST['rak']);

            // Jika user mengetik kategori baru, buat dulu
            $namaBaru = trim($_POST['kategori_baru'] ?? '');
            if (!empty($namaBaru)) {
                $stmtKat = $conn->prepare("INSERT INTO kategori (nama_kategori) VALUES (?)");
                $stmtKat->bind_param("s", $namaBaru);
                $stmtKat->execute();
                $kategori_id = (int) $conn->insert_id;
            } else {
                $kategori_id = (int) $_POST['kategori_id'];
            }

            // Rak
            $rak_id = !empty($_POST['rak_id']) ? (int) $_POST['rak_id'] : null;

            // Update stok
            $stmtCek = $conn->prepare("SELECT jumlah_total, jumlah_tersedia, cover, file_ebook FROM buku WHERE id = ?");
            $stmtCek->bind_param("i", $id);
            $stmtCek->execute();
            $oldData = $stmtCek->get_result()->fetch_assoc();

            $selisih = $jumlah_total - $oldData['jumlah_total'];
            $jumlah_tersedia = $oldData['jumlah_tersedia'] + $selisih;
            if ($jumlah_tersedia < 0)
                $jumlah_tersedia = 0;

            // Upload cover baru (jika ada)
            $coverResult = uploadCover('cover');
            if (is_array($coverResult) && isset($coverResult['error'])) {
                $_SESSION['flash_msg'] = $coverResult['error'];
                $_SESSION['flash_type'] = 'danger';
                header("Location: ebook.php");
                exit();
            }

            if ($coverResult) {
                // Ada foto baru — hapus foto lama
                hapusCoverLama($oldData['cover']);
                $cover = $coverResult['filename'];
            } else {
                // Cek apakah user minta hapus cover
                $cover = isset($_POST['hapus_cover']) && $_POST['hapus_cover'] == '1'
                    ? null
                    : $oldData['cover'];
                if (isset($_POST['hapus_cover']) && $_POST['hapus_cover'] == '1') {
                    hapusCoverLama($oldData['cover']);
                }
            }

            // Upload ebook baru (jika ada)
            $ebookResult = uploadEbook('file_ebook');
            if (is_array($ebookResult) && isset($ebookResult['error'])) {
                $_SESSION['flash_msg'] = $ebookResult['error'];
                $_SESSION['flash_type'] = 'danger';
                header("Location: ebook.php");
                exit();
            }

            if ($ebookResult) {
                // Ada ebook baru — hapus ebook lama
                hapusEbookLama($oldData['file_ebook']);
                $file_ebook = $ebookResult['filename'];
            } else {
                // Cek apakah user minta hapus ebook
                $file_ebook = isset($_POST['hapus_ebook']) && $_POST['hapus_ebook'] == '1'
                    ? null
                    : $oldData['file_ebook'];
                if (isset($_POST['hapus_ebook']) && $_POST['hapus_ebook'] == '1') {
                    hapusEbookLama($oldData['file_ebook']);
                }
            }

            $stmt = $conn->prepare("UPDATE buku SET judul=?, kategori_id=?, penulis=?, penerbit=?, tahun_terbit=?, isbn=?, jumlah_total=?, jumlah_tersedia=?, deskripsi=?, rak_id=?, cover=?, file_ebook=? WHERE id=?");
            $stmt->bind_param("sissssiisisss", $judul, $kategori_id, $penulis, $penerbit, $tahun_terbit, $isbn, $jumlah_total, $jumlah_tersedia, $deskripsi, $rak_id, $cover, $file_ebook, $id);

            if ($stmt->execute()) {
                $_SESSION['flash_msg'] = 'E-Book berhasil diperbarui!';
                $_SESSION['flash_type'] = 'success';
            } else {
                $_SESSION['flash_msg'] = 'Gagal memperbarui E-Book! Error: ' . $conn->error;
                $_SESSION['flash_type'] = 'danger';
            }
            header("Location: ebook.php");
            exit();
        }
    }
}


// ---------------------------------------------------------
// Ambil Data Buku + Kategori + Rak
// ---------------------------------------------------------
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$query = "SELECT b.*, k.nama_kategori, r.nama_rak FROM buku b LEFT JOIN kategori k ON b.kategori_id = k.id LEFT JOIN rak r ON b.rak_id = r.id";
$ebookOnlyClause = "(b.file_ebook IS NOT NULL AND b.file_ebook <> '')";

if (!empty($search)) {
    $searchTerm = "%$search%";
    $query .= " WHERE $ebookOnlyClause AND (b.judul LIKE ? OR b.penulis LIKE ? OR b.isbn LIKE ?)";
    $stmt = $conn->prepare($query . " ORDER BY b.created_at DESC");
    $stmt->bind_param("sss", $searchTerm, $searchTerm, $searchTerm);
    $stmt->execute();
    $bukuList = $stmt->get_result();
} else {
    $query .= " WHERE $ebookOnlyClause ORDER BY b.created_at DESC";
    $bukuList = $conn->query($query);
}

// Ambil Kategori untuk Dropdown
$kategoriList = $conn->query("SELECT * FROM kategori ORDER BY nama_kategori ASC");
$allKategori = [];
while ($k = $kategoriList->fetch_assoc()) {
    $allKategori[] = $k;
}

// Ambil Rak untuk Dropdown
$rakDataList = $conn->query("SELECT * FROM rak ORDER BY nama_rak ASC");
$allRak = [];
while ($r = $rakDataList->fetch_assoc()) {
    $allRak[] = $r;
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> — Perpustakaan Digital</title>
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

        .actions {
            display: flex;
            gap: 6px;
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
            /* Hijau botol/Teal tua dengan transparansi */
            border: 1px solid rgba(20, 184, 166, 0.3);
            /* Border teal halus */
            border-radius: 16px;
            width: 100%;
            max-width: 640px;
            max-height: 92vh;
            overflow-y: auto;
            position: relative;
            box-shadow: 0 24px 48px rgba(0, 0, 0, 0.4), inset 0 1px 0 rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
        }

        .modal-header {
            padding: 24px 30px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            /* Border bawah yang sangat tipis */
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            background: rgba(15, 43, 43, 0.95);
            /* Sedikit lebih pekat saat sticky */
            backdrop-filter: blur(10px);
            z-index: 10;
        }

        .modal-title {
            font-size: 20px;
            font-weight: 700;
            color: #fff;
            letter-spacing: 0.3px;
        }

        .modal-close {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: var(--text-secondary);
            cursor: pointer;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            transition: all 0.3s;
        }

        .modal-close:hover {
            background: rgba(239, 68, 68, 0.2);
            color: #ef4444;
            border-color: rgba(239, 68, 68, 0.4);
            transform: rotate(90deg);
        }

        .modal-body {
            padding: 30px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: flex;
            align-items: center;
            gap: 6px;
            margin-bottom: 8px;
            font-size: 13px;
            font-weight: 600;
            color: var(--primary-light);
            /* Labels menggunakan warna teal terang */
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            background: rgba(0, 0, 0, 0.25);
            /* Input bg lebih gelap agar menonjol */
            border: 1px solid rgba(20, 184, 166, 0.2);
            /* Teal border subtle */
            border-radius: 10px;
            color: white;
            font-family: inherit;
            font-size: 14px;
            box-sizing: border-box;
            transition: all 0.3s ease;
            box-shadow: inset 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        /* Hilangkan panah spinner bawaan browser pada input number */
        input[type="number"].form-control::-webkit-inner-spin-button,
        input[type="number"].form-control::-webkit-outer-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }

        input[type="number"].form-control {
            -moz-appearance: textfield;
        }

        .form-control::placeholder {
            color: rgba(255, 255, 255, 0.3);
        }

        .form-control:focus {
            border-color: var(--primary);
            background: rgba(0, 0, 0, 0.4);
            box-shadow: 0 0 0 4px rgba(20, 184, 166, 0.15), inset 0 2px 4px rgba(0, 0, 0, 0.1);
            outline: none;
        }

        /* Select dropdown dark mode */
        select.form-control {
            appearance: none;
            -webkit-appearance: none;
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 16px;
            padding-right: 36px;
            cursor: pointer;
            background-color: #0f2b2b;
            color: #e2e8f0;
        }

        select.form-control option {
            background-color: #0f2b2b;
            color: #e2e8f0;
            padding: 8px 12px;
        }

        select.form-control option:hover,
        select.form-control option:checked {
            background-color: #14B8A6;
            color: white;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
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

        /* Cover Upload Area */
        .cover-upload-area {
            border: 2px dashed rgba(20, 184, 166, 0.4);
            background: rgba(20, 184, 166, 0.03);
            border-radius: 12px;
            padding: 24px;
            text-align: center;
            cursor: pointer;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .cover-upload-area::before {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(45deg, transparent, rgba(20, 184, 166, 0.1), transparent);
            transform: translateX(-100%);
            transition: transform 0.6s ease;
        }

        .cover-upload-area:hover {
            border-color: var(--primary);
            background: rgba(20, 184, 166, 0.08);
            transform: translateY(-2px);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1);
        }

        .cover-upload-area:hover::before {
            transform: translateX(100%);
        }

        .cover-upload-area input[type="file"] {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
        }

        .cover-placeholder {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 12px;
            color: rgba(255, 255, 255, 0.6);
            pointer-events: none;
            position: relative;
            z-index: 1;
        }

        .cover-placeholder span.material-icons-outlined {
            font-size: 42px;
            color: var(--primary-light);
            transition: transform 0.3s ease;
        }

        .cover-upload-area:hover .cover-placeholder span.material-icons-outlined {
            transform: scale(1.1);
        }

        .cover-preview-wrap {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
        }

        .cover-preview-img {
            width: 120px;
            height: 160px;
            object-fit: cover;
            border-radius: 6px;
            border: 2px solid var(--primary-light);
            box-shadow: 0 4px 16px rgba(20, 184, 166, 0.2);
        }

        .cover-change-hint {
            font-size: 11px;
            color: var(--text-muted);
        }

        .remove-cover-btn {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 11px;
            color: #ef4444;
            background: rgba(239, 68, 68, 0.08);
            border: 1px solid rgba(239, 68, 68, 0.2);
            border-radius: 4px;
            padding: 3px 8px;
            cursor: pointer;
            margin-top: 4px;
        }

        /* Buku cover thumbnail di tabel */
        .book-cover-thumb {
            width: 40px;
            height: 54px;
            object-fit: cover;
            border-radius: 4px;
            border: 1px solid var(--glass-border);
            vertical-align: middle;
        }

        .book-no-cover {
            width: 40px;
            height: 54px;
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: 4px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: var(--text-muted);
            vertical-align: middle;
        }

        /* Book Grid Layout */
        .book-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 24px;
            margin-top: 20px;
        }

        .book-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--glass-border);
            border-radius: 12px;
            overflow: hidden;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex;
            flex-direction: column;
            position: relative;
            backdrop-filter: blur(10px);
        }

        .book-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 24px rgba(0, 0, 0, 0.2);
            border-color: rgba(20, 184, 166, 0.3);
            background: rgba(255, 255, 255, 0.05);
        }

        .book-cover-container {
            width: 100%;
            height: 200px;
            background: rgba(0, 0, 0, 0.2);
            position: relative;
            overflow: hidden;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .book-card-cover {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.5s ease;
        }

        .book-card:hover .book-card-cover {
            transform: scale(1.05);
        }

        .book-card-no-cover {
            color: var(--text-muted);
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
        }

        .book-info {
            padding: 20px;
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .book-title {
            font-size: 16px;
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: 4px;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            line-height: 1.4;
        }

        .book-author {
            font-size: 13px;
            color: var(--primary-light);
            margin-bottom: 16px;
            font-weight: 500;
        }

        .book-meta {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            font-size: 12px;
            color: var(--text-muted);
            margin-bottom: 20px;
            flex: 1;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .meta-item .material-icons-outlined {
            font-size: 16px;
            color: rgba(255, 255, 255, 0.4);
        }

        .book-actions {
            display: flex;
            gap: 10px;
            padding-top: 16px;
            border-top: 1px solid rgba(255, 255, 255, 0.05);
            margin-top: auto;
        }

        .book-actions .btn {
            flex: 1;
            justify-content: center;
            padding: 8px;
        }

        .badge-stock {
            position: absolute;
            top: 12px;
            right: 12px;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(4px);
            color: white;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            border: 1px solid rgba(255, 255, 255, 0.1);
            z-index: 10;
        }

        .badge-stock.out-of-stock {
            background: rgba(239, 68, 68, 0.8);
            border-color: rgba(239, 68, 68, 0.5);
        }

        .badge-stock.available {
            background: rgba(20, 184, 166, 0.8);
            border-color: rgba(20, 184, 166, 0.5);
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
                    <div class="user-name"><?= htmlspecialchars($_SESSION['nama']) ?></div>
                    <div class="user-role"><?= htmlspecialchars($_SESSION['role']) ?></div>
                </div>
                <div class="user-avatar">
                    <?= strtoupper(substr($_SESSION['nama'], 0, 1)) ?>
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
            <?php
            unset($_SESSION['flash_msg']);
            unset($_SESSION['flash_type']);
            ?>
        <?php endif; ?>

        <div class="page-header">
            <div>
                <h1 style="font-size: 24px; font-weight: 700;">Kelola E-Book</h1>
                <p style="color: var(--text-muted); font-size: 14px;">Manajemen koleksi digital perpustakaan.</p>
            </div>
            <button class="btn btn-primary" onclick="openModal('addModal')">
                <span class="material-icons-outlined">add</span> Tambah E-Book Baru
            </button>
        </div>

        <div class="section-card" style="padding: 24px;">
            <form method="GET" class="search-form" style="margin-bottom: 20px;">
                <input type="text" name="search" class="search-input" placeholder="Cari judul, penulis, isbn..."
                    value="<?= htmlspecialchars($search) ?>">
                <button type="submit" class="btn btn-primary" style="padding: 10px;">
                    <span class="material-icons-outlined">search</span>
                </button>
                <?php if (!empty($search)): ?>
                    <a href="ebook.php" class="btn" style="background: var(--glass); color: white;">Hapus Pencarian</a>
                <?php endif; ?>
            </form>

            <div class="book-grid">
                <?php if ($bukuList->num_rows > 0): ?>
                    <?php while ($row = $bukuList->fetch_assoc()): ?>
                        <div class="book-card">
                            <?php
                            $isAvailable = $row['jumlah_tersedia'] > 0;
                            $stockClass = $isAvailable ? 'available' : 'out-of-stock';
                            ?>
                            <div class="badge-stock <?= $stockClass ?>">
                                Stok: <?= $row['jumlah_tersedia'] ?> / <?= $row['jumlah_total'] ?>
                            </div>

                            <div class="book-cover-container">
                                <?php if (!empty($row['cover']) && file_exists(dirname(__DIR__) . '/uploads/covers/' . $row['cover'])): ?>
                                    <img src="../uploads/covers/<?= htmlspecialchars($row['cover']) ?>" class="book-card-cover"
                                        alt="Cover <?= htmlspecialchars($row['judul']) ?>"
                                        onclick="showCoverModal('<?= htmlspecialchars('../uploads/covers/' . $row['cover']) ?>', '<?= htmlspecialchars(addslashes($row['judul'])) ?>')"
                                        style="cursor:pointer;" title="Klik untuk memperbesar">
                                <?php else: ?>
                                    <div class="book-card-no-cover">
                                        <span class="material-icons-outlined" style="font-size:48px; opacity:0.5;">picture_as_pdf</span>
                                        <span style="font-size:12px; opacity:0.7;">Tanpa Cover E-Book</span>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="book-info">
                                <div class="book-title" title="<?= htmlspecialchars($row['judul']) ?>">
                                    <?= htmlspecialchars($row['judul']) ?>
                                    <?php if (!empty($row['file_ebook'])): ?>
                                        <span class="material-icons-outlined"
                                            style="font-size:16px; color:#3b82f6; vertical-align:middle; margin-left:4px;"
                                            title="File E-Book Tersedia">picture_as_pdf</span>
                                    <?php endif; ?>
                                </div>
                                <div class="book-author">
                                    Oleh <?= htmlspecialchars($row['penulis']) ?>
                                </div>

                                <div class="book-meta">
                                    <div class="meta-item" title="Kategori">
                                        <span class="material-icons-outlined">category</span>
                                        <span style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis; width:100%;">
                                            <?= htmlspecialchars($row['nama_kategori'] ?: 'Umum') ?>
                                        </span>
                                    </div>
                                    <div class="meta-item" title="Tahun Terbit">
                                        <span class="material-icons-outlined">event</span>
                                        <span><?= $row['tahun_terbit'] ?></span>
                                    </div>
                                    <div class="meta-item" title="ISBN">
                                        <span class="material-icons-outlined">qr_code</span>
                                        <span style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis; width:100%;">
                                            <?= htmlspecialchars($row['isbn'] ?: '-') ?>
                                        </span>
                                    </div>
                                    <div class="meta-item" title="Rak">
                                        <span class="material-icons-outlined">dns</span>
                                        <span style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis; width:100%;">
                                            Rak: <?= htmlspecialchars($row['nama_rak'] ?: '-') ?>
                                        </span>
                                    </div>
                                </div>

                                <div class="book-actions">
                                    <button class="btn btn-warning"
                                        onclick='openEditModal(<?= json_encode($row, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                        <span class="material-icons-outlined" style="font-size:16px;">edit</span> Edit
                                    </button>
                                    <a href="#"
                                        class="btn btn-danger js-delete-ebook"
                                        data-delete-url="ebook.php?do=hapus&id=<?= $row['id'] ?>&token=<?= $csrfToken ?>"
                                        data-book-title="<?= htmlspecialchars($row['judul'], ENT_QUOTES, 'UTF-8') ?>">
                                        <span class="material-icons-outlined" style="font-size:16px;">delete</span> Hapus
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div
                        style="grid-column: 1 / -1; background: rgba(255,255,255,0.02); border: 1px dashed var(--glass-border); border-radius: 12px; padding: 48px; text-align: center; color: var(--text-muted);">
                        <span class="material-icons-outlined"
                            style="font-size: 48px; opacity: 0.5; margin-bottom: 12px;">search_off</span>
                        <div style="font-size: 16px; font-weight: 500;">Tidak ada data E-Book yang ditemukan.</div>
                        <div style="font-size: 13px; margin-top: 4px;">Coba sesuaikan kata kunci pencarian atau tambah E-Book
                            baru.</div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>


    <!-- Modal Lihat Cover (Fullscreen) -->
    <div class="modal-overlay" id="coverModal" onclick="closeModal('coverModal')">
        <div onclick="event.stopPropagation()" style="position:relative; max-width:380px; width:100%;">
            <button class="modal-close" onclick="closeModal('coverModal')"
                style="position:absolute; top:-16px; right:-16px; background:rgba(0,0,0,0.6); border-radius:50%; width:32px; height:32px; display:flex; align-items:center; justify-content:center; color:white;">
                &times;
            </button>
            <img id="coverModalImg" src="" alt=""
                style="width:100%; border-radius: 10px; box-shadow:0 8px 40px rgba(0,0,0,0.5);">
            <p id="coverModalTitle"
                style="text-align:center; margin-top:12px; color:var(--text-primary); font-weight:600;"></p>
        </div>
    </div>

    <!-- Modal Tambah E-Book -->
    <div class="modal-overlay" id="addModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Tambah E-Book Baru</h3>
                <button class="modal-close" onclick="closeModal('addModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" action="ebook.php" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="add">

                    <!-- Upload Cover -->
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">📷 Foto Cover E-Book</label>
                            <div class="cover-upload-area" id="addCoverArea">
                                <input type="file" name="cover" id="addCoverInput"
                                    accept="image/jpeg,image/png,image/webp,image/gif"
                                    onchange="previewCover(this, 'addCoverPreview', 'addCoverArea')">
                                <div class="cover-placeholder" id="addCoverPreview">
                                    <span class="material-icons-outlined">add_photo_alternate</span>
                                    <div style="font-size:13px; font-weight:500;">Klik untuk pilih foto cover</div>
                                    <div style="font-size:11px;">JPG, PNG, WebP • Maks 2MB</div>
                                </div>
                            </div>
                        </div>

                        <!-- Upload E-Book -->
                        <div class="form-group">
                            <label class="form-label">📄 File Koleksi Digital / E-Book</label>
                            <div class="cover-upload-area" id="addEbookArea"
                                style="border-color: rgba(59, 130, 246, 0.4); background: rgba(59, 130, 246, 0.03);">
                                <input type="file" name="file_ebook" id="addEbookInput" accept=".pdf,.epub"
                                    onchange="previewEbook(this, 'addEbookPreview', 'addEbookArea')">
                                <div class="cover-placeholder" id="addEbookPreview">
                                    <span class="material-icons-outlined" style="color: #3b82f6;">picture_as_pdf</span>
                                    <div style="font-size:13px; font-weight:500;">Pilih file PDF atau EPUB * (Wajib)
                                    </div>
                                    <div style="font-size:11px;">Maksimal 10MB</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Judul E-Book *</label>
                        <input type="text" name="judul" class="form-control" required>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Kategori</label>
                            <select name="kategori_id" id="add_kategori_id" class="form-control"
                                onchange="toggleKategoriBaru(this, 'add_kategori_baru_wrap')">
                                <option value="">-- Pilih Kategori --</option>
                                <?php foreach ($allKategori as $kat): ?>
                                    <option value="<?= $kat['id'] ?>"><?= htmlspecialchars($kat['nama_kategori']) ?>
                                    </option>
                                <?php endforeach; ?>
                                <option value="__baru__">➕ Tambah Kategori Baru...</option>
                            </select>
                            <div id="add_kategori_baru_wrap" style="display:none; margin-top:8px;">
                                <input type="text" name="kategori_baru" id="add_kategori_baru" class="form-control"
                                    placeholder="Ketik nama kategori baru..."
                                    style="border-color: var(--primary-light);">
                                <div style="font-size:11px; color:var(--text-muted); margin-top:4px;">Kategori baru akan
                                    otomatis disimpan ke database.</div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Penulis *</label>
                            <input type="text" name="penulis" class="form-control" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Penerbit</label>
                            <input type="text" name="penerbit" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Tahun Terbit</label>
                            <input type="number" name="tahun_terbit" class="form-control" min="1900"
                                max="<?= date('Y') ?>">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">ISBN</label>
                            <input type="text" name="isbn" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Jumlah Total (E-Book)</label>
                            <input type="number" name="jumlah_total" class="form-control" min="1" required>
                            <div style="font-size:11px; color:var(--text-muted); margin-top:4px;">Stok lisensi digital.
                            </div>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Posisi Rak</label>
                            <select name="rak_id" id="add_rak_id" class="form-control">
                                <option value="">-- Pilih Rak --</option>
                                <?php foreach ($allRak as $r): ?>
                                    <option value="<?= $r['id'] ?>">
                                        <?= htmlspecialchars($r['nama_rak']) ?> (
                                        <?= htmlspecialchars($r['lokasi'] ?: '-') ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Deskripsi / Sinopsis</label>
                        <textarea name="deskripsi" class="form-control" rows="3"></textarea>
                    </div>

                    <div style="display:flex; justify-content:flex-end; gap:12px; margin-top: 24px;">
                        <button type="button" class="btn" style="background:var(--glass); color:white;"
                            onclick="closeModal('addModal')">Batal</button>
                        <button type="submit" class="btn btn-primary">
                            <span class="material-icons-outlined" style="font-size:16px;">save</span>
                            Simpan E-Book
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Edit E-Book -->
    <div class="modal-overlay" id="editModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Edit E-Book</h3>
                <button class="modal-close" onclick="closeModal('editModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" action="ebook.php" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" id="edit_id">
                    <input type="hidden" name="hapus_cover" id="edit_hapus_cover" value="0">
                    <input type="hidden" name="hapus_ebook" id="edit_hapus_ebook" value="0">

                    <!-- Upload / Preview Cover & Ebook -->
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">📷 Foto Cover E-Book</label>
                            <div class="cover-upload-area" id="editCoverArea">
                                <input type="file" name="cover" id="editCoverInput"
                                    accept="image/jpeg,image/png,image/webp,image/gif"
                                    onchange="previewCover(this, 'editCoverPreview', 'editCoverArea')">
                                <div class="cover-placeholder" id="editCoverPreview">
                                    <span class="material-icons-outlined">add_photo_alternate</span>
                                    <div style="font-size:13px; font-weight:500;">Klik untuk ganti foto cover</div>
                                    <div style="font-size:11px;">JPG, PNG, WebP • Maks 2MB</div>
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">📄 File Koleksi Digital / E-Book</label>
                            <div class="cover-upload-area" id="editEbookArea"
                                style="border-color: rgba(59, 130, 246, 0.4); background: rgba(59, 130, 246, 0.03);">
                                <input type="file" name="file_ebook" id="editEbookInput" accept=".pdf,.epub"
                                    onchange="previewEbook(this, 'editEbookPreview', 'editEbookArea')">
                                <div class="cover-placeholder" id="editEbookPreview">
                                    <span class="material-icons-outlined" style="color: #3b82f6;">picture_as_pdf</span>
                                    <div style="font-size:13px; font-weight:500;">Ganti PDF atau EPUB</div>
                                    <div style="font-size:11px;">Maksimal 10MB</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Judul E-Book *</label>
                        <input type="text" name="judul" id="edit_judul" class="form-control" required>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Kategori</label>
                            <select name="kategori_id" id="edit_kategori_id" class="form-control"
                                onchange="toggleKategoriBaru(this, 'edit_kategori_baru_wrap')">
                                <option value="">-- Pilih Kategori --</option>
                                <?php foreach ($allKategori as $kat): ?>
                                    <option value="<?= $kat['id'] ?>"><?= htmlspecialchars($kat['nama_kategori']) ?>
                                    </option>
                                <?php endforeach; ?>
                                <option value="__baru__">➕ Tambah Kategori Baru...</option>
                            </select>
                            <div id="edit_kategori_baru_wrap" style="display:none; margin-top:8px;">
                                <input type="text" name="kategori_baru" id="edit_kategori_baru" class="form-control"
                                    placeholder="Ketik nama kategori baru..."
                                    style="border-color: var(--primary-light);">
                                <div style="font-size:11px; color:var(--text-muted); margin-top:4px;">Kategori baru akan
                                    otomatis disimpan ke database.</div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Penulis *</label>
                            <input type="text" name="penulis" id="edit_penulis" class="form-control" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Penerbit</label>
                            <input type="text" name="penerbit" id="edit_penerbit" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Tahun Terbit</label>
                            <input type="number" name="tahun_terbit" id="edit_tahun_terbit" class="form-control"
                                min="1900" max="<?= date('Y') ?>">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">ISBN</label>
                            <input type="text" name="isbn" id="edit_isbn" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Jumlah Total (E-Book)</label>
                            <input type="number" name="jumlah_total" id="edit_jumlah_total" class="form-control" min="1"
                                required>
                            <div style="font-size:11px; color:var(--text-muted); margin-top:4px;">Stok lisensi digital.
                            </div>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Posisi Rak</label>
                            <select name="rak_id" id="edit_rak_id" class="form-control">
                                <option value="">-- Pilih Rak --</option>
                                <?php foreach ($allRak as $r): ?>
                                    <option value="<?= $r['id'] ?>">
                                        <?= htmlspecialchars($r['nama_rak']) ?> (
                                        <?= htmlspecialchars($r['lokasi'] ?: '-') ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Deskripsi / Sinopsis</label>
                        <textarea name="deskripsi" id="edit_deskripsi" class="form-control" rows="3"></textarea>
                    </div>

                    <div style="display:flex; justify-content:flex-end; gap:12px; margin-top: 24px;">
                        <button type="button" class="btn" style="background:var(--glass); color:white;"
                            onclick="closeModal('editModal')">Batal</button>
                        <button type="submit" class="btn btn-primary">
                            <span class="material-icons-outlined" style="font-size:16px;">save</span>
                            Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="deleteConfirmModal">
        <div class="modal-content" style="max-width:460px;">
            <div class="modal-header">
                <h3 class="modal-title">Konfirmasi Hapus E-Book</h3>
                <button class="modal-close" onclick="closeModal('deleteConfirmModal')">&times;</button>
            </div>
            <div class="modal-body" style="display:flex; flex-direction:column; gap:12px;">
                <p style="margin:0; color:var(--text-secondary); line-height:1.6;">
                    E-Book <strong id="deleteBookTitle" style="color:#fca5a5;"></strong> akan dihapus permanen.
                    Data peminjaman terkait juga ikut terhapus.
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
        // ========================
        // Modal Open / Close
        // ========================
        function openModal(id) {
            document.getElementById(id).classList.add('active');
        }

        function closeModal(id) {
            document.getElementById(id).classList.remove('active');
            if (id === 'deleteConfirmModal') {
                const confirmBtn = document.getElementById('confirmDeleteBtn');
                confirmBtn.dataset.deleteUrl = '';
            }
        }

        // ========================
        // Toggle Input Kategori Baru
        // ========================
        function toggleKategoriBaru(selectEl, wrapId) {
            const wrap = document.getElementById(wrapId);
            const inputEl = wrap.querySelector('input[type="text"]');
            if (selectEl.value === '__baru__') {
                wrap.style.display = 'block';
                inputEl.required = true;
                inputEl.focus();
            } else {
                wrap.style.display = 'none';
                inputEl.required = false;
                inputEl.value = '';
            }
        }

        // ========================
        // Preview Cover Upload
        // ========================
        function previewCover(input, previewId, areaId) {
            const preview = document.getElementById(previewId);
            const area = document.getElementById(areaId);

            if (input.files && input.files[0]) {
                const file = input.files[0];
                const reader = new FileReader();

                // Validasi ukuran
                if (file.size > 2 * 1024 * 1024) {
                    alert('Ukuran foto tidak boleh lebih dari 2MB!');
                    input.value = '';
                    return;
                }

                reader.onload = function(e) {
                    preview.innerHTML = `
                        <div class="cover-preview-wrap">
                            <img src="${e.target.result}" class="cover-preview-img" alt="Preview Cover">
                            <div class="cover-change-hint">📁 ${file.name}</div>
                            <div class="cover-change-hint">Klik area ini untuk ganti foto</div>
                        </div>`;
                    area.style.borderColor = 'var(--primary-light)';
                    area.style.background = 'rgba(20,184,166,0.05)';
                };
                reader.readAsDataURL(file);
            }
        }

        // ========================
        // Preview Ebook Upload
        // ========================
        function previewEbook(input, previewId, areaId) {
            const preview = document.getElementById(previewId);
            const area = document.getElementById(areaId);

            if (input.files && input.files[0]) {
                const file = input.files[0];

                if (file.size > 10 * 1024 * 1024) {
                    alert('Ukuran E-Book tidak boleh lebih dari 10MB!');
                    input.value = '';
                    return;
                }

                preview.innerHTML = `
                    <div class="cover-preview-wrap">
                        <span class="material-icons-outlined" style="font-size: 42px; color: #3b82f6;">task</span>
                        <div class="cover-change-hint" style="color:#e2e8f0; font-weight:600;">📁 ${file.name}</div>
                        <div class="cover-change-hint">Klik area ini untuk ganti file</div>
                    </div>`;
                area.style.borderColor = '#3b82f6';
                area.style.background = 'rgba(59, 130, 246, 0.05)';
            }
        }

        // ========================
        // Open Edit Modal
        // ========================
        function openEditModal(data) {
            document.getElementById('edit_id').value = data.id;
            document.getElementById('edit_judul').value = data.judul;
            document.getElementById('edit_kategori_id').value = data.kategori_id || '';
            document.getElementById('edit_penulis').value = data.penulis;
            document.getElementById('edit_penerbit').value = data.penerbit || '';
            document.getElementById('edit_tahun_terbit').value = data.tahun_terbit || '';
            document.getElementById('edit_isbn').value = data.isbn || '';
            document.getElementById('edit_jumlah_total').value = data.jumlah_total;
            document.getElementById('edit_rak_id').value = data.rak_id || '';
            document.getElementById('edit_deskripsi').value = data.deskripsi || '';
            document.getElementById('edit_hapus_cover').value = '0';
            document.getElementById('edit_hapus_ebook').value = '0';

            // Reset file input
            document.getElementById('editCoverInput').value = '';
            document.getElementById('editEbookInput').value = '';

            // Tampilkan cover lama jika ada
            const preview = document.getElementById('editCoverPreview');
            const area = document.getElementById('editCoverArea');

            if (data.cover) {
                const coverPath = `../uploads/covers/${data.cover}`;
                preview.innerHTML = `
                    <div class="cover-preview-wrap">
                        <img src="${coverPath}" class="cover-preview-img" alt="Cover Buku"
                            onerror="this.parentElement.innerHTML='<span class=\\'material-icons-outlined\\' style=\\'font-size:36px;color:var(--primary-light);\\'>broken_image</span><div style=\\'font-size:12px;color:var(--text-muted);\\'>Cover tidak ditemukan</div>'">
                        <div class="cover-change-hint">Klik area ini untuk ganti foto</div>
                        <button type="button" class="remove-cover-btn" onclick="removeCover(event)">
                            <span class="material-icons-outlined" style="font-size:12px;">delete</span>
                            Hapus Cover
                        </button>
                    </div>`;
                area.style.borderColor = 'var(--primary-light)';
                area.style.background = 'rgba(20,184,166,0.05)';
            } else {
                preview.innerHTML = `
                    <span class="material-icons-outlined">add_photo_alternate</span>
                    <div style="font-size:13px; font-weight:500;">Klik untuk pilih foto cover</div>
                    <div style="font-size:11px;">JPG, PNG, WebP • Maks 2MB</div>`;
                area.style.borderColor = '';
                area.style.background = '';
            }

            // Tampilkan Ebook lama jika ada
            const ebookPreview = document.getElementById('editEbookPreview');
            const ebookArea = document.getElementById('editEbookArea');

            if (data.file_ebook) {
                ebookPreview.innerHTML = `
                    <div class="cover-preview-wrap">
                        <span class="material-icons-outlined" style="font-size: 42px; color: #3b82f6;">task</span>
                        <div class="cover-change-hint" style="color:#e2e8f0; font-weight:600;" title="${data.file_ebook}">E-Book Tersimpan</div>
                        <div class="cover-change-hint">Klik area ini untuk ganti file</div>
                        <button type="button" class="remove-cover-btn" style="color: #ef4444; border-color: rgba(239, 68, 68, 0.4);" onclick="removeEbook(event)">
                            <span class="material-icons-outlined" style="font-size:12px;">delete</span>
                            Hapus E-Book
                        </button>
                    </div>`;
                ebookArea.style.borderColor = '#3b82f6';
                ebookArea.style.background = 'rgba(59, 130, 246, 0.05)';
            } else {
                ebookPreview.innerHTML = `
                    <span class="material-icons-outlined" style="color: #3b82f6;">picture_as_pdf</span>
                    <div style="font-size:13px; font-weight:500;">Ganti PDF atau EPUB (Opsional)</div>
                    <div style="font-size:11px;">Maksimal 10MB</div>`;
                ebookArea.style.borderColor = 'rgba(59, 130, 246, 0.4)';
                ebookArea.style.background = 'rgba(59, 130, 246, 0.03)';
            }

            openModal('editModal');
        }

        function openDeleteModal(url, title) {
            const confirmBtn = document.getElementById('confirmDeleteBtn');
            confirmBtn.dataset.deleteUrl = url;
            document.getElementById('deleteBookTitle').textContent = `"${title}"`;
            openModal('deleteConfirmModal');
            return false;
        }

        document.getElementById('confirmDeleteBtn').addEventListener('click', function(e) {
            e.preventDefault();
            const targetUrl = this.dataset.deleteUrl || '';
            if (targetUrl) {
                window.location.href = targetUrl;
            }
        });

        document.querySelectorAll('.js-delete-ebook').forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                openDeleteModal(this.dataset.deleteUrl, this.dataset.bookTitle || 'e-book ini');
            });
        });

        // Hapus cover dari form edit
        function removeCover(e) {
            e.stopPropagation();
            document.getElementById('edit_hapus_cover').value = '1';
            document.getElementById('editCoverInput').value = '';

            const preview = document.getElementById('editCoverPreview');
            const area = document.getElementById('editCoverArea');
            preview.innerHTML = `
                <span class="material-icons-outlined">add_photo_alternate</span>
                <div style="font-size:13px; font-weight:500;">Cover akan dihapus</div>
                <div style="font-size:11px;">Klik untuk pilih foto baru</div>`;
            area.style.borderColor = '#ef4444';
            area.style.background = 'rgba(239,68,68,0.04)';
        }

        // Hapus ebook dari form edit
        function removeEbook(e) {
            e.stopPropagation();
            document.getElementById('edit_hapus_ebook').value = '1';
            document.getElementById('editEbookInput').value = '';

            const preview = document.getElementById('editEbookPreview');
            const area = document.getElementById('editEbookArea');
            preview.innerHTML = `
                <span class="material-icons-outlined" style="color: #ef4444;">picture_as_pdf</span>
                <div style="font-size:13px; font-weight:500; color: #ef4444;">E-Book akan dihapus</div>
                <div style="font-size:11px;">Klik untuk pilih file baru</div>`;
            area.style.borderColor = '#ef4444';
            area.style.background = 'rgba(239,68,68,0.04)';
        }


        // ========================
        // Modal Lihat Cover Besar
        // ========================
        function showCoverModal(src, title) {
            document.getElementById('coverModalImg').src = src;
            document.getElementById('coverModalTitle').textContent = title;
            openModal('coverModal');
        }

        // Tutup modal saat klik diluar
        document.querySelectorAll('.modal-overlay').forEach(overlay => {
            overlay.addEventListener('click', function(e) {
                if (e.target === this && this.id !== 'coverModal') {
                    this.classList.remove('active');
                }
            });
        });
    </script>
</body>

</html>
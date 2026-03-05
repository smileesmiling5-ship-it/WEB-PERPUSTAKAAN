<?php

/**
 * Proses Autentikasi Login
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once 'config.php';

// Hanya terima POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php");
    exit();
}

// Ambil data dari form
$username = sanitize($conn, $_POST['username'] ?? '');
$password = $_POST['password'] ?? '';
$aksesRole = sanitize($conn, $_POST['akses_role'] ?? '');
$allowedRoles = ['admin', 'siswa'];
$returnTo = basename($_POST['return_to'] ?? 'index.php');
$allowedReturnTo = ['index.php', 'login-admin.php', 'login-siswa.php'];
if (!in_array($returnTo, $allowedReturnTo, true)) {
    $returnTo = 'index.php';
}
$redirectBase = $returnTo;
$lockRole = sanitize($conn, $_POST['lock_role'] ?? '');
if (!empty($lockRole) && in_array($lockRole, $allowedRoles, true)) {
    $aksesRole = $lockRole;
}

// Validasi input kosong
if (empty($username) || empty($password)) {
    header("Location: {$redirectBase}?error=empty");
    exit();
}

if (empty($aksesRole) || !in_array($aksesRole, $allowedRoles, true)) {
    header("Location: {$redirectBase}?error=role");
    exit();
}

// Query cari user berdasarkan username ATAU email
$stmt = $conn->prepare("SELECT id, nama, username, email, password, role, status, foto_profil FROM users WHERE (username = ? OR email = ?) LIMIT 1");
$stmt->bind_param("ss", $username, $username);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 1) {
    $user = $result->fetch_assoc();

    // Verifikasi password
    if (password_verify($password, $user['password'])) {
        // Cek status
        if ($user['status'] === 'pending') {
            header("Location: {$redirectBase}?error=pending");
            exit();
        } elseif ($user['status'] === 'nonaktif') {
            header("Location: {$redirectBase}?error=nonaktif");
            exit();
        }

        if ($user['role'] !== $aksesRole) {
            header("Location: {$redirectBase}?error=akses&user=" . urlencode($username));
            exit();
        }

        // Set session
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['nama'] = $user['nama'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['foto_profil'] = $user['foto_profil'] ?? null;
        $_SESSION['login_time'] = time();

        // Redirect berdasarkan role
        switch ($user['role']) {
            case 'admin':
                header("Location: admin/dashboard.php");
                break;
            case 'siswa':
                header("Location: siswa/dashboard.php");
                break;
            default:
                header("Location: {$redirectBase}?error=role");
                break;
        }
        exit();
    } else {
        // Password salah
        header("Location: {$redirectBase}?error=invalid&user=" . urlencode($username));
        exit();
    }
} else {
    // User tidak ditemukan
    header("Location: {$redirectBase}?error=invalid&user=" . urlencode($username));
    exit();
}

$stmt->close();
$conn->close();

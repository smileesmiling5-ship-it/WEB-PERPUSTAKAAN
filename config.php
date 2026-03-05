<?php
/**
 * Konfigurasi Database & Session
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

// Start session
session_start();

// Timezone
date_default_timezone_set('Asia/Pontianak');

// Database Configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'perpustakaan_digital');

// Base URL
define('BASE_URL', 'http://localhost/WEB%20PERPUSTAKAAN/');

// Koneksi Database
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Cek koneksi
if ($conn->connect_error) {
    die("Koneksi database gagal: " . $conn->connect_error);
}

// Set charset
$conn->set_charset("utf8mb4");

/**
 * Fungsi untuk cek apakah user sudah login
 */
function isLoggedIn()
{
    return isset($_SESSION['user_id']);
}

/**
 * Fungsi untuk cek role user
 */
function checkRole($role)
{
    if (!isLoggedIn() || $_SESSION['role'] !== $role) {
        header("Location: " . BASE_URL . "index.php?error=unauthorized");
        exit();
    }
}

/**
 * Fungsi untuk sanitasi input
 */
function sanitize($conn, $data)
{
    return htmlspecialchars(mysqli_real_escape_string($conn, trim($data)));
}

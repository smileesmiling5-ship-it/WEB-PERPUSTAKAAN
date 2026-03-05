<?php

/**
 * Halaman Login
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once 'config.php';

// Jika sudah login, redirect ke dashboard
if (isLoggedIn()) {
    switch ($_SESSION['role']) {
        case 'admin':
            header("Location: admin/dashboard.php");
            break;
        case 'siswa':
            header("Location: siswa/dashboard.php");
            break;
    }
    exit();
}

// Handle pesan error & success
$error = '';
$success = '';

if (isset($_GET['error'])) {
    switch ($_GET['error']) {
        case 'empty':
            $error = 'Username dan password harus diisi!';
            break;
        case 'invalid':
            $error = 'Username atau password salah!';
            break;
        case 'unauthorized':
            $error = 'Anda tidak memiliki akses!';
            break;
        case 'pending':
            $error = 'Akun Anda sedang menunggu persetujuan Admin.';
            break;
        case 'nonaktif':
            $error = 'Akun Anda telah dinonaktifkan.';
            break;
        case 'role':
            $error = 'Role tidak valid!';
            break;
        case 'akses':
            $error = 'Akses login tidak sesuai dengan role akun.';
            break;
        default:
            $error = 'Terjadi kesalahan!';
            break;
    }
}

if (isset($_GET['msg'])) {
    switch ($_GET['msg']) {
        case 'logout':
            $success = 'Anda berhasil logout.';
            break;
        case 'reset':
            $success = 'Permintaan reset password telah dikirim.';
            break;
    }
}

$selectedRole = $_GET['role'] ?? 'admin';
if (!in_array($selectedRole, ['admin', 'siswa'], true)) {
    $selectedRole = 'admin';
}

$isLockedAccess = isset($_GET['lock']) && $_GET['lock'] === '1';
$selfPage = basename($_SERVER['PHP_SELF']);
$loginRoleLabel = [
    'admin' => 'Admin',
    'siswa' => 'Siswa'
];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Sistem Informasi Perpustakaan Digital MAN Kapuas - Login">
    <title>Login — Perpustakaan Digital MAN Kapuas</title>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Poppins:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet">

    <!-- Material Icons -->
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet">

    <!-- Custom CSS -->
    <link rel="stylesheet" href="assets/css/login.css?v=<?= filemtime(__DIR__ . '/assets/css/login.css') ?>">
</head>

<body>

    <!-- Animated Background -->
    <div class="bg-animation"></div>

    <!-- Floating Particles -->
    <div class="particles">
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
    </div>

    <!-- Login Container -->
    <div class="login-container">
        <div class="login-card">

            <!-- Logo & Title -->
            <div class="logo-section">
                <div class="logo-wrapper">
                    <img src="assets/images/logo.png" alt="Logo MAN Kapuas" class="login-logo-image">
                </div>
                <div class="school-name">MAN Kapuas</div>
                <h1 class="system-title">
                    Perpustakaan <span>Digital</span>
                </h1>
                <p class="system-subtitle">Sistem Informasi Perpustakaan Digital</p>
            </div>

            <!-- Alert Messages -->
            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <span class="material-icons-outlined alert-icon">error_outline</span>
                    <span>
                        <?= htmlspecialchars($error) ?>
                    </span>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success">
                    <span class="material-icons-outlined alert-icon">check_circle_outline</span>
                    <span>
                        <?= htmlspecialchars($success) ?>
                    </span>
                </div>
            <?php endif; ?>

            <?php if ($isLockedAccess): ?>
                <!-- Login Form -->
                <form id="loginForm" action="auth.php" method="POST" autocomplete="off">

                    <!-- Username / Email -->
                    <div class="form-group">
                        <label class="form-label" for="username">Email / Username</label>
                        <div class="input-wrapper">
                            <input type="text" id="username" name="username" class="form-input"
                                placeholder="Masukkan email atau username" required autofocus
                                value="<?= isset($_GET['user']) ? htmlspecialchars($_GET['user']) : '' ?>">
                            <span class="material-icons-outlined input-icon">person_outline</span>
                        </div>
                    </div>

                    <!-- Password -->
                    <div class="form-group">
                        <label class="form-label" for="password">Password</label>
                        <div class="input-wrapper">
                            <input type="password" id="password" name="password" class="form-input"
                                placeholder="Masukkan password" required>
                            <span class="material-icons-outlined input-icon">lock_outline</span>
                            <button type="button" class="toggle-password" onclick="togglePassword()"
                                aria-label="Toggle password visibility">
                                <span class="material-icons-outlined" id="eyeIcon">visibility_off</span>
                            </button>
                        </div>
                    </div>

                    <!-- Forgot Password -->
                    <div class="form-footer">
                        <a href="lupa_password.php" class="forgot-link">Lupa Kata Sandi?</a>
                    </div>

                    <!-- Pilih Akses -->
                    <div class="role-info role-picker">
                        <div class="role-info-label">Akses Login</div>
                        <div class="role-badges">
                            <span class="role-badge <?= htmlspecialchars($selectedRole) ?> role-option active">
                                <?= $loginRoleLabel[$selectedRole] ?>
                            </span>
                        </div>
                        <input type="hidden" name="akses_role" id="aksesRole" value="<?= $selectedRole ?>">
                        <input type="hidden" name="return_to" value="<?= htmlspecialchars($selfPage) ?>">
                        <input type="hidden" name="lock_role" value="<?= htmlspecialchars($selectedRole) ?>">
                    </div>

                    <!-- Login Button -->
                    <button type="submit" class="btn-login" id="btnLogin">
                        <span class="btn-text">
                            <span class="material-icons-outlined" style="font-size:20px">login</span>
                            Masuk
                        </span>
                        <div class="spinner"></div>
                    </button>
                </form>
            <?php else: ?>
                <div class="portal-access">
                    <div class="portal-title">Masuk Sesuai Akun</div>
                    <div class="portal-subtitle">Pilih salah satu agar tidak salah halaman.</div>
                    <div class="portal-grid">
                        <a href="login-admin.php" class="portal-btn admin">
                            <span class="portal-icon-wrap">
                                <span class="material-icons-outlined">admin_panel_settings</span>
                            </span>
                            <span class="portal-text">
                                <strong>Masuk sebagai Admin</strong>
                                <small>Kelola sistem</small>
                            </span>
                        </a>
                        <a href="login-siswa.php" class="portal-btn siswa">
                            <span class="portal-icon-wrap">
                                <span class="material-icons-outlined">school</span>
                            </span>
                            <span class="portal-text">
                                <strong>Masuk sebagai Siswa</strong>
                                <small>Pinjam dan baca buku</small>
                            </span>
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Register Link -->
            <div
                style="text-align:center; margin-top:16px; padding-top:16px; border-top:1px solid rgba(255,255,255,0.06);">
                <a href="register.php"
                    style="color:rgba(255,255,255,0.5); text-decoration:none; font-size:13px; font-family:'Inter',sans-serif; transition:color 0.2s;">
                    Belum punya akun? <span style="color:#14b8a6; font-weight:600;">Daftar Sekarang</span>
                </a>
            </div>

        </div>

        <!-- Copyright -->
        <div class="copyright">
            &copy;
            <?= date('Y') ?> <a href="#">MAN Kapuas</a> — Perpustakaan Digital
        </div>
    </div>

    <!-- JavaScript -->
    <script>
        // Toggle Password Visibility
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const eyeIcon = document.getElementById('eyeIcon');

            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                eyeIcon.textContent = 'visibility';
            } else {
                passwordInput.type = 'password';
                eyeIcon.textContent = 'visibility_off';
            }
        }

        // Loading state on form submit
        const loginFormEl = document.getElementById('loginForm');
        if (loginFormEl) {
            loginFormEl.addEventListener('submit', function (e) {
                const btn = document.getElementById('btnLogin');
                btn.classList.add('loading');
                btn.disabled = true;
            });
        }

        // Auto-hide alerts after 5 seconds
        document.querySelectorAll('.alert').forEach(function (alert) {
            setTimeout(function () {
                alert.style.transition = 'all 0.4s ease';
                alert.style.opacity = '0';
                alert.style.transform = 'translateY(-10px)';
                setTimeout(function () {
                    alert.remove();
                }, 400);
            }, 5000);
        });

        // Role picker
        const roleInput = document.getElementById('aksesRole');
        if (roleInput) {
            document.querySelectorAll('button.role-option').forEach((btn) => {
                btn.addEventListener('click', () => {
                    document.querySelectorAll('button.role-option').forEach(b => b.classList.remove('active'));
                    btn.classList.add('active');
                    roleInput.value = btn.dataset.role;
                });
            });
        }
    </script>
</body>

</html>
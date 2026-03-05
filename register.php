<?php
/**
 * Registrasi Akun Siswa
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once 'config.php';

// Redirect jika sudah login
if (isLoggedIn()) {
    $role = $_SESSION['role'];
    header("Location: $role/dashboard.php");
    exit();
}

$message = '';
$messageType = '';
$formData = ['nama' => '', 'username' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim($_POST['nama'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    $formData = ['nama' => $nama, 'username' => $username, 'email' => $email];

    // Validasi
    if (empty($nama) || empty($username) || empty($email) || empty($password) || empty($confirmPassword)) {
        $message = 'Semua field harus diisi!';
        $messageType = 'danger';
    } elseif (strlen($nama) < 3) {
        $message = 'Nama lengkap minimal 3 karakter!';
        $messageType = 'danger';
    } elseif (strlen($username) < 4) {
        $message = 'Username minimal 4 karakter!';
        $messageType = 'danger';
    } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        $message = 'Username hanya boleh huruf, angka, dan underscore!';
        $messageType = 'danger';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Format email tidak valid!';
        $messageType = 'danger';
    } elseif (strlen($password) < 6) {
        $message = 'Password minimal 6 karakter!';
        $messageType = 'danger';
    } elseif ($password !== $confirmPassword) {
        $message = 'Password dan konfirmasi tidak cocok!';
        $messageType = 'danger';
    } else {
        // Cek username sudah dipakai
        $stmtCheck = $conn->prepare("SELECT id FROM users WHERE username = ?");
        $stmtCheck->bind_param("s", $username);
        $stmtCheck->execute();
        if ($stmtCheck->get_result()->num_rows > 0) {
            $message = 'Username sudah digunakan, pilih yang lain!';
            $messageType = 'danger';
        } else {
            // Cek email sudah dipakai
            $stmtCheck2 = $conn->prepare("SELECT id FROM users WHERE email = ?");
            $stmtCheck2->bind_param("s", $email);
            $stmtCheck2->execute();
            if ($stmtCheck2->get_result()->num_rows > 0) {
                $message = 'Email sudah terdaftar!';
                $messageType = 'danger';
            } else {
                // Simpan user baru (role = siswa, status = pending)
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $role = 'siswa';
                $status = 'pending';

                $stmtInsert = $conn->prepare("INSERT INTO users (nama, username, email, password, role, status) VALUES (?, ?, ?, ?, ?, ?)");
                $stmtInsert->bind_param("ssssss", $nama, $username, $email, $hashedPassword, $role, $status);

                if ($stmtInsert->execute()) {
                    $message = 'Registrasi berhasil! Akun Anda sedang diproses dan menunggu persetujuan Admin.';
                    $messageType = 'success';
                    $formData = ['nama' => '', 'username' => '', 'email' => ''];
                } else {
                    $message = 'Terjadi kesalahan saat mendaftar. Silakan coba lagi.';
                    $messageType = 'danger';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun — Perpustakaan Digital MAN Kapuas</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Poppins:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/login.css">
    <style>
        /* Registration-specific styles */
        .login-card {
            max-width: 460px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .pass-requirements {
            margin-top: 8px;
            padding: 10px 14px;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.06);
            border-radius: 8px;
        }

        .pass-req-title {
            font-size: 10px;
            color: rgba(255, 255, 255, 0.4);
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 6px;
        }

        .pass-req-item {
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 11px;
            color: rgba(255, 255, 255, 0.35);
            margin-bottom: 3px;
            transition: color 0.3s;
        }

        .pass-req-item .material-icons-outlined {
            font-size: 14px;
        }

        .pass-req-item.valid {
            color: #4ade80;
        }

        .divider {
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 20px 0;
        }

        .divider-line {
            flex: 1;
            height: 1px;
            background: rgba(255, 255, 255, 0.08);
        }

        .divider-text {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.3);
        }

        .login-link {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            text-decoration: none;
            color: var(--text-primary, #e2e8f0);
            font-size: 14px;
            padding: 12px;
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            transition: all 0.3s;
            font-family: 'Inter', sans-serif;
        }

        .login-link:hover {
            background: rgba(255, 255, 255, 0.04);
            border-color: rgba(255, 255, 255, 0.15);
        }

        .login-link span.highlight {
            color: #14b8a6;
            font-weight: 600;
        }

        /* Success state */
        .success-wrapper {
            text-align: center;
            padding: 20px 0;
        }

        .success-icon {
            width: 70px;
            height: 70px;
            margin: 0 auto 16px;
            background: rgba(34, 197, 94, 0.12);
            border: 2px solid rgba(34, 197, 94, 0.3);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            animation: successPop 0.5s ease-out;
        }

        .success-icon .material-icons-outlined {
            font-size: 34px;
            color: #4ade80;
        }

        @keyframes successPop {
            0% {
                transform: scale(0);
                opacity: 0;
            }

            60% {
                transform: scale(1.15);
            }

            100% {
                transform: scale(1);
                opacity: 1;
            }
        }

        .success-msg {
            font-size: 14px;
            color: rgba(255, 255, 255, 0.6);
            margin-bottom: 20px;
        }

        @media (max-width: 480px) {
            .form-row {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>
    <div class="bg-animation"></div>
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
    </div>

    <div class="login-container">
        <div class="login-card">
            <div class="logo-section">
                <div class="logo-wrapper">
                    <span class="material-icons-outlined logo-icon">person_add</span>
                </div>
                <h1 class="system-title">Daftar <span>Akun Baru</span></h1>
                <p class="system-subtitle">Perpustakaan Digital MAN Kapuas</p>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-<?= $messageType ?>">
                    <span class="material-icons-outlined alert-icon">
                        <?= $messageType === 'success' ? 'check_circle_outline' : 'error_outline' ?>
                    </span>
                    <span>
                        <?= htmlspecialchars($message) ?>
                    </span>
                </div>
            <?php endif; ?>

            <?php if ($messageType === 'success'): ?>
                <!-- Success State -->
                <div class="success-wrapper">
                    <div class="success-icon">
                        <span class="material-icons-outlined">check</span>
                    </div>
                    <p class="success-msg">Akun berhasil dibuat. Silakan tunggu konfirmasi dari Admin Perpustakaan sampai
                        status akun Anda disetujui untuk dapat melakukan proses login.
                    </p>
                    <a href="index.php" class="btn-login"
                        style="display:flex;align-items:center;justify-content:center;gap:8px;text-decoration:none;">
                        <span class="material-icons-outlined" style="font-size:20px">login</span>
                        Login Sekarang
                    </a>
                </div>
            <?php else: ?>
                <!-- Registration Form -->
                <form action="register.php" method="POST" id="regForm">
                    <div class="form-group">
                        <label class="form-label" for="nama">Nama Lengkap</label>
                        <div class="input-wrapper">
                            <input type="text" id="nama" name="nama" class="form-input" placeholder="Masukkan nama lengkap"
                                required value="<?= htmlspecialchars($formData['nama']) ?>">
                            <span class="material-icons-outlined input-icon">badge</span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="username">Username</label>
                            <div class="input-wrapper">
                                <input type="text" id="username" name="username" class="form-input"
                                    placeholder="Min. 4 karakter" required minlength="4" pattern="[a-zA-Z0-9_]+"
                                    title="Huruf, angka, underscore" value="<?= htmlspecialchars($formData['username']) ?>"
                                    oninput="validateForm()">
                                <span class="material-icons-outlined input-icon">person</span>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="email">Email</label>
                            <div class="input-wrapper">
                                <input type="email" id="email" name="email" class="form-input"
                                    placeholder="email@contoh.com" required
                                    value="<?= htmlspecialchars($formData['email']) ?>">
                                <span class="material-icons-outlined input-icon">email</span>
                            </div>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="password">Password</label>
                            <div class="input-wrapper">
                                <input type="password" id="password" name="password" class="form-input"
                                    placeholder="Min. 6 karakter" required minlength="6" oninput="validateForm()">
                                <span class="material-icons-outlined input-icon">lock</span>
                                <button type="button" class="toggle-password" onclick="togglePass('password', this)">
                                    <span class="material-icons-outlined">visibility_off</span>
                                </button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="confirm_password">Konfirmasi</label>
                            <div class="input-wrapper">
                                <input type="password" id="confirm_password" name="confirm_password" class="form-input"
                                    placeholder="Ulangi password" required oninput="validateForm()">
                                <span class="material-icons-outlined input-icon">lock</span>
                                <button type="button" class="toggle-password"
                                    onclick="togglePass('confirm_password', this)">
                                    <span class="material-icons-outlined">visibility_off</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Password Requirements -->
                    <div class="pass-requirements">
                        <div class="pass-req-title">Persyaratan</div>
                        <div class="pass-req-item" id="req-username">
                            <span class="material-icons-outlined">radio_button_unchecked</span>
                            Username min. 4 karakter (huruf, angka, _)
                        </div>
                        <div class="pass-req-item" id="req-length">
                            <span class="material-icons-outlined">radio_button_unchecked</span>
                            Password min. 6 karakter
                        </div>
                        <div class="pass-req-item" id="req-match">
                            <span class="material-icons-outlined">radio_button_unchecked</span>
                            Konfirmasi password cocok
                        </div>
                    </div>

                    <button type="submit" class="btn-login" id="submitBtn" style="margin-top:20px;">
                        <span class="btn-text">
                            <span class="material-icons-outlined" style="font-size:20px">how_to_reg</span>
                            Daftar Sekarang
                        </span>
                    </button>
                </form>

                <div class="divider">
                    <div class="divider-line"></div>
                    <span class="divider-text">atau</span>
                    <div class="divider-line"></div>
                </div>

                <a href="index.php" class="login-link">
                    Sudah punya akun? <span class="highlight">Login</span>
                </a>
            <?php endif; ?>
        </div>

        <div class="copyright">
            &copy;
            <?= date('Y') ?> <a href="#">MAN Kapuas</a> — Perpustakaan Digital
        </div>
    </div>

    <script>
        function togglePass(fieldId, btn) {
            const input = document.getElementById(fieldId);
            const icon = btn.querySelector('.material-icons-outlined');
            if (input.type === 'password') {
                input.type = 'text';
                icon.textContent = 'visibility';
            } else {
                input.type = 'password';
                icon.textContent = 'visibility_off';
            }
        }

        function validateForm() {
            const username = document.getElementById('username').value;
            const password = document.getElementById('password').value;
            const confirm = document.getElementById('confirm_password').value;

            // Username check
            const reqUser = document.getElementById('req-username');
            const validUser = username.length >= 4 && /^[a-zA-Z0-9_]+$/.test(username);
            reqUser.className = 'pass-req-item ' + (validUser ? 'valid' : '');
            reqUser.querySelector('.material-icons-outlined').textContent = validUser ? 'check_circle' : 'radio_button_unchecked';

            // Length check
            const reqLen = document.getElementById('req-length');
            const validLen = password.length >= 6;
            reqLen.className = 'pass-req-item ' + (validLen ? 'valid' : '');
            reqLen.querySelector('.material-icons-outlined').textContent = validLen ? 'check_circle' : 'radio_button_unchecked';

            // Match check
            const reqMatch = document.getElementById('req-match');
            const validMatch = password.length > 0 && password === confirm;
            reqMatch.className = 'pass-req-item ' + (validMatch ? 'valid' : '');
            reqMatch.querySelector('.material-icons-outlined').textContent = validMatch ? 'check_circle' : 'radio_button_unchecked';
        }
    </script>
</body>

</html>
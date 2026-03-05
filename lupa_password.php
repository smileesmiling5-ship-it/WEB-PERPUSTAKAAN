<?php
/**
 * Reset Password
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 * 
 * Flow:
 * Step 1: User enters username + email → identity verified
 * Step 2: User sets new password → password updated
 */

require_once 'config.php';

$message = '';
$messageType = '';
$step = 1;
$resetToken = '';

// Step 2: Verify token and allow password reset
if (isset($_GET['token'])) {
    $resetToken = $_GET['token'];
    $nowStr = date('Y-m-d H:i:s');

    // Validate token — use PHP date to avoid timezone mismatch
    $stmtToken = $conn->prepare("
        SELECT pr.*, u.nama, u.username 
        FROM password_resets pr 
        JOIN users u ON pr.user_id = u.id 
        WHERE pr.token = ? AND pr.used = 0 AND pr.expires_at > ?
    ");
    $stmtToken->bind_param("ss", $resetToken, $nowStr);
    $stmtToken->execute();
    $tokenData = $stmtToken->get_result()->fetch_assoc();

    if ($tokenData) {
        $step = 2;
    } else {
        $message = 'Link reset sudah kadaluarsa atau tidak valid. Silakan buat permintaan baru.';
        $messageType = 'danger';
    }
}

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Step 1: Verify identity
    if ($action === 'verify') {
        $username = sanitize($conn, $_POST['username'] ?? '');
        $email = sanitize($conn, $_POST['email'] ?? '');

        if (empty($username) || empty($email)) {
            $message = 'Username dan email harus diisi!';
            $messageType = 'danger';
        } else {
            $stmt = $conn->prepare("SELECT id, nama, username FROM users WHERE username = ? AND email = ? AND status = 'aktif'");
            $stmt->bind_param("ss", $username, $email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows > 0) {
                $user = $result->fetch_assoc();

                // Generate token
                $token = bin2hex(random_bytes(32));
                $expiresAt = date('Y-m-d H:i:s', strtotime('+1 hour'));

                // Create password_resets table if not exists
                $conn->query("
                    CREATE TABLE IF NOT EXISTS password_resets (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        user_id INT NOT NULL,
                        token VARCHAR(255) NOT NULL,
                        used TINYINT(1) DEFAULT 0,
                        expires_at DATETIME NOT NULL,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
                    )
                ");

                // Invalidate old tokens
                $stmtInvalidate = $conn->prepare("UPDATE password_resets SET used = 1 WHERE user_id = ?");
                $stmtInvalidate->bind_param("i", $user['id']);
                $stmtInvalidate->execute();

                // Insert new token
                $stmtInsert = $conn->prepare("INSERT INTO password_resets (user_id, token, expires_at) VALUES (?, ?, ?)");
                $stmtInsert->bind_param("iss", $user['id'], $token, $expiresAt);
                $stmtInsert->execute();

                // Redirect to step 2 with token
                header("Location: lupa_password.php?token=" . $token);
                exit();
            } else {
                $message = 'Username dan email tidak cocok atau akun tidak aktif.';
                $messageType = 'danger';
            }
            $stmt->close();
        }
    }

    // Step 2: Reset password
    if ($action === 'reset') {
        $resetToken = $_POST['token'] ?? '';
        $newPass = $_POST['new_password'] ?? '';
        $confirmPass = $_POST['confirm_password'] ?? '';

        // Validate token — use PHP date to avoid timezone mismatch
        $nowStr = date('Y-m-d H:i:s');
        $stmtToken = $conn->prepare("
            SELECT pr.*, u.nama 
            FROM password_resets pr 
            JOIN users u ON pr.user_id = u.id 
            WHERE pr.token = ? AND pr.used = 0 AND pr.expires_at > ?
        ");
        $stmtToken->bind_param("ss", $resetToken, $nowStr);
        $stmtToken->execute();
        $tokenData = $stmtToken->get_result()->fetch_assoc();

        if (!$tokenData) {
            $message = 'Token reset sudah kadaluarsa. Silakan buat permintaan baru.';
            $messageType = 'danger';
            $step = 1;
        } elseif (empty($newPass) || empty($confirmPass)) {
            $message = 'Password baru harus diisi!';
            $messageType = 'danger';
            $step = 2;
        } elseif ($newPass !== $confirmPass) {
            $message = 'Password baru dan konfirmasi tidak cocok!';
            $messageType = 'danger';
            $step = 2;
        } elseif (strlen($newPass) < 6) {
            $message = 'Password minimal 6 karakter!';
            $messageType = 'danger';
            $step = 2;
        } else {
            // Update password
            $hashedPass = password_hash($newPass, PASSWORD_DEFAULT);
            $stmtUpdate = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmtUpdate->bind_param("si", $hashedPass, $tokenData['user_id']);
            $stmtUpdate->execute();

            // Mark token as used
            $stmtUsed = $conn->prepare("UPDATE password_resets SET used = 1 WHERE token = ?");
            $stmtUsed->bind_param("s", $resetToken);
            $stmtUsed->execute();

            $message = 'Password berhasil direset! Silakan login dengan password baru.';
            $messageType = 'success';
            $step = 3; // Success step
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password — Perpustakaan Digital MAN Kapuas</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Poppins:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/login.css">
    <style>
        /* Step Indicator */
        .steps-indicator {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-bottom: 28px;
        }

        .step-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.1);
            transition: all 0.3s;
        }

        .step-dot.active {
            background: linear-gradient(135deg, #0d9488, #14b8a6);
            box-shadow: 0 0 12px rgba(20, 184, 166, 0.4);
            width: 28px;
            border-radius: 5px;
        }

        .step-dot.done {
            background: #22c55e;
        }

        .step-line {
            width: 30px;
            height: 2px;
            background: rgba(255, 255, 255, 0.08);
        }

        /* Password Requirements */
        .pass-requirements {
            margin-top: 12px;
            padding: 12px 14px;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.06);
            border-radius: 8px;
        }

        .pass-req-title {
            font-size: 11px;
            color: rgba(255, 255, 255, 0.4);
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 8px;
        }

        .pass-req-item {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            color: rgba(255, 255, 255, 0.35);
            margin-bottom: 4px;
            transition: color 0.3s;
        }

        .pass-req-item .material-icons-outlined {
            font-size: 16px;
        }

        .pass-req-item.valid {
            color: #4ade80;
        }

        .pass-req-item.invalid {
            color: rgba(255, 255, 255, 0.35);
        }

        /* Success Icon Animation */
        .success-icon-wrapper {
            width: 80px;
            height: 80px;
            margin: 0 auto 20px;
            background: rgba(34, 197, 94, 0.12);
            border: 2px solid rgba(34, 197, 94, 0.3);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            animation: successPulse 1.5s ease-out;
        }

        .success-icon-wrapper .material-icons-outlined {
            font-size: 40px;
            color: #4ade80;
        }

        @keyframes successPulse {
            0% {
                transform: scale(0.5);
                opacity: 0;
            }

            60% {
                transform: scale(1.1);
            }

            100% {
                transform: scale(1);
                opacity: 1;
            }
        }

        .btn-secondary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            width: 100%;
            padding: 14px;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            color: white;
            font-size: 14px;
            font-weight: 500;
            text-decoration: none;
            font-family: 'Inter', sans-serif;
            transition: all 0.3s;
            cursor: pointer;
            margin-top: 12px;
        }

        .btn-secondary:hover {
            background: rgba(255, 255, 255, 0.08);
            border-color: rgba(255, 255, 255, 0.15);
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

            <!-- Step Indicator -->
            <div class="steps-indicator">
                <div class="step-dot <?= $step >= 2 ? 'done' : ($step == 1 ? 'active' : '') ?>"></div>
                <div class="step-line"></div>
                <div class="step-dot <?= $step >= 3 ? 'done' : ($step == 2 ? 'active' : '') ?>"></div>
                <div class="step-line"></div>
                <div class="step-dot <?= $step == 3 ? 'done active' : '' ?>"></div>
            </div>

            <?php if ($step == 1): ?>
                <!-- ============ STEP 1: Verify Identity ============ -->
                <div class="logo-section">
                    <div class="logo-wrapper">
                        <span class="material-icons-outlined logo-icon">lock_reset</span>
                    </div>
                    <h1 class="system-title">Reset <span>Password</span></h1>
                    <p class="system-subtitle">Masukkan username dan email untuk verifikasi identitas</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $messageType ?>">
                        <span class="material-icons-outlined alert-icon">
                            <?= $messageType === 'success' ? 'check_circle_outline' : 'error_outline' ?>
                        </span>
                        <span><?= htmlspecialchars($message) ?></span>
                    </div>
                <?php endif; ?>

                <form action="lupa_password.php" method="POST">
                    <input type="hidden" name="action" value="verify">
                    <div class="form-group">
                        <label class="form-label" for="username">Username</label>
                        <div class="input-wrapper">
                            <input type="text" id="username" name="username" class="form-input"
                                placeholder="Masukkan username" required autofocus>
                            <span class="material-icons-outlined input-icon">person</span>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="email">Email</label>
                        <div class="input-wrapper">
                            <input type="email" id="email" name="email" class="form-input"
                                placeholder="Masukkan email terdaftar" required>
                            <span class="material-icons-outlined input-icon">email</span>
                        </div>
                    </div>

                    <button type="submit" class="btn-login">
                        <span class="btn-text">
                            <span class="material-icons-outlined" style="font-size:20px">verified_user</span>
                            Verifikasi Identitas
                        </span>
                    </button>
                </form>

            <?php elseif ($step == 2): ?>
                <!-- ============ STEP 2: New Password ============ -->
                <div class="logo-section">
                    <div class="logo-wrapper">
                        <span class="material-icons-outlined logo-icon">vpn_key</span>
                    </div>
                    <h1 class="system-title">Password <span>Baru</span></h1>
                    <p class="system-subtitle">
                        Halo <strong><?= htmlspecialchars($tokenData['nama']) ?></strong>, silakan buat password baru
                    </p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $messageType ?>">
                        <span class="material-icons-outlined alert-icon">error_outline</span>
                        <span><?= htmlspecialchars($message) ?></span>
                    </div>
                <?php endif; ?>

                <form action="lupa_password.php" method="POST" id="resetForm">
                    <input type="hidden" name="action" value="reset">
                    <input type="hidden" name="token" value="<?= htmlspecialchars($resetToken) ?>">

                    <div class="form-group">
                        <label class="form-label" for="new_password">Password Baru</label>
                        <div class="input-wrapper">
                            <input type="password" id="new_password" name="new_password" class="form-input"
                                placeholder="Minimal 6 karakter" required minlength="6" oninput="checkPassword()">
                            <span class="material-icons-outlined input-icon">lock</span>
                            <button type="button" class="toggle-password" onclick="togglePass('new_password', this)">
                                <span class="material-icons-outlined">visibility_off</span>
                            </button>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="confirm_password">Konfirmasi Password</label>
                        <div class="input-wrapper">
                            <input type="password" id="confirm_password" name="confirm_password" class="form-input"
                                placeholder="Ulangi password baru" required oninput="checkPassword()">
                            <span class="material-icons-outlined input-icon">lock</span>
                            <button type="button" class="toggle-password" onclick="togglePass('confirm_password', this)">
                                <span class="material-icons-outlined">visibility_off</span>
                            </button>
                        </div>
                    </div>

                    <!-- Password Requirements -->
                    <div class="pass-requirements">
                        <div class="pass-req-title">Persyaratan Password</div>
                        <div class="pass-req-item" id="req-length">
                            <span class="material-icons-outlined">radio_button_unchecked</span>
                            Minimal 6 karakter
                        </div>
                        <div class="pass-req-item" id="req-match">
                            <span class="material-icons-outlined">radio_button_unchecked</span>
                            Konfirmasi cocok
                        </div>
                    </div>

                    <button type="submit" class="btn-login" id="submitBtn" disabled style="opacity:0.5; margin-top: 20px;">
                        <span class="btn-text">
                            <span class="material-icons-outlined" style="font-size:20px">save</span>
                            Simpan Password Baru
                        </span>
                    </button>
                </form>

            <?php elseif ($step == 3): ?>
                <!-- ============ STEP 3: Success ============ -->
                <div class="logo-section">
                    <div class="success-icon-wrapper">
                        <span class="material-icons-outlined">check</span>
                    </div>
                    <h1 class="system-title">Password <span>Berhasil Direset!</span></h1>
                    <p class="system-subtitle">Silakan login menggunakan password baru Anda</p>
                </div>

                <a href="index.php" class="btn-login"
                    style="display:flex; align-items:center; justify-content:center; gap:8px; text-decoration:none;">
                    <span class="material-icons-outlined" style="font-size:20px">login</span>
                    Ke Halaman Login
                </a>
            <?php endif; ?>

            <div class="role-info" style="margin-top: 24px;">
                <a href="index.php" class="forgot-link" style="font-size: 14px;">
                    <span class="material-icons-outlined"
                        style="font-size:16px;vertical-align:middle;">arrow_back</span>
                    Kembali ke Login
                </a>
            </div>
        </div>

        <div class="copyright">
            &copy; <?= date('Y') ?> <a href="#">MAN Kapuas</a> — Perpustakaan Digital
        </div>
    </div>

    <script>
        // Toggle password visibility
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

        // Check password requirements
        function checkPassword() {
            const newPass = document.getElementById('new_password').value;
            const confirmPass = document.getElementById('confirm_password').value;

            const reqLength = document.getElementById('req-length');
            const reqMatch = document.getElementById('req-match');
            const submitBtn = document.getElementById('submitBtn');

            // Length check
            const hasLength = newPass.length >= 6;
            reqLength.className = 'pass-req-item ' + (hasLength ? 'valid' : 'invalid');
            reqLength.querySelector('.material-icons-outlined').textContent = hasLength ? 'check_circle' : 'radio_button_unchecked';

            // Match check
            const hasMatch = newPass.length > 0 && newPass === confirmPass;
            reqMatch.className = 'pass-req-item ' + (hasMatch ? 'valid' : 'invalid');
            reqMatch.querySelector('.material-icons-outlined').textContent = hasMatch ? 'check_circle' : 'radio_button_unchecked';

            // Enable/disable submit
            if (hasLength && hasMatch) {
                submitBtn.disabled = false;
                submitBtn.style.opacity = '1';
            } else {
                submitBtn.disabled = true;
                submitBtn.style.opacity = '0.5';
            }
        }
    </script>
</body>

</html>
<?php
/**
 * Halaman Scan Barcode Pengembalian
 * Sistem Informasi Perpustakaan Digital MAN Kapuas (Admin)
 */

require_once '../config.php';
checkRole('admin');

$pageTitle = 'Pengembalian Scan';

// Ambil daftar buku yang "sedang dipinjam" untuk opsi manual
$bukuResult = $conn->query("
    SELECT p.buku_id, b.judul, b.isbn, u.nama as peminjam, p.tanggal_kembali 
    FROM peminjaman p 
    JOIN buku b ON p.buku_id = b.id 
    JOIN users u ON p.user_id = u.id 
    WHERE p.status = 'dipinjam' 
    ORDER BY p.tanggal_kembali ASC
");
$bukuList = [];
while ($row = $bukuResult->fetch_assoc()) {
    $bukuList[] = $row;
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?= $pageTitle ?> — Perpustakaan Digital Admin
    </title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Poppins:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <script src="../assets/js/transitions.js" defer></script>
    <script src="https://unpkg.com/html5-qrcode" defer></script>
    <style>
        .page-header {
            margin-bottom: 24px;
        }

        .scan-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            align-items: flex-start;
        }

        .scan-card {
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-lg);
            padding: 24px;
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
        }

        .card-title {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--text-primary);
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            font-size: 13px;
            font-weight: 500;
            color: var(--text-secondary);
        }

        .form-control {
            width: 100%;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-sm);
            padding: 12px 16px;
            color: var(--text-primary);
            font-family: inherit;
            transition: all 0.3s;
        }

        .form-control:focus {
            border-color: var(--primary-light);
            outline: none;
        }

        .form-select {
            width: 100%;
            background: rgba(255, 255, 255, 0.05) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' fill='%239ca3af' viewBox='0 0 16 16'%3E%3Cpath d='M7.247 11.14 2.451 5.658C1.885 5.013 2.345 4 3.204 4h9.592a1 1 0 0 1 .753 1.659l-4.796 5.48a1 1 0 0 1-1.506 0z'/%3E%3C/svg%3E") no-repeat right 16px center;
            background-size: 12px;
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-sm);
            padding: 12px 16px;
            color: var(--text-primary);
            font-family: inherit;
            appearance: none;
            -webkit-appearance: none;
            cursor: pointer;
        }

        .form-select option {
            background: var(--bg-dark);
            /* Menghindari putih di dark theme */
            color: var(--text-primary);
        }

        .btn-submit {
            width: 100%;
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: white;
            border: none;
            border-radius: var(--radius-sm);
            padding: 14px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: 10px;
        }

        .btn-submit:hover {
            box-shadow: 0 4px 15px rgba(20, 184, 166, 0.3);
            transform: translateY(-2px);
        }

        /* Notifikasi Result */
        .result-box {
            display: none;
            padding: 16px;
            border-radius: var(--radius-sm);
            margin-top: 20px;
            border-left: 4px solid var(--primary);
            background: rgba(20, 184, 166, 0.1);
        }

        .result-box.error {
            border-left-color: #ef4444;
            background: rgba(239, 68, 68, 0.1);
        }

        .result-title {
            font-weight: 600;
            font-size: 14px;
            margin-bottom: 4px;
        }

        .result-message {
            font-size: 13px;
            color: var(--text-secondary);
        }

        @media (max-width: 992px) {
            .scan-grid {
                grid-template-columns: 1fr;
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
            <div class="topbar-logo"><span class="material-icons-outlined">barcode_reader</span></div>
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
                <div class="user-avatar">
                    <?= strtoupper(substr($_SESSION['nama'], 0, 1)) ?>
                </div>
            </div>
        </div>
    </nav>

    <!-- Content -->
    <div class="dashboard-content">

        <div class="page-header">
            <h1 style="font-size: 24px; font-weight: 700;">Pengembalian via Scan / Auto</h1>
            <p style="color: var(--text-muted); font-size: 14px; margin-top: 4px;">Pindai barcode buku atau cari judul
                buku yang dibawa oleh siswa untuk langsung memroses pengembalian.</p>
        </div>

        <div class="scan-grid">
            <!-- Panel Kiri: Mode Barcode Scan -->
            <div class="scan-card">
                <h2 class="card-title"><span class="material-icons-outlined">qr_code_scanner</span> Mode Cepat (Barcode)
                </h2>

                <!-- Opsi Kamera/Scanner (TBD, saat ini berbasis Input Teks Scanner USB) -->
                <p style="font-size:13px; color:var(--text-muted); margin-bottom: 20px;">
                    Sorot Barcode/ISBN menggunakan scanner, atau ketik manual Barcode tersebut pada kolom di bawah lalu
                    tekan <kbd>Enter</kbd>.
                </p>

                <form id="form-scan" action="javascript:void(0);">
                    <div class="form-group">
                        <label class="form-label">Barcode / ISBN Buku</label>
                        <input type="text" id="scan_barcode" class="form-control" placeholder="Scan di sini..."
                            autocomplete="off" autofocus required>
                    </div>

                    <button type="submit" class="btn-submit">
                        <span class="material-icons-outlined">fact_check</span> Validasi Pengembalian (Scan)
                    </button>
                </form>

            </div>

            <!-- Panel Kanan: Mode Input Manual -->
            <div class="scan-card">
                <h2 class="card-title"><span class="material-icons-outlined">keyboard</span> Mode Manual</h2>

                <p style="font-size:13px; color:var(--text-muted); margin-bottom: 20px;">
                    Pilih nama/judul buku yang dikembalikan dari daftar Pinjaman Aktif di bawah ini.
                </p>

                <form id="form-manual" action="javascript:void(0);">
                    <div class="form-group">
                        <label class="form-label">Pilih Buku yg Dikembalikan</label>
                        <select id="manual_buku_id" class="form-select" required>
                            <option value="" disabled selected>-- Cari Judul Buku --</option>
                            <?php foreach ($bukuList as $b): ?>
                                <?php
                                $isLate = strtotime(date('Y-m-d')) > strtotime($b['tanggal_kembali']);
                                ?>
                                <option value="<?= htmlspecialchars($b['buku_id']) ?>">
                                    <?= htmlspecialchars($b['judul']) ?> (Peminjam:
                                    <?= htmlspecialchars($b['peminjam']) ?>)
                                    <?= $isLate ? '[TERLAMBAT]' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" class="btn-submit"
                        style="background: linear-gradient(135deg, #3b82f6, #2563eb);">
                        <span class="material-icons-outlined">keyboard_return</span> Kembalikan Buku (Manual)
                    </button>
                </form>

            </div>
        </div>

        <!-- Result Box untuk Status AJAX -->
        <div id="result-box" class="result-box">
            <div class="result-title" id="result-title">Title</div>
            <div class="result-message" id="result-message">Message.</div>
        </div>

    </div>

    <!-- Scripts AJAX -->
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const formScan = document.getElementById('form-scan');
            const formManual = document.getElementById('form-manual');

            const resultBox = document.getElementById('result-box');
            const resultTitle = document.getElementById('result-title');
            const resultMessage = document.getElementById('result-message');

            const scanBarcode = document.getElementById('scan_barcode');
            const divBukuList = document.getElementById('manual_buku_id');

            // Fungsi Submit Kembalikan Buku
            const submitKembalikan = (barcodeValue) => {
                fetch('../api/proses_kembali_barcode.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `barcode=${encodeURIComponent(barcodeValue)}`
                })
                    .then(response => response.json())
                    .then(data => {
                        resultBox.style.display = 'block';
                        if (data.success) {
                            resultBox.className = 'result-box'; // reset class
                            resultTitle.innerHTML = `<span style="color:var(--primary);display:flex;align-items:center;gap:4px;"><span class="material-icons-outlined" style="font-size:18px;">check_circle</span> Pengembalian Berhasil</span>`;
                            resultMessage.innerHTML = data.message;
                            formScan.reset();

                            // Hapus dari daftar Dropdown Manual karena stok sudah kembali
                            Array.from(divBukuList.options).forEach(opt => {
                                if (opt.value === barcodeValue) {
                                    opt.remove();
                                }
                            });

                            // fokuskan kembali ke input scan
                            scanBarcode.focus();
                        } else {
                            resultBox.className = 'result-box error';
                            resultTitle.innerHTML = `<span style="color:#ef4444;display:flex;align-items:center;gap:4px;"><span class="material-icons-outlined" style="font-size:18px;">error</span> Gagal Memroses</span>`;
                            resultMessage.innerHTML = data.message;
                            scanBarcode.select();
                        }
                    })
                    .catch(error => {
                        resultBox.className = 'result-box error';
                        resultBox.style.display = 'block';
                        resultTitle.innerHTML = "Kesalahan Sistem";
                        resultMessage.innerHTML = "Terjadi masalah jaringan atau server: " + error;
                    });
            };

            // Event Listener form-scan (Barcode Input)
            formScan.addEventListener('submit', (e) => {
                e.preventDefault();
                submitKembalikan(scanBarcode.value.trim());
            });

            // Event Listener form-manual (Dropdown)
            formManual.addEventListener('submit', (e) => {
                e.preventDefault();
                submitKembalikan(divBukuList.value);
            });

            // Fokus otomatis
            scanBarcode.focus();
        });
    </script>
</body>

</html>
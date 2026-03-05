<?php
/**
 * Halaman Scan Barcode Peminjaman
 * Sistem Informasi Perpustakaan Digital MAN Kapuas (Admin)
 */

require_once '../config.php';
checkRole('admin');

$pageTitle = 'Scan Peminjaman';

// Ambil daftar siswa untuk dropdown
$siswaResult = $conn->query("SELECT id, nama, email FROM users WHERE role = 'siswa' AND status = 'aktif' ORDER BY nama ASC");
$siswaList = [];
while ($row = $siswaResult->fetch_assoc()) {
    $siswaList[] = $row;
}

// Ambil daftar buku yang stoknya masih ada untuk opsi manual
$bukuResult = $conn->query("SELECT id, judul, penulis, jumlah_tersedia FROM buku WHERE jumlah_tersedia > 0 ORDER BY judul ASC");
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
    <!-- Select2 Component (Optional) to make dropdown searchable -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="../assets/js/transitions.js" defer></script>
    <style>
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }

        .scan-container {
            display: grid;
            grid-template-columns: 1fr 400px;
            gap: 24px;
        }

        @media (max-width: 900px) {
            .scan-container {
                grid-template-columns: 1fr;
            }
        }

        .scan-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--glass-border);
            border-radius: 16px;
            padding: 32px;
            backdrop-filter: blur(10px);
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }

        .scan-icon-container {
            width: 120px;
            height: 120px;
            background: rgba(20, 184, 166, 0.1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 24px;
            box-shadow: 0 0 0 10px rgba(20, 184, 166, 0.05);
            animation: pulse 2s infinite;
        }

        .scan-icon-container .material-icons-outlined {
            font-size: 64px;
            color: var(--primary-light);
        }

        @keyframes pulse {
            0% {
                box-shadow: 0 0 0 0 rgba(20, 184, 166, 0.2);
            }

            70% {
                box-shadow: 0 0 0 20px rgba(20, 184, 166, 0);
            }

            100% {
                box-shadow: 0 0 0 0 rgba(20, 184, 166, 0);
            }
        }

        .scan-input {
            width: 100%;
            max-width: 400px;
            padding: 16px 24px;
            font-size: 20px;
            text-align: center;
            background: rgba(0, 0, 0, 0.3);
            border: 2px solid rgba(20, 184, 166, 0.5);
            border-radius: 50px;
            color: white;
            letter-spacing: 2px;
            transition: all 0.3s;
            margin-bottom: 16px;
        }

        .scan-input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 20px rgba(20, 184, 166, 0.2);
            background: rgba(0, 0, 0, 0.5);
        }

        .form-group {
            margin-bottom: 20px;
            text-align: left;
            width: 100%;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            font-size: 13px;
            font-weight: 600;
            color: var(--primary-light);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            background: rgba(0, 0, 0, 0.25);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            color: white;
            font-family: inherit;
            font-size: 14px;
            box-sizing: border-box;
        }

        .btn-scan {
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: white;
            border: none;
            padding: 14px 32px;
            border-radius: 50px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            margin-top: 10px;
        }

        .btn-scan:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(20, 184, 166, 0.3);
        }

        .btn-scan:disabled {
            background: #555;
            color: #999;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        /* Result Area */
        .result-area {
            background: rgba(255, 255, 255, 0.02);
            border-radius: 12px;
            padding: 24px;
            border: 1px dashed var(--glass-border);
        }

        .log-item {
            padding: 12px 16px;
            background: rgba(34, 197, 94, 0.1);
            border-left: 4px solid #4ade80;
            border-radius: 0 8px 8px 0;
            margin-bottom: 12px;
            font-size: 14px;
            animation: slideIn 0.3s ease-out forwards;
        }

        .log-item.error {
            background: rgba(239, 68, 68, 0.1);
            border-left-color: #ef4444;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateX(20px);
            }

            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        /* Select2 Dark Theme adjustments */
        .select2-container--default .select2-selection--single {
            background-color: rgba(0, 0, 0, 0.25);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            height: 44px;
        }

        .select2-container--default .select2-selection--single .select2-selection__rendered {
            color: #fff;
            line-height: 44px;
            padding-left: 16px;
        }

        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 42px;
            right: 12px;
        }

        .select2-dropdown {
            background-color: #0f2b2b;
            border: 1px solid rgba(20, 184, 166, 0.3);
            border-radius: 8px;
            color: #fff;
        }

        .select2-container--default .select2-search--dropdown .select2-search__field {
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: #fff;
            border-radius: 4px;
        }

        .select2-container--default .select2-results__option--highlighted.select2-results__option--selectable {
            background-color: var(--primary);
        }

        /* Mode Switcher */
        .mode-switch {
            display: flex;
            background: rgba(0, 0, 0, 0.3);
            border-radius: 50px;
            padding: 4px;
            margin-bottom: 24px;
            width: 100%;
            max-width: 300px;
        }

        .mode-btn {
            flex: 1;
            padding: 10px 16px;
            border: none;
            background: transparent;
            color: var(--text-muted);
            font-size: 13px;
            font-weight: 600;
            border-radius: 50px;
            cursor: pointer;
            transition: all 0.3s;
        }

        .mode-btn.active {
            background: var(--primary);
            color: white;
            box-shadow: 0 4px 12px rgba(20, 184, 166, 0.3);
        }

        #manualArea {
            display: none;
            width: 100%;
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
                <!-- avatar omitted for brevity -->
            </div>
        </div>
    </nav>

    <div class="dashboard-content">
        <div class="page-header">
            <div>
                <h1 style="font-size: 24px; font-weight: 700;">Scan Peminjaman Buku</h1>
                <p style="color: var(--text-muted); font-size: 14px;">Fitur peminjaman buku cepat menggunakan alat
                    scanner barcode (ISBN).</p>
            </div>
        </div>

        <div class="scan-container">
            <!-- Scan Area -->
            <div class="scan-card">

                <!-- Toggle Mode -->
                <div class="mode-switch">
                    <button class="mode-btn active" id="btnModeScan" onclick="switchMode('scan')">
                        <span class="material-icons-outlined"
                            style="font-size:14px; vertical-align:middle; margin-right:4px;">qr_code_scanner</span>
                        Mode Scan
                    </button>
                    <button class="mode-btn" id="btnModeManual" onclick="switchMode('manual')">
                        <span class="material-icons-outlined"
                            style="font-size:14px; vertical-align:middle; margin-right:4px;">edit</span>
                        Manual
                    </button>
                </div>

                <div class="scan-icon-container" id="mainIconContainer">
                    <span class="material-icons-outlined" id="mainIcon">qr_code_scanner</span>
                </div>

                <h2 style="font-size: 18px; margin-bottom: 24px;">Pilih Peminjam & Buku</h2>

                <div class="form-group">
                    <label class="form-label">Siswa Peminjam</label>
                    <select id="userSelect" class="form-control select2">
                        <option value="">-- Siswa Peminjam --</option>
                        <?php foreach ($siswaList as $s): ?>
                            <option value="<?= $s['id'] ?>">
                                <?= htmlspecialchars($s['nama']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Area Input Tersendiri untuk Mode Scan vs Manual -->
                <div id="scanArea">
                    <div class="form-group" style="text-align: center; margin-top: 10px;">
                        <label class="form-label" style="text-align: center;">Scan Barcode / ISBN Buku</label>
                        <input type="text" id="barcodeInput" class="scan-input"
                            placeholder="Scan Barcode / ISBN Buku" autocomplete="off" autofocus>
                        <p style="font-size: 12px; color: var(--text-muted);">Pastikan kursor berada di kotak ini
                            sebelum scan barcode fisik.</p>
                    </div>

                    <div class="form-group" style="display: flex; gap: 12px; justify-content: center;">
                        <label
                            style="color: var(--text-muted); font-size: 13px; display:flex; align-items:center; gap:6px; cursor:pointer;">
                            <input type="checkbox" id="autoSubmit" checked> Otomatis Pinjam setelah Scan
                        </label>
                    </div>

                    <button type="button" class="btn-scan" id="btnScanSubmit" onclick="prosesPinjam('scan')">
                        <span class="material-icons-outlined">fact_check</span> Proses Pinjam (Scan)
                    </button>
                </div>

                <!-- Area Manual -->
                <div id="manualArea">
                    <div class="form-group">
                        <label class="form-label">Pilih Buku Manual (Ketik Judul)</label>
                        <select id="bukuSelect" class="form-control select2">
                            <option value="">-- Pilih Buku Manual (Ketik Judul) --</option>
                            <?php foreach ($bukuList as $b): ?>
                                <option value="<?= $b['id'] ?>">
                                    <?= htmlspecialchars($b['judul']) ?> (Sisa: <?= $b['jumlah_tersedia'] ?> buku)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="button" class="btn-scan" id="btnManualSubmit" onclick="prosesPinjam('manual')"
                        style="width: 100%; justify-content:center; margin-top:16px;">
                        <span class="material-icons-outlined">fact_check</span> Proses Pinjam (Manual)
                    </button>
                </div>
            </div>

            <!-- Result Log Area -->
            <div class="scan-card" style="align-items: flex-start; justify-content:flex-start; text-align:left;">
                <h2 style="font-size: 16px; margin-bottom: 16px; display:flex; align-items:center; gap:8px;">
                    <span class="material-icons-outlined" style="color: var(--primary-light);">history</span>
                    Status Transaksi (Real-time)
                </h2>

                <div id="logArea" style="width: 100%; height: 400px; overflow-y: auto; padding-right: 8px;">
                    <div style="text-align:center; padding: 40px 20px; color: var(--text-muted);">
                        <span class="material-icons-outlined"
                            style="font-size:48px; opacity:0.3; margin-bottom:12px;">hourglass_empty</span>
                        <p>Menunggu hasil scan barcode...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        $(document).ready(function () {
            // Inisialisasi Select2 untuk masing-masing dropdown dengan placeholder yang sesuai
            $('#userSelect').select2({
                placeholder: "-- Siswa Peminjam --",
                width: '100%'
            });

            $('#bukuSelect').select2({
                placeholder: "-- Pilih Buku Manual (Ketik Judul) --",
                width: '100%'
            });

            // Selalu kembalikan fokus ke input setelah milih dropdown
            $('#userSelect').on('select2:close', function (e) {
                $('#barcodeInput').focus();
            });

            // Auto fokus ke input
            setTimeout(() => {
                $('#barcodeInput').focus();
            }, 500);
        });

        function switchMode(mode) {
            if (mode === 'scan') {
                $('#btnModeScan').addClass('active');
                $('#btnModeManual').removeClass('active');
                $('#scanArea').show();
                $('#manualArea').hide();
                $('#mainIcon').text('qr_code_scanner');
                // animasi pulse jalan terus
                $('#mainIconContainer').css('animation', 'pulse 2s infinite');
                setTimeout(() => $('#barcodeInput').focus(), 100);
            } else {
                $('#btnModeManual').addClass('active');
                $('#btnModeScan').removeClass('active');
                $('#scanArea').hide();
                $('#manualArea').show();
                $('#mainIcon').text('auto_stories');
                // matikan animasi
                $('#mainIconContainer').css('animation', 'none');
            }
        }

        let isProcessing = false;

        function addLog(msg, isError = false) {
            const logContainer = document.getElementById('logArea');
            if (logContainer.innerHTML.includes('hourglass_empty')) {
                logContainer.innerHTML = '';
            }

            const time = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
            const logHTML = `
                <div class="log-item ${isError ? 'error' : ''}">
                    <div style="font-size: 11px; opacity: 0.7; margin-bottom: 4px;">${time}</div>
                    <div style="font-weight: 500;">${msg}</div>
                </div>
            `;
            logContainer.insertAdjacentHTML('afterbegin', logHTML);
        }

        function prosesPinjam(mode) {
            if (isProcessing) return;

            const userId = $('#userSelect').val();
            let barcodeOrId = ''; // Akan digunakan di backend utk ngecek ke ISBN atau ID

            if (!userId) {
                alert("Harap pilih Siswa Peminjam terlebih dahulu!");
                $('#userSelect').select2('open');
                return;
            }

            if (mode === 'scan') {
                barcodeOrId = $('#barcodeInput').val().trim();
                if (!barcodeOrId) {
                    addLog("Barcode kosong. Silakan scan ulang.", true);
                    $('#barcodeInput').focus();
                    return;
                }
            } else {
                // Mode manual menggunakan ID buku pilihan dari dropdown
                barcodeOrId = $('#bukuSelect').val();
                if (!barcodeOrId) {
                    addLog("Pilih judul buku terlebih dahulu!", true);
                    $('#bukuSelect').select2('open');
                    return;
                }
            }

            isProcessing = true;
            $('.btn-scan').prop('disabled', true);
            $('#barcodeInput').prop('disabled', true);

            // POST request
            $.ajax({
                url: '../api/proses_pinjam_barcode.php', // Tetap gunakan API ini (sudah mendukung pencarian via ID & ISBN)
                type: 'POST',
                dataType: 'json',
                data: {
                    user_id: userId,
                    barcode: barcodeOrId,
                    durasi_hari: 7
                },
                success: function (response) {
                    if (response.success) {
                        const mStr = mode === 'scan' ? '[Scan]' : '[Manual]';
                        addLog(`Sukses ${mStr}: ${response.message} <br><small>Tenggat kembali: ${response.data.tanggal_kembali}</small>`);

                        if (mode === 'scan') {
                            $('#barcodeInput').val('');
                        } else {
                            // Kosongkan dan re-init dropdown buku jika manual sukses (bisa juga sekalian update sisanya, tapi simpelnya begini)
                            $('#bukuSelect').val('').trigger('change');
                        }
                    } else {
                        addLog(`Gagal: ${response.message}`, true);
                    }
                },
                error: function () {
                    addLog("Terjadi kendala jaringan saat memproses data.", true);
                },
                complete: function () {
                    isProcessing = false;
                    $('.btn-scan').prop('disabled', false);
                    $('#barcodeInput').prop('disabled', false);

                    if (mode === 'scan') {
                        $('#barcodeInput').focus();
                    }
                }
            });
        }
    </script>
</body>

</html>
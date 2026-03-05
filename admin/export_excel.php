<?php
/**
 * Ekspor Laporan ke Excel
 * Sistem Informasi Perpustakaan Digital MAN Kapuas (Admin)
 */

require_once '../config.php';
// Cek level admin/petugas
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'petugas'])) {
    http_response_code(403);
    die('Akses ditolak.');
}

// ---------------------------------------------------------
// Filter Tanggal
// ---------------------------------------------------------
$startDate = isset($_GET['start_date']) && !empty($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$endDate = isset($_GET['end_date']) && !empty($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');

$startDate = date('Y-m-d', strtotime($startDate));
$endDate = date('Y-m-d', strtotime($endDate));

// ---------------------------------------------------------
// Tarik Data Mentah dari Database
// ---------------------------------------------------------
$stmtLaporan = $conn->prepare("
    SELECT p.id, u.nama AS peminjam, b.judul, b.isbn, p.tanggal_pinjam,
           p.tanggal_kembali, p.tanggal_dikembalikan, p.status, p.denda
    FROM peminjaman p
    JOIN users u ON p.user_id = u.id
    JOIN buku b  ON p.buku_id = b.id
    WHERE DATE(p.tanggal_pinjam) BETWEEN ? AND ?
    ORDER BY p.tanggal_pinjam DESC
");
$stmtLaporan->bind_param("ss", $startDate, $endDate);
$stmtLaporan->execute();
$dataLaporan = $stmtLaporan->get_result();

$stmtStats = $conn->prepare("
    SELECT
        COUNT(*) as total_pinjam,
        SUM(CASE WHEN status='dikembalikan' THEN 1 ELSE 0 END) as total_kembali,
        SUM(CASE WHEN status='dipinjam'     THEN 1 ELSE 0 END) as masih_pinjam,
        COALESCE(SUM(CASE WHEN status='dikembalikan' THEN denda ELSE 0 END),0) as total_denda_periode
    FROM peminjaman
    WHERE DATE(tanggal_pinjam) BETWEEN ? AND ?
");
$stmtStats->bind_param("ss", $startDate, $endDate);
$stmtStats->execute();
$statsPeriode = $stmtStats->get_result()->fetch_assoc();

// ---------------------------------------------------------
// Atur HTTP Headers (Wajib untuk memaksa browser Download file XLS)
// ---------------------------------------------------------
$filename = "Laporan_Perpustakaan_" . $startDate . "_sd_" . $endDate . ".xls";

header("Content-Type: application/vnd.ms-excel; charset=utf-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

// ---------------------------------------------------------
// Render Konten HTML Sederhana (Akan diubah jadi Grid oleh Excel)
// ---------------------------------------------------------
?>
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        table {
            border-collapse: collapse;
            width: 100%;
        }

        th,
        td {
            border: 1px solid black;
            padding: 5px;
            text-align: left;
        }

        th {
            background-color: #f2f2f2;
            font-weight: bold;
        }

        .text-center {
            text-align: center;
        }

        .title {
            font-size: 16pt;
            font-weight: bold;
            text-align: center;
        }

        .subtitle {
            font-size: 12pt;
            text-align: center;
            margin-bottom: 20px;
        }
    </style>
</head>

<body>

    <table>
        <tr>
            <td colspan="8" class="title">LAPORAN STATISTIK PERPUSTAKAAN DIGITAL MAN KAPUAS</td>
        </tr>
        <tr>
            <td colspan="8" class="subtitle">
                Periode:
                <?= date('d F Y', strtotime($startDate)) ?> –
                <?= date('d F Y', strtotime($endDate)) ?>
                <br>
                Dicetak oleh:
                <?= htmlspecialchars($_SESSION['nama']) ?> pada
                <?= date('d/m/Y H:i') ?>
            </td>
        </tr>
        <tr>
            <td colspan="8"></td>
        </tr> <!-- Spasi kosong penghubung -->

        <!-- Tabel Ringkasan (Statistik) -->
        <tr>
            <th colspan="2">Total Peminjaman</th>
            <th colspan="2">Sudah Dikembalikan</th>
            <th colspan="2">Masih Dipinjam</th>
            <th colspan="2">Denda Terkumpul</th>
        </tr>
        <tr>
            <td colspan="2" class="text-center">
                <?= $statsPeriode['total_pinjam'] ?? 0 ?>
            </td>
            <td colspan="2" class="text-center">
                <?= $statsPeriode['total_kembali'] ?? 0 ?>
            </td>
            <td colspan="2" class="text-center">
                <?= $statsPeriode['masih_pinjam'] ?? 0 ?>
            </td>
            <td colspan="2" class="text-center">Rp
                <?= number_format($statsPeriode['total_denda_periode'] ?? 0, 0, ',', '.') ?>
            </td>
        </tr>

        <tr>
            <td colspan="8"></td>
        </tr> <!-- Spasi kosong penghubung -->
        <tr>
            <td colspan="8"><b>RINCIAN RIWAYAT PEMINJAMAN</b></td>
        </tr>

        <!-- Header Tabel Data -->
        <tr>
            <th style="background-color: #4CAF50; color: white;">No</th>
            <th style="background-color: #4CAF50; color: white;">Peminjam</th>
            <th style="background-color: #4CAF50; color: white;">Judul Buku</th>
            <th style="background-color: #4CAF50; color: white;">ISBN / Kode</th>
            <th style="background-color: #4CAF50; color: white;">Tgl Pinjam</th>
            <th style="background-color: #4CAF50; color: white;">Maksimal / Deadline</th>
            <th style="background-color: #4CAF50; color: white;">Tgl Dikembalikan (Rill)</th>
            <th style="background-color: #4CAF50; color: white;">Denda Telat (Rp)</th>
            <th style="background-color: #4CAF50; color: white;">Status Saat Ini</th>
        </tr>

        <!-- Isi Tabel Data -->
        <?php if ($dataLaporan->num_rows > 0): ?>
            <?php $no = 1;
            while ($row = $dataLaporan->fetch_assoc()):
                $isLate = $row['status'] === 'dipinjam' && strtotime(date('Y-m-d')) > strtotime($row['tanggal_kembali']);
                $displayStatus = $isLate ? 'Terlambat' : ucfirst($row['status']);
                ?>
                <tr>
                    <td class="text-center">
                        <?= $no++ ?>
                    </td>
                    <td>
                        <?= htmlspecialchars($row['peminjam']) ?>
                    </td>
                    <td>
                        <?= htmlspecialchars($row['judul']) ?>
                    </td>
                    <td>
                        <?= $row['isbn'] ? htmlspecialchars($row['isbn']) : '-' ?>
                    </td>
                    <td>
                        <?= date('d/m/Y', strtotime($row['tanggal_pinjam'])) ?>
                    </td>
                    <td>
                        <?= date('d/m/Y', strtotime($row['tanggal_kembali'])) ?>
                    </td>
                    <td>
                        <?= $row['tanggal_dikembalikan'] ? date('d/m/Y', strtotime($row['tanggal_dikembalikan'])) : 'Belum/Masin dipegang' ?>
                    </td>
                    <td>
                        <?= $row['denda'] > 0 ? number_format($row['denda'], 0, ',', '.') : '0' ?>
                    </td>
                    <td>
                        <?= $displayStatus ?>
                    </td>
                </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr>
                <td colspan="9" class="text-center" style="color: red; padding: 20px;">
                    Tidak ada aktivitas peminjaman di rentang tanggal ini.
                </td>
            </tr>
        <?php endif; ?>
    </table>

</body>

</html>
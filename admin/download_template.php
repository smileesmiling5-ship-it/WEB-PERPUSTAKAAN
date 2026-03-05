<?php
/**
 * Download Template Import Siswa
 * Serve file statis yang sudah di-generate dari assets/templates/
 */
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
  header("Location: ../index.php");
  exit();
}

$filePath = realpath(__DIR__ . '/../assets/templates/Template_Import_Siswa.xlsx');

if (!$filePath || !file_exists($filePath)) {
  http_response_code(404);
  die('File template tidak ditemukan. Hubungi administrator.');
}

// Bersihkan buffer
while (ob_get_level() > 0)
  ob_end_clean();

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="Template_Import_Siswa.xlsx"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: maxage=1');
header('Pragma: public');

readfile($filePath);
exit();
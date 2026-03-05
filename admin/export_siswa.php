<?php
/**
 * Export Data Siswa ke Excel (.xlsx)
 * Server-side, tidak perlu library eksternal (hanya ZipArchive bawaan PHP)
 */

// ob_start() HARUS paling awal agar tidak ada output yang bocor
ob_start();

require_once '../config.php';
checkRole('admin');

// Ambil data siswa dari database
$result = $conn->query("SELECT nama, username, email, status FROM users WHERE role='siswa' ORDER BY nama ASC");
$rows = [];
while ($r = $result->fetch_assoc()) {
    $rows[] = $r;
}

// Bersihkan semua buffer sebelum kirim binary
while (ob_get_level() > 0)
    ob_end_clean();


// ---- Bangun .xlsx dengan ZipArchive ----

$contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\r\n" .
    '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' .
    '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' .
    '<Default Extension="xml" ContentType="application/xml"/>' .
    '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' .
    '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' .
    '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' .
    '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>' .
    '</Types>';

$rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\r\n" .
    '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
    '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' .
    '</Relationships>';

$workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\r\n" .
    '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
    '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' .
    '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>' .
    '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>' .
    '</Relationships>';

$workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\r\n" .
    '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' .
    '<sheets><sheet name="Data Siswa" sheetId="1" r:id="rId1"/></sheets>' .
    '</workbook>';

$styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\r\n" .
    '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
    '<fonts>' .
    '<font><sz val="11"/><name val="Calibri"/></font>' .
    '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>' .
    '</fonts>' .
    '<fills>' .
    '<fill><patternFill patternType="none"/></fill>' .
    '<fill><patternFill patternType="gray125"/></fill>' .
    '<fill><patternFill patternType="solid"><fgColor rgb="FF14B8A6"/></patternFill></fill>' .
    '<fill><patternFill patternType="solid"><fgColor rgb="FFFFFFFF"/></patternFill></fill>' .
    '</fills>' .
    '<borders>' .
    '<border><left/><right/><top/><bottom/><diagonal/></border>' .
    '<border><left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right><top style="thin"><color rgb="FFCBD5E1"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom></border>' .
    '</borders>' .
    '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' .
    '<cellXfs>' .
    '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' . // 0: default
    '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment horizontal="center" vertical="center"/></xf>' . // 1: header
    '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1"/>' . // 2: data row
    '</cellXfs>' .
    '</styleSheet>';

// Build shared strings dari semua teks
$allStrings = ['Nama', 'Username', 'Email', 'Status']; // header = index 0,1,2,3
$stringIndex = 4;
$rowIndexMap = []; // map siswa idx => [nama_idx, username_idx, email_idx, status_idx]

foreach ($rows as $i => $r) {
    $rowIndexMap[$i] = [
        'nama' => $stringIndex++,
        'username' => $stringIndex++,
        'email' => $stringIndex++,
        'status' => $stringIndex++,
    ];
    $allStrings[] = $r['nama'];
    $allStrings[] = $r['username'];
    $allStrings[] = $r['email'] ?: '-';
    $allStrings[] = ucfirst($r['status']);
}

$sharedStr = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\r\n" .
    '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . count($allStrings) . '" uniqueCount="' . count($allStrings) . '">';
foreach ($allStrings as $s) {
    $sharedStr .= '<si><t xml:space="preserve">' . htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></si>';
}
$sharedStr .= '</sst>';

// Build worksheet
$sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\r\n" .
    '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
    '<sheetFormatPr defaultRowHeight="15"/>' .
    '<cols>' .
    '<col min="1" max="1" width="28" customWidth="1"/>' .
    '<col min="2" max="2" width="20" customWidth="1"/>' .
    '<col min="3" max="3" width="32" customWidth="1"/>' .
    '<col min="4" max="4" width="14" customWidth="1"/>' .
    '</cols>' .
    '<sheetData>';

// Baris header (row 1)
$sheet .= '<row r="1" ht="22" customHeight="1">' .
    '<c r="A1" t="s" s="1"><v>0</v></c>' .
    '<c r="B1" t="s" s="1"><v>1</v></c>' .
    '<c r="C1" t="s" s="1"><v>2</v></c>' .
    '<c r="D1" t="s" s="1"><v>3</v></c>' .
    '</row>';

// Baris data
$colLetters = ['A', 'B', 'C', 'D'];
$keys = ['nama', 'username', 'email', 'status'];
foreach ($rows as $i => $r) {
    $rowNum = $i + 2;
    $sheet .= '<row r="' . $rowNum . '">';
    foreach ($colLetters as $ci => $col) {
        $idx = $rowIndexMap[$i][$keys[$ci]];
        $sheet .= '<c r="' . $col . $rowNum . '" t="s" s="2"><v>' . $idx . '</v></c>';
    }
    $sheet .= '</row>';
}

$sheet .= '</sheetData></worksheet>';

// Build temp file
$tmpFile = tempnam(sys_get_temp_dir(), 'export_siswa_');

$zip = new ZipArchive();
$zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->addFromString('[Content_Types].xml', $contentTypes);
$zip->addFromString('_rels/.rels', $rels);
$zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
$zip->addFromString('xl/workbook.xml', $workbook);
$zip->addFromString('xl/styles.xml', $styles);
$zip->addFromString('xl/sharedStrings.xml', $sharedStr);
$zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
$zip->close();

$date = date('Ymd');
$fileName = "Export_Data_Siswa_{$date}.xlsx";

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $fileName . '"');
header('Content-Length: ' . filesize($tmpFile));
header('Cache-Control: maxage=1');
header('Pragma: public');

readfile($tmpFile);
@unlink($tmpFile);
exit();

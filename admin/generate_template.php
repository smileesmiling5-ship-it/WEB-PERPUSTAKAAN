<?php
/**
 * Script untuk generate file template Excel statis
 * Jalankan sekali dari browser admin: localhost/WEB PERPUSTAKAAN/admin/generate_template.php
 */

// Tidak perlu session, hanya jalankan sekali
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
    '<sheets><sheet name="Import Siswa" sheetId="1" r:id="rId1"/></sheets>' .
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
    '<fill><patternFill patternType="solid"><fgColor rgb="FFF0FDFA"/></patternFill></fill>' .
    '</fills>' .
    '<borders>' .
    '<border><left/><right/><top/><bottom/><diagonal/></border>' .
    '<border><left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right><top style="thin"><color rgb="FFCBD5E1"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom></border>' .
    '</borders>' .
    '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' .
    '<cellXfs>' .
    '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' .
    '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment horizontal="center" vertical="center"/></xf>' .
    '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1"/>' .
    '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>' .
    '</cellXfs>' .
    '</styleSheet>';

$strings = [
    'Nama',
    'Username',
    'Email',
    'Password',
    'Ahmad Fauzi',
    'ahmad.fauzi',
    'ahmad.fauzi@sekolah.com',
    'password123',
    'Siti Rahmawati',
    'siti.rahmawati',
    'siti.rahmawati@sekolah.com',
    'password456',
    'Budi Santoso',
    'budi.santoso',
    'budi.santoso@sekolah.com',
    'password789',
    'CATATAN: Hapus semua baris contoh di atas sebelum mengimpor data!',
];

$sharedStr = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\r\n" .
    '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . count($strings) . '" uniqueCount="' . count($strings) . '">';
foreach ($strings as $s) {
    $sharedStr .= '<si><t xml:space="preserve">' . htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></si>';
}
$sharedStr .= '</sst>';

$sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\r\n" .
    '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
    '<sheetFormatPr defaultRowHeight="15"/>' .
    '<cols>' .
    '<col min="1" max="1" width="28" customWidth="1"/>' .
    '<col min="2" max="2" width="20" customWidth="1"/>' .
    '<col min="3" max="3" width="35" customWidth="1"/>' .
    '<col min="4" max="4" width="18" customWidth="1"/>' .
    '</cols>' .
    '<sheetData>' .
    '<row r="1" ht="22" customHeight="1"><c r="A1" t="s" s="1"><v>0</v></c><c r="B1" t="s" s="1"><v>1</v></c><c r="C1" t="s" s="1"><v>2</v></c><c r="D1" t="s" s="1"><v>3</v></c></row>' .
    '<row r="2"><c r="A2" t="s" s="2"><v>4</v></c><c r="B2" t="s" s="2"><v>5</v></c><c r="C2" t="s" s="2"><v>6</v></c><c r="D2" t="s" s="2"><v>7</v></c></row>' .
    '<row r="3"><c r="A3" t="s" s="2"><v>8</v></c><c r="B3" t="s" s="2"><v>9</v></c><c r="C3" t="s" s="2"><v>10</v></c><c r="D3" t="s" s="2"><v>11</v></c></row>' .
    '<row r="4"><c r="A4" t="s" s="2"><v>12</v></c><c r="B4" t="s" s="2"><v>13</v></c><c r="C4" t="s" s="2"><v>14</v></c><c r="D4" t="s" s="2"><v>15</v></c></row>' .
    '<row r="5"/>' .
    '<row r="6"><c r="A6" t="s" s="3"><v>16</v></c></row>' .
    '</sheetData>' .
    '</worksheet>';

// Simpan ke folder assets
$savePath = __DIR__ . '/../assets/templates/';
if (!is_dir($savePath)) {
    mkdir($savePath, 0755, true);
}
$outFile = $savePath . 'Template_Import_Siswa.xlsx';

$zip = new ZipArchive();
if ($zip->open($outFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    die('GAGAL: ZipArchive tidak bisa membuat file di: ' . $outFile);
}
$zip->addFromString('[Content_Types].xml', $contentTypes);
$zip->addFromString('_rels/.rels', $rels);
$zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
$zip->addFromString('xl/workbook.xml', $workbook);
$zip->addFromString('xl/styles.xml', $styles);
$zip->addFromString('xl/sharedStrings.xml', $sharedStr);
$zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
$zip->close();

if (file_exists($outFile) && filesize($outFile) > 0) {
    echo '<p style="color:green;font-size:18px;">✅ BERHASIL! File template dibuat: <b>' . $outFile . '</b> (' . filesize($outFile) . ' bytes)</p>';
    echo '<p>Sekarang hapus file ini (generate_template.php) dan coba unduh template dari halaman siswa.</p>';
} else {
    echo '<p style="color:red;">❌ GAGAL membuat file.</p>';
}

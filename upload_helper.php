<?php
/**
 * Helper Upload Foto Profil
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 *
 * upload_helper.php ada di root project:
 *   c:\xampp\htdocs\WEB PERPUSTAKAAN\upload_helper.php
 * Jadi __DIR__ = c:\xampp\htdocs\WEB PERPUSTAKAAN
 * Folder avatar  = __DIR__ . '/uploads/avatars/'
 */

if (!defined('UPLOAD_HELPER_LOADED')) {
    define('UPLOAD_HELPER_LOADED', true);

    // Base dir = folder root project (tempat upload_helper.php berada)
    define('FP_BASE_DIR', __DIR__);
    define('FP_AVATAR_DIR', __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'avatars' . DIRECTORY_SEPARATOR);

    /** Hapus file foto profil lama dari disk */
    function fpHapusFoto($filename)
    {
        if (empty($filename))
            return;
        $path = FP_AVATAR_DIR . basename($filename);
        if (file_exists($path))
            @unlink($path);
    }

    /** Validasi file adalah gambar */
    function fpIsValidImage($tmpPath)
    {
        $imgInfo = @getimagesize($tmpPath);
        if (!$imgInfo)
            return false;
        $allowed = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP];
        return in_array($imgInfo[2], $allowed);
    }

    /**
     * Upload foto profil user
     * @return array ['success'=> bool, 'msg'=> string, 'filename'=> string]
     */
    function fpUploadFoto($conn, $userId, $file)
    {
        // Pastikan folder avatar ada
        if (!is_dir(FP_AVATAR_DIR)) {
            mkdir(FP_AVATAR_DIR, 0755, true);
        }

        // Cek error upload PHP
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errMap = [
                UPLOAD_ERR_INI_SIZE => 'File terlalu besar (melebihi batas php.ini).',
                UPLOAD_ERR_FORM_SIZE => 'File terlalu besar.',
                UPLOAD_ERR_PARTIAL => 'Upload tidak lengkap, coba lagi.',
                UPLOAD_ERR_NO_FILE => 'Tidak ada file yang dipilih.',
                UPLOAD_ERR_NO_TMP_DIR => 'Folder temp tidak ditemukan.',
                UPLOAD_ERR_CANT_WRITE => 'Gagal menulis file ke disk.',
                UPLOAD_ERR_EXTENSION => 'Upload diblokir ekstensi server.',
            ];
            return ['success' => false, 'msg' => $errMap[$file['error']] ?? 'Error upload kode: ' . $file['error']];
        }

        // Validasi format gambar
        if (!fpIsValidImage($file['tmp_name'])) {
            return ['success' => false, 'msg' => 'Format tidak valid. Gunakan JPG, PNG, WebP, atau GIF.'];
        }

        // Tentukan ekstensi berdasarkan tipe gambar nyata
        $imgInfo = @getimagesize($file['tmp_name']);
        $extMap = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
        $ext = $extMap[$imgInfo[2]] ?? 'jpg';
        $fileName = 'avatar_' . $userId . '_' . time() . '.' . $ext;
        $dest = FP_AVATAR_DIR . $fileName;

        // Ambil foto lama (untuk dihapus nanti)
        $stmtOld = $conn->prepare("SELECT foto_profil FROM users WHERE id = ?");
        $stmtOld->bind_param("i", $userId);
        $stmtOld->execute();
        $oldFoto = $stmtOld->get_result()->fetch_assoc()['foto_profil'] ?? null;
        $stmtOld->close();

        // Pindahkan file
        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            return ['success' => false, 'msg' => 'Gagal menyimpan file. Pastikan folder uploads/avatars/ bisa ditulis.'];
        }

        // Simpan ke database
        $stmtUpd = $conn->prepare("UPDATE users SET foto_profil = ?, updated_at = NOW() WHERE id = ?");
        $stmtUpd->bind_param("si", $fileName, $userId);
        if (!$stmtUpd->execute()) {
            @unlink($dest); // rollback file jika DB gagal
            $stmtUpd->close();
            return ['success' => false, 'msg' => 'Gagal menyimpan ke database: ' . $conn->error];
        }
        $stmtUpd->close();

        // Hapus foto lama
        fpHapusFoto($oldFoto);

        return ['success' => true, 'filename' => $fileName, 'msg' => 'Foto profil berhasil diperbarui!'];
    }

    /** Hapus foto profil user dari DB dan disk */
    function fpHapusFotoProfil($conn, $userId)
    {
        $stmtOld = $conn->prepare("SELECT foto_profil FROM users WHERE id = ?");
        $stmtOld->bind_param("i", $userId);
        $stmtOld->execute();
        $oldFoto = $stmtOld->get_result()->fetch_assoc()['foto_profil'] ?? null;
        $stmtOld->close();

        // Jalankan dengan cara aman
        $stmtDel = $conn->prepare("UPDATE users SET foto_profil = NULL, updated_at = NOW() WHERE id = ?");
        $stmtDel->bind_param("i", $userId);
        $stmtDel->execute();
        $stmtDel->close();

        fpHapusFoto($oldFoto);
        return ['success' => true, 'msg' => 'Foto profil berhasil dihapus.'];
    }
}

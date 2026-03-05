<?php
/**
 * Proses Logout
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

session_start();
session_unset();
session_destroy();

header("Location: index.php?msg=logout");
exit();
?>
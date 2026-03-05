<?php

/**
 * Sidebar Component — Admin
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

$currentPage = basename($_SERVER['PHP_SELF'], '.php');

// Count unread messages
// Count unread messages & notifications
$_adminId = $_SESSION['user_id'] ?? 0;
$_unreadMsg = 0;
$_notifCount = 0;

if ($_adminId) {
    // Chat
    $r = $conn->query("SELECT COUNT(*) as c FROM pesan WHERE receiver_id={$_adminId} AND dibaca=0");
    if ($r)
        $_unreadMsg = (int) $r->fetch_assoc()['c'];

    // Dismissed array
    $dismissed = [];
    $stmtDis = $conn->prepare("SELECT notif_key FROM notifikasi_read WHERE user_id=?");
    $stmtDis->bind_param('i', $_adminId);
    $stmtDis->execute();
    $resDis = $stmtDis->get_result();
    while ($row = $resDis->fetch_assoc())
        $dismissed[] = $row['notif_key'];

    // Late
    $r = $conn->query("SELECT id FROM peminjaman WHERE status = 'dipinjam' AND tanggal_kembali < CURDATE()");
    if ($r)
        while ($row = $r->fetch_assoc())
            if (!in_array('admin_late_' . $row['id'], $dismissed))
                $_notifCount++;

    // Soon
    $r = $conn->query("SELECT id FROM peminjaman WHERE status = 'dipinjam' AND tanggal_kembali BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 2 DAY)");
    if ($r)
        while ($row = $r->fetch_assoc())
            if (!in_array('admin_soon_' . $row['id'], $dismissed))
                $_notifCount++;

    // Stock
    $r = $conn->query("SELECT id FROM buku WHERE jumlah_tersedia < 2 AND jumlah_total > 0 ORDER BY jumlah_tersedia ASC, id ASC LIMIT 8");
    if ($r)
        while ($row = $r->fetch_assoc())
            if (!in_array('admin_stock_' . $row['id'], $dismissed))
                $_notifCount++;

    // New User
    $r = $conn->query("SELECT id FROM users WHERE role = 'siswa' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY created_at DESC, id DESC LIMIT 5");
    if ($r)
        while ($row = $r->fetch_assoc())
            if (!in_array('admin_newuser_' . $row['id'], $dismissed))
                $_notifCount++;
}
?>

<!-- ============================
     Admin Sidebar
============================ -->
<aside class="admin-sidebar" id="adminSidebar">

    <!-- Brand -->
    <div class="as-brand">
        <div class="as-logo">
            <img src="../assets/images/logo.png" alt="Logo MAN Kapuas"
                style="width:100%; height:100%; object-fit:contain; border-radius:50%;">
        </div>
        <div class="as-brand-text">
            <span class="as-title">Perpustakaan <em>Digital</em></span>
            <span class="as-sub">MAN Kapuas</span>
        </div>
    </div>

    <!-- Navigation -->
    <nav class="as-nav">
        <div class="as-nav-label">Menu Utama</div>

        <a href="dashboard.php" class="as-item <?= $currentPage === 'dashboard' ? 'active' : '' ?>"
            data-label="Beranda">
            <span class="as-icon material-icons-outlined">dashboard</span>
            <span class="as-label">Beranda</span>
        </a>
        <div class="as-nav-label" style="margin-top:14px;">Koleksi Fisik</div>
        <a href="buku.php" class="as-item <?= $currentPage === 'buku' ? 'active' : '' ?>" data-label="Buku Fisik">
            <span class="as-icon material-icons-outlined">menu_book</span>
            <span class="as-label">Buku Fisik</span>
        </a>
        <div class="as-nav-label" style="margin-top:14px;">Koleksi Digital</div>
        <a href="ebook.php" class="as-item <?= $currentPage === 'ebook' ? 'active' : '' ?>" data-label="Kelola E-Book">
            <span class="as-icon material-icons-outlined">picture_as_pdf</span>
            <span class="as-label">Kelola E-Book</span>
        </a>
        <a href="kategori.php" class="as-item <?= $currentPage === 'kategori' ? 'active' : '' ?>"
            data-label="Kategori Buku">
            <span class="as-icon material-icons-outlined">category</span>
            <span class="as-label">Kategori Buku</span>
        </a>
        <a href="rak.php" class="as-item <?= $currentPage === 'rak' ? 'active' : '' ?>" data-label="Rak Buku">
            <span class="as-icon material-icons-outlined">dns</span>
            <span class="as-label">Rak Buku</span>
        </a>
        <a href="siswa.php" class="as-item <?= $currentPage === 'siswa' ? 'active' : '' ?>" data-label="Data Siswa">
            <span class="as-icon material-icons-outlined">groups</span>
            <span class="as-label">Data Siswa</span>
        </a>
        <a href="peminjaman.php" class="as-item <?= $currentPage === 'peminjaman' ? 'active' : '' ?>"
            data-label="Data Peminjaman">
            <span class="as-icon material-icons-outlined">swap_horiz</span>
            <span class="as-label">Data Peminjaman</span>
        </a>
        <a href="peminjaman_scan.php" class="as-item <?= $currentPage === 'peminjaman_scan' ? 'active' : '' ?>"
            data-label="Scan Peminjaman">
            <span class="as-icon material-icons-outlined">qr_code_scanner</span>
            <span class="as-label">Scan Peminjaman</span>
        </a>
        <a href="pengembalian_scan.php" class="as-item <?= $currentPage === 'pengembalian_scan' ? 'active' : '' ?>"
            data-label="Pengembalian (Scan)">
            <span class="as-icon material-icons-outlined">qr_code</span>
            <span class="as-label">Pengembalian (Scan)</span>
        </a>
        <a href="laporan.php" class="as-item <?= $currentPage === 'laporan' ? 'active' : '' ?>" data-label="Laporan">
            <span class="as-icon material-icons-outlined">bar_chart</span>
            <span class="as-label">Laporan</span>
        </a>
        <a href="log_aktif.php" class="as-item <?= $currentPage === 'log_aktif' ? 'active' : '' ?>"
            data-label="Aktivitas Membaca">
            <span class="as-icon material-icons-outlined">visibility</span>
            <span class="as-label">Aktivitas Membaca</span>
        </a>
        <a href="ulasan.php" class="as-item <?= $currentPage === 'ulasan' ? 'active' : '' ?>" data-label="Ulasan Buku">
            <span class="as-icon material-icons-outlined">forum</span>
            <span class="as-label">Ulasan Buku</span>
        </a>

        <div class="as-nav-label" style="margin-top:16px;">Komunikasi</div>

        <a href="notifikasi.php" class="as-item <?= $currentPage === 'notifikasi' ? 'active' : '' ?>"
            data-label="Notifikasi">
            <span class="as-icon material-icons-outlined">notifications</span>
            <span class="as-label">Notifikasi</span>
            <?php if (isset($_notifCount) && $_notifCount > 0): ?>
                <span class="as-badge"
                    style="background:linear-gradient(135deg,#ef4444,#f97316);animation:notifPulse 1.5s ease-in-out infinite;">
                    <?= min($_notifCount, 9) ?>+
                </span>
            <?php endif; ?>
        </a>
        <a href="chat.php" class="as-item <?= $currentPage === 'chat' ? 'active' : '' ?>" data-label="Pesan">
            <span class="as-icon material-icons-outlined">forum</span>
            <span class="as-label">Pesan</span>
            <?php if ($_unreadMsg > 0): ?>
                <span class="as-badge">
                    <?= min($_unreadMsg, 9) ?>+
                </span>
            <?php endif; ?>
        </a>

        <div class="as-nav-label" style="margin-top:16px;">Akun & Sistem</div>

        <a href="pengaturan.php" class="as-item <?= $currentPage === 'pengaturan' ? 'active' : '' ?>"
            data-label="Pengaturan Sistem">
            <span class="as-icon material-icons-outlined">admin_panel_settings</span>
            <span class="as-label">Pengaturan Sistem</span>
        </a>

        <a href="profil.php" class="as-item <?= $currentPage === 'profil' ? 'active' : '' ?>"
            data-label="Profil &amp; Akun">
            <span class="as-icon material-icons-outlined">manage_accounts</span>
            <span class="as-label">Profil &amp; Akun</span>
        </a>
    </nav>

    <!-- User strip -->
    <div class="as-user">
        <div class="as-user-avatar"
            style="<?= !empty($_SESSION['foto_profil']) ? 'padding:0; overflow:hidden;' : '' ?>">
            <?php if (!empty($_SESSION['foto_profil']) && file_exists(dirname(__FILE__, 2) . '/uploads/avatars/' . $_SESSION['foto_profil'])): ?>
                <img src="../uploads/avatars/<?= htmlspecialchars($_SESSION['foto_profil']) ?>" alt=""
                    style="width:100%; height:100%; object-fit:cover; border-radius:50%;">
            <?php else: ?>
                <?= strtoupper(substr($_SESSION['nama'] ?? 'A', 0, 1)) ?>
            <?php endif; ?>
        </div>
        <div class="as-user-info">
            <div class="as-user-name">
                <?= htmlspecialchars($_SESSION['nama'] ?? '') ?>
            </div>
            <div class="as-user-role">
                <?= ucfirst($_SESSION['role'] ?? '') ?>
            </div>
        </div>
        <a href="../logout.php" class="as-logout" title="Keluar">
            <span class="material-icons-outlined">logout</span>
        </a>
    </div>
</aside>

<!-- Mobile overlay -->
<div class="as-overlay" id="asOverlay" onclick="toggleAdminSidebar()"></div>

<script>
    (function() {
        const BREAKPOINT = 900; // px — matches CSS media query

        // Restore desktop collapsed state from localStorage
        if (window.innerWidth > BREAKPOINT) {
            if (localStorage.getItem('adminSidebarCollapsed') === '1') {
                document.body.classList.add('sidebar-collapsed');
            }
        }

        window.toggleAdminSidebar = function() {
            if (window.innerWidth > BREAKPOINT) {
                // Desktop: collapse / expand
                const collapsed = document.body.classList.toggle('sidebar-collapsed');
                localStorage.setItem('adminSidebarCollapsed', collapsed ? '1' : '0');
            } else {
                // Mobile: slide in / out drawer
                document.body.classList.toggle('sidebar-open');
            }
        };

        // Close mobile drawer when a nav link is clicked
        document.querySelectorAll('.as-item').forEach(function(a) {
            a.addEventListener('click', function() {
                if (window.innerWidth <= BREAKPOINT) {
                    document.body.classList.remove('sidebar-open');
                }
            });
        });

        // On resize: if we go above breakpoint, remove mobile class; if below, remove collapsed
        window.addEventListener('resize', function() {
            if (window.innerWidth > BREAKPOINT) {
                document.body.classList.remove('sidebar-open');
            } else {
                document.body.classList.remove('sidebar-collapsed');
            }
        });
    })();
</script>
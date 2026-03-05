<?php
/**
 * Sidebar Component - Siswa Dashboard
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

// Tentukan halaman aktif
$currentPage = basename($_SERVER['PHP_SELF'], '.php');

// Hitung notifikasi baru siswa
$_notifUserId = $_SESSION['user_id'] ?? 0;
$_notifCount = 0;
if ($_notifUserId) {
    // Ambil daftar yang sudah di-dismiss
    $dismissed = [];
    $stmtDis = $conn->prepare("SELECT notif_key FROM notifikasi_read WHERE user_id=?");
    $stmtDis->bind_param('i', $_notifUserId);
    $stmtDis->execute();
    $resDis = $stmtDis->get_result();
    while ($row = $resDis->fetch_assoc()) {
        $dismissed[] = $row['notif_key'];
    }

    // Booking
    $r = $conn->prepare("SELECT id FROM peminjaman WHERE user_id=? AND status='booking' ORDER BY tanggal_pinjam ASC");
    $r->bind_param('i', $_notifUserId);
    $r->execute();
    $bookRes = $r->get_result();
    while ($row = $bookRes->fetch_assoc()) {
        if (!in_array('booking_' . $row['id'], $dismissed))
            $_notifCount++;
    }

    // Terlambat
    $r = $conn->prepare("SELECT id FROM peminjaman WHERE user_id=? AND status='dipinjam' AND tanggal_kembali < CURDATE() ORDER BY DATEDIFF(CURDATE(), tanggal_kembali) DESC");
    $r->bind_param('i', $_notifUserId);
    $r->execute();
    $lateRes = $r->get_result();
    while ($row = $lateRes->fetch_assoc()) {
        if (!in_array('late_' . $row['id'], $dismissed))
            $_notifCount++;
    }

    // Hampir jatuh tempo
    $r = $conn->prepare("SELECT id FROM peminjaman WHERE user_id=? AND status='dipinjam' AND tanggal_kembali BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 2 DAY) ORDER BY DATEDIFF(tanggal_kembali, CURDATE()) ASC");
    $r->bind_param('i', $_notifUserId);
    $r->execute();
    $soonRes = $r->get_result();
    while ($row = $soonRes->fetch_assoc()) {
        if (!in_array('soon_' . $row['id'], $dismissed))
            $_notifCount++;
    }

    // Buku baru (14 hari terakhir)
    $r = $conn->query("SELECT id FROM buku WHERE created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY) ORDER BY created_at DESC, id DESC LIMIT 3");
    while ($row = $r->fetch_assoc()) {
        if (!in_array('newbook_' . $row['id'], $dismissed))
            $_notifCount++;
    }

    // Notifikasi Sistem (Misal: Peminjaman Otomatis dari Admin Barcode)
    $stmtSysNotif = $conn->prepare("SELECT COUNT(*) as c FROM notifikasi_sistem WHERE user_id=? AND is_read=0");
    $stmtSysNotif->bind_param('i', $_notifUserId);
    $stmtSysNotif->execute();
    $_sysNotifCount = (int) $stmtSysNotif->get_result()->fetch_assoc()['c'];
    $_notifCount += $_sysNotifCount;

    // Unread Chat (terpisah, tidak masuk badge notifikasi utama)
    $r = $conn->prepare("SELECT COUNT(*) as c FROM pesan WHERE receiver_id=? AND dibaca=0");
    $r->bind_param('i', $_notifUserId);
    $r->execute();
    $_unreadChat = (int) $r->get_result()->fetch_assoc()['c'];
}
?>
<!-- Stylesheet Khusus Sidebar -->
<link rel="stylesheet" href="../assets/css/siswa.css">
<style>
    :root {
        --siswa-sidebar-width: 240px;
    }

    @media (max-width: 1024px) {
        #sidebar {
            transform: translateX(-100%) !important;
        }

        body.sidebar-open #sidebar {
            transform: translateX(0) !important;
        }

        #sidebarOverlay {
            display: none;
        }

        body.sidebar-open #sidebarOverlay {
            display: block;
        }
    }

    @media (min-width: 1025px) {
        #sidebar {
            transform: translateX(0) !important;
        }

        body.sidebar-collapsed #sidebar {
            transform: translateX(-100%) !important;
        }

        body.sidebar-collapsed .topbar {
            left: 0 !important;
        }

        body.sidebar-collapsed main {
            margin-left: 0 !important;
        }
    }
</style>

<!-- Sidebar Overlay (Mobile) -->
<div class="sidebar-overlay fixed inset-0 bg-black/60 z-[200]" id="sidebarOverlay" onclick="closeSidebar()">
</div>

<!-- Sidebar -->
<aside
    class="sidebar fixed top-0 left-0 h-screen bg-slate-900 border-r border-slate-800 shadow-sm z-[300] flex flex-col transition-transform duration-300 w-[240px]"
    id="sidebar">
    <div class="sidebar-header p-5 border-b border-slate-800 flex items-center gap-3">
        <div
            class="sidebar-logo w-8 h-8 rounded-full bg-gradient-to-br from-teal-500 to-teal-400 flex items-center justify-center text-slate-900 shadow-lg shadow-teal-500/20 overflow-hidden shrink-0">
            <img src="../assets/images/logo.png" alt="Logo MAN Kapuas" class="w-full h-full object-contain">
        </div>
        <div class="sidebar-brand">
            <h2 class="font-['Poppins'] text-xs font-bold leading-tight text-white">Perpustakaan <span
                    class="text-teal-400">Digital</span></h2>
            <p class="text-[9px] text-slate-400 uppercase tracking-[1.5px] mt-0.5">MAN Kapuas</p>
        </div>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-label text-slate-500">Menu Utama</div>
        <a href="dashboard.php" class="nav-item <?= $currentPage === 'dashboard' ? 'active' : '' ?>">
            <span class="material-icons-outlined">dashboard</span>
            Dashboard
        </a>
        <a href="katalog.php" class="nav-item <?= $currentPage === 'katalog' ? 'active' : '' ?>">
            <span class="material-icons-outlined">menu_book</span>
            Katalog Buku
        </a>
        <a href="wishlist.php" class="nav-item <?= $currentPage === 'wishlist' ? 'active' : '' ?>">
            <span class="material-icons-outlined">favorite</span>
            Keranjang Buku
        </a>
        <a href="pinjamanku.php" class="nav-item <?= $currentPage === 'pinjamanku' ? 'active' : '' ?>">
            <span class="material-icons-outlined">timer</span>
            Pinjamanku
        </a>
        <a href="peminjaman.php" class="nav-item <?= $currentPage === 'peminjaman' ? 'active' : '' ?>">
            <span class="material-icons-outlined">shopping_cart</span>
            Peminjaman Saya
            <?php if (isset($jumlahDipinjam) && $jumlahDipinjam > 0): ?>
                <span class="nav-badge">
                    <?= $jumlahDipinjam ?>
                </span>
            <?php endif; ?>
        </a>
        <a href="riwayat.php" class="nav-item <?= $currentPage === 'riwayat' ? 'active' : '' ?>">
            <span class="material-icons-outlined">history</span>
            Riwayat
        </a>
        <a href="notifikasi.php" class="nav-item <?= $currentPage === 'notifikasi' ? 'active' : '' ?>">
            <span class="material-icons-outlined">notifications</span>
            Notifikasi
            <?php if ($_notifCount > 0): ?>
                <span class="nav-badge"
                    style="background:linear-gradient(135deg,#ef4444,#f97316);animation:notifPulse 1.5s ease-in-out infinite;">
                    <?= $_notifCount > 9 ? '9+' : $_notifCount ?>
                </span>
            <?php endif; ?>
        </a>
        <a href="chat.php" class="nav-item <?= $currentPage === 'chat' ? 'active' : '' ?>" id="chatNavItem">
            <span class="material-icons-outlined">chat</span>
            Chat Pustakawan
            <?php if (isset($_unreadChat) && $_unreadChat > 0): ?>
                <span class="nav-badge"
                    style="background:linear-gradient(135deg,#ef4444,#f97316);animation:notifPulse 1.5s ease-in-out infinite;">
                    <?= $_unreadChat > 9 ? '9+' : $_unreadChat ?>
                </span>
            <?php endif; ?>
        </a>

        <div class="nav-label text-slate-500" style="margin-top: 16px;">Akun</div>
        <a href="profil.php" class="nav-item <?= $currentPage === 'profil' ? 'active' : '' ?>">
            <span class="material-icons-outlined">person</span>
            Profil Saya
        </a>
    </nav>

    <div class="sidebar-user border-t border-slate-800">
        <div class="sidebar-avatar bg-gradient-to-br from-teal-500 to-teal-400 text-slate-900"
            style="<?= !empty($_SESSION['foto_profil']) ? 'padding:0; overflow:hidden;' : '' ?>">
            <?php if (!empty($_SESSION['foto_profil']) && file_exists(dirname(__FILE__, 2) . '/uploads/avatars/' . $_SESSION['foto_profil'])): ?>
                <img src="../uploads/avatars/<?= htmlspecialchars($_SESSION['foto_profil']) ?>" alt=""
                    style="width:100%; height:100%; object-fit:cover; border-radius:50%;">
            <?php else: ?>
                <?= strtoupper(substr($_SESSION['nama'], 0, 1)) ?>
            <?php endif; ?>
        </div>
        <div class="sidebar-user-info">
            <div class="sidebar-user-name text-slate-200">
                <?= htmlspecialchars($_SESSION['nama']) ?>
            </div>
            <div class="sidebar-user-role text-slate-400">
                <?= htmlspecialchars($_SESSION['role']) ?>
            </div>
        </div>
        <a href="../logout.php" class="sidebar-logout text-slate-400 hover:text-red-400" title="Keluar">
            <span class="material-icons-outlined">logout</span>
        </a>
    </div>
</aside>

<!-- Topbar -->
<header
    class="topbar fixed top-0 right-0 left-0 lg:left-[240px] h-[64px] bg-slate-900/80 backdrop-blur-md border-b border-slate-800 shadow-sm z-[100] flex items-center justify-between px-4 lg:px-6 transition-all duration-300">
    <div class="topbar-left flex items-center gap-4">
        <button
            class="menu-toggle flex lg:hidden items-center justify-center w-10 h-10 rounded-lg bg-slate-800 border border-slate-700 text-slate-400 hover:bg-slate-700 hover:text-teal-400 transition-colors"
            onclick="toggleSidebar()">
            <span class="material-icons-outlined">menu</span>
        </button>
        <button
            class="desktop-sidebar-toggle items-center justify-center w-10 h-10 rounded-lg bg-slate-800 border border-slate-700 text-slate-400 hover:bg-slate-700 hover:text-teal-400 transition-colors"
            id="desktopSidebarToggle" onclick="toggleDesktopSidebar()">
            <span class="material-icons-outlined" id="desktopSidebarToggleIcon">menu_open</span>
        </button>
        <div class="topbar-page-title text-sm lg:text-base font-bold text-slate-100">
            <?= $pageTitle ?? 'Dashboard' ?>
        </div>
    </div>
    <div class="topbar-right" style="display:flex; align-items:center; gap:16px;">
        <div class="topbar-date">
            <span class="material-icons-outlined">calendar_today</span>
            <span id="currentDate"></span>
        </div>
    </div>
</header>

<script>
    // Format tanggal Indonesia
    const days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    const now = new Date();
    document.getElementById('currentDate').textContent =
        days[now.getDay()] + ', ' + now.getDate() + ' ' + months[now.getMonth()] + ' ' + now.getFullYear();

    // Sidebar Toggle (Mobile)
    const SIDEBAR_BREAKPOINT = 1024;

    function toggleSidebar() {
        if (window.innerWidth <= SIDEBAR_BREAKPOINT) {
            document.body.classList.toggle('sidebar-open');
        }
    }
    function closeSidebar() {
        document.body.classList.remove('sidebar-open');
    }

    function setDesktopSidebarState(collapsed, persist = true) {
        const body = document.body;
        const icon = document.getElementById('desktopSidebarToggleIcon');
        if (collapsed) {
            body.classList.add('sidebar-collapsed');
            if (icon) icon.textContent = 'menu';
        } else {
            body.classList.remove('sidebar-collapsed');
            if (icon) icon.textContent = 'menu_open';
        }
        if (persist) {
            localStorage.setItem('siswaSidebarCollapsed', collapsed ? '1' : '0');
        }
    }

    function toggleDesktopSidebar() {
        if (window.innerWidth <= SIDEBAR_BREAKPOINT) return;
        const collapsed = document.body.classList.contains('sidebar-collapsed');
        setDesktopSidebarState(!collapsed);
    }

    (function initDesktopSidebar() {
        const pref = localStorage.getItem('siswaSidebarCollapsed');
        document.body.classList.remove('sidebar-open');
        if (window.innerWidth > SIDEBAR_BREAKPOINT && pref === '1') {
            setDesktopSidebarState(true);
        } else {
            setDesktopSidebarState(false, false);
        }
    })();

    let resizeTimer;
    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => {
            if (window.innerWidth <= SIDEBAR_BREAKPOINT) {
                setDesktopSidebarState(false, false);
                closeSidebar();
                return;
            }
            closeSidebar();
            const pref = localStorage.getItem('siswaSidebarCollapsed');
            setDesktopSidebarState(pref === '1', false);
        }, 80);
    });

    window.addEventListener('orientationchange', () => {
        if (window.innerWidth <= SIDEBAR_BREAKPOINT) {
            setDesktopSidebarState(false, false);
            closeSidebar();
            return;
        }
        closeSidebar();
        const pref = localStorage.getItem('siswaSidebarCollapsed');
        setDesktopSidebarState(pref === '1', false);
    });

    document.querySelectorAll('#sidebar .nav-item').forEach((item) => {
        item.addEventListener('click', () => {
            if (window.innerWidth <= SIDEBAR_BREAKPOINT) {
                closeSidebar();
            }
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && window.innerWidth <= SIDEBAR_BREAKPOINT) {
            closeSidebar();
        }
    });
</script>
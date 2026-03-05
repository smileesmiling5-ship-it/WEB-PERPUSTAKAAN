<?php
/**
 * E-Reader Halaman Siswa (PDF.js Integration)
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
checkRole('siswa');

$userId = $_SESSION['user_id'];
$peminjamanId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($peminjamanId <= 0) {
    die("ID Peminjaman tidak valid.");
}

// 1. Validasi Keamanan: Pastikan siswa meminjam buku ini dan statusnya 'dipinjam'
$stmt = $conn->prepare("
    SELECT p.id, p.status, p.buku_id, b.judul, b.penulis, b.cover, b.file_ebook 
    FROM peminjaman p
    JOIN buku b ON p.buku_id = b.id
    WHERE p.id = ? AND p.user_id = ?
");
$stmt->bind_param("ii", $peminjamanId, $userId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("Data peminjaman tidak ditemukan atau Anda tidak memiliki akses.");
}

$buku = $result->fetch_assoc();
$bukuId = (int) $buku['buku_id'];

if ($buku['status'] !== 'dipinjam') {
    die("Buku ini tidak sedang dalam masa peminjaman aktif Anda.");
}

if (empty($buku['file_ebook']) || !file_exists('../uploads/ebooks/' . $buku['file_ebook'])) {
    $_SESSION['loan_flash'] = [
        'type' => 'warning',
        'msg' => 'File digital (E-Book) untuk buku ini belum tersedia. Silakan hubungi petugas perpustakaan.'
    ];
    header('Location: peminjaman.php');
    exit();
}

$isEpub = strtolower(pathinfo($buku['file_ebook'], PATHINFO_EXTENSION)) === 'epub';
$pdfUrl = 'stream_pdf.php?id=' . $peminjamanId;
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Baca: <?= htmlspecialchars($buku['judul']) ?> — Perpustakaan Digital</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@600;700&display=swap"
        rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet">
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            corePlugins: {
                preflight: false,
            }
        }
    </script>
    <style>
        .no-scrollbar::-webkit-scrollbar {
            display: none;
        }

        .no-scrollbar {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }

        .pdf-canvas-shadow {
            box-shadow: 0 0 50px rgba(0, 0, 0, 0.5);
        }
    </style>
</head>

<body class="bg-slate-900 text-slate-300 font-['Inter'] overflow-hidden select-none" oncontextmenu="return false;"
    ondragstart="return false;">

    <!-- Loading Overlay -->
    <div id="loadingOverlay"
        class="fixed inset-0 bg-slate-900 z-[500] flex flex-col items-center justify-center gap-6 transition-opacity duration-500">
        <div class="w-12 h-12 border-4 border-teal-900 border-t-teal-500 rounded-full animate-spin"></div>
        <div class="text-sm font-bold text-slate-400 animate-pulse tracking-widest uppercase">Memuat E-Book...</div>
    </div>

    <!-- Top Bar -->
    <header
        class="fixed top-0 inset-x-0 h-16 bg-slate-900/90 backdrop-blur-xl border-b border-slate-800 shadow-sm flex items-center gap-4 px-4 lg:px-8 z-[200]">
        <a href="peminjaman.php"
            class="flex items-center gap-2 px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-slate-400 hover:text-teal-400 hover:bg-slate-700 transition-all text-xs font-bold shadow-sm">
            <span class="material-icons-outlined text-sm">arrow_back</span>
            <span class="hidden sm:inline">Kembali</span>
        </a>

        <div class="w-px h-6 bg-slate-700"></div>

        <div class="flex-1 min-w-0">
            <h1 class="text-sm font-black text-slate-100 truncate"><?= htmlspecialchars($buku['judul']) ?></h1>
            <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider mt-0.5">
                <?= htmlspecialchars($buku['penulis']) ?>
            </p>
        </div>

        <div
            class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-teal-500/10 border border-teal-500/20 text-teal-400 text-[10px] font-black uppercase tracking-widest">
            <span class="material-icons-outlined text-sm">auto_stories</span>
            <span class="hidden xs:inline">E-Book</span>
        </div>
    </header>

    <!-- Main Viewer Area -->
    <div id="viewerContainer"
        class="fixed inset-0 pt-16 pb-24 overflow-auto flex flex-col items-center bg-slate-950 no-scrollbar">
        <?php if ($isEpub): ?>
            <div class="flex-1 flex flex-col items-center justify-center p-8 text-center gap-6 max-w-md mx-auto">
                <div
                    class="w-20 h-20 rounded-full bg-slate-900 flex items-center justify-center ring-1 ring-slate-700 shadow-sm">
                    <span class="material-icons-outlined text-teal-400 text-4xl opacity-50">book</span>
                </div>
                <div>
                    <h3 class="text-xl font-black text-slate-100 mb-2 underline decoration-teal-500/30 underline-offset-8">
                        Format EPUB</h3>
                    <p class="text-sm text-slate-400 italic leading-relaxed">Format EPUB belum dapat ditampilkan langsung di
                        browser. Silakan hubungi petugas perpustakaan untuk mendapatkan salinan PDF yang kompatibel.</p>
                </div>
                <a href="peminjaman.php"
                    class="mt-4 px-6 py-3 rounded-2xl bg-slate-800 border border-slate-700 text-slate-400 text-xs font-black uppercase tracking-widest hover:bg-slate-700 hover:text-slate-200 shadow-sm transition-all">
                    Kembali ke Peminjaman
                </a>
            </div>
        <?php else: ?>
            <div class="p-4 lg:p-8">
                <canvas id="pdfCanvas" class="max-w-full rounded-sm shadow-xl bg-white"></canvas>
            </div>

            <!-- Error State -->
            <div id="errorState"
                class="hidden flex-1 flex flex-col items-center justify-center p-8 text-center gap-6 max-w-md mx-auto">
                <span class="material-icons-outlined text-red-500/40 text-6xl">broken_image</span>
                <div>
                    <h3 class="text-xl font-black text-slate-100 mb-2 underline decoration-red-500/30 underline-offset-8">
                        Gagal
                        Memuat</h3>
                    <p class="text-sm text-slate-400 italic leading-relaxed">Terjadi masalah saat memproses file PDF ini.
                        Pastikan koneksi internet stabil atau hubungi sistem admin.</p>
                </div>
                <a href="peminjaman.php"
                    class="mt-4 px-6 py-3 rounded-2xl bg-slate-800 border border-slate-700 text-slate-400 text-xs font-black uppercase tracking-widest hover:bg-slate-700 hover:text-slate-200 shadow-sm transition-all">
                    Batalkan & Kembali
                </a>
            </div>
        <?php endif; ?>
    </div>

    <!-- Page Controls (PDF only) -->
    <?php if (!$isEpub): ?>
        <div id="pageControls"
            class="hidden fixed bottom-8 left-1/2 -translate-x-1/2 flex items-center gap-2 p-2 bg-slate-800/90 backdrop-blur-2xl border border-slate-700 rounded-[2rem] shadow-xl z-[200]">
            <div class="flex items-center gap-1">
                <button onclick="goToPage(1)" id="btnFirst"
                    class="w-10 h-10 rounded-2xl flex items-center justify-center text-slate-400 hover:text-teal-400 hover:bg-teal-500/10 transition-all disabled:opacity-30 disabled:pointer-events-none">
                    <span class="material-icons-outlined">first_page</span>
                </button>
                <button onclick="changePage(-1)" id="btnPrev"
                    class="w-10 h-10 rounded-2xl flex items-center justify-center text-slate-400 hover:text-teal-400 hover:bg-teal-500/10 transition-all disabled:opacity-30 disabled:pointer-events-none">
                    <span class="material-icons-outlined">chevron_left</span>
                </button>
            </div>

            <div class="flex items-center gap-2 px-3 border-x border-slate-700">
                <input type="number" id="pageInput" min="1" value="1" onchange="jumpToPage(this.value)"
                    class="w-10 h-8 bg-slate-900 border border-slate-700 rounded-lg text-slate-100 text-center text-xs font-black focus:border-teal-500/50 focus:ring-0 outline-none">
                <span class="text-[10px] font-black text-slate-500 uppercase">/</span>
                <span id="totalPages" class="text-xs font-black text-slate-400 min-w-[12px]">...</span>
            </div>

            <div class="flex items-center gap-1">
                <button onclick="changePage(1)" id="btnNext"
                    class="w-10 h-10 rounded-2xl flex items-center justify-center text-slate-400 hover:text-teal-400 hover:bg-teal-500/10 transition-all disabled:opacity-30 disabled:pointer-events-none">
                    <span class="material-icons-outlined">chevron_right</span>
                </button>
                <button onclick="goToPage(totalPDF)" id="btnLast"
                    class="w-10 h-10 rounded-2xl flex items-center justify-center text-slate-400 hover:text-teal-400 hover:bg-teal-500/10 transition-all disabled:opacity-30 disabled:pointer-events-none">
                    <span class="material-icons-outlined">last_page</span>
                </button>
            </div>

            <div class="hidden sm:flex items-center gap-1 pl-1 border-l border-slate-700">
                <button onclick="changeZoom(-0.2)"
                    class="w-10 h-10 rounded-2xl flex items-center justify-center text-slate-400 hover:text-teal-400 hover:bg-teal-500/10 transition-all">
                    <span class="material-icons-outlined text-sm">zoom_out</span>
                </button>
                <button onclick="changeZoom(0.2)"
                    class="w-10 h-10 rounded-2xl flex items-center justify-center text-slate-400 hover:text-teal-400 hover:bg-teal-500/10 transition-all">
                    <span class="material-icons-outlined text-sm">zoom_in</span>
                </button>
            </div>
        </div>
    <?php endif; ?>

    <!-- Watermark -->
    <div
        class="fixed bottom-4 right-4 text-[8px] font-black text-slate-700 uppercase tracking-[3px] pointer-events-none select-none z-[190]">
        Digital Library MAN Kapuas — <?= $_SESSION['nama'] ?? 'Guest' ?> (ID: <?= $peminjamanId ?>)
    </div>

    <?php if (!$isEpub): ?>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
        <script>
            pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
            const PDF_URL = '<?= $pdfUrl ?>';

            const canvas = document.getElementById('pdfCanvas');
            const ctx = canvas.getContext('2d');
            const overlay = document.getElementById('loadingOverlay');
            const errState = document.getElementById('errorState');
            const controls = document.getElementById('pageControls');
            const pageInput = document.getElementById('pageInput');
            const totalEl = document.getElementById('totalPages');

            let pdfDoc = null;
            let currentPage = 1;
            let totalPDF = 0;
            let scale = window.innerWidth < 1024 ? 1.0 : 1.4;
            let rendering = false;

            async function loadPDF() {
                try {
                    const loadingTask = pdfjsLib.getDocument({ url: PDF_URL, withCredentials: true });
                    pdfDoc = await loadingTask.promise;
                    totalPDF = pdfDoc.numPages;
                    totalEl.textContent = totalPDF;
                    pageInput.max = totalPDF;
                    await renderPage(currentPage);
                    overlay.style.opacity = '0';
                    setTimeout(() => overlay.classList.add('hidden'), 500);
                    controls.classList.remove('hidden');
                } catch (err) {
                    console.error('PDF Load Error:', err);
                    overlay.classList.add('hidden');
                    errState.classList.remove('hidden');
                }
            }

            async function renderPage(num) {
                if (rendering) return;
                rendering = true;

                try {
                    const page = await pdfDoc.getPage(num);
                    const viewport = page.getViewport({ scale });
                    canvas.width = viewport.width;
                    canvas.height = viewport.height;

                    await page.render({ canvasContext: ctx, viewport }).promise;

                    currentPage = num;
                    pageInput.value = num;
                    updateButtons();
                    document.getElementById('viewerContainer').scrollTo({ top: 0, behavior: 'smooth' });
                } catch (e) {
                    console.error("Render Page Error", e);
                } finally {
                    rendering = false;
                }
            }

            function updateButtons() {
                document.getElementById('btnFirst').disabled = currentPage <= 1;
                document.getElementById('btnPrev').disabled = currentPage <= 1;
                document.getElementById('btnNext').disabled = currentPage >= totalPDF;
                document.getElementById('btnLast').disabled = currentPage >= totalPDF;
            }

            function changePage(delta) {
                const newPage = currentPage + delta;
                if (newPage >= 1 && newPage <= totalPDF) renderPage(newPage);
            }

            function goToPage(num) {
                num = parseInt(num);
                if (num >= 1 && num <= totalPDF) renderPage(num);
            }

            function jumpToPage(val) {
                const num = parseInt(val);
                if (!isNaN(num)) goToPage(Math.max(1, Math.min(num, totalPDF)));
            }

            function changeZoom(delta) {
                scale = Math.max(0.4, Math.min(4.0, scale + delta));
                renderPage(currentPage);
            }

            document.addEventListener('keydown', (e) => {
                if (e.ctrlKey || e.metaKey) {
                    if (['s', 'p'].includes(e.key.toLowerCase())) e.preventDefault();
                    return;
                }
                switch (e.key) {
                    case 'ArrowRight': case 'PageDown': changePage(1); break;
                    case 'ArrowLeft': case 'PageUp': changePage(-1); break;
                    case 'Home': goToPage(1); break;
                    case 'End': goToPage(totalPDF); break;
                }
            });

            // Anti-inspect attempts
            document.addEventListener('keydown', function (e) {
                // Block F12, Ctrl+Shift+I, Ctrl+Shift+C, Ctrl+Shift+J, Ctrl+U, Ctrl+S
                if (e.keyCode == 123 ||
                    (e.ctrlKey && e.shiftKey && (e.keyCode == 73 || e.keyCode == 67 || e.keyCode == 74)) ||
                    (e.ctrlKey && e.keyCode == 85) ||
                    (e.ctrlKey && e.keyCode == 83)) {
                    e.preventDefault();
                    return false;
                }
            });

            loadPDF();
        </script>
    <?php endif; ?>

    <script>
        function pingMembaca() {
            const fd = new FormData();
            fd.append('buku_id', <?= $bukuId ?>);
            fetch('../api/ping_membaca.php', { method: 'POST', body: fd }).catch(() => { });
        }
        pingMembaca();
        setInterval(pingMembaca, 30000);

        window.addEventListener('pagehide', () => {
            const fd = new FormData();
            fd.append('buku_id', <?= $bukuId ?>);
            fd.append('action', 'stop');
            navigator.sendBeacon('../api/ping_membaca.php', fd);
        });
    </script>
</body>

</html>
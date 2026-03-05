<?php
/**
 * Baca E-Book (PDF.js Reader) — Siswa Dashboard
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
checkRole('siswa');

$userId = $_SESSION['user_id'];
$bukuId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($bukuId <= 0) {
    header("Location: katalog.php");
    exit();
}

// Ambil data buku
$stmt = $conn->prepare("SELECT b.*, k.nama_kategori FROM buku b LEFT JOIN kategori k ON b.kategori_id = k.id WHERE b.id = ?");
$stmt->bind_param("i", $bukuId);
$stmt->execute();
$buku = $stmt->get_result()->fetch_assoc();

if (!$buku || empty($buku['file_ebook'])) {
    header("Location: detail_buku.php?id=" . $bukuId);
    exit();
}

$isEpub = strtolower(pathinfo($buku['file_ebook'], PATHINFO_EXTENSION)) === 'epub';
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
        <div class="relative w-16 h-16">
            <div class="absolute inset-0 border-4 border-slate-700/50 rounded-full"></div>
            <div class="absolute inset-0 border-4 border-teal-500 border-t-transparent rounded-full animate-spin"></div>
            <div class="absolute inset-0 flex items-center justify-center">
                <span class="material-icons-outlined text-teal-500 text-xl animate-pulse">menu_book</span>
            </div>
        </div>
        <div class="flex flex-col items-center">
            <div class="text-[11px] font-black text-slate-300 tracking-[3px] uppercase animate-pulse">Memuat E-Book
            </div>
            <div class="text-[9px] font-medium text-slate-500 tracking-widest mt-1">Harap Tunggu Sebentar...</div>
        </div>
    </div>

    <!-- Top Bar -->
    <header
        class="fixed top-0 inset-x-0 h-16 bg-slate-900/80 backdrop-blur-xl border-b border-white/5 shadow-sm flex items-center justify-between px-4 lg:px-8 z-[200] transition-transform duration-300"
        id="topBar">
        <div class="flex items-center gap-4">
            <a href="detail_buku.php?id=<?= $bukuId ?>"
                class="flex items-center gap-2 px-3 py-2 rounded-xl bg-slate-800/80 border border-white/5 text-slate-400 hover:text-white hover:bg-slate-700 hover:border-white/10 transition-all text-xs font-bold shadow-sm">
                <span class="material-icons-outlined text-sm">arrow_back</span>
                <span class="hidden sm:inline tracking-wide">Kembali</span>
            </a>
            <div class="w-px h-6 bg-slate-700/50"></div>
            <div class="flex-1 min-w-0 max-w-[200px] sm:max-w-[300px] lg:max-w-md">
                <h1 class="text-sm font-black text-slate-100 truncate pb-0.5 tracking-tight">
                    <?= htmlspecialchars($buku['judul']) ?></h1>
                <p class="text-[9px] text-slate-400 font-bold uppercase tracking-widest truncate">
                    <?= htmlspecialchars($buku['penulis']) ?>
                </p>
            </div>
        </div>

        <div class="flex items-center gap-3">
            <div
                class="hidden sm:flex items-center gap-2 px-3 py-1.5 rounded-lg bg-teal-500/10 border border-teal-500/20 text-teal-400 text-[9px] font-black uppercase tracking-widest">
                <span class="material-icons-outlined text-sm">auto_stories</span>
                <span>E-Book</span>
            </div>
            <!-- Toggle UI Button -->
            <button onclick="toggleUI()"
                class="w-10 h-10 rounded-xl bg-slate-800/80 border border-white/5 flex items-center justify-center text-slate-400 hover:text-white hover:bg-slate-700 transition-all">
                <span class="material-icons-outlined text-sm" id="btnToggleUI">fullscreen</span>
            </button>
        </div>
    </header>

    <!-- Main Viewer Area -->
    <div id="viewerContainer"
        class="fixed inset-0 pt-16 pb-24 overflow-auto flex flex-col items-center justify-center bg-[#0B1120] transition-all duration-300 ease-in-out"
        style="-webkit-overflow-scrolling: touch;">
        <?php if ($isEpub): ?>
            <div class="flex-1 flex flex-col items-center justify-center p-8 text-center gap-6 max-w-md mx-auto">
                <div
                    class="w-24 h-24 rounded-[2rem] bg-slate-800 border border-slate-700 flex items-center justify-center shadow-2xl relative overflow-hidden group">
                    <div
                        class="absolute inset-0 bg-gradient-to-br from-teal-500/20 to-blue-500/20 opacity-0 group-hover:opacity-100 transition-opacity duration-500">
                    </div>
                    <span
                        class="material-icons-outlined text-slate-500 text-5xl group-hover:scale-110 transition-transform duration-500">menu_book</span>
                </div>
                <div>
                    <h3 class="text-xl font-black text-slate-100 mb-2 uppercase tracking-tight">Format EPUB</h3>
                    <div class="w-12 h-1 bg-teal-500/50 rounded-full mx-auto mb-4"></div>
                    <p
                        class="text-xs text-slate-400 font-medium leading-relaxed bg-slate-800/50 p-4 rounded-2xl border border-white/5">
                        Format EPUB belum dapat ditampilkan secara optimal di web reader ini. Silakan unduh PDF alternatif
                        jika tersedia.
                    </p>
                </div>
                <a href="detail_buku.php?id=<?= $bukuId ?>"
                    class="mt-4 px-8 py-4 rounded-2xl bg-teal-500 text-slate-900 text-[10px] font-black uppercase tracking-widest hover:-translate-y-1 shadow-lg shadow-teal-500/20 transition-all">
                    Kembali ke Detail
                </a>
            </div>
        <?php else: ?>
            <div class="relative w-full h-full flex items-center justify-center p-2 sm:p-6 lg:p-8 min-h-max"
                id="canvasWrapper">
                <canvas id="pdfCanvas"
                    class="max-w-full rounded-md shadow-2xl transition-transform duration-200 ease-out z-10 origin-center bg-white"
                    style="touch-action: pan-x pan-y;"></canvas>
            </div>

            <!-- Error State -->
            <div id="errorState"
                class="hidden flex-1 flex flex-col items-center justify-center p-8 text-center gap-6 max-w-md mx-auto z-20">
                <div
                    class="w-24 h-24 rounded-[2rem] bg-red-500/10 border border-red-500/20 flex items-center justify-center">
                    <span class="material-icons-outlined text-red-400 text-5xl">broken_image</span>
                </div>
                <div>
                    <h3 class="text-lg font-black text-slate-100 mb-2 uppercase tracking-wide">Gagal Memuat PDF</h3>
                    <div class="w-12 h-1 bg-red-500/50 rounded-full mx-auto mb-4"></div>
                    <p class="text-xs text-slate-400 font-medium leading-relaxed">
                        Terjadi masalah saat memproses file. Pastikan koneksi internet stabil.
                    </p>
                </div>
                <button onclick="loadPDF()"
                    class="mt-2 px-6 py-3 rounded-xl bg-slate-800 border border-white/5 text-slate-300 text-xs font-bold hover:bg-slate-700 hover:text-white transition-all flex items-center gap-2">
                    <span class="material-icons-outlined text-sm">refresh</span> Coba Lagi
                </button>
            </div>
        <?php endif; ?>
    </div>

    <!-- Page Controls (PDF only) -->
    <?php if (!$isEpub): ?>
        <div id="pageControls"
            class="hidden fixed bottom-6 left-1/2 -translate-x-1/2 flex items-center gap-1.5 p-1.5 bg-slate-900/90 backdrop-blur-xl border border-white/10 rounded-3xl shadow-2xl z-[200] transition-transform duration-300">

            <!-- Prev/First Buttons -->
            <div class="flex items-center gap-1">
                <button onclick="goToPage(1)" id="btnFirst"
                    class="w-10 h-10 rounded-2xl flex items-center justify-center text-slate-400 bg-slate-800/50 hover:text-white hover:bg-slate-700 transition-all disabled:opacity-30 disabled:pointer-events-none group">
                    <span
                        class="material-icons-outlined text-sm group-hover:-translate-x-0.5 transition-transform">first_page</span>
                </button>
                <button onclick="changePage(-1)" id="btnPrev"
                    class="w-10 h-10 rounded-2xl flex items-center justify-center text-teal-400 bg-slate-800/80 hover:bg-teal-500/20 border border-transparent hover:border-teal-500/30 transition-all disabled:opacity-30 disabled:pointer-events-none group">
                    <span
                        class="material-icons-outlined group-hover:-translate-x-0.5 transition-transform">chevron_left</span>
                </button>
            </div>

            <!-- Page Number Input -->
            <div class="flex items-center gap-2 px-3 relative">
                <input type="number" id="pageInput" min="1" value="1" onchange="jumpToPage(this.value)"
                    class="w-12 h-10 bg-black/40 border border-white/5 rounded-xl text-white text-center text-sm font-black focus:border-teal-500/50 focus:ring-2 focus:ring-teal-500/20 outline-none transition-all no-scrollbar"
                    style="-moz-appearance: textfield;">
                <span class="text-[10px] font-black text-slate-600 uppercase">/</span>
                <span id="totalPages" class="text-xs font-black text-slate-400 min-w-[12px] tabular-nums">...</span>
            </div>

            <!-- Next/Last Buttons -->
            <div class="flex items-center gap-1">
                <button onclick="changePage(1)" id="btnNext"
                    class="w-10 h-10 rounded-2xl flex items-center justify-center text-teal-400 bg-slate-800/80 hover:bg-teal-500/20 border border-transparent hover:border-teal-500/30 transition-all disabled:opacity-30 disabled:pointer-events-none group">
                    <span
                        class="material-icons-outlined group-hover:translate-x-0.5 transition-transform">chevron_right</span>
                </button>
                <button onclick="goToPage(totalPDF)" id="btnLast"
                    class="w-10 h-10 rounded-2xl flex items-center justify-center text-slate-400 bg-slate-800/50 hover:text-white hover:bg-slate-700 transition-all disabled:opacity-30 disabled:pointer-events-none group">
                    <span
                        class="material-icons-outlined text-sm group-hover:translate-x-0.5 transition-transform">last_page</span>
                </button>
            </div>

            <!-- Zoom Controls -->
            <div class="hidden sm:flex items-center gap-1 pl-2 ml-1 border-l border-white/10">
                <button onclick="changeZoom(-0.2)"
                    class="w-10 h-10 rounded-2xl flex items-center justify-center text-slate-400 hover:text-teal-400 hover:bg-teal-500/10 transition-all"
                    title="Zoom Out">
                    <span class="material-icons-outlined text-sm">zoom_out</span>
                </button>
                <button onclick="changeZoom(0.2)"
                    class="w-10 h-10 rounded-2xl flex items-center justify-center text-slate-400 hover:text-teal-400 hover:bg-teal-500/10 transition-all"
                    title="Zoom In">
                    <span class="material-icons-outlined text-sm">zoom_in</span>
                </button>
            </div>
        </div>

        <!-- Mobile Zoom floating button -->
        <div class="sm:hidden fixed bottom-24 right-4 z-[190] flex flex-col gap-2 transition-transform duration-300"
            id="mobileZoomControls">
            <button onclick="changeZoom(0.2)"
                class="w-10 h-10 rounded-full bg-slate-800/90 backdrop-blur-md border border-white/10 text-slate-300 shadow-xl flex items-center justify-center hover:text-teal-400">
                <span class="material-icons-outlined text-sm">add</span>
            </button>
            <button onclick="changeZoom(-0.2)"
                class="w-10 h-10 rounded-full bg-slate-800/90 backdrop-blur-md border border-white/10 text-slate-300 shadow-xl flex items-center justify-center hover:text-teal-400">
                <span class="material-icons-outlined text-sm">remove</span>
            </button>
        </div>
    <?php endif; ?>

    <!-- Watermark -->
    <div
        class="fixed bottom-4 right-4 text-[8px] font-black text-slate-800 uppercase tracking-[4px] pointer-events-none select-none z-0 mix-blend-screen">
        Digital Library — <?= $_SESSION['nama'] ?? 'Guest' ?>
    </div>

    <!-- Instructions Toast -->
    <div id="toastInstruction"
        class="fixed top-20 left-1/2 -translate-x-1/2 bg-teal-500/20 text-teal-400 border border-teal-500/30 px-4 py-2 rounded-2xl text-[10px] font-bold tracking-wide shadow-lg backdrop-blur-md z-[300] transition-all duration-500 translate-y-[-20px] opacity-0 flex items-center gap-2">
        <span class="material-icons-outlined text-sm">touch_app</span>
        <span>Geser / Swipe layar untuk pindah halaman</span>
    </div>

    <?php if (!$isEpub): ?>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
        <script>
            pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
            const PDF_URL = 'ebook_proxy.php?id=<?= $bukuId ?>';

            const canvas = document.getElementById('pdfCanvas');
            const ctx = canvas.getContext('2d');
            const overlay = document.getElementById('loadingOverlay');
            const errState = document.getElementById('errorState');
            const controls = document.getElementById('pageControls');
            const pageInput = document.getElementById('pageInput');
            const totalEl = document.getElementById('totalPages');
            const viewerContainer = document.getElementById('viewerContainer');
            const topBar = document.getElementById('topBar');
            const mobileZoomControls = document.getElementById('mobileZoomControls');
            const btnToggleUI = document.getElementById('btnToggleUI');

            let pdfDoc = null;
            let currentPage = 1;
            let totalPDF = 0;
            // Base scale depends on screen width
            let baseScale = window.innerWidth < 640 ? 0.8 : (window.innerWidth < 1024 ? 1.2 : 1.5);
            let currentZoom = 1.0;
            let rendering = false;
            let pageRenderingQueue = null;
            let uiVisible = true;

            // Touch Swipe Variables
            let touchStartX = 0;
            let touchEndX = 0;
            let touchStartY = 0;
            let touchEndY = 0;
            const SWIPE_THRESHOLD = 50; // minimum distance to trigger swipe

            async function loadPDF() {
                errState.classList.add('hidden');
                overlay.classList.remove('hidden');
                overlay.style.opacity = '1';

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

                    // Show instructions briefly
                    showToast();
                } catch (err) {
                    console.error('PDF Load Error:', err);
                    overlay.classList.add('hidden');
                    errState.classList.remove('hidden');
                }
            }

            function showToast() {
                const toast = document.getElementById('toastInstruction');
                // Don't show if not mobile/touch device
                if (!('ontouchstart' in window)) return;

                toast.classList.remove('translate-y-[-20px]', 'opacity-0');
                setTimeout(() => {
                    toast.classList.add('translate-y-[-20px]', 'opacity-0');
                }, 4000);
            }

            async function renderPage(num) {
                if (rendering) {
                    pageRenderingQueue = num;
                    return;
                }
                rendering = true;
                canvas.style.opacity = '0.5';

                try {
                    const page = await pdfDoc.getPage(num);
                    // Hitung scale agar pas dengan layar
                    const viewport = page.getViewport({ scale: baseScale * currentZoom });

                    // Set ukuran untuk retina display / ketajaman yang lebih baik
                    const outputScale = window.devicePixelRatio || 1;
                    canvas.width = Math.floor(viewport.width * outputScale);
                    canvas.height = Math.floor(viewport.height * outputScale);
                    canvas.style.width = Math.floor(viewport.width) + "px";
                    canvas.style.height = Math.floor(viewport.height) + "px";

                    const transform = outputScale !== 1 ? [outputScale, 0, 0, outputScale, 0, 0] : null;

                    const renderContext = {
                        canvasContext: ctx,
                        transform: transform,
                        viewport: viewport
                    };

                    await page.render(renderContext).promise;

                    currentPage = num;
                    pageInput.value = num;
                    updateButtons();
                    canvas.style.opacity = '1';

                    // Reset scroll to top
                    viewerContainer.scrollTop = 0;
                    viewerContainer.scrollLeft = 0;
                } catch (e) {
                    console.error("Render Page Error", e);
                    canvas.style.opacity = '1';
                } finally {
                    rendering = false;
                    if (pageRenderingQueue !== null) {
                        const queuedNum = pageRenderingQueue;
                        pageRenderingQueue = null;
                        renderPage(queuedNum);
                    }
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
                else pageInput.value = currentPage; // reset if invalid
            }

            function changeZoom(delta) {
                // Batasi zoom antara 0.5x sampai 3x
                currentZoom = Math.max(0.5, Math.min(3.0, currentZoom + delta));
                renderPage(currentPage);
            }

            function toggleUI() {
                uiVisible = !uiVisible;
                if (uiVisible) {
                    topBar.classList.remove('-translate-y-full');
                    controls.classList.remove('translate-y-32');
                    if (mobileZoomControls) mobileZoomControls.classList.remove('translate-y-40');
                    btnToggleUI.textContent = 'fullscreen';
                    viewerContainer.classList.remove('pt-4', 'pb-4');
                    viewerContainer.classList.add('pt-16', 'pb-24');
                } else {
                    topBar.classList.add('-translate-y-full');
                    controls.classList.add('translate-y-32');
                    if (mobileZoomControls) mobileZoomControls.classList.add('translate-y-40');
                    btnToggleUI.textContent = 'fullscreen_exit';
                    viewerContainer.classList.remove('pt-16', 'pb-24');
                    viewerContainer.classList.add('pt-4', 'pb-4');
                }
            }

            // Keyboard Shortcuts
            document.addEventListener('keydown', (e) => {
                if (e.ctrlKey || e.metaKey) {
                    if (['s', 'p'].includes(e.key.toLowerCase())) e.preventDefault(); // disable save/print shortcuts
                    return;
                }

                // Allow input in the page number field to work normally
                if (document.activeElement === pageInput) {
                    if (e.key === 'Enter') jumpToPage(pageInput.value);
                    return;
                }

                switch (e.key) {
                    case 'ArrowRight': case 'PageDown': changePage(1); break;
                    case 'ArrowLeft': case 'PageUp': changePage(-1); break;
                    case 'Home': goToPage(1); break;
                    case 'End': goToPage(totalPDF); break;
                    case '+': case '=': changeZoom(0.2); break;
                    case '-': case '_': changeZoom(-0.2); break;
                    case 'f': toggleUI(); break;
                }
            });

            // Touch Swipe Logic
            viewerContainer.addEventListener('touchstart', (e) => {
                // Only capture single finger touches
                if (e.touches.length === 1) {
                    touchStartX = e.changedTouches[0].screenX;
                    touchStartY = e.changedTouches[0].screenY;
                }
            }, { passive: true });

            viewerContainer.addEventListener('touchend', (e) => {
                if (e.changedTouches.length === 1) {
                    touchEndX = e.changedTouches[0].screenX;
                    touchEndY = e.changedTouches[0].screenY;
                    handleSwipe();
                }
            }, { passive: true });

            function handleSwipe() {
                const deltaX = touchEndX - touchStartX;
                const deltaY = Math.abs(touchEndY - touchStartY);

                // Cek jika swipe lebih bersifat horizontal daripada vertikal
                if (Math.abs(deltaX) > deltaY * 1.5 && Math.abs(deltaX) > SWIPE_THRESHOLD) {
                    // Jika zoom > 1 dan gambar bisa di-scroll horizontal, jangan ganti halaman saat swipe (biarkan user panning)
                    // Tapi jika kita ada di ujung gambar, kita ganti halaman
                    if (currentZoom > 1.2) {
                        const canScrollLeft = viewerContainer.scrollLeft > 10;
                        const canScrollRight = Math.ceil(viewerContainer.scrollLeft + viewerContainer.clientWidth) < viewerContainer.scrollWidth - 10;

                        if (deltaX < 0 && canScrollRight) return; // Swiping left but can pan right
                        if (deltaX > 0 && canScrollLeft) return; // Swiping right but can pan left
                    }

                    if (deltaX < 0) {
                        // Swipe Left = Next Page
                        changePage(1);
                    } else if (deltaX > 0) {
                        // Swipe Right = Previous Page
                        changePage(-1);
                    }
                }
            }

            // Window Resize handling to adjust scale smoothly
            let resizeTimer;
            window.addEventListener('resize', () => {
                clearTimeout(resizeTimer);
                resizeTimer = setTimeout(() => {
                    const newBaseScale = window.innerWidth < 640 ? 0.8 : (window.innerWidth < 1024 ? 1.2 : 1.5);
                    if (newBaseScale !== baseScale) {
                        baseScale = newBaseScale;
                        renderPage(currentPage);
                    }
                }, 200);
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
<?php
/**
 * Chat Siswa — Chat dengan Pustakawan (Admin & Petugas)
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
checkRole('siswa');

$pageTitle = 'Chat Pustakawan';
$userId = $_SESSION['user_id'];

// Badge sidebar
$stmtBadge = $conn->prepare("SELECT COUNT(*) as t FROM peminjaman WHERE user_id=? AND status='dipinjam'");
$stmtBadge->bind_param("i", $userId);
$stmtBadge->execute();
$jumlahDipinjam = $stmtBadge->get_result()->fetch_assoc()['t'];

// Active chat target from URL
$targetId = (int) ($_GET['to'] ?? 0);
$targetUser = null;
if ($targetId) {
    $s = $conn->prepare("SELECT id, nama, role FROM users WHERE id=? AND role IN ('admin','petugas') AND status='aktif'");
    $s->bind_param("i", $targetId);
    $s->execute();
    $targetUser = $s->get_result()->fetch_assoc();
    if (!$targetUser)
        $targetId = 0;
}

// Staff list with unread count
$staff = $conn->prepare("
    SELECT u.id, u.nama, u.role,
        (SELECT COUNT(*) FROM pesan WHERE sender_id=u.id AND receiver_id=? AND dibaca=0) AS unread
    FROM users u WHERE u.role IN ('admin','petugas') AND u.status='aktif'
    ORDER BY u.role, u.nama
");
$staff->bind_param("i", $userId);
$staff->execute();
$staffList = $staff->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="id" class="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> — Perpustakaan Digital</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Poppins:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet">
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            corePlugins: {
                preflight: false,
            }
        }
    </script>
    <style>
        .glass-card {
            background: rgba(30, 41, 59, 0.45);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(148, 163, 184, 0.18);
            box-shadow: 0 6px 20px rgba(15, 23, 42, 0.35);
        }

        .no-scrollbar::-webkit-scrollbar {
            display: none;
        }

        .no-scrollbar {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
    </style>
</head>

<body class="bg-slate-900 text-slate-300 font-['Inter']">
    <?php include 'sidebar.php'; ?>

    <main class="lg:ml-[240px] h-screen pt-[64px]">
        <div class="max-w-7xl mx-auto px-4 lg:px-6 py-4 lg:py-6 h-[calc(100vh-64px)]">
            <div class="grid grid-cols-1 lg:grid-cols-[280px_minmax(0,1fr)] lg:gap-5 h-full">

                <!-- ===================== LEFT: Contact List ===================== -->
                <div id="contactList"
                    class="<?= $targetId ? 'hidden lg:flex' : 'flex' ?> w-full lg:w-auto shrink-0 flex-col glass-card rounded-2xl lg:rounded-3xl overflow-hidden mb-4 lg:mb-0">
                    <div class="p-4 lg:p-5 border-b border-slate-700/70 flex items-center justify-between">
                        <div>
                            <h2 class="text-xl lg:text-2xl font-black text-slate-100 flex items-center gap-2">
                                Chat <span class="material-icons-outlined text-teal-400">support_agent</span>
                            </h2>
                            <p class="text-[9px] lg:text-[10px] text-slate-400 font-bold uppercase tracking-wide mt-1">
                                Pustakawan Online
                            </p>
                        </div>
                    </div>

                    <div class="flex-1 overflow-y-auto no-scrollbar">
                        <?php if (empty($staffList)): ?>
                            <div class="p-6 text-center">
                                <span class="material-icons-outlined text-slate-400 text-3xl opacity-50">person_off</span>
                                <p class="text-[10px] lg:text-xs text-slate-500 mt-3 italic">Tidak ada pustakawan aktif.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($staffList as $s):
                                $avatarColor = $s['role'] === 'admin' ? 'from-amber-400 to-amber-600 text-amber-950' : 'from-teal-500 to-teal-600 text-white';
                                $roleColor = $s['role'] === 'admin' ? 'bg-amber-500/10 text-amber-400 border-amber-500/20' : 'bg-teal-500/10 text-teal-400 border-teal-500/20';
                                ?>
                                <a href="chat.php?to=<?= $s['id'] ?>"
                                    class="flex items-center gap-3 lg:gap-4 p-3 lg:p-4 border-b border-slate-700/40 transition-all hover:bg-slate-800/50 group <?= $targetId == $s['id'] ? 'bg-slate-800/60 border-r-4 border-r-teal-500' : '' ?>">
                                    <div
                                        class="w-10 h-10 lg:w-12 lg:h-12 rounded-xl bg-gradient-to-br <?= $avatarColor ?> flex items-center justify-center font-black text-sm lg:text-base shadow-md shadow-black/5 transition-transform group-hover:scale-105">
                                        <?= strtoupper(substr($s['nama'], 0, 1)) ?>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center justify-between mb-1">
                                            <h4 class="text-xs lg:text-sm font-bold text-slate-100 truncate">
                                                <?= htmlspecialchars($s['nama']) ?>
                                            </h4>
                                            <?php if ($s['unread'] > 0): ?>
                                                <span
                                                    class="px-1.5 py-0.5 rounded-full bg-red-500 text-white text-[7px] font-black animate-pulse shadow-md shadow-red-500/20"
                                                    id="ubadge-<?= $s['id'] ?>"><?= $s['unread'] ?></span>
                                            <?php else: ?>
                                                <span class="hidden" id="ubadge-<?= $s['id'] ?>"></span>
                                            <?php endif; ?>
                                        </div>
                                        <span
                                            class="px-2 py-0.5 rounded-md border text-[7px] lg:text-[8px] font-black uppercase tracking-widest <?= $roleColor ?>">
                                            <?= $s['role'] ?>
                                        </span>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- ===================== RIGHT: Chat Window ===================== -->
                <div id="chatWindow"
                    class="<?= $targetId ? 'flex' : 'hidden lg:flex' ?> flex-1 flex-col glass-card rounded-2xl lg:rounded-3xl overflow-hidden h-[min(calc(100vh-100px),100%)] lg:h-full">
                    <?php if ($targetUser):
                        $targetAvatarColor = $targetUser['role'] === 'admin' ? 'from-amber-400 to-amber-600 text-amber-950' : 'from-teal-500 to-teal-600 text-white';
                        ?>
                        <!-- Chat Header -->
                        <div
                            class="p-3 lg:p-4 border-b border-slate-700/70 flex items-center gap-3 lg:gap-4 bg-slate-800/50">
                            <a href="chat.php"
                                class="lg:hidden w-8 h-8 rounded-lg bg-slate-900 flex items-center justify-center text-slate-400 hover:text-teal-400 transition-colors">
                                <span class="material-icons-outlined text-sm">arrow_back</span>
                            </a>
                            <div
                                class="w-10 h-10 lg:w-12 lg:h-12 rounded-xl bg-gradient-to-br <?= $targetAvatarColor ?> flex items-center justify-center font-black text-sm lg:text-base shadow-md shadow-black/5">
                                <?= strtoupper(substr($targetUser['nama'], 0, 1)) ?>
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-sm lg:text-base font-black text-slate-100 truncate">
                                    <?= htmlspecialchars($targetUser['nama']) ?>
                                </h3>
                                <div class="flex items-center gap-1 mt-0.5">
                                    <span class="w-1.5 h-1.5 rounded-full bg-teal-500 animate-pulse"></span>
                                    <span
                                        class="text-[9px] font-bold text-teal-400 uppercase tracking-widest">Pustakawan</span>
                                </div>
                            </div>
                        </div>

                        <!-- Chat Messages -->
                        <div id="chatBox" class="flex-1 overflow-y-auto p-4 lg:p-5 space-y-4 flex flex-col no-scrollbar">
                            <!-- Messages populated by JS -->
                        </div>

                        <!-- Chat Input -->
                        <div class="p-3 lg:p-4 border-t border-slate-700/70 bg-slate-800/50 shrink-0">
                            <div class="flex items-end gap-2.5 max-w-4xl mx-auto">
                                <div
                                    class="flex-1 bg-slate-900 border border-slate-700 rounded-xl p-0.5 focus-within:border-teal-500/50 transition-all shadow-sm">
                                    <textarea id="msgInput" rows="1"
                                        class="w-full bg-transparent border-none focus:ring-0 text-slate-100 text-xs lg:text-sm p-2.5 no-scrollbar resize-none h-9 min-h-[36px] max-h-32 focus:outline-none placeholder-slate-500"
                                        placeholder="Ketik pesan..." onkeydown="onKey(event)"></textarea>
                                </div>
                                <button id="sendBtn" onclick="doSend()"
                                    class="w-10 h-10 lg:w-12 lg:h-12 rounded-xl bg-gradient-to-br from-teal-500 to-teal-600 text-white flex items-center justify-center shadow-md shadow-teal-500/20 transition-all hover:scale-105 active:scale-95 disabled:opacity-50 disabled:grayscale hover:shadow-lg shrink-0">
                                    <span class="material-icons-outlined text-lg lg:text-xl">send</span>
                                </button>
                            </div>
                        </div>

                    <?php else: ?>
                        <!-- Welcome/Empty State -->
                        <div class="flex-1 flex flex-col items-center justify-center p-6 lg:p-8 text-center">
                            <div
                                class="w-16 h-16 lg:w-20 lg:h-20 rounded-full bg-slate-800/60 flex items-center justify-center mb-6 ring-1 ring-slate-700 animate-pulse">
                                <span
                                    class="material-icons-outlined text-slate-500 text-4xl opacity-50">chat_bubble_outline</span>
                            </div>
                            <h2
                                class="text-xl lg:text-3xl font-black text-slate-100 mb-2 underline decoration-teal-500/50 underline-offset-8">
                                Chat Pustakawan</h2>
                            <p class="text-xs lg:text-sm text-slate-400 max-w-sm italic mx-auto">Tanyakan info perpustakaan
                                atau status
                                buku kepada kami.</p>
                            <div
                                class="mt-6 px-5 py-1.5 rounded-full border border-slate-700 text-[9px] font-black text-slate-400 uppercase tracking-widest bg-slate-800/70">
                                Pilih kontak untuk memulai</div>
                        </div>
                    <?php endif; ?>
                </div>

            </div>
        </div>
    </main>

    <script>
        <?php if ($targetUser): ?>
            const ME_ID = <?= $userId ?>;
            const OTHER_ID = <?= $targetId ?>;
            const ME_ROLE = 'siswa';
            const OR_ROLE = '<?= $targetUser['role'] ?>';
            let lastId = 0;
            let lastDate = '';

            const ta = document.getElementById('msgInput');
            ta.addEventListener('input', () => {
                ta.style.height = 'auto';
                ta.style.height = Math.min(ta.scrollHeight, 128) + 'px';
            });

            function onKey(e) {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    doSend();
                }
            }

            async function doSend() {
                const txt = ta.value.trim();
                if (!txt) return;

                ta.value = '';
                ta.style.height = 'auto';
                const btn = document.getElementById('sendBtn');
                btn.disabled = true;

                const fd = new FormData();
                fd.append('action', 'send');
                fd.append('receiver_id', OTHER_ID);
                fd.append('pesan', txt);

                try {
                    const res = await fetch('../api/chat.php', { method: 'POST', body: fd });
                    const d = await res.json();
                    if (d.success) poll();
                } catch (e) {
                    console.error("Failed to send message", e);
                } finally {
                    btn.disabled = false;
                }
            }

            function esc(s) {
                return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            }

            function appendMessages(msgs) {
                const box = document.getElementById('chatBox');
                msgs.forEach(m => {
                    if (m.tanggal !== lastDate) {
                        lastDate = m.tanggal;
                        const sep = document.createElement('div');
                        sep.className = 'flex items-center gap-4 my-6';
                        sep.innerHTML = `<div class="flex-1 h-px bg-slate-700"></div><span class="text-[10px] font-black text-slate-500 uppercase tracking-widest px-2">${m.tanggal}</span><div class="flex-1 h-px bg-slate-700"></div>`;
                        box.appendChild(sep);
                    }

                    const mine = parseInt(m.sender_id) === ME_ID;
                    const role = mine ? ME_ROLE : OR_ROLE;
                    const row = document.createElement('div');
                    row.className = `flex group ${mine ? 'justify-end' : 'justify-start'} animate-in slide-in-from-${mine ? 'right' : 'left'}-4 duration-300`;

                    const avatarColor = mine ? 'from-indigo-500 to-violet-500 text-white' : (role === 'admin' ? 'from-amber-400 to-amber-600 text-white' : 'from-teal-500 to-teal-600 text-white');
                    const bubbleStyle = mine ? 'bg-gradient-to-br from-teal-500 to-teal-600 text-white rounded-2xl rounded-tr-none shadow-lg shadow-teal-500/20' : 'bg-slate-800 text-slate-100 rounded-2xl rounded-tl-none border border-slate-700 shadow-sm';

                    row.innerHTML = `
                        <div class="flex max-w-[85%] lg:max-w-[70%] gap-3 ${mine ? 'flex-row-reverse' : ''}">
                            <div class="w-8 h-8 rounded-xl bg-gradient-to-br ${avatarColor} flex items-center justify-center font-black text-[10px] shrink-0 self-end mb-4 shadow-md">
                                ${m.sender_nama.charAt(0).toUpperCase()}
                            </div>
                            <div class="flex flex-col ${mine ? 'items-end' : 'items-start'}">
                                <div class="px-5 py-3 ${bubbleStyle}">
                                    <p class="text-sm leading-relaxed break-words italic">${esc(m.pesan)}</p>
                                </div>
                                <span class="text-[9px] font-bold text-slate-500 mt-2 group-hover:text-slate-400 transition-colors">${m.waktu}</span>
                            </div>
                        </div>
                    `;

                    box.appendChild(row);
                    lastId = Math.max(lastId, parseInt(m.id));
                });
                box.scrollTo({ top: box.scrollHeight, behavior: 'smooth' });
            }

            async function poll() {
                try {
                    const res = await fetch(`../api/chat.php?action=fetch&other_id=${OTHER_ID}&after_id=${lastId}`);
                    const msgs = await res.json();
                    if (Array.isArray(msgs) && msgs.length) appendMessages(msgs);
                } catch (e) { }
            }
            poll();
            setInterval(poll, 3000);
        <?php endif; ?>

        async function refreshBadges() {
            try {
                const res = await fetch('../api/chat.php?action=staff_list');
                const list = await res.json();
                list.forEach(s => {
                    const el = document.getElementById('ubadge-' + s.id);
                    if (!el) return;
                    if (parseInt(s.unread) > 0) {
                        el.textContent = s.unread;
                        el.classList.remove('hidden');
                    } else {
                        el.classList.add('hidden');
                    }
                });
            } catch (e) { }
        }
        refreshBadges();
        setInterval(refreshBadges, 8000);
    </script>
</body>

</html>
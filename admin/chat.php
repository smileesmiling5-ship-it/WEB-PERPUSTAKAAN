<?php
/**
 * Chat Admin — Kotak Pesan dari Siswa
 * Sistem Informasi Perpustakaan Digital MAN Kapuas
 */

require_once '../config.php';
checkRole('admin');

$pageTitle = 'Kotak Pesan';

$targetId = (int) ($_GET['to'] ?? 0);
$targetUser = null;
if ($targetId) {
    $s = $conn->prepare("SELECT id, nama, role FROM users WHERE id=? AND role='siswa'");
    $s->bind_param("i", $targetId);
    $s->execute();
    $targetUser = $s->get_result()->fetch_assoc();
    if (!$targetUser)
        $targetId = 0;
}

// Ensure pesan table exists
$conn->query("CREATE TABLE IF NOT EXISTS `pesan` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `sender_id` INT NOT NULL, `receiver_id` INT NOT NULL,
    `pesan` TEXT NOT NULL, `dibaca` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_s(sender_id), INDEX idx_r(receiver_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Conversations list
$myId = $_SESSION['user_id'];
$convStmt = $conn->prepare("
    SELECT u.id, u.nama, u.role,
        (SELECT pesan FROM pesan
         WHERE (sender_id=u.id AND receiver_id=?) OR (sender_id=? AND receiver_id=u.id)
         ORDER BY id DESC LIMIT 1) AS last_msg,
        (SELECT COUNT(*) FROM pesan WHERE sender_id=u.id AND receiver_id=? AND dibaca=0) AS unread
    FROM users u WHERE u.role='siswa'
      AND EXISTS (SELECT 1 FROM pesan
                  WHERE (sender_id=u.id AND receiver_id=?) OR (sender_id=? AND receiver_id=u.id))
    ORDER BY (SELECT MAX(id) FROM pesan
              WHERE (sender_id=u.id AND receiver_id=?) OR (sender_id=? AND receiver_id=u.id)) DESC
");
$convStmt->bind_param("iiiiiii", $myId, $myId, $myId, $myId, $myId, $myId, $myId);
$convStmt->execute();
$conversations = $convStmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> — Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Poppins:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        /* ======================================================
           ADMIN CHAT — full height layout using has-sidebar grid
        ====================================================== */

        /* When admin sidebar is active, dashboard-content fills col 2.
           We override to make the chat fill without extra padding. */
        body.has-sidebar .dashboard-content.chat-content {
            padding: 0;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        /* Topbar area */
        body.has-sidebar .topbar {
            position: sticky;
            top: 0;
        }

        /* The two-pane chat wrapper */
        .chat-wrap {
            display: flex;
            flex: 1;
            overflow: hidden;
            border-top: 1px solid var(--glass-border);
        }

        /* ---- LEFT: conversation list ---- */
        .conv-sidebar {
            width: 280px;
            min-width: 280px;
            border-right: 1px solid var(--glass-border);
            display: flex;
            flex-direction: column;
            background: rgba(255, 255, 255, 0.02);
            overflow: hidden;
        }

        .conv-head {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 16px 18px;
            border-bottom: 1px solid var(--glass-border);
            font-family: 'Poppins', sans-serif;
            font-size: 13px;
            font-weight: 700;
            flex-shrink: 0;
        }

        .conv-head .material-icons-outlined {
            font-size: 18px;
            color: var(--gold-light);
        }

        .conv-head-badge {
            margin-left: auto;
            background: #ef4444;
            color: white;
            font-size: 10px;
            border-radius: 10px;
            padding: 2px 7px;
            font-weight: 700;
        }

        .conv-list {
            flex: 1;
            overflow-y: auto;
        }

        .conv-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px 16px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.04);
            cursor: pointer;
            text-decoration: none;
            color: inherit;
            transition: background .15s;
            position: relative;
        }

        .conv-item:hover {
            background: rgba(255, 255, 255, 0.05);
        }

        .conv-item.active {
            background: rgba(201, 168, 76, 0.09);
            box-shadow: inset 3px 0 0 var(--gold);
        }

        .conv-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            flex-shrink: 0;
            background: linear-gradient(135deg, #6366f1, #8b5cf6);
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Poppins', sans-serif;
            font-size: 15px;
            font-weight: 700;
            color: white;
        }

        .conv-name {
            font-size: 13px;
            font-weight: 600;
        }

        .conv-preview {
            font-size: 11px;
            color: var(--text-muted);
            margin-top: 2px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 160px;
        }

        .conv-unread {
            background: #ef4444;
            color: white;
            border-radius: 10px;
            min-width: 18px;
            height: 18px;
            padding: 0 5px;
            font-size: 10px;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .conv-empty {
            padding: 32px 16px;
            text-align: center;
            color: var(--text-muted);
            font-size: 13px;
        }

        /* ---- RIGHT: chat window ---- */
        .chat-window {
            flex: 1;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .chat-hdr {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 20px;
            border-bottom: 1px solid var(--glass-border);
            background: rgba(255, 255, 255, 0.02);
            flex-shrink: 0;
        }

        .chat-hdr-av {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: linear-gradient(135deg, #6366f1, #8b5cf6);
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Poppins', sans-serif;
            font-size: 14px;
            font-weight: 700;
            color: white;
        }

        .chat-hdr-name {
            font-size: 13px;
            font-weight: 700;
        }

        .chat-hdr-role {
            font-size: 11px;
            color: var(--text-muted);
        }

        /* Messages */
        .chat-msgs {
            flex: 1;
            overflow-y: auto;
            overflow-x: hidden;
            padding: 20px 20px 10px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .chat-msgs::-webkit-scrollbar {
            width: 4px;
        }

        .chat-msgs::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.1);
            border-radius: 4px;
        }

        /* Date separator */
        .date-sep {
            text-align: center;
            font-size: 11px;
            color: var(--text-muted);
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 4px 0;
        }

        .date-sep::before,
        .date-sep::after {
            content: '';
            flex: 1;
            height: 1px;
            background: rgba(255, 255, 255, 0.08);
        }

        /* Message row */
        .msg {
            display: flex;
            align-items: flex-end;
            gap: 8px;
        }

        .msg.sent {
            flex-direction: row-reverse;
        }

        .msg-av {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 700;
            font-family: 'Poppins', sans-serif;
        }

        .msg-av.siswa {
            background: linear-gradient(135deg, #6366f1, #8b5cf6);
            color: white;
        }

        .msg-av.admin {
            background: linear-gradient(135deg, #c9a84c, #e8c97e);
            color: #0a2e1e;
        }

        /* max-width on BLOCK (wrapper), NOT on bubble — this is the key fix */
        .msg-block {
            max-width: 60%;
            display: flex;
            flex-direction: column;
        }

        .msg.sent .msg-block {
            align-items: flex-end;
        }

        .msg:not(.sent) .msg-block {
            align-items: flex-start;
        }

        .msg-bubble {
            padding: 10px 14px;
            border-radius: 16px;
            font-size: 13px;
            line-height: 1.6;
            word-wrap: break-word;
            word-break: break-word;
            white-space: pre-wrap;
            width: fit-content;
            max-width: 100%;
        }

        .msg:not(.sent) .msg-bubble {
            background: rgba(255, 255, 255, 0.08);
            color: var(--text-primary);
            border-radius: 4px 16px 16px 16px;
        }

        .msg.sent .msg-bubble {
            background: linear-gradient(135deg, var(--green-mid), var(--primary-light));
            color: white;
            border-radius: 16px 4px 16px 16px;
        }

        .msg-time {
            font-size: 10px;
            color: var(--text-muted);
            margin-top: 4px;
            padding: 0 2px;
        }

        /* Input bar */
        .chat-input-bar {
            display: flex;
            align-items: flex-end;
            gap: 10px;
            padding: 12px 16px;
            border-top: 1px solid var(--glass-border);
            flex-shrink: 0;
            background: var(--green-darkest);
        }

        .chat-ta {
            flex: 1;
            padding: 10px 16px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid var(--glass-border);
            border-radius: 20px;
            color: var(--text-primary);
            font-family: 'Inter', sans-serif;
            font-size: 13px;
            resize: none;
            outline: none;
            line-height: 1.5;
            max-height: 120px;
            transition: border-color .2s;
        }

        .chat-ta:focus {
            border-color: var(--gold, #c9a84c);
            box-shadow: 0 0 0 3px rgba(201, 168, 76, 0.1);
        }

        .chat-ta::placeholder {
            color: var(--text-muted);
        }

        .send-btn {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            flex-shrink: 0;
            background: linear-gradient(135deg, var(--green-mid), var(--primary-light));
            border: none;
            cursor: pointer;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: transform .18s, box-shadow .18s;
        }

        .send-btn:hover {
            transform: scale(1.08);
            box-shadow: 0 4px 16px rgba(20, 184, 166, 0.35);
        }

        .send-btn:disabled {
            opacity: .4;
            cursor: not-allowed;
            transform: none;
        }

        .send-btn .material-icons-outlined {
            font-size: 20px;
        }

        /* Empty state */
        .chat-empty {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: var(--text-muted);
            text-align: center;
            padding: 32px;
        }

        .chat-empty .material-icons-outlined {
            font-size: 52px;
            opacity: .2;
            display: block;
            margin-bottom: 12px;
        }
    </style>
</head>

<body class="has-sidebar">
    <?php include 'sidebar.php'; ?>

    <!-- Topbar -->
    <nav class="topbar">
        <button class="menu-toggle" onclick="toggleAdminSidebar()">
            <span class="material-icons-outlined">menu</span>
        </button>
        <div class="topbar-brand">
            <div class="topbar-logo"><span class="material-icons-outlined">forum</span></div>
            <div class="topbar-title">Kotak <span>Pesan</span></div>
        </div>
        <div class="topbar-right">
            <div class="topbar-user">
                <div class="user-info">
                    <div class="user-name"><?= htmlspecialchars($_SESSION['nama']) ?></div>
                    <div class="user-role"><?= htmlspecialchars($_SESSION['role']) ?></div>
                </div>
                <div class="user-avatar"><?= strtoupper(substr($_SESSION['nama'], 0, 1)) ?></div>
            </div>
        </div>
    </nav>

    <!-- Chat layout fills the rest -->
    <div class="dashboard-content chat-content">
        <div class="chat-wrap">

            <!-- ===== LEFT: Conversations ===== -->
            <div class="conv-sidebar">
                <div class="conv-head">
                    <span class="material-icons-outlined">mark_chat_unread</span>
                    Pesan Masuk
                    <?php
                    $totalUnread = array_sum(array_column($conversations, 'unread'));
                    if ($totalUnread > 0): ?>
                        <span class="conv-head-badge"><?= $totalUnread ?></span>
                    <?php endif; ?>
                </div>
                <div class="conv-list" id="convList">
                    <?php if (empty($conversations)): ?>
                        <div class="conv-empty">Belum ada pesan masuk dari siswa.</div>
                    <?php else:
                        foreach ($conversations as $c): ?>
                            <a href="chat.php?to=<?= $c['id'] ?>" class="conv-item <?= $targetId == $c['id'] ? 'active' : '' ?>"
                                id="citem-<?= $c['id'] ?>">
                                <div class="conv-avatar"><?= strtoupper(substr($c['nama'], 0, 1)) ?></div>
                                <div style="flex:1;min-width:0;">
                                    <div class="conv-name"><?= htmlspecialchars($c['nama']) ?></div>
                                    <?php if ($c['last_msg']): ?>
                                        <div class="conv-preview"><?= htmlspecialchars(substr($c['last_msg'], 0, 38)) ?></div>
                                    <?php endif; ?>
                                </div>
                                <?php if ($c['unread'] > 0): ?>
                                    <span class="conv-unread" id="ubadge-<?= $c['id'] ?>"><?= $c['unread'] ?></span>
                                <?php else: ?>
                                    <span class="conv-unread" id="ubadge-<?= $c['id'] ?>" style="display:none;"></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; endif; ?>
                </div>
            </div>

            <!-- ===== RIGHT: Chat window ===== -->
            <div class="chat-window">
                <?php if ($targetUser): ?>

                    <div class="chat-hdr">
                        <div class="chat-hdr-av"><?= strtoupper(substr($targetUser['nama'], 0, 1)) ?></div>
                        <div>
                            <div class="chat-hdr-name"><?= htmlspecialchars($targetUser['nama']) ?></div>
                            <div class="chat-hdr-role">Siswa</div>
                        </div>
                    </div>

                    <div class="chat-msgs" id="chatBox"></div>

                    <div class="chat-input-bar">
                        <textarea class="chat-ta" id="msgInput" placeholder="Tulis balasan..." rows="1"
                            onkeydown="onKey(event)"></textarea>
                        <button class="send-btn" id="sendBtn" onclick="doSend()">
                            <span class="material-icons-outlined">send</span>
                        </button>
                    </div>

                <?php else: ?>
                    <div class="chat-empty">
                        <span class="material-icons-outlined">mark_chat_read</span>
                        <p style="font-size:14px;font-weight:600;margin-bottom:6px;">Pilih Percakapan</p>
                        <p style="font-size:12px;">Klik nama siswa di sebelah kiri.</p>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </div>

    <?php if ($targetUser): ?>
        <script>
            const MY_ID = <?= $myId ?>;
            const OTHER_ID = <?= $targetId ?>;
            const MY_ROLE = 'admin';
            const OR_ROLE = 'siswa';
            let lastId = 0, lastDate = '';

            /* Auto-resize textarea */
            const ta = document.getElementById('msgInput');
            ta.addEventListener('input', () => {
                ta.style.height = 'auto';
                ta.style.height = Math.min(ta.scrollHeight, 120) + 'px';
            });

            function onKey(e) {
                if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); doSend(); }
            }

            async function doSend() {
                const txt = ta.value.trim();
                if (!txt) return;
                ta.value = ''; ta.style.height = 'auto';
                document.getElementById('sendBtn').disabled = true;

                const fd = new FormData();
                fd.append('action', 'send');
                fd.append('receiver_id', OTHER_ID);
                fd.append('pesan', txt);
                await fetch('../api/chat.php', { method: 'POST', body: fd });
                document.getElementById('sendBtn').disabled = false;
                poll();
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
                        sep.className = 'date-sep'; sep.textContent = m.tanggal;
                        box.appendChild(sep);
                    }
                    const mine = parseInt(m.sender_id) === MY_ID;
                    const role = mine ? MY_ROLE : OR_ROLE;
                    const row = document.createElement('div');
                    row.className = 'msg' + (mine ? ' sent' : '');
                    row.innerHTML =
                        `<div class="msg-av ${role}">${m.sender_nama.charAt(0).toUpperCase()}</div>` +
                        `<div class="msg-block">` +
                        `<div class="msg-bubble">${esc(m.pesan)}</div>` +
                        `<div class="msg-time">${m.waktu}</div>` +
                        `</div>`;
                    box.appendChild(row);
                    lastId = Math.max(lastId, parseInt(m.id));
                });
                box.scrollTop = box.scrollHeight;
            }

            async function poll() {
                try {
                    const res = await fetch(`../api/chat.php?action=fetch&other_id=${OTHER_ID}&after_id=${lastId}`);
                    const msgs = await res.json();
                    if (Array.isArray(msgs) && msgs.length) appendMessages(msgs);
                } catch (e) { }
            }

            poll();
            setInterval(poll, 2500);
        </script>
    <?php endif; ?>
    <script>
        /* Refresh conversation list & badges */
        async function refreshConvs() {
            try {
                const res = await fetch('../api/chat.php?action=conversations');
                const list = await res.json();
                if (!list.length) return;
                let totalUnread = 0;
                list.forEach(c => {
                    totalUnread += parseInt(c.unread || 0);
                    const badge = document.getElementById('ubadge-' + c.id);
                    const item = document.getElementById('citem-' + c.id);
                    if (!badge) {
                        // New conversation appeared — reload page to show in list
                        if (parseInt(c.unread) > 0) location.reload();
                        return;
                    }
                    if (parseInt(c.unread) > 0) { badge.textContent = c.unread; badge.style.display = 'flex'; }
                    else { badge.style.display = 'none'; }
                });
                const hb = document.querySelector('.conv-head-badge');
                if (hb) {
                    if (totalUnread > 0) { hb.textContent = totalUnread; hb.style.display = ''; }
                    else { hb.style.display = 'none'; }
                }
            } catch (e) { }
        }
        refreshConvs();
        setInterval(refreshConvs, 5000);
    </script>
</body>

</html>
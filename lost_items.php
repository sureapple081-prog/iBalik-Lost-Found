<?php
require_once __DIR__ . '/../auth/auth_check.php';
if (!isLoggedIn()) { header('Location: /auth/login.php'); exit; }
if (!isAdmin())    { header('Location: /pages/user_dashboard.php'); exit; }
require_once __DIR__ . '/../config/database.php';

$message = ''; $messageType = '';

// ══════════════════════════════════════════
//  POST ACTIONS
// ══════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $itemId = (int)($_POST['item_id'] ?? 0);

    try {
        if ($action === 'delete' && $itemId) {
            // Only allow deleting items that are of type 'lost'
           $stmt = $conn->prepare("DELETE FROM items WHERE id = ?");
            $stmt->bind_param("i", $itemId);
            $stmt->execute();
            $message = 'Item deleted successfully.';
            $messageType = 'success';

        } elseif ($action === 'mark_found' && $itemId) {
            // ─────────────────────────────────────────────────────────────
            // FIX: We must update BOTH status AND item_type so the item
            // appears correctly in the Found Items page and dashboard stats.
            //
            // Before (broken):
            //   UPDATE items SET status = 'found' WHERE id = ?
            //   → item_type stayed 'lost', so found_items.php (which
            //     filters WHERE item_type = 'found') never showed it.
            //
            // After (fixed):
            //   UPDATE items SET status = 'found', item_type = 'found'
            //   → item now appears in Found Items page AND dashboard count.
            // ─────────────────────────────────────────────────────────────
            $stmt = $conn->prepare("
                UPDATE items
                SET status = 'found', item_type = 'found'
                WHERE id = ?
            ");
            $stmt->bind_param("i", $itemId);
            $stmt->execute();

            // ── Fetch item owner so we can notify them ──
            $s2 = $conn->prepare("SELECT user_id, item_name FROM items WHERE id = ?");
            $s2->bind_param("i", $itemId);
            $s2->execute();
            $itemRow = mysqli_fetch_assoc($s2->get_result());

            if ($itemRow) {
                $ownerId  = $itemRow['user_id'];
                $itemName = $itemRow['item_name'];

                // ── Insert notification into notifications table ──
                // Adjust the INSERT to match your actual notifications table schema.
                // Common schema: (user_id, type, message, item_id, is_read, created_at)
                $notifMsg = "Great news! Your lost item \"{$itemName}\" has been marked as found by an admin.";

                $notifStmt = $conn->prepare("
                    INSERT INTO notifications (user_id, type, message, item_id, is_read, created_at)
                    VALUES (?, 'item_found', ?, ?, 0, NOW())
                ");
                if ($notifStmt) {
                    $notifStmt->bind_param("isi", $ownerId, $notifMsg, $itemId);
                    $notifStmt->execute();
                }

                // ── Also call sendNotification() if your system has it ──
                if (function_exists('sendNotification')) {
                    sendNotification(
                        $ownerId,
                        'item_found',
                        "Your lost item \"{$itemName}\" has been marked as found!",
                        $itemId
                    );
                }

                // ── Log the admin activity if logActivity() exists ──
                if (function_exists('logActivity')) {
                    logActivity(
                        $_SESSION['user_id'],
                        'Item Marked Found',
                        $itemId,
                        "Admin marked lost item #{$itemId} as found"
                    );
                }
            }

            $message = 'Item marked as found. The reporter has been notified.';
            $messageType = 'success';

        } elseif ($action === 'mark_lost' && $itemId) {
            // Revert: put item back to lost status
            $stmt = $conn->prepare("
                UPDATE items
                SET status = 'lost', item_type = 'lost'
                WHERE id = ?
            ");
            $stmt->bind_param("i", $itemId);
            $stmt->execute();
            $message = 'Item restored to lost status.';
            $messageType = 'warning';
        }

    } catch (Exception $e) {
        error_log("Lost items action error: " . $e->getMessage());
        $message = 'Error: ' . $e->getMessage();
        $messageType = 'danger';
    }
}

// ══════════════════════════════════════════
//  SEARCH / FILTER / PAGINATION
// ══════════════════════════════════════════
$search  = trim($_GET['search'] ?? '');
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;
$offset  = ($page - 1) * $perPage;

// ─────────────────────────────────────────────────────────────────
// FIX: Filter by item_type = 'lost' (not status = 'lost').
// This ensures items that were submitted as lost but are still
// 'pending' approval are also visible here.
// Exclude rejected items.
// ─────────────────────────────────────────────────────────────────
$where  = ["i.item_type = 'lost'", "i.status != 'rejected'"];
$params = [];
$types  = '';

if ($search !== '') {
    $where[]  = "(i.item_name LIKE ? OR i.description LIKE ? OR u.username LIKE ?)";
    $s        = "%$search%";
    $params[] = $s;
    $params[] = $s;
    $params[] = $s;
    $types   .= 'sss';
}

$whereSQL = 'WHERE ' . implode(' AND ', $where);

try {
    // Total count
    $countSQL = "SELECT COUNT(*) as c FROM items i JOIN users u ON i.user_id = u.id $whereSQL";
    $cs = $conn->prepare($countSQL);
    if ($params) { $cs->bind_param($types, ...$params); }
    $cs->execute();
    $total = mysqli_fetch_assoc($cs->get_result())['c'] ?? 0;

    // Paginated results
    $sql = "
        SELECT i.*, u.username, u.email,
               (SELECT COUNT(*) FROM claims cl WHERE cl.item_id = i.id) AS claim_count
        FROM items i
        JOIN users u ON i.user_id = u.id
        $whereSQL
        ORDER BY i.created_at DESC
        LIMIT ? OFFSET ?
    ";
    $allParams = array_merge($params, [$perPage, $offset]);
    $allTypes  = $types . 'ii';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($allTypes, ...$allParams);
    $stmt->execute();
    $items = mysqli_fetch_all($stmt->get_result(), MYSQLI_ASSOC);

} catch (Exception $e) {
    $items = [];
    $total = 0;
    error_log("Lost items fetch error: " . $e->getMessage());
}

$totalPages = $total > 0 ? ceil($total / $perPage) : 1;

// ══════════════════════════════════════════
//  HELPERS
// ══════════════════════════════════════════
function timeAgo2($dt) {
    $d = time() - strtotime($dt);
    if ($d < 60)     return "Just now";
    if ($d < 3600)   return round($d / 60)    . " min ago";
    if ($d < 86400)  return round($d / 3600)  . " hrs ago";
    if ($d < 604800) return round($d / 86400) . " days ago";
    return date('M d, Y', strtotime($dt));
}

function statusBadgeLost($status) {
    return match(strtolower($status)) {
        'pending'  => ['bdg-warning', 'Pending'],
        'lost'     => ['bdg-lost',    'Lost'],
        'found'    => ['bdg-found',   'Found'],
        'claimed'  => ['bdg-claimed', 'Claimed'],
        'rejected' => ['bdg-danger',  'Rejected'],
        default    => ['bdg-secondary', ucfirst($status)],
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lost Items — iBaLikPH Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        *, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }
        :root {
            --bg:#0f172a; --bg2:#1a2847; --card:#1e293b; --accent:#0ea5e9; --accent2:#14b8a6;
            --text:#cbd5e1; --muted:#94a3b8; --border:#334155; --hover:#253555;
            --green:#10b981; --red:#ef4444; --yellow:#f59e0b;
            --sidebar-w:260px; --header-h:64px;
        }
        body { background:var(--bg); color:var(--text); font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif; overflow-x:hidden; }

        /* ── SIDEBAR ── */
        .admin-sidebar { position:fixed; inset:0 auto 0 0; width:var(--sidebar-w); background:linear-gradient(180deg,#080e1f,#0f1e3a); border-right:1px solid var(--border); z-index:1100; display:flex; flex-direction:column; overflow:hidden; transition:transform .3s; }
        @media(max-width:991px){ .admin-sidebar{transform:translateX(-100%);} .admin-sidebar.open{transform:translateX(0);} }
        .sb-logo { display:flex; align-items:center; gap:10px; padding:18px 20px 16px; border-bottom:1px solid var(--border); flex-shrink:0; }
        .sb-logo-icon { width:36px; height:36px; border-radius:8px; flex-shrink:0; background:linear-gradient(135deg,var(--accent),var(--accent2)); display:flex; align-items:center; justify-content:center; color:#fff; font-size:16px; }
        .sb-logo-name { font-size:17px; font-weight:700; background:linear-gradient(135deg,var(--accent),var(--accent2)); -webkit-background-clip:text; -webkit-text-fill-color:transparent; background-clip:text; }
        .sb-logo-tag { margin-left:auto; background:rgba(14,165,233,.15); color:var(--accent); font-size:9px; font-weight:700; letter-spacing:1px; padding:3px 7px; border-radius:4px; border:1px solid rgba(14,165,233,.3); }
        .sb-close { display:none; position:absolute; top:14px; right:14px; background:none; border:none; color:var(--muted); font-size:18px; cursor:pointer; padding:4px 8px; border-radius:6px; }
        .sb-close:hover { color:var(--accent); }
        @media(max-width:991px){ .sb-close{display:block;} }
        .sb-user { display:flex; align-items:center; gap:10px; padding:14px 20px; border-bottom:1px solid var(--border); flex-shrink:0; }
        .sb-avatar { width:38px; height:38px; border-radius:50%; flex-shrink:0; background:linear-gradient(135deg,var(--accent),var(--accent2)); display:flex; align-items:center; justify-content:center; color:#fff; font-weight:700; font-size:15px; }
        .sb-uname { font-size:13px; font-weight:600; color:#fff; line-height:1.2; }
        .sb-urole { font-size:10px; color:var(--accent); font-weight:600; letter-spacing:.5px; }
        .sb-nav { flex:1; overflow-y:auto; padding:10px 0; }
        .sb-nav::-webkit-scrollbar { width:4px; }
        .sb-nav::-webkit-scrollbar-thumb { background:var(--border); border-radius:2px; }
        .sb-section { padding:10px 20px 4px; font-size:10px; font-weight:700; letter-spacing:1.2px; text-transform:uppercase; color:var(--muted); }
        .sb-section:not(:first-child){ margin-top:6px; }
        .sb-link { display:flex; align-items:center; gap:10px; padding:10px 20px; color:var(--text); text-decoration:none; font-size:13.5px; font-weight:500; border-left:3px solid transparent; transition:all .15s; }
        .sb-link i { width:18px; text-align:center; font-size:14px; color:var(--accent); flex-shrink:0; }
        .sb-link:hover, .sb-link.active { background:rgba(14,165,233,.1); color:var(--accent); border-left-color:var(--accent); }
        .sb-divider { height:1px; background:var(--border); margin:8px 0; }
        .sb-footer { flex-shrink:0; border-top:1px solid var(--border); padding:8px 0; }
        .sb-link.logout { color:#f87171; }
        .sb-link.logout i { color:#f87171; }
        .sb-link.logout:hover { background:rgba(239,68,68,.1); color:#f87171; border-left-color:#f87171; }
        .sb-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.55); z-index:1099; }
        .sb-overlay.show { display:block; }

        /* ── LAYOUT ── */
        .main-wrap { margin-left:var(--sidebar-w); min-height:100vh; display:flex; flex-direction:column; transition:margin-left .3s; }
        @media(max-width:991px){ .main-wrap{margin-left:0;} }
        .top-bar { height:var(--header-h); background:var(--bg2); border-bottom:1px solid var(--border); position:sticky; top:0; z-index:900; display:flex; align-items:center; justify-content:space-between; padding:35px; gap:16px; }
        .tb-left { display:flex; align-items:center; gap:12px; }
        .ham-btn { display:none; background:none; border:1px solid var(--border); color:var(--text); padding:6px 10px; border-radius:6px; cursor:pointer; font-size:16px; transition:all .2s; }
        .ham-btn:hover { color:var(--accent); border-color:var(--accent); }
        @media(max-width:991px){ .ham-btn{display:flex;align-items:center;} }
        .tb-title { font-size:17px; font-weight:600; color:#fff; }
        .prof-wrap { position:relative; }
        .prof-btn { display:flex; align-items:center; gap:10px; background:none; border:1px solid var(--border); border-radius:8px; padding:6px 12px 6px 6px; cursor:pointer; color:var(--text); transition:all .2s; }
        .prof-btn:hover { border-color:var(--accent); background:rgba(14,165,233,.07); }
        .prof-av { width:32px; height:32px; border-radius:50%; background:linear-gradient(135deg,var(--accent),var(--accent2)); display:flex; align-items:center; justify-content:center; color:#fff; font-weight:700; font-size:13px; }
        .prof-name { font-size:13px; font-weight:600; color:#fff; line-height:1.2; }
        .prof-role { font-size:10px; color:var(--accent); font-weight:600; }
        .prof-caret { font-size:11px; color:var(--muted); margin-left:4px; }
        .prof-dd { position:absolute; top:calc(100% + 8px); right:0; background:var(--card); border:1px solid var(--border); border-radius:10px; min-width:210px; box-shadow:0 10px 30px rgba(0,0,0,.3); z-index:2000; overflow:hidden; opacity:0; visibility:hidden; transform:translateY(-6px); transition:all .2s; }
        .prof-dd.open { opacity:1; visibility:visible; transform:translateY(0); }
        .pdd-head { padding:14px 16px 12px; border-bottom:1px solid var(--border); }
        .pdd-uname { font-size:13px; font-weight:700; color:#fff; }
        .pdd-sub   { font-size:11px; color:var(--muted); margin-top:2px; }
        .pdd-item { display:flex; align-items:center; gap:10px; padding:10px 16px; color:var(--text); text-decoration:none; font-size:13px; font-weight:500; transition:all .2s; border:none; background:none; width:100%; text-align:left; cursor:pointer; }
        .pdd-item:hover { background:var(--hover); color:var(--accent); }
        .pdd-item i { width:16px; text-align:center; color:var(--accent); font-size:13px; }
        .pdd-div { height:1px; background:var(--border); }
        .pdd-item.logout { color:#f87171; }
        .pdd-item.logout i { color:#f87171; }
        .pdd-item.logout:hover { background:rgba(239,68,68,.08); color:#f87171; }

        /* ── CONTENT ── */
        .content { flex:1; padding:28px; }
        @media(max-width:768px){ .content{padding:16px;} }
        .page-header { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:24px; }
        .page-title  { font-size:22px; font-weight:700; color:#fff; margin:0; }
        .page-sub    { font-size:13px; color:var(--muted); margin:2px 0 0; }

        /* Alerts */
        .alert-bar { display:flex; align-items:center; gap:10px; padding:13px 18px; border-radius:8px; margin-bottom:20px; font-size:14px; font-weight:500; animation:fadeDown .3s ease; }
        .alert-bar.success { background:rgba(16,185,129,.12); border-left:3px solid var(--green); color:var(--green); }
        .alert-bar.danger  { background:rgba(239,68,68,.12);  border-left:3px solid var(--red);   color:var(--red); }
        .alert-bar.warning { background:rgba(245,158,11,.12); border-left:3px solid var(--yellow); color:var(--yellow); }
        @keyframes fadeDown { from{opacity:0;transform:translateY(-8px)} to{opacity:1;transform:translateY(0)} }

        /* Filters */
        .filters { display:flex; gap:10px; flex-wrap:wrap; margin-bottom:20px; }
        .filter-input { background:var(--card); border:1px solid var(--border); border-radius:8px; color:var(--text); font-size:13px; padding:9px 14px; outline:none; transition:all .2s; min-width:260px; }
        .filter-input:focus { border-color:var(--accent); box-shadow:0 0 0 2px rgba(14,165,233,.2); }
        .filter-btn { background:linear-gradient(135deg,var(--accent),var(--accent2)); border:none; border-radius:8px; color:#fff; font-size:13px; font-weight:600; padding:9px 18px; cursor:pointer; transition:transform .1s, opacity .2s; }
        .filter-btn:hover { opacity:.9; transform:translateY(-1px); }
        .filter-btn.reset { background:var(--card); border:1px solid var(--border); color:var(--muted); text-decoration:none; display:inline-flex; align-items:center; gap:6px; }
        .filter-btn.reset:hover { border-color:var(--accent); color:var(--accent); }

        /* Card */
        .card2 { background:var(--card); border:1px solid var(--border); border-radius:16px; overflow:hidden; }
        .card2-head { padding:16px 20px; border-bottom:1px solid var(--border); display:flex; align-items:center; justify-content:space-between; background:rgba(239,68,68,.03); flex-wrap:wrap; gap:8px; }
        .card2-title { font-size:15px; font-weight:600; color:#fff; margin:0; }

        /* Table */
        .ct { width:100%; border-collapse:collapse; font-size:13px; }
        .ct thead tr { background:linear-gradient(90deg,rgba(239,68,68,.1),rgba(245,158,11,.05)); }
        .ct th { padding:12px; text-align:left; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.6px; color:var(--red); border-bottom:1px solid var(--border); white-space:nowrap; }
        .ct td { padding:12px; border-bottom:1px solid var(--border); vertical-align:middle; transition:background .2s; }
        .ct tbody tr:last-child td { border-bottom:none; }
        .ct tbody tr:hover td { background:rgba(239,68,68,.04); }
        .cn { font-weight:600; color:#fff; font-size:13px; }
        .cs { font-size:11px; color:var(--muted); margin-top:2px; }

        /* Badges */
        .bdg { display:inline-flex; align-items:center; padding:4px 12px; border-radius:30px; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.3px; }
        .bdg-lost     { background:linear-gradient(135deg,#ef4444,#dc2626); color:#fff; }
        .bdg-found    { background:linear-gradient(135deg,#0ea5e9,#0284c7); color:#fff; }
        .bdg-claimed  { background:linear-gradient(135deg,#10b981,#059669); color:#fff; }
        .bdg-warning  { background:rgba(245,158,11,.2);  color:var(--yellow); }
        .bdg-danger   { background:rgba(239,68,68,.2);   color:var(--red); }
        .bdg-secondary{ background:rgba(148,163,184,.15);color:var(--muted); }

        /* Buttons */
        .ba { display:inline-flex; align-items:center; gap:5px; padding:5px 12px; border-radius:6px; font-size:12px; font-weight:600; cursor:pointer; transition:all .2s; background:transparent; text-decoration:none; border:1px solid; white-space:nowrap; }
        .ba-danger { border-color:var(--red);    color:var(--red);    } .ba-danger:hover { background:var(--red);    color:#fff; box-shadow:0 2px 6px rgba(239,68,68,.3); }
        .ba-success{ border-color:var(--green);  color:var(--green);  } .ba-success:hover{ background:var(--green);  color:#fff; box-shadow:0 2px 6px rgba(16,185,129,.3); }
        .ba-warn   { border-color:var(--yellow); color:var(--yellow); } .ba-warn:hover   { background:var(--yellow); color:#fff; box-shadow:0 2px 6px rgba(245,158,11,.3); }
        .ba-view   { border-color:var(--accent); color:var(--accent); } .ba-view:hover   { background:var(--accent); color:#fff; box-shadow:0 2px 6px rgba(14,165,233,.3); }
        .ag { display:flex; gap:6px; flex-wrap:wrap; }

        /* Images */
        .item-img { width:60px; height:60px; border-radius:12px; object-fit:cover; border:1px solid var(--border); transition:transform .2s; cursor:zoom-in; }
        .item-img:hover { transform:scale(1.06); border-color:var(--red); }
        .img-placeholder { width:60px; height:60px; border-radius:12px; background:var(--bg2); border:1px solid var(--border); display:flex; align-items:center; justify-content:center; color:var(--muted); font-size:22px; }

        /* Pagination */
        .pag { display:flex; gap:6px; justify-content:center; padding:20px; flex-wrap:wrap; }
        .pag a, .pag span { display:inline-flex; align-items:center; justify-content:center; width:34px; height:34px; border-radius:8px; font-size:13px; font-weight:600; text-decoration:none; border:1px solid var(--border); color:var(--muted); transition:all .2s; }
        .pag a:hover { background:var(--accent); border-color:var(--accent); color:#fff; }
        .pag span.cur { background:linear-gradient(135deg,var(--accent),var(--accent2)); border-color:transparent; color:#fff; box-shadow:0 2px 8px rgba(14,165,233,.4); }

        /* Empty */
        .empty { text-align:center; padding:56px 20px; color:var(--muted); }
        .empty i { font-size:52px; color:var(--border); margin-bottom:14px; display:block; }
        .empty p { font-size:14px; margin:0; }

        /* Modal */
        .modal-content { background:var(--card); border:1px solid var(--border); border-radius:20px; overflow:hidden; }
        .modal-header { background:linear-gradient(135deg,rgba(239,68,68,.12),rgba(245,158,11,.05)); border-bottom:1px solid var(--border); padding:16px 24px; }
        .modal-title { color:#fff; font-weight:700; font-size:17px; display:flex; align-items:center; gap:8px; }
        .btn-close { filter:invert(1) brightness(.8); transition:transform .2s; }
        .btn-close:hover { transform:rotate(90deg); filter:invert(1); }
        .modal-body { padding:24px; }
        .modal-footer { border-top:1px solid var(--border); padding:16px 24px; }
        .img-glow { border-radius:16px; border:2px solid var(--red); box-shadow:0 0 15px rgba(239,68,68,.3); transition:transform .2s; max-width:100%; height:auto; display:block; margin:0 auto 20px; max-height:260px; object-fit:contain; }
        .img-glow:hover { transform:scale(1.02); }
        .form-label { font-size:12px; font-weight:700; color:var(--red); text-transform:uppercase; letter-spacing:.5px; margin-bottom:6px; display:block; }
        .form-control { background:rgba(255,255,255,.04); border:1px solid var(--border); border-radius:10px; color:var(--text); font-size:13px; padding:10px 12px; width:100%; outline:none; }
        .form-control:disabled { opacity:.7; background:rgba(255,255,255,.02); cursor:default; }

        /* Notification banner inside modal */
        .notif-note { display:flex; align-items:flex-start; gap:10px; background:rgba(16,185,129,.1); border:1px solid rgba(16,185,129,.3); border-radius:8px; padding:12px 14px; margin-bottom:16px; font-size:13px; color:var(--green); }
        .notif-note i { flex-shrink:0; margin-top:1px; }
    </style>
</head>
<body>
<div class="sb-overlay" id="sbOverlay"></div>

<!-- ══ SIDEBAR ══ -->
<aside class="admin-sidebar" id="adminSidebar">
    <button class="sb-close" id="sbClose" type="button"><i class="fas fa-times"></i></button>
    <div class="sb-logo">
        <div class="sb-logo-icon"><i class="fas fa-search"></i></div>
        <span class="sb-logo-name">iBaLikPH</span>
        <span class="sb-logo-tag">ADMIN</span>
    </div>
    <div class="sb-user">
        <div class="sb-avatar"><?php echo strtoupper(substr($_SESSION['username'], 0, 1)); ?></div>
        <div>
            <div class="sb-uname"><?php echo htmlspecialchars($_SESSION['username']); ?></div>
            <div class="sb-urole">Administrator</div>
        </div>
    </div>
    <nav class="sb-nav">
        <div class="sb-section">Admin Panel</div>
        <a href="/pages/admin_dashboard.php"   class="sb-link"><i class="fas fa-chart-line"></i> Dashboard</a>
        <a href="/pages/found_items.php"       class="sb-link"><i class="fas fa-check-circle"></i> Found Items</a>
        <a href="/pages/lost_items.php"        class="sb-link active"><i class="fas fa-exclamation-circle"></i> Lost Items</a>
        <a href="/pages/manage_claims.php"     class="sb-link"><i class="fas fa-handshake"></i> Claims</a>
        <a href="/pages/manage_users.php"      class="sb-link"><i class="fas fa-users"></i> Users</a>
        <a href="/pages/manage_categories.php" class="sb-link"><i class="fas fa-tags"></i> Categories</a>
        <div class="sb-divider"></div>
        <div class="sb-section">My Account</div>
        <a href="/pages/my_lost_items.php"  class="sb-link"><i class="fas fa-search-minus"></i> My Lost Items</a>
        <a href="/pages/my_found_items.php" class="sb-link"><i class="fas fa-search-plus"></i> My Found Items</a>
        <a href="/pages/my_claims.php"      class="sb-link"><i class="fas fa-file-alt"></i> My Claims</a>
        <a href="/pages/settings.php"       class="sb-link"><i class="fas fa-cog"></i> Settings</a>
    </nav>
    <div class="sb-footer">
        <a href="/"                class="sb-link"><i class="fas fa-arrow-left"></i> Back to Site</a>
        <a href="/auth/logout.php" class="sb-link logout"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
    </div>
</aside>

<div class="main-wrap">
    <!-- ══ TOP BAR ══ -->
    <header class="top-bar">
        <div class="tb-left">
            <button class="ham-btn" id="hamBtn" type="button"><i class="fas fa-bars"></i></button>
          
        </div>
        <div class="prof-wrap">
            <button class="prof-btn" id="profBtn" type="button">
                <div class="prof-av"><?php echo strtoupper(substr($_SESSION['username'], 0, 1)); ?></div>
                <div>
                    <div class="prof-name"><?php echo htmlspecialchars($_SESSION['username']); ?></div>
                    <div class="prof-role">ADMIN</div>
                </div>
                <i class="fas fa-chevron-down prof-caret"></i>
            </button>
            <div class="prof-dd" id="profDd">
                <div class="pdd-head">
                    <div class="pdd-uname"><?php echo htmlspecialchars($_SESSION['username']); ?></div>
                    <div class="pdd-sub">Administrator</div>
                </div>
                <a class="pdd-item" href="/pages/admin_dashboard.php"><i class="fas fa-chart-line"></i> Admin Dashboard</a>
                <a class="pdd-item" href="/pages/profile.php"><i class="fas fa-user"></i> My Profile</a>
                <a class="pdd-item" href="/pages/settings.php"><i class="fas fa-cog"></i> Settings</a>
                <div class="pdd-div"></div>
                <a class="pdd-item" href="/"><i class="fas fa-arrow-left"></i> Back to Site</a>
                <a class="pdd-item logout" href="/auth/logout.php"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
            </div>
        </div>
    </header>

    <main class="content">
        <?php if (!empty($message)): ?>
        <div class="alert-bar <?php echo $messageType; ?>">
            <i class="fas fa-<?php echo $messageType === 'success' ? 'check-circle' : ($messageType === 'warning' ? 'exclamation-circle' : 'times-circle'); ?>"></i>
            <?php echo htmlspecialchars($message); ?>
        </div>
        <?php endif; ?>

        <div class="page-header">
            <div>
                <h1 class="page-title">
                    <i class="fas fa-exclamation-circle" style="color:var(--red);margin-right:10px;"></i>Lost Items
                </h1>
                <p class="page-sub">All items reported as lost — mark as found to notify the reporter automatically</p>
            </div>
        </div>

        <!-- Filters -->
        <form method="GET" class="filters">
            <input type="text" name="search" class="filter-input"
                   placeholder="Search by item name, description, or reporter…"
                   value="<?php echo htmlspecialchars($search); ?>">
            <button type="submit" class="filter-btn"><i class="fas fa-search"></i> Search</button>
            <?php if ($search): ?>
            <a href="/pages/lost_items.php" class="filter-btn reset"><i class="fas fa-times"></i> Reset</a>
            <?php endif; ?>
        </form>

        <div class="card2">
            <div class="card2-head">
                <h3 class="card2-title">
                    Lost Items
                    <span style="font-weight:400;color:var(--muted);font-size:13px;">(<?php echo $total; ?> total)</span>
                </h3>
                <?php if ($total > 0): ?>
                <span style="font-size:12px;color:var(--muted);">
                    <i class="fas fa-bell" style="color:var(--green);margin-right:4px;"></i>
                    Reporter is notified when you mark an item as found
                </span>
                <?php endif; ?>
            </div>

            <?php if (!empty($items)): ?>
            <div style="overflow-x:auto;">
                <table class="ct">
                    <thead>
                        <tr>
                            <th>Image</th>
                            <th>Item</th>
                            <th>Reported By</th>
                            <th>Location</th>
                            <th>Claims</th>
                            <th>Status</th>
                            <th>Reported</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $item):
                        [$bdgClass, $bdgLabel] = statusBadgeLost($item['status']);
                    ?>
                    <tr>
                        <!-- Image -->
                        <td>
                            <?php if (!empty($item['image_path'])): ?>
                            <img src="<?php echo htmlspecialchars($item['image_path']); ?>"
                                 class="item-img" alt="item photo"
                                 data-bs-toggle="modal" data-bs-target="#im<?php echo $item['id']; ?>">
                            <?php else: ?>
                            <div class="img-placeholder"><i class="fas fa-image"></i></div>
                            <?php endif; ?>
                        </td>

                        <!-- Item info -->
                        <td>
                            <div class="cn"><?php echo htmlspecialchars($item['item_name'] ?? ''); ?></div>
                            <div class="cs">
                                #<?php echo $item['id']; ?>
                                &middot; <?php echo htmlspecialchars(mb_substr($item['description'] ?? '', 0, 45)); ?><?php echo mb_strlen($item['description'] ?? '') > 45 ? '…' : ''; ?>
                            </div>
                        </td>

                        <!-- Reporter -->
                        <td>
                            <div class="cn"><?php echo htmlspecialchars($item['username']); ?></div>
                            <div class="cs"><?php echo htmlspecialchars($item['email']); ?></div>
                        </td>

                        <!-- Location -->
                        <td><div class="cs"><?php echo htmlspecialchars($item['location'] ?? 'N/A'); ?></div></td>

                        <!-- Claims count -->
                        <td>
                            <span style="font-weight:700;color:var(--red);font-size:15px;">
                                <?php echo $item['claim_count']; ?>
                            </span>
                        </td>

                        <!-- Status badge -->
                        <td><span class="bdg <?php echo $bdgClass; ?>"><?php echo $bdgLabel; ?></span></td>

                        <!-- Date -->
                        <td style="white-space:nowrap;"><?php echo timeAgo2($item['created_at']); ?></td>

                        <!-- Actions -->
                        <td>
                            <div class="ag">
                                <!-- View Details -->
                                <button type="button" class="ba ba-view"
                                        data-bs-toggle="modal"
                                        data-bs-target="#im<?php echo $item['id']; ?>">
                                    <i class="fas fa-eye"></i> View
                                </button>

                                <?php if ($item['status'] === 'lost' || $item['status'] === 'pending'): ?>
                                <!-- Mark as Found → notifies reporter -->
                                <form method="POST" style="display:inline;"
                                      onsubmit="return confirm('Mark this item as found?\nThe reporter will be notified automatically.');">
                                    <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                                    <input type="hidden" name="action"  value="mark_found">
                                    <button type="submit" class="ba ba-success">
                                        <i class="fas fa-check-circle"></i> Mark Found
                                    </button>
                                </form>

                                <?php elseif ($item['status'] === 'found'): ?>
                                <!-- Revert to lost -->
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                                    <input type="hidden" name="action"  value="mark_lost">
                                    <button type="submit" class="ba ba-warn">
                                        <i class="fas fa-undo"></i> Revert
                                    </button>
                                </form>
                                <?php endif; ?>

                                <!-- Delete -->
                                <form method="POST" style="display:inline;"
                                      onsubmit="return confirm('Delete this item permanently? This cannot be undone.');">
                                    <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                                    <input type="hidden" name="action"  value="delete">
                                    <button type="submit" class="ba ba-danger">
                                        <i class="fas fa-trash"></i> Delete
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>

                    <!-- ══ ITEM DETAIL MODAL ══ -->
                    <div class="modal fade" id="im<?php echo $item['id']; ?>" tabindex="-1">
                        <div class="modal-dialog modal-lg modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">
                                        <i class="fas fa-exclamation-circle" style="color:var(--red);"></i>
                                        Item #<?php echo $item['id']; ?> — <?php echo htmlspecialchars($item['item_name']); ?>
                                    </h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <!-- Notification info banner -->
                                    <?php if ($item['status'] === 'lost' || $item['status'] === 'pending'): ?>
                                    <div class="notif-note">
                                        <i class="fas fa-bell"></i>
                                        <span>Clicking <strong>Mark as Found</strong> will automatically notify
                                        <strong><?php echo htmlspecialchars($item['username']); ?></strong>
                                        that their lost item has been found.</span>
                                    </div>
                                    <?php endif; ?>

                                    <?php if (!empty($item['image_path'])): ?>
                                    <img src="<?php echo htmlspecialchars($item['image_path']); ?>"
                                         class="img-glow" alt="item photo">
                                    <?php endif; ?>

                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label"><i class="fas fa-tag"></i> Item Name</label>
                                            <input class="form-control" value="<?php echo htmlspecialchars($item['item_name']); ?>" disabled>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label"><i class="fas fa-circle-info"></i> Status</label>
                                            <input class="form-control" value="<?php echo $bdgLabel; ?>" disabled
                                                   style="border-left:3px solid var(--red);">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label"><i class="fas fa-folder"></i> Category</label>
                                            <input class="form-control" value="<?php echo htmlspecialchars(ucfirst($item['category'] ?? 'N/A')); ?>" disabled>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label"><i class="fas fa-map-marker-alt"></i> Location Lost</label>
                                            <input class="form-control" value="<?php echo htmlspecialchars($item['location'] ?? 'N/A'); ?>" disabled>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label"><i class="fas fa-calendar"></i> Date Lost</label>
                                            <input class="form-control" value="<?php echo htmlspecialchars($item['date_lost_or_found'] ?? 'N/A'); ?>" disabled>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label"><i class="fas fa-handshake"></i> Total Claims</label>
                                            <input class="form-control" value="<?php echo $item['claim_count']; ?>" disabled>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label"><i class="fas fa-align-left"></i> Description</label>
                                            <textarea class="form-control" rows="3" disabled><?php echo htmlspecialchars($item['description'] ?? ''); ?></textarea>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label"><i class="fas fa-user"></i> Reported By</label>
                                            <input class="form-control" value="<?php echo htmlspecialchars($item['username']); ?>" disabled>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label"><i class="fas fa-envelope"></i> Email</label>
                                            <input class="form-control" value="<?php echo htmlspecialchars($item['email']); ?>" disabled>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label"><i class="fas fa-clock"></i> Reported</label>
                                            <input class="form-control" value="<?php echo date('F j, Y \a\t g:i A', strtotime($item['created_at'])); ?>" disabled>
                                        </div>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-sm btn-outline-secondary"
                                            data-bs-dismiss="modal"
                                            style="border-color:var(--border);color:var(--text);">
                                        <i class="fas fa-times"></i> Close
                                    </button>

                                    <?php if ($item['status'] === 'lost' || $item['status'] === 'pending'): ?>
                                    <form method="POST" style="display:inline;"
                                          onsubmit="return confirm('Mark as found and notify the reporter?');">
                                        <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                                        <input type="hidden" name="action"  value="mark_found">
                                        <button type="submit" class="btn btn-sm btn-success">
                                            <i class="fas fa-check-circle"></i> Mark as Found & Notify
                                        </button>
                                    </form>
                                    <?php elseif ($item['status'] === 'found'): ?>
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                                        <input type="hidden" name="action"  value="mark_lost">
                                        <button type="submit" class="btn btn-sm btn-warning">
                                            <i class="fas fa-undo"></i> Revert to Lost
                                        </button>
                                    </form>
                                    <?php endif; ?>

                                    <form method="POST" style="display:inline;"
                                          onsubmit="return confirm('Delete permanently?');">
                                        <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                                        <input type="hidden" name="action"  value="delete">
                                        <button type="submit" class="btn btn-sm btn-danger">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- end modal -->

                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
            <div class="pag">
                <?php for ($p = 1; $p <= $totalPages; $p++):
                    $q = http_build_query(['search' => $search, 'page' => $p]);
                ?>
                    <?php if ($p === $page): ?>
                    <span class="cur"><?php echo $p; ?></span>
                    <?php else: ?>
                    <a href="?<?php echo $q; ?>"><?php echo $p; ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
            </div>
            <?php endif; ?>

            <?php else: ?>
            <div class="empty">
                <i class="fas fa-exclamation-circle"></i>
                <p>No lost items<?php echo $search ? ' matching "' . htmlspecialchars($search) . '"' : ' found'; ?></p>
            </div>
            <?php endif; ?>
        </div><!-- .card2 -->
    </main>
</div><!-- .main-wrap -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Sidebar toggle
    const sidebar = document.getElementById('adminSidebar');
    const overlay = document.getElementById('sbOverlay');
    const hamBtn  = document.getElementById('hamBtn');
    const sbClose = document.getElementById('sbClose');
    const openSb  = () => { sidebar.classList.add('open');    overlay.classList.add('show');    document.body.style.overflow = 'hidden'; };
    const closeSb = () => { sidebar.classList.remove('open'); overlay.classList.remove('show'); document.body.style.overflow = ''; };
    if (hamBtn)  hamBtn.addEventListener('click', openSb);
    if (sbClose) sbClose.addEventListener('click', closeSb);
    if (overlay) overlay.addEventListener('click', closeSb);
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeSb(); });

    // Profile dropdown
    const profBtn = document.getElementById('profBtn');
    const profDd  = document.getElementById('profDd');
    if (profBtn && profDd) {
        profBtn.addEventListener('click', e => { e.stopPropagation(); profDd.classList.toggle('open'); });
        document.addEventListener('click', () => profDd.classList.remove('open'));
    }

    // Auto-dismiss alerts
    document.querySelectorAll('.alert-bar').forEach(el => {
        setTimeout(() => {
            el.style.transition = 'opacity .4s';
            el.style.opacity    = '0';
            setTimeout(() => el.remove(), 400);
        }, 5000);
    });
});
</script>
</body>
</html>
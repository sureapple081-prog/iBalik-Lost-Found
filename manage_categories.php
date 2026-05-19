<?php
require_once __DIR__ . '/../auth/auth_check.php';

if (!isLoggedIn()) {
    header('Location: /auth/login.php');
    exit;
}

if (!isAdmin()) {
    header('Location: /pages/user_dashboard.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';

// ══════════════════════════════════════════
//  CSRF TOKEN
// ══════════════════════════════════════════
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message     = '';
$messageType = '';

if (!empty($_SESSION['flash_message'])) {
    $message     = $_SESSION['flash_message'];
    $messageType = $_SESSION['flash_type'] ?? 'success';
    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
}

// ══════════════════════════════════════════
//  POST ACTIONS (PRG pattern)
// ══════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_message'] = 'Invalid request. Please try again.';
        $_SESSION['flash_type']    = 'danger';
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }

    $action  = $_POST['action']   ?? '';
    $catId   = intval($_POST['cat_id']  ?? 0);
    $catName = trim($_POST['cat_name'] ?? '');

    try {
        if ($action === 'add_category' && !empty($catName)) {
            $stmt = $conn->prepare("INSERT INTO categories (name, created_at, updated_at) VALUES (?, NOW(), NOW())");
            $stmt->bind_param("s", $catName);
            $stmt->execute();
            $_SESSION['flash_message'] = 'Category added successfully.';
            $_SESSION['flash_type']    = 'success';

        } elseif ($action === 'edit_category' && $catId && !empty($catName)) {
            $stmt = $conn->prepare("UPDATE categories SET name = ?, updated_at = NOW() WHERE id = ?");
            $stmt->bind_param("si", $catName, $catId);
            $stmt->execute();
            $_SESSION['flash_message'] = 'Category updated successfully.';
            $_SESSION['flash_type']    = 'success';

        } elseif ($action === 'delete_category' && $catId) {
            $stmt = $conn->prepare("DELETE FROM categories WHERE id = ?");
            $stmt->bind_param("i", $catId);
            $stmt->execute();
            $_SESSION['flash_message'] = 'Category deleted.';
            $_SESSION['flash_type']    = 'danger';
        }
    } catch (Exception $e) {
        error_log("Category action error: " . $e->getMessage());
        $_SESSION['flash_message'] = 'Error: ' . $e->getMessage();
        $_SESSION['flash_type']    = 'danger';
    }

    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// ══════════════════════════════════════════
//  FETCH CATEGORIES
// ══════════════════════════════════════════
$categories   = [];
$totalCats    = 0;
$recentlyCats = 0;

try {
    $r = $conn->query("SELECT * FROM categories ORDER BY created_at DESC");
    if ($r) $categories = mysqli_fetch_all($r, MYSQLI_ASSOC);
    $totalCats = count($categories);

    $r2 = $conn->query("SELECT COUNT(*) AS c FROM categories WHERE DATE(created_at) = CURDATE()");
    if ($r2) $recentlyCats = (int)(mysqli_fetch_assoc($r2)['c'] ?? 0);
} catch (Exception $e) {
    error_log("Categories fetch error: " . $e->getMessage());
}

// ══════════════════════════════════════════
//  HELPERS
// ══════════════════════════════════════════
function timeAgo($dt) {
    $d = time() - strtotime($dt);
    if ($d < 60)     return "Just now";
    if ($d < 3600)   return round($d / 60)    . "m ago";
    if ($d < 86400)  return round($d / 3600)  . "h ago";
    if ($d < 604800) return round($d / 86400) . "d ago";
    return date('M d, Y', strtotime($dt));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Category Management — iBaLikPH</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        *, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }

        :root {
            --bg:#0f172a; --bg2:#1a2847; --card:#1e293b; --card2:#243044;
            --accent:#0ea5e9; --accent2:#14b8a6; --text:#cbd5e1; --muted:#94a3b8;
            --border:#334155; --hover:#253555; --green:#10b981; --red:#ef4444;
            --yellow:#f59e0b; --sidebar-w:260px; --header-h:64px;
        }

        body { background:var(--bg); color:var(--text); font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif; overflow-x:hidden; }

        /* ══ SIDEBAR ══ */
        .admin-sidebar { position:fixed; inset:0 auto 0 0; width:var(--sidebar-w); background:linear-gradient(180deg,#080e1f,#0f1e3a); border-right:1px solid var(--border); z-index:1100; display:flex; flex-direction:column; overflow:hidden; transition:transform .3s; }
        @media(max-width:991px){ .admin-sidebar{transform:translateX(-100%);} .admin-sidebar.open{transform:translateX(0);} }
        .sb-logo { display:flex; align-items:center; gap:10px; padding:18px 20px 16px; border-bottom:1px solid var(--border); flex-shrink:0; }
        .sb-logo-icon { width:36px; height:36px; border-radius:8px; background:linear-gradient(135deg,var(--accent),var(--accent2)); display:flex; align-items:center; justify-content:center; color:#fff; font-size:16px; }
        .sb-logo-name { font-size:17px; font-weight:700; background:linear-gradient(135deg,var(--accent),var(--accent2)); -webkit-background-clip:text; -webkit-text-fill-color:transparent; background-clip:text; }
        .sb-logo-tag { margin-left:auto; background:rgba(14,165,233,.15); color:var(--accent); font-size:9px; font-weight:700; letter-spacing:1px; padding:3px 7px; border-radius:4px; border:1px solid rgba(14,165,233,.3); }
        .sb-close { display:none; position:absolute; top:14px; right:14px; background:none; border:none; color:var(--muted); font-size:18px; cursor:pointer; padding:4px 8px; border-radius:6px; }
        .sb-close:hover { color:var(--accent); }
        @media(max-width:991px){ .sb-close{display:block;} }
        .sb-user { display:flex; align-items:center; gap:10px; padding:14px 20px; border-bottom:1px solid var(--border); flex-shrink:0; }
        .sb-avatar { width:38px; height:38px; border-radius:50%; background:linear-gradient(135deg,var(--accent),var(--accent2)); display:flex; align-items:center; justify-content:center; color:#fff; font-weight:700; font-size:15px; }
        .sb-uname { font-size:13px; font-weight:600; color:#fff; }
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

        /* ══ MAIN WRAP ══ */
        .main-wrap { margin-left:var(--sidebar-w); min-height:100vh; display:flex; flex-direction:column; transition:margin-left .3s; }
        @media(max-width:991px){ .main-wrap{margin-left:0;} }

        /* ══ TOP BAR ══ */
        .top-bar { height:var(--header-h); background:var(--bg2); border-bottom:1px solid var(--border); position:sticky; top:0; z-index:900; display:flex; align-items:center; justify-content:space-between; padding:35px; gap:16px; }
        .tb-left { display:flex; align-items:center; gap:12px; }
        .ham-btn { display:none; background:none; border:1px solid var(--border); color:var(--text); padding:6px 10px; border-radius:6px; cursor:pointer; font-size:16px; transition:all .2s; }
        .ham-btn:hover { color:var(--accent); border-color:var(--accent); }
        @media(max-width:991px){ .ham-btn{display:flex;align-items:center;} }
        .tb-title { font-size:17px; font-weight:600; color:#fff; }
        .tb-breadcrumb { display:flex; align-items:center; gap:6px; font-size:11px; color:var(--muted); margin-top:2px; }
        .tb-breadcrumb a { color:var(--muted); text-decoration:none; transition:color .2s; }
        .tb-breadcrumb a:hover { color:var(--accent); }
        .tb-breadcrumb .sep { opacity:.4; }
        .tb-breadcrumb .current { color:var(--accent); font-weight:600; }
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

        /* ══ CONTENT ══ */
        .content { flex:1; padding:28px; }
        @media(max-width:768px){ .content{padding:16px;} }

        /* ══ ALERT ══ */
        .alert-bar { display:flex; align-items:center; gap:10px; padding:13px 18px; border-radius:8px; margin-bottom:20px; font-size:14px; font-weight:500; animation:fadeDown .3s ease; }
        @keyframes fadeDown { from{opacity:0;transform:translateY(-10px)} to{opacity:1;transform:translateY(0)} }
        .alert-bar.success { background:rgba(16,185,129,.15); border:1px solid rgba(16,185,129,.4); color:var(--green); }
        .alert-bar.danger  { background:rgba(239,68,68,.15);  border:1px solid rgba(239,68,68,.4);  color:var(--red); }
        .alert-bar.warning { background:rgba(245,158,11,.15); border:1px solid rgba(245,158,11,.4); color:var(--yellow); }

        /* ══ PAGE HEADER ══ */
        .page-header { display:flex; align-items:flex-start; justify-content:space-between; gap:16px; margin-bottom:24px; flex-wrap:wrap; }
        .page-header-left h1 { font-size:24px; font-weight:700; color:#fff; margin:0 0 4px; }
        .page-header-left p  { font-size:13px; color:var(--muted); margin:0; }

        /* ══ STAT CARDS ══ */
        .stats-grid { display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:24px; }
        @media(max-width:480px){ .stats-grid{grid-template-columns:1fr;} }
        .stat-card { background:var(--card); border:1px solid var(--border); border-radius:12px; padding:20px; position:relative; overflow:hidden; transition:all .25s; cursor:default; }
        .stat-card:hover { border-color:var(--accent); transform:translateY(-3px); box-shadow:0 8px 24px rgba(14,165,233,.12); }
        .stat-bg-icon { position:absolute; top:-14px; right:-14px; width:90px; height:90px; border-radius:50%; background:rgba(14,165,233,.07); display:flex; align-items:center; justify-content:center; font-size:36px; color:rgba(14,165,233,.2); pointer-events:none; }
        .stat-lbl { font-size:11px; font-weight:700; letter-spacing:.8px; text-transform:uppercase; color:var(--muted); margin-bottom:6px; }
        .stat-val { font-size:30px; font-weight:800; color:#fff; line-height:1; }
        .stat-val.g { color:var(--green); }
        .stat-val.b { color:var(--accent); }
        .stat-foot { font-size:11px; color:var(--muted); margin-top:6px; }

        /* ══ CARD ══ */
        .crd { background:var(--card); border:1px solid var(--border); border-radius:12px; overflow:hidden; margin-bottom:20px; }
        .crd-head { padding:16px 20px; border-bottom:1px solid var(--border); display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; }
        .crd-title { font-size:15px; font-weight:600; color:#fff; margin:0; }
        .crd-body  { padding:20px; }

        /* ══ ADD FORM ══ */
        .add-form { display:none; background:rgba(14,165,233,.04); border:1px solid rgba(14,165,233,.2); border-radius:10px; padding:18px 20px; margin-bottom:20px; }
        .add-form.show { display:block; animation:fadeDown .25s ease; }
        .add-form-title { font-size:13px; font-weight:700; color:#fff; margin-bottom:14px; display:flex; align-items:center; gap:8px; }
        .add-form-title i { color:var(--accent); }
        .add-form-row { display:flex; gap:10px; align-items:center; flex-wrap:wrap; }
        .add-form-row input[type="text"] { flex:1; min-width:220px; background:rgba(255,255,255,.05); border:1px solid var(--border); color:var(--text); font-size:13px; border-radius:8px; padding:9px 14px; outline:none; transition:all .2s; }
        .add-form-row input[type="text"]:focus { background:rgba(14,165,233,.08); border-color:var(--accent); color:#fff; box-shadow:0 0 0 3px rgba(14,165,233,.12); }
        .add-form-row input[type="text"]::placeholder { color:var(--muted); }

        /* ══ BUTTONS ══ */
        .btn-add-cat { display:inline-flex; align-items:center; gap:8px; padding:9px 18px; background:linear-gradient(135deg,var(--accent),var(--accent2)); border:none; border-radius:8px; color:#fff; font-size:13px; font-weight:600; cursor:pointer; transition:all .2s; white-space:nowrap; text-decoration:none; }
        .btn-add-cat:hover { opacity:.88; transform:translateY(-1px); box-shadow:0 4px 16px rgba(14,165,233,.3); color:#fff; }
        .btn-save { display:inline-flex; align-items:center; gap:6px; padding:9px 16px; background:var(--green); border:none; border-radius:7px; color:#fff; font-size:13px; font-weight:600; cursor:pointer; transition:all .2s; }
        .btn-save:hover { opacity:.85; }
        .btn-cancel-form { display:inline-flex; align-items:center; gap:6px; padding:9px 14px; background:transparent; border:1px solid var(--border); border-radius:7px; color:var(--muted); font-size:13px; font-weight:600; cursor:pointer; transition:all .2s; }
        .btn-cancel-form:hover { border-color:var(--red); color:var(--red); }

        /* ══ SEARCH ══ */
        .search-wrap { position:relative; margin-bottom:16px; }
        .search-wrap i { position:absolute; left:13px; top:50%; transform:translateY(-50%); color:var(--muted); font-size:13px; pointer-events:none; }
        .search-input { width:100%; background:rgba(255,255,255,.04); border:1px solid var(--border); color:var(--text); font-size:13px; border-radius:8px; padding:10px 14px 10px 38px; outline:none; transition:all .2s; }
        .search-input:focus { background:rgba(14,165,233,.06); border-color:var(--accent); color:#fff; box-shadow:0 0 0 3px rgba(14,165,233,.1); }
        .search-input::placeholder { color:var(--muted); }

        /* ══ TABLE ══ */
        .ct { width:100%; border-collapse:collapse; font-size:13px; }
        .ct thead tr { background:rgba(14,165,233,.07); }
        .ct th { padding:11px 16px; text-align:left; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.6px; color:var(--muted); border-bottom:1px solid var(--border); white-space:nowrap; }
        .ct td { padding:13px 16px; border-bottom:1px solid var(--border); vertical-align:middle; }
        .ct tbody tr { transition:background .15s; }
        .ct tbody tr:hover { background:rgba(14,165,233,.04); }
        .ct tbody tr:last-child td { border-bottom:none; }
        .cat-name-cell { display:flex; align-items:center; gap:10px; font-weight:600; color:#fff; font-size:13px; }
        .cat-icon-wrap { width:32px; height:32px; border-radius:8px; background:linear-gradient(135deg,rgba(14,165,233,.2),rgba(20,184,166,.2)); border:1px solid rgba(14,165,233,.2); display:flex; align-items:center; justify-content:center; flex-shrink:0; }
        .cat-icon-wrap i { color:var(--accent); font-size:13px; }
        .time-primary { font-size:12px; color:var(--text); font-weight:500; }
        .time-rel { font-size:11px; color:var(--muted); margin-top:2px; }

        /* ══ ACTION BUTTONS ══ */
        .ba { display:inline-flex; align-items:center; gap:4px; padding:5px 10px; border-radius:5px; font-size:11px; font-weight:600; cursor:pointer; border:1px solid; background:transparent; transition:all .2s; text-decoration:none; white-space:nowrap; }
        .ba-edit   { border-color:var(--accent); color:var(--accent); } .ba-edit:hover   { background:var(--accent); color:#fff; }
        .ba-delete { border-color:var(--red);    color:var(--red);    } .ba-delete:hover { background:var(--red);    color:#fff; }
        .ag { display:flex; gap:6px; flex-wrap:wrap; }

        /* ══ EMPTY STATE ══ */
        .empty { text-align:center; padding:56px 20px; color:var(--muted); }
        .empty-icon-wrap { width:72px; height:72px; border-radius:50%; background:rgba(14,165,233,.06); border:2px dashed var(--border); display:flex; align-items:center; justify-content:center; margin:0 auto 16px; }
        .empty-icon-wrap i { font-size:28px; color:var(--border); }
        .empty p { font-size:14px; margin:0 0 6px; color:var(--text); }
        .empty small { font-size:12px; color:rgba(148,163,184,.6); }

        /* ══ MODAL ══ */
        .modal-content { background:var(--card); border:1px solid var(--border); color:var(--text); }
        .modal-header  { border-bottom:1px solid var(--border); }
        .modal-footer  { border-top:1px solid var(--border); }
        .modal-title   { color:#fff; font-weight:600; font-size:15px; }
        .btn-close     { filter:invert(1) opacity(.6); }
        .form-label    { font-size:11px; font-weight:700; color:var(--muted); text-transform:uppercase; letter-spacing:.5px; margin-bottom:5px; display:block; }
        .form-control  { background:rgba(255,255,255,.05); border:1px solid var(--border); color:var(--text); font-size:13px; border-radius:8px; padding:9px 12px; width:100%; outline:none; transition:all .2s; }
        .form-control:focus { background:rgba(14,165,233,.08); border-color:var(--accent); color:#fff; box-shadow:0 0 0 3px rgba(14,165,233,.15); }
        .count-pill { background:rgba(14,165,233,.15); color:var(--accent); font-size:11px; font-weight:700; padding:2px 9px; border-radius:10px; margin-left:8px; }
    </style>
</head>
<body>

<div class="sb-overlay" id="sbOverlay"></div>

<!-- ══════════════════════════════════════════════════ -->
<!--  SIDEBAR  (identical structure to admin_dashboard) -->
<!-- ══════════════════════════════════════════════════ -->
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
        <a href="/pages/found_items.php"        class="sb-link"><i class="fas fa-check-circle"></i> Found Items</a>
        <a href="/pages/lost_items.php"         class="sb-link"><i class="fas fa-exclamation-circle"></i> Lost Items</a>
        <a href="/pages/manage_claims.php"      class="sb-link"><i class="fas fa-handshake"></i> Claims</a>
        <a href="/pages/manage_users.php"       class="sb-link"><i class="fas fa-users"></i> Users</a>
        <a href="/pages/manage_categories.php"  class="sb-link active"><i class="fas fa-tags"></i> Categories</a>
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

<!-- ══════════════════════ -->
<!--  MAIN WRAP            -->
<!-- ══════════════════════ -->
<div class="main-wrap">

    <!-- ══ TOP BAR ══ -->
    <header class="top-bar">
        <div class="tb-left">
            <button class="ham-btn" id="hamBtn" type="button"><i class="fas fa-bars"></i></button>
            <div>
                <div class="tb-breadcrumb">
                
                  
                </div>
            </div>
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

    <!-- ══ PAGE CONTENT ══ -->
    <main class="content">

        <?php if (!empty($message)): ?>
        <div class="alert-bar <?php echo htmlspecialchars($messageType); ?>">
            <i class="fas fa-<?php echo $messageType === 'success' ? 'check-circle' : ($messageType === 'danger' ? 'times-circle' : 'exclamation-circle'); ?>"></i>
            <?php echo htmlspecialchars($message); ?>
        </div>
        <?php endif; ?>

        <!-- ── Page Header ── -->
        <div class="page-header">
            <div class="page-header-left">
                <h1>Category Management</h1>
                <p>Manage item categories and classifications</p>
            </div>
            <button class="btn-add-cat" id="toggleAddForm" type="button">
                <i class="fas fa-plus"></i> Add Category
            </button>
        </div>

        <!-- ── Stat Cards ── -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-bg-icon"><i class="fas fa-tags"></i></div>
                <div class="stat-lbl">Total Categories</div>
                <div class="stat-val b"><?php echo $totalCats; ?></div>
                <div class="stat-foot">Across all items</div>
            </div>
            <div class="stat-card">
                <div class="stat-bg-icon"><i class="fas fa-calendar-plus"></i></div>
                <div class="stat-lbl">Recently Added</div>
                <div class="stat-val g"><?php echo $recentlyCats; ?></div>
                <div class="stat-foot">Added today</div>
            </div>
        </div>

        <!-- ── Add Category Form (hidden by default) ── -->
        <div class="add-form" id="addForm">
            <div class="add-form-title"><i class="fas fa-folder-plus"></i> Add New Category</div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="action"     value="add_category">
                <div class="add-form-row">
                    <input type="text" name="cat_name" placeholder="Category name" required>
                    <button type="submit" class="btn-save"><i class="fas fa-save"></i> Add</button>
                    <button type="button" class="btn-cancel-form" id="cancelAddForm">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                </div>
            </form>
        </div>

        <!-- ── Categories Table Card ── -->
        <div class="crd">
            <div class="crd-head">
                <h3 class="crd-title">
                    All Categories
                    <span class="count-pill"><?php echo $totalCats; ?></span>
                </h3>
            </div>
            <div class="crd-body">

                <div class="search-wrap">
                    <i class="fas fa-search"></i>
                    <input type="text" class="search-input" id="catSearch" placeholder="Search categories...">
                </div>

                <?php if (!empty($categories)): ?>
                <div style="overflow-x:auto;">
                    <table class="ct" id="catTable">
                        <thead>
                            <tr>
                                <th>Category Name</th>
                                <th>Created At</th>
                                <th>Updated At</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($categories as $cat): ?>
                        <tr data-name="<?php echo strtolower(htmlspecialchars($cat['name'])); ?>">
                            <td>
                                <div class="cat-name-cell">
                                    <div class="cat-icon-wrap"><i class="fas fa-tag"></i></div>
                                    <?php echo htmlspecialchars($cat['name']); ?>
                                </div>
                            </td>
                            <td>
                                <div class="time-primary"><?php echo date('M d, Y', strtotime($cat['created_at'])); ?></div>
                                <div class="time-rel"><?php echo timeAgo($cat['created_at']); ?></div>
                            </td>
                            <td>
                                <div class="time-primary"><?php echo date('M d, Y', strtotime($cat['updated_at'])); ?></div>
                                <div class="time-rel"><?php echo timeAgo($cat['updated_at']); ?></div>
                            </td>
                            <td>
                                <div class="ag">
                                    <button type="button" class="ba ba-edit"
                                            data-bs-toggle="modal"
                                            data-bs-target="#editModal<?php echo $cat['id']; ?>">
                                        <i class="fas fa-pen"></i> Edit
                                    </button>
                                    <form method="POST" style="display:inline;"
                                          onsubmit="return confirm('Delete \'<?php echo htmlspecialchars(addslashes($cat['name'])); ?>\'? This cannot be undone.');">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="action"     value="delete_category">
                                        <input type="hidden" name="cat_id"    value="<?php echo $cat['id']; ?>">
                                        <button type="submit" class="ba ba-delete"><i class="fas fa-trash"></i> Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>

                        <!-- Edit Category Modal -->
                        <div class="modal fade" id="editModal<?php echo $cat['id']; ?>" tabindex="-1">
                            <div class="modal-dialog modal-sm modal-dialog-centered">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">
                                            <i class="fas fa-pen" style="color:var(--accent);margin-right:8px;"></i>
                                            Edit Category
                                        </h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <form method="POST">
                                        <div class="modal-body">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                            <input type="hidden" name="action"     value="edit_category">
                                            <input type="hidden" name="cat_id"    value="<?php echo $cat['id']; ?>">
                                            <label class="form-label">Category Name</label>
                                            <input class="form-control" type="text" name="cat_name"
                                                   value="<?php echo htmlspecialchars($cat['name']); ?>" required>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" class="btn btn-success btn-sm">
                                                <i class="fas fa-save"></i> Save Changes
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php else: ?>
                <div class="empty">
                    <div class="empty-icon-wrap"><i class="fas fa-tags"></i></div>
                    <p>No categories found.</p>
                    <small>Click <strong>+ Add Category</strong> to get started.</small>
                </div>
                <?php endif; ?>

            </div>
        </div>

    </main>
</div><!-- /.main-wrap -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {

    // ── Sidebar toggle (identical to admin_dashboard.php) ──
    const sidebar = document.getElementById('adminSidebar');
    const overlay = document.getElementById('sbOverlay');
    const hamBtn  = document.getElementById('hamBtn');
    const sbClose = document.getElementById('sbClose');
    function openSb()  { sidebar.classList.add('open');    overlay.classList.add('show');    document.body.style.overflow = 'hidden'; }
    function closeSb() { sidebar.classList.remove('open'); overlay.classList.remove('show'); document.body.style.overflow = ''; }
    if (hamBtn)  hamBtn.addEventListener('click', openSb);
    if (sbClose) sbClose.addEventListener('click', closeSb);
    if (overlay) overlay.addEventListener('click', closeSb);
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeSb(); });

    // ── Profile dropdown ──
    const profBtn = document.getElementById('profBtn');
    const profDd  = document.getElementById('profDd');
    if (profBtn && profDd) {
        profBtn.addEventListener('click', e => { e.stopPropagation(); profDd.classList.toggle('open'); });
        document.addEventListener('click', () => profDd.classList.remove('open'));
    }

    // ── Add Category form toggle ──
    const toggleBtn = document.getElementById('toggleAddForm');
    const addForm   = document.getElementById('addForm');
    const cancelBtn = document.getElementById('cancelAddForm');
    if (toggleBtn) toggleBtn.addEventListener('click', function () {
        addForm.classList.toggle('show');
        if (addForm.classList.contains('show')) {
            addForm.querySelector('input[name="cat_name"]').focus();
        }
    });
    if (cancelBtn) cancelBtn.addEventListener('click', function () {
        addForm.classList.remove('show');
    });

    // ── Live search ──
    const searchInput = document.getElementById('catSearch');
    if (searchInput) {
        searchInput.addEventListener('input', function () {
            const q = this.value.toLowerCase().trim();
            document.querySelectorAll('#catTable tbody tr[data-name]').forEach(row => {
                row.style.display = (!q || row.dataset.name.includes(q)) ? '' : 'none';
            });
        });
    }

    // ── Auto-dismiss alerts ──
    document.querySelectorAll('.alert-bar').forEach(el => {
        setTimeout(() => {
            el.style.transition = 'opacity .5s';
            el.style.opacity = '0';
            setTimeout(() => el.remove(), 500);
        }, 4500);
    });
});
</script>
</body>
</html>
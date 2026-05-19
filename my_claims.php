<?php
require_once __DIR__ . '/../auth/auth_check.php';
if (!isLoggedIn()) { header('Location: /auth/login.php'); exit; }
require_once __DIR__ . '/../config/database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$userId      = (int)$_SESSION['user_id'];
$message     = '';
$messageType = '';

// ── POST: Cancel own claim ───────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $message = 'Invalid request. Please try again.';
        $messageType = 'danger';
    } else {
        $action  = $_POST['action']   ?? '';
        $claimId = (int)($_POST['claim_id'] ?? 0);
        if ($action === 'cancel' && $claimId > 0) {
            try {
                $stmt = $conn->prepare(
                    "UPDATE claims SET claim_status = 'cancelled', updated_at = NOW()
                     WHERE id = ? AND claimer_id = ? AND claim_status = 'pending'"
                );
                $stmt->bind_param("ii", $claimId, $userId);
                $stmt->execute();
                $message     = $stmt->affected_rows > 0
                    ? 'Your claim has been cancelled.'
                    : 'Claim could not be cancelled (already processed or not yours).';
                $messageType = $stmt->affected_rows > 0 ? 'success' : 'danger';
                $stmt->close();
            } catch (Exception $e) {
                error_log("my_claims cancel: " . $e->getMessage());
                $message = 'An error occurred. Please try again.';
                $messageType = 'danger';
            }
        }
    }
}

// ── Filters & pagination ─────────────────────────────────────
$search  = trim($_GET['search'] ?? '');
$statusF = $_GET['status'] ?? 'all';
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;
$offset  = ($page - 1) * $perPage;

$allowedStatus = ['all','pending','approved','rejected','cancelled'];
if (!in_array($statusF, $allowedStatus)) $statusF = 'all';

$where  = ["c.claimer_id = ?"];
$params = [$userId];
$types  = 'i';

if ($statusF !== 'all') { $where[] = "c.claim_status = ?"; $params[] = $statusF; $types .= 's'; }
if ($search !== '')     {
    $where[] = "(i.item_name LIKE ? OR i.description LIKE ?)";
    $s = "%$search%"; $params[] = $s; $params[] = $s; $types .= 'ss';
}
$whereSQL = 'WHERE ' . implode(' AND ', $where);

try {
    $cs = $conn->prepare("SELECT COUNT(*) AS c FROM claims c JOIN items i ON c.item_id = i.id $whereSQL");
    $cs->bind_param($types, ...$params); $cs->execute();
    $total = $cs->get_result()->fetch_assoc()['c'] ?? 0; $cs->close();

    $mainSQL = "SELECT c.id AS claim_id, c.claim_status, c.claim_message, c.claim_proof,
                       c.created_at AS claim_date, c.updated_at AS claim_updated,
                       i.id AS item_id, i.item_name, i.description, i.category,
                       i.item_type, i.location, i.image_path, i.status AS item_status,
                       owner.username AS owner_name, owner.email AS owner_email
                FROM claims c
                JOIN items i     ON c.item_id = i.id
                JOIN users owner ON i.user_id  = owner.id
                $whereSQL
                ORDER BY CASE c.claim_status WHEN 'pending' THEN 0 ELSE 1 END, c.created_at DESC
                LIMIT ? OFFSET ?";
    $allParams = array_merge($params, [$perPage, $offset]);
    $stmt = $conn->prepare($mainSQL);
    $stmt->bind_param($types . 'ii', ...$allParams);
    $stmt->execute();
    $claims = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
} catch (Exception $e) {
    error_log("my_claims fetch: " . $e->getMessage());
    $claims = []; $total = 0;
}

$totalPages = max(1, (int)ceil($total / $perPage));

function claimTimeAgo(string $dt): string {
    $d = time() - strtotime($dt);
    if ($d < 60)     return "Just now";
    if ($d < 3600)   return round($d/60)   . " min ago";
    if ($d < 86400)  return round($d/3600) . " hrs ago";
    if ($d < 604800) return round($d/86400). " days ago";
    return date('M d, Y', strtotime($dt));
}
function safeImg(?string $path): string {
    if (empty($path)) return '';
    if (!preg_match('/^[\w\/\-\.]+\.(jpg|jpeg|png|gif|webp)$/i', $path)) return '';
    return htmlspecialchars($path, ENT_QUOTES, 'UTF-8');
}

$isAdmin = isAdmin();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Claims — iBaLikPH</title>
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

        /* ── TOP BAR ── */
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

        .alert-bar { display:flex; align-items:center; gap:10px; padding:13px 18px; border-radius:8px; margin-bottom:20px; font-size:14px; font-weight:500; animation:fadeDown .3s ease; }
        .alert-bar.success { background:rgba(16,185,129,.12); border-left:3px solid var(--green); color:var(--green); }
        .alert-bar.danger  { background:rgba(239,68,68,.12);  border-left:3px solid var(--red);   color:var(--red); }

        .filters { display:flex; gap:10px; flex-wrap:wrap; margin-bottom:20px; }
        .filter-input, .filter-select { background:var(--card); border:1px solid var(--border); border-radius:8px; color:var(--text); font-size:13px; padding:9px 14px; outline:none; transition:all .2s; }
        .filter-input::placeholder { color:var(--muted); }
        .filter-input:focus, .filter-select:focus { border-color:var(--accent); box-shadow:0 0 0 2px rgba(14,165,233,.2); }
        .filter-btn { background:linear-gradient(135deg,var(--accent),var(--accent2)); border:none; border-radius:8px; color:#fff; font-size:13px; font-weight:600; padding:9px 18px; cursor:pointer; transition:transform .1s,opacity .2s; }
        .filter-btn:hover { opacity:.9; transform:translateY(-1px); }
        .filter-btn.reset { background:var(--card); border:1px solid var(--border); color:var(--muted); text-decoration:none; display:inline-flex; align-items:center; gap:6px; }
        .filter-btn.reset:hover { border-color:var(--accent); color:var(--accent); }

        .card2 { background:var(--card); border:1px solid var(--border); border-radius:16px; overflow:hidden; }
        .card2-head { padding:16px 20px; border-bottom:1px solid var(--border); display:flex; align-items:center; justify-content:space-between; background:rgba(14,165,233,.03); }
        .card2-title { font-size:15px; font-weight:600; color:#fff; margin:0; }

        .ct { width:100%; border-collapse:collapse; font-size:13px; }
        .ct thead tr { background:linear-gradient(90deg,rgba(14,165,233,.1),rgba(20,184,166,.05)); }
        .ct th { padding:12px; text-align:left; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.6px; color:var(--accent); border-bottom:1px solid var(--border); white-space:nowrap; }
        .ct td { padding:12px; border-bottom:1px solid var(--border); vertical-align:middle; transition:background .2s; }
        .ct tbody tr:hover td { background:rgba(14,165,233,.05); }
        .cn { font-weight:600; color:#fff; font-size:13px; }
        .cs { font-size:11px; color:var(--muted); margin-top:2px; }

        .bdg { display:inline-flex; align-items:center; padding:4px 12px; border-radius:30px; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.3px; }
        .bdg-pending   { background:linear-gradient(135deg,#f59e0b,#d97706); color:#fff; }
        .bdg-approved  { background:linear-gradient(135deg,#10b981,#059669); color:#fff; }
        .bdg-rejected  { background:linear-gradient(135deg,#ef4444,#dc2626); color:#fff; }
        .bdg-cancelled { background:linear-gradient(135deg,#6b7280,#4b5563); color:#fff; }

        .ba { display:inline-flex; align-items:center; gap:5px; padding:5px 12px; border-radius:6px; font-size:12px; font-weight:600; cursor:pointer; transition:all .2s; background:transparent; text-decoration:none; border:1px solid; }
        .ba-danger { border-color:var(--red);    color:var(--red);    } .ba-danger:hover { background:var(--red);    color:#fff; box-shadow:0 2px 6px rgba(239,68,68,.3); }
        .ba-view   { border-color:var(--accent); color:var(--accent); } .ba-view:hover   { background:var(--accent); color:#fff; box-shadow:0 2px 6px rgba(14,165,233,.3); }
        .ag { display:flex; gap:6px; flex-wrap:wrap; }

        .item-img { width:60px; height:60px; border-radius:12px; object-fit:cover; border:1px solid var(--border); transition:transform .2s; }
        .item-img:hover { transform:scale(1.05); border-color:var(--accent); }
        .img-placeholder { width:60px; height:60px; border-radius:12px; background:var(--bg2); border:1px solid var(--border); display:flex; align-items:center; justify-content:center; color:var(--muted); font-size:24px; }

        .empty { text-align:center; padding:48px 20px; color:var(--muted); }
        .empty i { font-size:48px; color:var(--border); margin-bottom:12px; display:block; }

        .pag { display:flex; gap:6px; justify-content:center; padding:20px; flex-wrap:wrap; }
        .pag a, .pag span { display:inline-flex; align-items:center; justify-content:center; width:34px; height:34px; border-radius:8px; font-size:13px; font-weight:600; text-decoration:none; border:1px solid var(--border); color:var(--muted); transition:all .2s; }
        .pag a:hover { background:var(--accent); border-color:var(--accent); color:#fff; }
        .pag span.cur { background:linear-gradient(135deg,var(--accent),var(--accent2)); border-color:transparent; color:#fff; box-shadow:0 2px 8px rgba(14,165,233,.4); }

        /* ── MODAL ── */
        .modal-content { background:var(--card); border:1px solid var(--border); border-radius:20px; overflow:hidden; }
        .modal-header { background:linear-gradient(135deg,rgba(14,165,233,.15),rgba(20,184,166,.05)); border-bottom:1px solid var(--border); padding:16px 24px; }
        .modal-title { color:#fff; font-weight:700; font-size:18px; display:flex; align-items:center; gap:8px; }
        .btn-close { filter:invert(1) brightness(0.8); transition:transform .2s; }
        .btn-close:hover { transform:rotate(90deg); filter:invert(1); }
        .modal-body { padding:24px; }
        .modal-footer { border-top:1px solid var(--border); padding:16px 24px; }
        .img-glow { border-radius:16px; border:2px solid var(--accent); box-shadow:0 0 15px rgba(14,165,233,.3); max-width:100%; height:auto; }
        .form-label { font-size:12px; font-weight:700; color:var(--accent); text-transform:uppercase; letter-spacing:.5px; margin-bottom:6px; }
        .form-control { background:rgba(255,255,255,.04); border:1px solid var(--border); border-radius:10px; color:var(--text) !important; font-size:13px; padding:10px 12px; width:100%; }
        .form-control:focus { background:rgba(255,255,255,.08); border-color:var(--accent); box-shadow:0 0 0 2px rgba(14,165,233,.2); }
        .form-control[disabled] { opacity:.7; background:rgba(255,255,255,.02); }

        @keyframes fadeDown { from{opacity:0;transform:translateY(-8px)} to{opacity:1;transform:translateY(0)} }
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
        <?php if ($isAdmin): ?><span class="sb-logo-tag">ADMIN</span><?php endif; ?>
    </div>
    <div class="sb-user">
        <div class="sb-avatar"><?php echo strtoupper(substr($_SESSION['username'], 0, 1)); ?></div>
        <div>
            <div class="sb-uname"><?php echo htmlspecialchars($_SESSION['username']); ?></div>
            <div class="sb-urole"><?php echo $isAdmin ? 'Administrator' : 'User'; ?></div>
        </div>
    </div>
    <nav class="sb-nav">
        <?php if ($isAdmin): ?>
        <div class="sb-section">Admin Panel</div>
        <a href="/pages/admin_dashboard.php"   class="sb-link"><i class="fas fa-chart-line"></i> Dashboard</a>
        <a href="/pages/found_items.php"        class="sb-link"><i class="fas fa-check-circle"></i> Found Items</a>
        <a href="/pages/lost_items.php"         class="sb-link"><i class="fas fa-exclamation-circle"></i> Lost Items</a>
        <a href="/pages/manage_claims.php"      class="sb-link"><i class="fas fa-handshake"></i> Claims</a>
        <a href="/pages/manage_users.php"       class="sb-link"><i class="fas fa-users"></i> Users</a>
        <a href="/pages/manage_categories.php"  class="sb-link"><i class="fas fa-tags"></i> Categories</a>
        <div class="sb-divider"></div>
        <?php endif; ?>
        <div class="sb-section">My Account</div>
        <a href="/pages/my_lost_items.php"  class="sb-link"><i class="fas fa-search-minus"></i> My Lost Items</a>
        <a href="/pages/my_found_items.php" class="sb-link"><i class="fas fa-search-plus"></i> My Found Items</a>
        <a href="/pages/my_claims.php"      class="sb-link active"><i class="fas fa-file-alt"></i> My Claims</a>
        <a href="/pages/settings.php"       class="sb-link"><i class="fas fa-cog"></i> Settings</a>
    </nav>
    <div class="sb-footer">
        <a href="/"                class="sb-link"><i class="fas fa-arrow-left"></i> Back to Site</a>
        <a href="/auth/logout.php" class="sb-link logout"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
    </div>
</aside>

<!-- ══ MAIN ══ -->
<div class="main-wrap">
    <header class="top-bar">
        <div class="tb-left">
            <button class="ham-btn" id="hamBtn" type="button"><i class="fas fa-bars"></i></button>
        </div>
        <div class="prof-wrap">
            <button class="prof-btn" id="profBtn" type="button">
                <div class="prof-av"><?php echo strtoupper(substr($_SESSION['username'], 0, 1)); ?></div>
                <div>
                    <div class="prof-name"><?php echo htmlspecialchars($_SESSION['username']); ?></div>
                    <div class="prof-role"><?php echo $isAdmin ? 'ADMIN' : 'MEMBER'; ?></div>
                </div>
                <i class="fas fa-chevron-down prof-caret"></i>
            </button>
            <div class="prof-dd" id="profDd">
                <div class="pdd-head">
                    <div class="pdd-uname"><?php echo htmlspecialchars($_SESSION['username']); ?></div>
                    <div class="pdd-sub"><?php echo $isAdmin ? 'Administrator' : 'Member'; ?></div>
                </div>
                <?php if ($isAdmin): ?>
                <a class="pdd-item" href="/pages/admin_dashboard.php"><i class="fas fa-chart-line"></i> Admin Dashboard</a>
                <?php else: ?>
                <a class="pdd-item" href="/pages/user_dashboard.php"><i class="fas fa-home"></i> Dashboard</a>
                <?php endif; ?>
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
            <i class="fas fa-<?php echo $messageType === 'success' ? 'check-circle' : 'exclamation-triangle'; ?>"></i>
            <?php echo htmlspecialchars($message); ?>
        </div>
        <?php endif; ?>

        <div class="page-header">
            <div>
                <h1 class="page-title">
                    <i class="fas fa-file-alt" style="color:var(--accent2);margin-right:10px;"></i>My Claims
                </h1>
                <p class="page-sub">Track all the items you have claimed</p>
            </div>
        </div>

        <form method="GET" class="filters">
            <input type="text" name="search" class="filter-input"
                   placeholder="Search items or descriptions…"
                   value="<?php echo htmlspecialchars($search); ?>">
            <select name="status" class="filter-select">
                <option value="all"       <?php echo $statusF === 'all'       ? 'selected' : ''; ?>>All Status</option>
                <option value="pending"   <?php echo $statusF === 'pending'   ? 'selected' : ''; ?>>Pending</option>
                <option value="approved"  <?php echo $statusF === 'approved'  ? 'selected' : ''; ?>>Approved</option>
                <option value="rejected"  <?php echo $statusF === 'rejected'  ? 'selected' : ''; ?>>Rejected</option>
                <option value="cancelled" <?php echo $statusF === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
            </select>
            <button type="submit" class="filter-btn"><i class="fas fa-search"></i> Search</button>
            <?php if ($search || $statusF !== 'all'): ?>
            <a href="/pages/my_claims.php" class="filter-btn reset"><i class="fas fa-times"></i> Reset</a>
            <?php endif; ?>
        </form>

        <div class="card2">
            <div class="card2-head">
                <h3 class="card2-title">
                    My Claims
                    <span style="font-weight:400;color:var(--muted);font-size:13px;">(<?php echo $total; ?> total)</span>
                </h3>
            </div>

            <?php if (!empty($claims)): ?>
            <div style="overflow-x:auto;">
                <table class="ct">
                    <thead>
                        <tr>
                            <th>Image</th><th>Item</th><th>Location</th>
                            <th>Owner</th><th>Status</th><th>Date</th><th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($claims as $c):
                        $img = safeImg($c['image_path']);
                    ?>
                    <tr>
                        <td>
                            <?php if ($img): ?>
                            <img src="<?php echo $img; ?>" class="item-img" alt="item">
                            <?php else: ?>
                            <div class="img-placeholder"><i class="fas fa-image"></i></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="cn"><?php echo htmlspecialchars($c['item_name']); ?></div>
                            <div class="cs">
                                #<?php echo $c['claim_id']; ?> ·
                                <?php echo htmlspecialchars(mb_substr($c['description'] ?? '', 0, 40)); ?>
                                <?php echo mb_strlen($c['description'] ?? '') > 40 ? '…' : ''; ?>
                            </div>
                        </td>
                        <td><div class="cs"><?php echo htmlspecialchars($c['location'] ?? 'N/A'); ?></div></td>
                        <td>
                            <div class="cn" style="font-size:12px;"><?php echo htmlspecialchars($c['owner_name']); ?></div>
                            <div class="cs"><?php echo htmlspecialchars($c['owner_email']); ?></div>
                        </td>
                        <td><span class="bdg bdg-<?php echo $c['claim_status']; ?>"><?php echo ucfirst($c['claim_status']); ?></span></td>
                        <td style="white-space:nowrap;"><?php echo claimTimeAgo($c['claim_date']); ?></td>
                        <td>
                            <div class="ag">
                                <button type="button" class="ba ba-view"
                                        data-bs-toggle="modal"
                                        data-bs-target="#cm<?php echo $c['claim_id']; ?>">
                                    <i class="fas fa-eye"></i> View
                                </button>
                                <?php if ($c['claim_status'] === 'pending'): ?>
                                <form method="POST" style="display:inline;"
                                      onsubmit="return confirm('Cancel this claim? This cannot be undone.');">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                    <input type="hidden" name="claim_id"   value="<?php echo $c['claim_id']; ?>">
                                    <input type="hidden" name="action"     value="cancel">
                                    <button type="submit" class="ba ba-danger">
                                        <i class="fas fa-times"></i> Cancel
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>

                    <!-- View Modal -->
                    <div class="modal fade" id="cm<?php echo $c['claim_id']; ?>" tabindex="-1">
                        <div class="modal-dialog modal-lg modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">
                                        <i class="fas fa-file-alt" style="color:var(--accent);"></i>
                                        Claim #<?php echo $c['claim_id']; ?> — <?php echo htmlspecialchars($c['item_name']); ?>
                                    </h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="row g-4">
                                        <?php if ($img): ?>
                                        <div class="col-12 text-center">
                                            <img src="<?php echo $img; ?>" class="img-glow" style="max-height:260px;" alt="item">
                                        </div>
                                        <?php endif; ?>
                                        <div class="col-md-6">
                                            <label class="form-label"><i class="fas fa-tag"></i> Item Name</label>
                                            <input class="form-control" value="<?php echo htmlspecialchars($c['item_name']); ?>" disabled>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label"><i class="fas fa-circle-dot"></i> Claim Status</label>
                                            <input class="form-control" value="<?php echo ucfirst($c['claim_status']); ?>" disabled
                                                   style="border-left:3px solid <?php echo $c['claim_status'] === 'pending' ? '#f59e0b' : ($c['claim_status'] === 'approved' ? '#10b981' : '#ef4444'); ?>;">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label"><i class="fas fa-shapes"></i> Category</label>
                                            <input class="form-control" value="<?php echo htmlspecialchars($c['category'] ?? 'N/A'); ?>" disabled>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label"><i class="fas fa-map-marker-alt"></i> Location</label>
                                            <input class="form-control" value="<?php echo htmlspecialchars($c['location'] ?? 'N/A'); ?>" disabled>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label"><i class="fas fa-user-shield"></i> Item Owner</label>
                                            <input class="form-control" value="<?php echo htmlspecialchars($c['owner_name']); ?>" disabled>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label"><i class="fas fa-envelope"></i> Owner Email</label>
                                            <input class="form-control" value="<?php echo htmlspecialchars($c['owner_email']); ?>" disabled>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label"><i class="fas fa-calendar-alt"></i> Submitted</label>
                                            <input class="form-control" value="<?php echo date('M d, Y h:i A', strtotime($c['claim_date'])); ?>" disabled>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label"><i class="fas fa-history"></i> Updated</label>
                                            <input class="form-control" value="<?php echo $c['claim_updated'] ? date('M d, Y h:i A', strtotime($c['claim_updated'])) : 'N/A'; ?>" disabled>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label"><i class="fas fa-align-left"></i> Item Description</label>
                                            <textarea class="form-control" rows="2" disabled><?php echo htmlspecialchars($c['description'] ?? ''); ?></textarea>
                                        </div>
                                        <?php if (!empty($c['claim_message'])): ?>
                                        <div class="col-12">
                                            <label class="form-label"><i class="fas fa-comment-alt"></i> Your Claim Message</label>
                                            <textarea class="form-control" rows="2" disabled><?php echo htmlspecialchars($c['claim_message']); ?></textarea>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($c['claim_proof'])): ?>
                                        <div class="col-12">
                                            <label class="form-label"><i class="fas fa-paperclip"></i> Proof / Evidence</label>
                                            <textarea class="form-control" rows="2" disabled style="font-family:monospace;font-size:12px;"><?php echo htmlspecialchars($c['claim_proof']); ?></textarea>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-outline-secondary btn-sm"
                                            data-bs-dismiss="modal"
                                            style="border-color:var(--border);color:var(--text);">
                                        <i class="fas fa-times"></i> Close
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
            <div class="pag">
                <?php for ($p = 1; $p <= $totalPages; $p++):
                    $q = http_build_query(['search' => $search, 'status' => $statusF, 'page' => $p]);
                    if ($p === $page): ?>
                    <span class="cur"><?php echo $p; ?></span>
                <?php else: ?>
                    <a href="?<?php echo $q; ?>"><?php echo $p; ?></a>
                <?php endif; endfor; ?>
            </div>
            <?php endif; ?>

            <?php else: ?>
            <div class="empty">
                <i class="fas fa-file-alt"></i>
                <p>You haven't submitted any claims<?php echo $search ? ' matching your search' : ''; ?>.</p>
            </div>
            <?php endif; ?>
        </div>
    </main>
</div><!-- /.main-wrap -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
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

    const profBtn = document.getElementById('profBtn');
    const profDd  = document.getElementById('profDd');
    if (profBtn && profDd) {
        profBtn.addEventListener('click', e => { e.stopPropagation(); profDd.classList.toggle('open'); });
        document.addEventListener('click', () => profDd.classList.remove('open'));
    }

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
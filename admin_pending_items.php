<?php
require_once __DIR__ . '/../auth/auth_check.php';
if (!isLoggedIn() || !isAdmin()) {
    header('Location: /auth/login.php');
    exit;
}
require_once __DIR__ . '/../config/database.php';

$message = '';
$messageType = '';

// Handle approve / reject actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $itemId = (int)($_POST['item_id'] ?? 0);
    try {
        if ($action === 'approve') {
            $stmt = $conn->prepare("UPDATE items SET status = 'approved' WHERE id = ? AND status = 'pending'");
            $stmt->bind_param("i", $itemId);
            $stmt->execute();
            if ($stmt->affected_rows > 0) {
                $message = "Item approved successfully.";
                $messageType = 'success';
                // Log activity
                logActivity($_SESSION['user_id'], 'Approve Item', $itemId, "Approved pending item");
            } else {
                $message = "Item not found or already processed.";
                $messageType = 'danger';
            }
        } elseif ($action === 'reject') {
            $stmt = $conn->prepare("UPDATE items SET status = 'rejected' WHERE id = ? AND status = 'pending'");
            $stmt->bind_param("i", $itemId);
            $stmt->execute();
            if ($stmt->affected_rows > 0) {
                $message = "Item rejected and will not be shown publicly.";
                $messageType = 'success';
                logActivity($_SESSION['user_id'], 'Reject Item', $itemId, "Rejected pending item");
            } else {
                $message = "Item not found or already processed.";
                $messageType = 'danger';
            }
        }
    } catch (Exception $e) {
        $message = "Database error: " . $e->getMessage();
        $messageType = 'danger';
    }
}

// Pagination and filtering
$search = trim($_GET['search'] ?? '');
$typeFilter = $_GET['type'] ?? 'all';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;
$offset = ($page - 1) * $perPage;

$where = ["i.status = 'pending'"];
$params = [];
$types = '';

if ($typeFilter !== 'all') {
    $where[] = "i.item_type = ?";
    $params[] = $typeFilter;
    $types .= 's';
}
if ($search !== '') {
    $where[] = "(i.item_name LIKE ? OR i.description LIKE ? OR u.username LIKE ?)";
    $s = "%$search%";
    $params[] = $s;
    $params[] = $s;
    $params[] = $s;
    $types .= 'sss';
}
$whereSQL = 'WHERE ' . implode(' AND ', $where);

// Count total
$countSQL = "SELECT COUNT(*) as c FROM items i JOIN users u ON i.user_id = u.id $whereSQL";
$cs = $conn->prepare($countSQL);
if ($params) $cs->bind_param($types, ...$params);
$cs->execute();
$total = $cs->get_result()->fetch_assoc()['c'] ?? 0;

// Fetch items
$sql = "SELECT i.*, u.username, u.email 
        FROM items i 
        JOIN users u ON i.user_id = u.id 
        $whereSQL 
        ORDER BY i.created_at ASC 
        LIMIT ? OFFSET ?";
$allParams = array_merge($params, [$perPage, $offset]);
$allTypes = $types . 'ii';
$stmt = $conn->prepare($sql);
$stmt->bind_param($allTypes, ...$allParams);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$totalPages = ceil($total / $perPage);

function timeAgo($dt) {
    $diff = time() - strtotime($dt);
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return round($diff/60) . ' min ago';
    if ($diff < 86400) return round($diff/3600) . ' hrs ago';
    return date('M d, Y', strtotime($dt));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pending Approvals – iBaLikPH Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        * { margin:0; padding:0; box-sizing:border-box; }
        :root {
            --bg:#0f172a; --bg2:#1a2847; --card:#1e293b; --accent:#0ea5e9;
            --accent2:#14b8a6; --text:#cbd5e1; --muted:#94a3b8; --border:#334155;
            --yellow:#f59e0b;
        }
        body { background:var(--bg); color:var(--text); font-family:'Inter',sans-serif; }
        /* reuse your existing admin sidebar styles – I'm including a simplified version */
        .admin-sidebar { position:fixed; inset:0 auto 0 0; width:260px; background:linear-gradient(180deg,#080e1f,#0f1e3a); border-right:1px solid var(--border); z-index:1100; display:flex; flex-direction:column; transition:transform .3s; }
        @media(max-width:991px){ .admin-sidebar{transform:translateX(-100%);} .admin-sidebar.open{transform:translateX(0);} }
        .sb-logo { padding:18px 20px; border-bottom:1px solid var(--border); display:flex; align-items:center; gap:10px; }
        .sb-logo-icon { width:36px; height:36px; border-radius:8px; background:linear-gradient(135deg,var(--accent),var(--accent2)); display:flex; align-items:center; justify-content:center; color:#fff; }
        .sb-logo-name { font-size:17px; font-weight:700; background:linear-gradient(135deg,var(--accent),var(--accent2)); -webkit-background-clip:text; -webkit-text-fill-color:transparent; }
        .sb-logo-tag { margin-left:auto; background:rgba(14,165,233,.15); color:var(--accent); font-size:9px; padding:3px 7px; border-radius:4px; }
        .sb-close { display:none; position:absolute; top:14px; right:14px; background:none; border:none; color:var(--muted); font-size:18px; cursor:pointer; }
        .sb-user { display:flex; align-items:center; gap:10px; padding:14px 20px; border-bottom:1px solid var(--border); }
        .sb-avatar { width:38px; height:38px; border-radius:50%; background:linear-gradient(135deg,var(--accent),var(--accent2)); display:flex; align-items:center; justify-content:center; color:#fff; font-weight:700; }
        .sb-uname { font-size:13px; font-weight:600; color:#fff; }
        .sb-urole { font-size:10px; color:var(--accent); }
        .sb-nav { flex:1; overflow-y:auto; padding:10px 0; }
        .sb-section { padding:10px 20px 4px; font-size:10px; font-weight:700; text-transform:uppercase; color:var(--muted); }
        .sb-link { display:flex; align-items:center; gap:10px; padding:10px 20px; color:var(--text); text-decoration:none; font-size:13.5px; border-left:3px solid transparent; transition:all .15s; }
        .sb-link i { width:18px; color:var(--accent); }
        .sb-link:hover, .sb-link.active { background:rgba(14,165,233,.1); color:var(--accent); border-left-color:var(--accent); }
        .sb-divider { height:1px; background:var(--border); margin:8px 0; }
        .sb-footer { border-top:1px solid var(--border); padding:8px 0; }
        .sb-link.logout { color:#f87171; }
        .sb-link.logout i { color:#f87171; }
        .sb-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.55); z-index:1099; }
        .sb-overlay.show { display:block; }
        .main-wrap { margin-left:260px; min-height:100vh; }
        @media(max-width:991px){ .main-wrap{margin-left:0;} }
        .top-bar { background:var(--bg2); border-bottom:1px solid var(--border); padding:0 24px; height:64px; display:flex; align-items:center; justify-content:space-between; }
        .ham-btn { display:none; background:none; border:1px solid var(--border); color:var(--text); padding:6px 10px; border-radius:6px; cursor:pointer; }
        @media(max-width:991px){ .ham-btn{display:block;} }
        .content { padding:28px; }
        .page-header { margin-bottom:24px; }
        .page-title { font-size:24px; font-weight:700; color:#fff; display:flex; align-items:center; gap:10px; }
        .alert-bar { display:flex; align-items:center; gap:10px; padding:12px 16px; border-radius:8px; margin-bottom:20px; background:rgba(16,185,129,.1); border-left:3px solid #10b981; }
        .alert-bar.danger { background:rgba(239,68,68,.1); border-left-color:#ef4444; color:#fca5a5; }
        .filters { display:flex; gap:10px; flex-wrap:wrap; margin-bottom:20px; }
        .filter-input, .filter-select { background:var(--card); border:1px solid var(--border); border-radius:8px; padding:8px 14px; color:var(--text); outline:none; }
        .filter-btn { background:linear-gradient(135deg,var(--accent),var(--accent2)); border:none; border-radius:8px; padding:8px 18px; color:#fff; font-weight:600; cursor:pointer; }
        .filter-btn.reset { background:var(--card); border:1px solid var(--border); color:var(--muted); }
        .card { background:var(--card); border:1px solid var(--border); border-radius:16px; overflow:hidden; }
        .card-header { padding:16px 20px; border-bottom:1px solid var(--border); background:rgba(14,165,233,.05); font-weight:600; }
        table { width:100%; border-collapse:collapse; }
        th, td { padding:12px; text-align:left; border-bottom:1px solid var(--border); }
        th { font-size:11px; font-weight:700; text-transform:uppercase; color:var(--accent); }
        tr:hover td { background:rgba(14,165,233,.05); }
        .badge { display:inline-block; padding:4px 10px; border-radius:30px; font-size:11px; font-weight:700; text-transform:uppercase; }
        .badge-lost { background:rgba(239,68,68,.2); color:#f87171; }
        .badge-found { background:rgba(14,165,233,.2); color:#0ea5e9; }
        .btn-approve { background:#10b981; border:none; color:#fff; padding:5px 12px; border-radius:6px; font-size:12px; font-weight:600; cursor:pointer; transition:all .2s; }
        .btn-reject { background:#ef4444; border:none; color:#fff; padding:5px 12px; border-radius:6px; font-size:12px; font-weight:600; cursor:pointer; transition:all .2s; margin-left:6px; }
        .btn-approve:hover, .btn-reject:hover { filter:brightness(1.1); transform:translateY(-1px); }
        .empty { text-align:center; padding:48px; color:var(--muted); }
        .pagination { display:flex; gap:6px; justify-content:center; padding:20px; }
        .pagination a, .pagination span { display:inline-flex; width:34px; height:34px; align-items:center; justify-content:center; border-radius:6px; border:1px solid var(--border); color:var(--muted); text-decoration:none; }
        .pagination .current { background:var(--accent); color:#fff; border-color:var(--accent); }
    </style>
</head>
<body>
<div class="sb-overlay" id="sbOverlay"></div>
<aside class="admin-sidebar" id="adminSidebar">
    <button class="sb-close" id="sbClose"><i class="fas fa-times"></i></button>
    <div class="sb-logo">
        <div class="sb-logo-icon"><i class="fas fa-search"></i></div>
        <span class="sb-logo-name">iBaLikPH</span>
        <span class="sb-logo-tag">ADMIN</span>
    </div>
    <div class="sb-user">
        <div class="sb-avatar"><?php echo strtoupper(substr($_SESSION['username'],0,1)); ?></div>
        <div><div class="sb-uname"><?php echo htmlspecialchars($_SESSION['username']); ?></div><div class="sb-urole">Administrator</div></div>
    </div>
    <nav class="sb-nav">
        <div class="sb-section">Admin Panel</div>
        <a href="/pages/admin_dashboard.php" class="sb-link"><i class="fas fa-chart-line"></i> Dashboard</a>
        <a href="/pages/pending_items.php" class="sb-link active"><i class="fas fa-clock"></i> Pending Approvals</a>
        <a href="/pages/found_items.php" class="sb-link"><i class="fas fa-check-circle"></i> Found Items</a>
        <a href="/pages/lost_items.php" class="sb-link"><i class="fas fa-exclamation-circle"></i> Lost Items</a>
        <div class="sb-divider"></div>
        <a href="/" class="sb-link"><i class="fas fa-arrow-left"></i> Back to Site</a>
        <a href="/auth/logout.php" class="sb-link logout"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
    </nav>
</aside>

<div class="main-wrap">
    <header class="top-bar">
        <button class="ham-btn" id="hamBtn"><i class="fas fa-bars"></i></button>
        <div class="tb-title">Pending Approvals</div>
        <div></div>
    </header>
    <main class="content">
        <div class="page-header">
            <h1 class="page-title"><i class="fas fa-clock" style="color:var(--accent);"></i> Items Waiting for Approval</h1>
            <p>Review and approve/reject user‑reported lost or found items before they go public.</p>
        </div>

        <?php if ($message): ?>
        <div class="alert-bar <?php echo $messageType; ?>">
            <i class="fas fa-<?php echo $messageType === 'success' ? 'check-circle' : 'exclamation-triangle'; ?>"></i>
            <?php echo htmlspecialchars($message); ?>
        </div>
        <?php endif; ?>

        <form method="GET" class="filters">
            <input type="text" name="search" class="filter-input" placeholder="Search item name, description, user..." value="<?php echo htmlspecialchars($search); ?>">
            <select name="type" class="filter-select">
                <option value="all" <?php echo $typeFilter === 'all' ? 'selected' : ''; ?>>All Types</option>
                <option value="lost" <?php echo $typeFilter === 'lost' ? 'selected' : ''; ?>>Lost Items</option>
                <option value="found" <?php echo $typeFilter === 'found' ? 'selected' : ''; ?>>Found Items</option>
            </select>
            <button type="submit" class="filter-btn"><i class="fas fa-search"></i> Filter</button>
            <?php if ($search || $typeFilter !== 'all'): ?>
            <a href="pending_items.php" class="filter-btn reset"><i class="fas fa-times"></i> Reset</a>
            <?php endif; ?>
        </form>

        <div class="card">
            <div class="card-header">
                Pending Items <span style="font-weight:400;color:var(--muted);font-size:13px;">(<?php echo $total; ?> total)</span>
            </div>
            <?php if (!empty($items)): ?>
            <div style="overflow-x:auto;">
                <table>
                    <thead>
                        <tr><th>ID</th><th>Item</th><th>Type</th><th>Reporter</th><th>Location</th><th>Reported</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                        <tr>
                            <td>#<?php echo $item['id']; ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars($item['item_name']); ?></strong><br>
                                <small class="text-muted" style="color:var(--muted);"><?php echo htmlspecialchars(mb_substr($item['description'],0,50)); ?>...</small>
                            </td>
                            <td><span class="badge badge-<?php echo $item['item_type']; ?>"><?php echo ucfirst($item['item_type']); ?></span></td>
                            <td><?php echo htmlspecialchars($item['username']); ?><br><small style="color:var(--muted);"><?php echo htmlspecialchars($item['email']); ?></small></td>
                            <td><?php echo htmlspecialchars($item['location']); ?></td>
                            <td><?php echo timeAgo($item['created_at']); ?></td>
                            <td>
                                <form method="POST" style="display:inline-block;">
                                    <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                                    <input type="hidden" name="action" value="approve">
                                    <button type="submit" class="btn-approve" onclick="return confirm('Approve this item? It will become visible to everyone.');">
                                        <i class="fas fa-check"></i> Approve
                                    </button>
                                </form>
                                <form method="POST" style="display:inline-block;">
                                    <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                                    <input type="hidden" name="action" value="reject">
                                    <button type="submit" class="btn-reject" onclick="return confirm('Reject this item? It will not be published.');">
                                        <i class="fas fa-times"></i> Reject
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php for ($p = 1; $p <= $totalPages; $p++):
                    $query = http_build_query(['search'=>$search, 'type'=>$typeFilter, 'page'=>$p]);
                ?>
                <?php if ($p == $page): ?>
                    <span class="current"><?php echo $p; ?></span>
                <?php else: ?>
                    <a href="?<?php echo $query; ?>"><?php echo $p; ?></a>
                <?php endif; endfor; ?>
            </div>
            <?php endif; ?>
            <?php else: ?>
            <div class="empty">
                <i class="fas fa-check-circle" style="font-size:48px; color:var(--border);"></i>
                <p>No pending items to review. Great job!</p>
            </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<script>
    const hamBtn = document.getElementById('hamBtn');
    const sidebar = document.getElementById('adminSidebar');
    const overlay = document.getElementById('sbOverlay');
    const closeBtn = document.getElementById('sbClose');
    function openSidebar() { sidebar.classList.add('open'); overlay.classList.add('show'); document.body.style.overflow='hidden'; }
    function closeSidebar() { sidebar.classList.remove('open'); overlay.classList.remove('show'); document.body.style.overflow=''; }
    hamBtn?.addEventListener('click', openSidebar);
    closeBtn?.addEventListener('click', closeSidebar);
    overlay?.addEventListener('click', closeSidebar);
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeSidebar(); });
</script>
</body>
</html>
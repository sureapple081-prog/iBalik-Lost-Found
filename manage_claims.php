    <?php
    require_once __DIR__ . '/../auth/auth_check.php';
    if (!isLoggedIn()) { header('Location: /auth/login.php'); exit; }
    if (!isAdmin())    { header('Location: /pages/user_dashboard.php'); exit; }
    require_once __DIR__ . '/../config/database.php';

    $message = ''; $messageType = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action  = $_POST['action']   ?? '';
        $claimId = (int)($_POST['claim_id'] ?? 0);
        try {
            if ($action === 'approve') {
                // STEP 1: Get item_id FIRST before touching anything
                $itemStmt = $conn->prepare("SELECT item_id FROM claims WHERE id = ?");
                $itemStmt->bind_param("i", $claimId);
                $itemStmt->execute();
                $claim = mysqli_fetch_assoc($itemStmt->get_result());
                $itemStmt->close();

                if (!$claim || !$claim['item_id']) {
                    throw new Exception("Claim not found or has no associated item.");
                }

                $itemId = (int)$claim['item_id'];

                // STEP 2: Verify item actually exists in items table
                $chk = $conn->prepare("SELECT id FROM items WHERE id = ?");
                $chk->bind_param("i", $itemId);
                $chk->execute();
                $itemExists = mysqli_fetch_assoc($chk->get_result());
                $chk->close();

                if (!$itemExists) {
                    throw new Exception("The item linked to this claim no longer exists.");
                }

                // STEP 3: Update claim_status (CORRECT column name)
                $stmt = $conn->prepare("UPDATE claims SET claim_status = 'resolved' WHERE id = ?");
                $stmt->bind_param("i", $claimId);
                $stmt->execute();
                $stmt->close();

                // STEP 4: Update item status
                $upd = $conn->prepare("UPDATE items SET status = 'claimed' WHERE id = ?");
                $upd->bind_param("i", $itemId);
                $upd->execute();
                $upd->close();

                // STEP 5: Log activity — item confirmed to exist so FK is safe
                $adminId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
                $logStmt = $conn->prepare("INSERT INTO activity_logs (user_id, action, item_id, details) VALUES (?, 'approve_claim', ?, 'Claim approved by admin')");
                $logStmt->bind_param("ii", $adminId, $itemId);
                $logStmt->execute();
                $logStmt->close();

                $message = 'Claim approved successfully!'; $messageType = 'success';

            } elseif ($action === 'reject') {
                $itemStmt = $conn->prepare("SELECT item_id FROM claims WHERE id = ?");
                $itemStmt->bind_param("i", $claimId);
                $itemStmt->execute();
                $claim = mysqli_fetch_assoc($itemStmt->get_result());
                $itemStmt->close();

                // CORRECT column name: claim_status
                $stmt = $conn->prepare("UPDATE claims SET claim_status = 'rejected' WHERE id = ?");
                $stmt->bind_param("i", $claimId);
                $stmt->execute();
                $stmt->close();

                if ($claim && $claim['item_id']) {
                    $itemId = (int)$claim['item_id'];
                    $chk = $conn->prepare("SELECT id FROM items WHERE id = ?");
                    $chk->bind_param("i", $itemId);
                    $chk->execute();
                    $itemExists = mysqli_fetch_assoc($chk->get_result());
                    $chk->close();
                    if ($itemExists) {
                        $adminId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
                        $logStmt = $conn->prepare("INSERT INTO activity_logs (user_id, action, item_id, details) VALUES (?, 'reject_claim', ?, 'Claim rejected by admin')");
                        $logStmt->bind_param("ii", $adminId, $itemId);
                        $logStmt->execute();
                        $logStmt->close();
                    }
                }

                $message = 'Claim rejected.'; $messageType = 'danger';

            } elseif ($action === 'pending') {
                // CORRECT column name: claim_status
                $stmt = $conn->prepare("UPDATE claims SET claim_status = 'pending' WHERE id = ?");
                $stmt->bind_param("i", $claimId);
                $stmt->execute();
                $stmt->close();
                $message = 'Claim moved to pending.'; $messageType = 'warning';

            } elseif ($action === 'delete') {
                $stmt = $conn->prepare("DELETE FROM claims WHERE id = ?");
                $stmt->bind_param("i", $claimId);
                $stmt->execute();
                $stmt->close();
                $message = 'Claim deleted.'; $messageType = 'success';
            }
        } catch (Exception $e) {
            $message = 'Error processing action: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }

    $search  = trim($_GET['search'] ?? '');
    $statusF = $_GET['status'] ?? 'all';
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $perPage = 15;
    $offset  = ($page - 1) * $perPage;

    $where = []; $params = []; $types = '';

    // FIXED: correct column is c.claim_status
    if ($statusF !== 'all') {
        $where[] = "c.claim_status = ?";
        $params[] = $statusF;
        $types .= 's';
    }
    if ($search !== '') {
        // FIXED: correct column is i.item_name, join on c.claimer_id
        $where[] = "(i.item_name LIKE ? OR u.username LIKE ? OR u.email LIKE ? OR c.claim_message LIKE ?)";
        $s = "%$search%";
        $params[] = $s; $params[] = $s; $params[] = $s; $params[] = $s;
        $types .= 'ssss';
    }
    $whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    try {
        // FIXED: JOIN on c.claimer_id (not c.user_id)
        $cs = $conn->prepare("
            SELECT COUNT(*) as c
            FROM claims c
            JOIN items i ON c.item_id = i.id
            JOIN users u ON c.claimer_id = u.id
            $whereSQL
        ");
        if ($params) $cs->bind_param($types, ...$params);
        $cs->execute();
        $total = mysqli_fetch_assoc($cs->get_result())['c'] ?? 0;
        $cs->close();

        $allParams = array_merge($params, [$perPage, $offset]);
        $allTypes  = $types . 'ii';

        // FIXED: SELECT c.claim_status aliased as status, JOIN on c.claimer_id, i.item_name
        $stmt = $conn->prepare("
            SELECT c.id,
                c.claim_message,
                c.claim_status  AS status,
                c.created_at,
                i.id            AS item_id,
                i.item_name,
                i.status        AS item_status,
                u.id            AS user_id,
                u.username,
                u.email,
                owner.username  AS item_owner
            FROM claims c
            JOIN items i     ON c.item_id    = i.id
            JOIN users u     ON c.claimer_id = u.id
            JOIN users owner ON i.user_id    = owner.id
            $whereSQL
            ORDER BY c.created_at DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->bind_param($allTypes, ...$allParams);
        $stmt->execute();
        $claims = mysqli_fetch_all($stmt->get_result(), MYSQLI_ASSOC);
        $stmt->close();

    } catch (Exception $e) {
        $claims = []; $total = 0;
        $message = 'Query error: ' . $e->getMessage();
        $messageType = 'danger';
    }

    $totalPages = ceil($total / $perPage);

    // FIXED: correct column is claim_status
    $counts = ['pending' => 0, 'active' => 0, 'resolved' => 0, 'rejected' => 0];
    try {
        $r = $conn->query("SELECT claim_status, COUNT(*) as c FROM claims GROUP BY claim_status");
        while ($row = $r->fetch_assoc()) {
            if (array_key_exists($row['claim_status'], $counts)) {
                $counts[$row['claim_status']] = $row['c'];
            }
        }
    } catch (Exception $e) {}

    function tAgo($dt) {
        $d = time() - strtotime($dt);
        if ($d < 60)     return "Just now";
        if ($d < 3600)   return round($d / 60) . " min ago";
        if ($d < 86400)  return round($d / 3600) . " hrs ago";
        if ($d < 604800) return round($d / 86400) . " days ago";
        return date('M d, Y', strtotime($dt));
    }
    function cBadge($s) {
        return ['pending'=>'bdg-warn','active'=>'bdg-info','resolved'=>'bdg-success','rejected'=>'bdg-danger'][strtolower($s)] ?? 'bdg-sec';
    }
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Manage Claims — iBaLikPH Admin</title>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
        <style>
            *, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }
            :root { --bg:#0f172a; --bg2:#1a2847; --card:#1e293b; --accent:#0ea5e9; --accent2:#14b8a6; --text:#cbd5e1; --muted:#94a3b8; --border:#334155; --hover:#253555; --green:#10b981; --red:#ef4444; --yellow:#f59e0b; --sidebar-w:260px; --header-h:64px; }
            body { background:var(--bg); color:var(--text); font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif; overflow-x:hidden; }
            .admin-sidebar { position:fixed; inset:0 auto 0 0; width:var(--sidebar-w); background:linear-gradient(180deg,#080e1f,#0f1e3a); border-right:1px solid var(--border); z-index:1100; display:flex; flex-direction:column; overflow:hidden; transition:transform .3s; }
            @media(max-width:991px){ .admin-sidebar{transform:translateX(-100%);} .admin-sidebar.open{transform:translateX(0);} }
            .sb-logo{display:flex;align-items:center;gap:10px;padding:18px 20px 16px;border-bottom:1px solid var(--border);flex-shrink:0;}
            .sb-logo-icon{width:36px;height:36px;border-radius:8px;flex-shrink:0;background:linear-gradient(135deg,var(--accent),var(--accent2));display:flex;align-items:center;justify-content:center;color:#fff;font-size:16px;}
            .sb-logo-name{font-size:17px;font-weight:700;background:linear-gradient(135deg,var(--accent),var(--accent2));-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;}
            .sb-logo-tag{margin-left:auto;background:rgba(14,165,233,.15);color:var(--accent);font-size:9px;font-weight:700;letter-spacing:1px;padding:3px 7px;border-radius:4px;border:1px solid rgba(14,165,233,.3);}
            .sb-close{display:none;position:absolute;top:14px;right:14px;background:none;border:none;color:var(--muted);font-size:18px;cursor:pointer;padding:4px 8px;border-radius:6px;}
            @media(max-width:991px){.sb-close{display:block;}}
            .sb-user{display:flex;align-items:center;gap:10px;padding:14px 20px;border-bottom:1px solid var(--border);flex-shrink:0;}
            .sb-avatar{width:38px;height:38px;border-radius:50%;flex-shrink:0;background:linear-gradient(135deg,var(--accent),var(--accent2));display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:15px;}
            .sb-uname{font-size:13px;font-weight:600;color:#fff;} .sb-urole{font-size:10px;color:var(--accent);font-weight:600;}
            .sb-nav{flex:1;overflow-y:auto;padding:10px 0;} .sb-nav::-webkit-scrollbar{width:4px;} .sb-nav::-webkit-scrollbar-thumb{background:var(--border);border-radius:2px;}
            .sb-section{padding:10px 20px 4px;font-size:10px;font-weight:700;letter-spacing:1.2px;text-transform:uppercase;color:var(--muted);}
            .sb-link{display:flex;align-items:center;gap:10px;padding:10px 20px;color:var(--text);text-decoration:none;font-size:13.5px;font-weight:500;border-left:3px solid transparent;transition:all .15s;}
            .sb-link i{width:18px;text-align:center;font-size:14px;color:var(--accent);flex-shrink:0;}
            .sb-link:hover,.sb-link.active{background:rgba(14,165,233,.1);color:var(--accent);border-left-color:var(--accent);}
            .sb-divider{height:1px;background:var(--border);margin:8px 0;}
            .sb-footer{flex-shrink:0;border-top:1px solid var(--border);padding:8px 0;}
            .sb-link.logout{color:#f87171;} .sb-link.logout i{color:#f87171;} .sb-link.logout:hover{background:rgba(239,68,68,.1);color:#f87171;border-left-color:#f87171;}
            .sb-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:1099;} .sb-overlay.show{display:block;}
            .main-wrap{margin-left:var(--sidebar-w);min-height:100vh;display:flex;flex-direction:column;} @media(max-width:991px){.main-wrap{margin-left:0;}}
            .top-bar{height:var(--header-h);background:var(--bg2);border-bottom:1px solid var(--border);position:sticky;top:0;z-index:900;display:flex;align-items:center;justify-content:space-between;padding:35px;gap:16px;}
            .tb-left{display:flex;align-items:center;gap:12px;}
            .ham-btn{display:none;background:none;border:1px solid var(--border);color:var(--text);padding:6px 10px;border-radius:6px;cursor:pointer;font-size:16px;} @media(max-width:991px){.ham-btn{display:flex;align-items:center;}}
            .prof-wrap{position:relative;}
            .prof-btn{display:flex;align-items:center;gap:10px;background:none;border:1px solid var(--border);border-radius:8px;padding:6px 12px 6px 6px;cursor:pointer;color:var(--text);}
            .prof-av{width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,var(--accent),var(--accent2));display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:13px;}
            .prof-name{font-size:13px;font-weight:600;color:#fff;} .prof-role{font-size:10px;color:var(--accent);font-weight:600;} .prof-caret{font-size:11px;color:var(--muted);margin-left:4px;}
            .prof-dd{position:absolute;top:calc(100% + 8px);right:0;background:var(--card);border:1px solid var(--border);border-radius:10px;min-width:210px;box-shadow:0 10px 30px rgba(0,0,0,.3);z-index:2000;overflow:hidden;opacity:0;visibility:hidden;transform:translateY(-6px);transition:all .2s;}
            .prof-dd.open{opacity:1;visibility:visible;transform:translateY(0);}
            .pdd-head{padding:14px 16px 12px;border-bottom:1px solid var(--border);} .pdd-uname{font-size:13px;font-weight:700;color:#fff;} .pdd-sub{font-size:11px;color:var(--muted);}
            .pdd-item{display:flex;align-items:center;gap:10px;padding:10px 16px;color:var(--text);text-decoration:none;font-size:13px;font-weight:500;transition:all .2s;border:none;background:none;width:100%;text-align:left;cursor:pointer;}
            .pdd-item:hover{background:var(--hover);color:var(--accent);} .pdd-item i{width:16px;text-align:center;color:var(--accent);} .pdd-div{height:1px;background:var(--border);}
            .pdd-item.logout{color:#f87171;} .pdd-item.logout i{color:#f87171;} .pdd-item.logout:hover{background:rgba(239,68,68,.08);}
            .content{flex:1;padding:28px;} @media(max-width:768px){.content{padding:16px;}}
            .page-header{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:24px;}
            .page-title{font-size:22px;font-weight:700;color:#fff;margin:0;} .page-sub{font-size:13px;color:var(--muted);}
            .alert-bar{display:flex;align-items:center;gap:10px;padding:13px 18px;border-radius:8px;margin-bottom:20px;font-size:14px;font-weight:500;animation:fadeDown .3s ease;}
            @keyframes fadeDown{from{opacity:0;transform:translateY(-10px)}to{opacity:1;transform:translateY(0)}}
            .alert-bar.success{background:rgba(16,185,129,.15);border:1px solid rgba(16,185,129,.4);color:var(--green);}
            .alert-bar.danger{background:rgba(239,68,68,.15);border:1px solid rgba(239,68,68,.4);color:var(--red);}
            .alert-bar.warning{background:rgba(245,158,11,.15);border:1px solid rgba(245,158,11,.4);color:var(--yellow);}
            .summary-bar{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:20px;}
            .sum-card{flex:1;min-width:120px;background:var(--card);border:1px solid var(--border);border-radius:10px;padding:14px 16px;text-align:center;transition:all .2s;cursor:pointer;text-decoration:none;display:block;}
            .sum-card:hover{border-color:var(--accent);}
            .sum-card.active-filter{border-color:var(--accent);background:rgba(14,165,233,.08);}
            .sum-val{font-size:24px;font-weight:800;color:#fff;} .sum-lbl{font-size:11px;color:var(--muted);font-weight:600;text-transform:uppercase;letter-spacing:.6px;margin-top:2px;}
            .sum-card.sc-pend .sum-val{color:var(--yellow);} .sum-card.sc-act .sum-val{color:var(--accent);}
            .sum-card.sc-res .sum-val{color:var(--green);} .sum-card.sc-rej .sum-val{color:var(--red);}
            .filters{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:20px;}
            .filter-input{background:var(--card);border:1px solid var(--border);border-radius:8px;color:var(--text);font-size:13px;padding:9px 14px;flex:1;min-width:200px;outline:none;transition:border-color .2s;} .filter-input:focus{border-color:var(--accent);}
            .filter-select{background:var(--card);border:1px solid var(--border);border-radius:8px;color:var(--text);font-size:13px;padding:9px 14px;outline:none;cursor:pointer;}
            .filter-btn{background:var(--accent);border:none;border-radius:8px;color:#fff;font-size:13px;font-weight:600;padding:9px 18px;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:6px;} .filter-btn:hover{opacity:.85;}
            .filter-btn.reset{background:var(--card);border:1px solid var(--border);color:var(--muted);} .filter-btn.reset:hover{border-color:var(--accent);color:var(--accent);}
            .card2{background:var(--card);border:1px solid var(--border);border-radius:12px;overflow:hidden;}
            .card2-head{padding:16px 20px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;}
            .card2-title{font-size:15px;font-weight:600;color:#fff;margin:0;}
            .ct{width:100%;border-collapse:collapse;font-size:13px;} .ct thead tr{background:rgba(14,165,233,.08);}
            .ct th{padding:11px 12px;text-align:left;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;color:var(--muted);border-bottom:1px solid var(--border);white-space:nowrap;}
            .ct td{padding:12px;border-bottom:1px solid var(--border);vertical-align:middle;} .ct tbody tr:hover{background:rgba(14,165,233,.04);}
            .cn{font-weight:600;color:#fff;font-size:13px;} .cs{font-size:11px;color:var(--muted);margin-top:2px;}
            .bdg{display:inline-flex;align-items:center;padding:3px 10px;border-radius:5px;font-size:11px;font-weight:700;text-transform:uppercase;}
            .bdg-warn{background:rgba(245,158,11,.2);color:var(--yellow);} .bdg-info{background:rgba(14,165,233,.2);color:var(--accent);}
            .bdg-success{background:rgba(16,185,129,.2);color:var(--green);} .bdg-danger{background:rgba(239,68,68,.2);color:var(--red);}
            .bdg-sec{background:rgba(148,163,184,.15);color:var(--muted);}
            .ba{display:inline-flex;align-items:center;gap:4px;padding:5px 10px;border-radius:5px;font-size:11px;font-weight:600;cursor:pointer;border:1px solid;background:transparent;transition:all .2s;}
            .ba-approve{border-color:var(--green);color:var(--green);} .ba-approve:hover{background:var(--green);color:#fff;}
            .ba-reject{border-color:var(--red);color:var(--red);} .ba-reject:hover{background:var(--red);color:#fff;}
            .ba-undo{border-color:var(--yellow);color:var(--yellow);} .ba-undo:hover{background:var(--yellow);color:#fff;}
            .ba-view{border-color:var(--accent);color:var(--accent);} .ba-view:hover{background:var(--accent);color:#fff;}
            .ba-del{border-color:var(--red);color:var(--red);} .ba-del:hover{background:var(--red);color:#fff;}
            .ag{display:flex;gap:5px;flex-wrap:wrap;}
            .empty{text-align:center;padding:48px 20px;color:var(--muted);} .empty i{font-size:42px;color:var(--border);margin-bottom:12px;display:block;}
            .pag{display:flex;gap:6px;justify-content:center;padding:20px;flex-wrap:wrap;}
            .pag a,.pag span{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:6px;font-size:13px;font-weight:600;text-decoration:none;border:1px solid var(--border);color:var(--muted);transition:all .2s;}
            .pag a:hover{border-color:var(--accent);color:var(--accent);} .pag span.cur{background:var(--accent);border-color:var(--accent);color:#fff;}
            .modal-content{background:var(--card);border:1px solid var(--border);color:var(--text);} .modal-header{border-bottom:1px solid var(--border);} .modal-footer{border-top:1px solid var(--border);}
            .modal-title{color:#fff;font-weight:600;} .btn-close{filter:invert(1) opacity(.6);}
            .form-label{font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px;}
            .form-control{background:rgba(255,255,255,.05);border:1px solid var(--border);color:var(--text);font-size:13px;} .form-control:disabled{opacity:.7;}
        </style>
    </head>
    <body>
    <div class="sb-overlay" id="sbOverlay"></div>
    <aside class="admin-sidebar" id="adminSidebar">
        <button class="sb-close" id="sbClose" type="button"><i class="fas fa-times"></i></button>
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
            <a href="/pages/admin_dashboard.php"  class="sb-link"><i class="fas fa-chart-line"></i> Dashboard</a>
            <a href="/pages/found_items.php"       class="sb-link"><i class="fas fa-check-circle"></i> Found Items</a>
            <a href="/pages/lost_items.php"        class="sb-link"><i class="fas fa-exclamation-circle"></i> Lost Items</a>
            <a href="/pages/manage_claims.php"     class="sb-link active"><i class="fas fa-handshake"></i> Claims</a>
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
            <a href="/" class="sb-link"><i class="fas fa-arrow-left"></i> Back to Site</a>
            <a href="/auth/logout.php" class="sb-link logout"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
        </div>
    </aside>

    <div class="main-wrap">
        <header class="top-bar">
            <div class="tb-left">
                <button class="ham-btn" id="hamBtn" type="button"><i class="fas fa-bars"></i></button>
            </div>
            <div class="prof-wrap">
                <button class="prof-btn" id="profBtn" type="button">
                    <div class="prof-av"><?php echo strtoupper(substr($_SESSION['username'],0,1)); ?></div>
                    <div><div class="prof-name"><?php echo htmlspecialchars($_SESSION['username']); ?></div><div class="prof-role">ADMIN</div></div>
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
                <i class="fas fa-<?php echo $messageType==='success'?'check-circle':($messageType==='danger'?'times-circle':'exclamation-circle'); ?>"></i>
                <?php echo htmlspecialchars($message); ?>
            </div>
            <?php endif; ?>

            <div class="page-header">
                <div>
                    <h1 class="page-title"><i class="fas fa-handshake" style="color:var(--accent);margin-right:10px;"></i>Manage Claims</h1>
                    <p class="page-sub">Review, approve, and manage all item claims</p>
                </div>
            </div>

            <div class="summary-bar">
                <a href="?status=all" class="sum-card <?php echo $statusF==='all'?'active-filter':''; ?>">
                    <div class="sum-val" style="color:var(--accent);"><?php echo array_sum($counts); ?></div>
                    <div class="sum-lbl">Total</div>
                </a>
                <a href="?status=pending" class="sum-card sc-pend <?php echo $statusF==='pending'?'active-filter':''; ?>">
                    <div class="sum-val"><?php echo $counts['pending']; ?></div>
                    <div class="sum-lbl">Pending</div>
                </a>
                <a href="?status=active" class="sum-card sc-act <?php echo $statusF==='active'?'active-filter':''; ?>">
                    <div class="sum-val"><?php echo $counts['active']; ?></div>
                    <div class="sum-lbl">Active</div>
                </a>
                <a href="?status=resolved" class="sum-card sc-res <?php echo $statusF==='resolved'?'active-filter':''; ?>">
                    <div class="sum-val"><?php echo $counts['resolved']; ?></div>
                    <div class="sum-lbl">Resolved</div>
                </a>
                <a href="?status=rejected" class="sum-card sc-rej <?php echo $statusF==='rejected'?'active-filter':''; ?>">
                    <div class="sum-val"><?php echo $counts['rejected']; ?></div>
                    <div class="sum-lbl">Rejected</div>
                </a>
            </div>

            <form method="GET" class="filters">
                <input type="text" name="search" class="filter-input" placeholder="Search claimant, item, email, message…" value="<?php echo htmlspecialchars($search); ?>">
                <select name="status" class="filter-select">
                    <option value="all"      <?php echo $statusF==='all'     ?'selected':''; ?>>All Status</option>
                    <option value="pending"  <?php echo $statusF==='pending' ?'selected':''; ?>>Pending</option>
                    <option value="active"   <?php echo $statusF==='active'  ?'selected':''; ?>>Active</option>
                    <option value="resolved" <?php echo $statusF==='resolved'?'selected':''; ?>>Resolved</option>
                    <option value="rejected" <?php echo $statusF==='rejected'?'selected':''; ?>>Rejected</option>
                </select>
                <button type="submit" class="filter-btn"><i class="fas fa-search"></i> Search</button>
                <?php if ($search || $statusF !== 'all'): ?>
                <a href="/pages/manage_claims.php" class="filter-btn reset"><i class="fas fa-times"></i> Reset</a>
                <?php endif; ?>
            </form>

            <div class="card2">
                <div class="card2-head">
                    <h3 class="card2-title">Claims <span style="font-weight:400;color:var(--muted);font-size:13px;">(<?php echo $total; ?> total)</span></h3>
                </div>

                <?php if (!empty($claims)): ?>
                <div style="overflow-x:auto;">
                    <table class="ct">
                        <thead>
                            <tr>
                                <th>Claimant</th>
                                <th>Item</th>
                                <th>Owner</th>
                                <th>Message</th>
                                <th>Status</th>
                                <th>Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach($claims as $c): ?>
                        <tr>
                            <td>
                                <div class="cn"><?php echo htmlspecialchars($c['username']); ?></div>
                                <div class="cs"><?php echo htmlspecialchars($c['email']); ?></div>
                            </td>
                            <td>
                                <div class="cn"><?php echo htmlspecialchars($c['item_name']); ?></div>
                                <div class="cs">#<?php echo $c['item_id']; ?></div>
                            </td>
                            <td>
                                <div class="cn"><?php echo htmlspecialchars($c['item_owner']); ?></div>
                            </td>
                            <td>
                                <?php $msg = $c['claim_message'] ?? ''; ?>
                                <span title="<?php echo htmlspecialchars($msg); ?>" style="cursor:help;">
                                    <?php echo htmlspecialchars(mb_strlen($msg) > 40 ? mb_substr($msg,0,40).'…' : $msg); ?>
                                </span>
                            </td>
                            <td><span class="bdg <?php echo cBadge($c['status']); ?>"><?php echo ucfirst($c['status']); ?></span></td>
                            <td style="white-space:nowrap;"><?php echo tAgo($c['created_at']); ?></td>
                            <td>
                                <div class="ag">
                                    <?php if (in_array($c['status'], ['pending','active'])): ?>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Approve this claim?');">
                                        <input type="hidden" name="claim_id" value="<?php echo $c['id']; ?>">
                                        <input type="hidden" name="action" value="approve">
                                        <button type="submit" class="ba ba-approve"><i class="fas fa-check"></i> Approve</button>
                                    </form>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Reject this claim?');">
                                        <input type="hidden" name="claim_id" value="<?php echo $c['id']; ?>">
                                        <input type="hidden" name="action" value="reject">
                                        <button type="submit" class="ba ba-reject"><i class="fas fa-times"></i> Reject</button>
                                    </form>
                                    <?php else: ?>
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="claim_id" value="<?php echo $c['id']; ?>">
                                        <input type="hidden" name="action" value="pending">
                                        <button type="submit" class="ba ba-undo"><i class="fas fa-undo"></i> Undo</button>
                                    </form>
                                    <?php endif; ?>
                                    <button type="button" class="ba ba-view" data-bs-toggle="modal" data-bs-target="#mc<?php echo $c['id']; ?>">
                                        <i class="fas fa-eye"></i> View
                                    </button>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this claim permanently?');">
                                        <input type="hidden" name="claim_id" value="<?php echo $c['id']; ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <button type="submit" class="ba ba-del"><i class="fas fa-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>

                        <!-- Detail Modal -->
                        <div class="modal fade" id="mc<?php echo $c['id']; ?>" tabindex="-1">
                            <div class="modal-dialog modal-lg">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">
                                            <i class="fas fa-handshake" style="color:var(--accent);margin-right:8px;"></i>
                                            Claim #<?php echo $c['id']; ?> Details
                                        </h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label">Claimant</label>
                                                <input class="form-control" value="<?php echo htmlspecialchars($c['username']); ?>" disabled>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Email</label>
                                                <input class="form-control" value="<?php echo htmlspecialchars($c['email']); ?>" disabled>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Item</label>
                                                <input class="form-control" value="<?php echo htmlspecialchars($c['item_name']); ?>" disabled>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Item Owner</label>
                                                <input class="form-control" value="<?php echo htmlspecialchars($c['item_owner']); ?>" disabled>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Claim Status</label>
                                                <input class="form-control" value="<?php echo ucfirst($c['status']); ?>" disabled>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Item Status</label>
                                                <input class="form-control" value="<?php echo ucfirst($c['item_status'] ?? 'N/A'); ?>" disabled>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label">Claim Message</label>
                                                <textarea class="form-control" rows="4" disabled><?php echo htmlspecialchars($c['claim_message'] ?? ''); ?></textarea>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label">Submitted</label>
                                                <input class="form-control" value="<?php echo date('M d, Y h:i A', strtotime($c['created_at'])); ?>" disabled>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                                        <?php if (in_array($c['status'], ['pending','active'])): ?>
                                        <form method="POST" style="display:inline;" onsubmit="return confirm('Approve this claim?');">
                                            <input type="hidden" name="claim_id" value="<?php echo $c['id']; ?>">
                                            <input type="hidden" name="action" value="approve">
                                            <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-check"></i> Approve</button>
                                        </form>
                                        <form method="POST" style="display:inline;" onsubmit="return confirm('Reject this claim?');">
                                            <input type="hidden" name="claim_id" value="<?php echo $c['id']; ?>">
                                            <input type="hidden" name="action" value="reject">
                                            <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-times"></i> Reject</button>
                                        </form>
                                        <?php endif; ?>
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
                        $q = http_build_query(['search' => $search, 'status' => $statusF, 'page' => $p]); ?>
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
                    <i class="fas fa-handshake"></i>
                    <p>No claims found<?php echo $search ? ' matching your search' : ''; ?></p>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const sidebar = document.getElementById('adminSidebar');
        const overlay = document.getElementById('sbOverlay');
        const hamBtn  = document.getElementById('hamBtn');
        const sbClose = document.getElementById('sbClose');
        const openSb  = () => { sidebar.classList.add('open'); overlay.classList.add('show'); document.body.style.overflow = 'hidden'; };
        const closeSb = () => { sidebar.classList.remove('open'); overlay.classList.remove('show'); document.body.style.overflow = ''; };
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
                el.style.opacity = '0';
                setTimeout(() => el.remove(), 400);
            }, 5000);
        });
    });
    </script>
    </body>
    </html>
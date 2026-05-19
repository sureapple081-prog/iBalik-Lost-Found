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

// ── Fetch user ───────────────────────────────────────────────
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

// ── POST ─────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $message = 'Invalid request. Please try again.';
        $messageType = 'danger';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'update_profile') {
            $email = trim($_POST['email'] ?? '');
            if (empty($email)) {
                $message = 'Email is required.'; $messageType = 'danger';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $message = 'Invalid email format.'; $messageType = 'danger';
            } else {
                $chk = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $chk->bind_param("si", $email, $userId); $chk->execute();
                if ($chk->get_result()->num_rows > 0) {
                    $message = 'Email is already in use.'; $messageType = 'danger';
                } else {
                    $upd = $conn->prepare("UPDATE users SET email = ? WHERE id = ?");
                    $upd->bind_param("si", $email, $userId); $upd->execute(); $upd->close();
                    $user['email'] = $email;
                    $message = 'Profile updated successfully.'; $messageType = 'success';
                }
                $chk->close();
            }

        } elseif ($action === 'change_password') {
            $current = $_POST['current_password'] ?? '';
            $new     = $_POST['new_password']     ?? '';
            $confirm = $_POST['confirm_password'] ?? '';
            if (empty($current) || empty($new) || empty($confirm)) {
                $message = 'All password fields are required.'; $messageType = 'danger';
            } elseif (!password_verify($current, $user['password'])) {
                $message = 'Current password is incorrect.'; $messageType = 'danger';
            } elseif (strlen($new) < 6) {
                $message = 'New password must be at least 6 characters.'; $messageType = 'danger';
            } elseif ($new !== $confirm) {
                $message = 'Passwords do not match.'; $messageType = 'danger';
            } else {
                $hash = password_hash($new, PASSWORD_BCRYPT);
                $upd  = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                $upd->bind_param("si", $hash, $userId); $upd->execute(); $upd->close();
                $message = 'Password changed successfully.'; $messageType = 'success';
            }
        }
    }
}

// ── Stats ────────────────────────────────────────────────────
$st = $conn->prepare(
    "SELECT
        (SELECT COUNT(*) FROM items  WHERE user_id    = ?) AS total_reports,
        (SELECT COUNT(*) FROM items  WHERE user_id    = ? AND status       = 'approved') AS approved_reports,
        (SELECT COUNT(*) FROM claims WHERE claimer_id = ?) AS total_claims,
        (SELECT COUNT(*) FROM claims WHERE claimer_id = ? AND claim_status = 'approved') AS approved_claims"
);
$st->bind_param("iiii", $userId, $userId, $userId, $userId);
$st->execute();
$stats = $st->get_result()->fetch_assoc();
$st->close();

$isAdmin = isAdmin();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile — iBaLikPH</title>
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

        /* ── STATS ── */
        .stats-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:16px; margin-bottom:28px; }
        .stat-card { background:var(--card); border:1px solid var(--border); border-radius:14px; padding:20px; text-align:center; transition:transform .2s,border-color .2s; }
        .stat-card:hover { transform:translateY(-3px); border-color:var(--accent); }
        .stat-num { font-size:32px; font-weight:800; background:linear-gradient(135deg,var(--accent),var(--accent2)); -webkit-background-clip:text; -webkit-text-fill-color:transparent; background-clip:text; line-height:1; margin-bottom:6px; }
        .stat-label { font-size:12px; color:var(--muted); font-weight:500; }

        /* ── FORM CARD ── */
        .form-card { background:var(--card); border:1px solid var(--border); border-radius:16px; overflow:hidden; margin-bottom:24px; }
        .form-card-head { padding:16px 24px; border-bottom:1px solid var(--border); background:rgba(14,165,233,.03); display:flex; align-items:center; gap:10px; }
        .form-card-title { font-size:15px; font-weight:700; color:#fff; margin:0; }
        .form-card-body { padding:24px; }

        .info-box { background:rgba(14,165,233,.06); border:1px solid rgba(14,165,233,.15); border-left:3px solid var(--accent); border-radius:10px; padding:14px 18px; margin-bottom:20px; font-size:13px; line-height:1.9; color:var(--text); }
        .info-box strong { color:#fff; }

        .form-label { font-size:12px; font-weight:700; color:var(--accent); text-transform:uppercase; letter-spacing:.5px; margin-bottom:6px; display:block; }
        .form-control { background:rgba(255,255,255,.04); border:1px solid var(--border); border-radius:10px; color:var(--text) !important; font-size:13px; padding:10px 14px; width:100%; outline:none; transition:all .2s; }
        .form-control:focus { background:rgba(255,255,255,.08); border-color:var(--accent); box-shadow:0 0 0 2px rgba(14,165,233,.2); }
        .form-control[disabled] { opacity:.6; }
        .field-hint { font-size:11px; color:var(--muted); margin-top:5px; }

        .btn-save { display:inline-flex; align-items:center; gap:8px; background:linear-gradient(135deg,var(--accent),var(--accent2)); border:none; border-radius:8px; color:#fff; font-size:13px; font-weight:700; padding:10px 22px; cursor:pointer; transition:opacity .2s,transform .1s; }
        .btn-save:hover { opacity:.9; transform:translateY(-1px); }
        .btn-danger-outline { display:inline-flex; align-items:center; gap:8px; background:transparent; border:1px solid var(--red); border-radius:8px; color:var(--red); font-size:13px; font-weight:700; padding:10px 22px; cursor:pointer; transition:all .2s; }
        .btn-danger-outline:hover { background:var(--red); color:#fff; }

        .status-badge { display:inline-flex; align-items:center; padding:4px 12px; border-radius:30px; font-size:11px; font-weight:700; text-transform:uppercase; background:linear-gradient(135deg,#10b981,#059669); color:#fff; }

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
        <a href="/pages/my_claims.php"      class="sb-link"><i class="fas fa-file-alt"></i> My Claims</a>
        <a href="/pages/profile.php"        class="sb-link active"><i class="fas fa-user"></i> My Profile</a>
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
            <span class="tb-title">My Profile</span>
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
                <h1 class="page-title"><i class="fas fa-user" style="color:var(--accent);margin-right:10px;"></i>My Profile</h1>
                <p class="page-sub">Manage your account information and password</p>
            </div>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-num"><?php echo (int)$stats['total_reports']; ?></div>
                <div class="stat-label">Reports Submitted</div>
            </div>
            <div class="stat-card">
                <div class="stat-num"><?php echo (int)$stats['approved_reports']; ?></div>
                <div class="stat-label">Approved Reports</div>
            </div>
            <div class="stat-card">
                <div class="stat-num"><?php echo (int)$stats['total_claims']; ?></div>
                <div class="stat-label">Claims Made</div>
            </div>
            <div class="stat-card">
                <div class="stat-num"><?php echo (int)$stats['approved_claims']; ?></div>
                <div class="stat-label">Approved Claims</div>
            </div>
        </div>

        <!-- Profile Info -->
        <div class="form-card">
            <div class="form-card-head">
                <i class="fas fa-id-card" style="color:var(--accent);"></i>
                <h3 class="form-card-title">Profile Information</h3>
            </div>
            <div class="form-card-body">
                <div class="info-box">
                    <strong>Username:</strong> <?php echo htmlspecialchars($user['username']); ?><br>
                    <strong>Account Type:</strong> <?php echo ucfirst($user['role']); ?><br>
                    <strong>Status:</strong> <span class="status-badge"><?php echo ucfirst($user['status']); ?></span><br>
                    <strong>Member Since:</strong> <?php echo date('F d, Y', strtotime($user['created_at'])); ?>
                </div>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="action" value="update_profile">
                    <div class="mb-3">
                        <label class="form-label"><i class="fas fa-envelope"></i> Email Address</label>
                        <input type="email" name="email" class="form-control"
                               value="<?php echo htmlspecialchars($user['email']); ?>" required>
                    </div>
                    <button type="submit" class="btn-save"><i class="fas fa-save"></i> Update Profile</button>
                </form>
            </div>
        </div>

        <!-- Change Password -->
        <div class="form-card">
            <div class="form-card-head">
                <i class="fas fa-lock" style="color:var(--accent);"></i>
                <h3 class="form-card-title">Change Password</h3>
            </div>
            <div class="form-card-body">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="action" value="change_password">
                    <div class="mb-3">
                        <label class="form-label"><i class="fas fa-key"></i> Current Password</label>
                        <input type="password" name="current_password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><i class="fas fa-lock"></i> New Password</label>
                        <input type="password" name="new_password" class="form-control" required>
                        <div class="field-hint">At least 6 characters</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><i class="fas fa-check-circle"></i> Confirm New Password</label>
                        <input type="password" name="confirm_password" class="form-control" required>
                    </div>
                    <button type="submit" class="btn-save"><i class="fas fa-sync-alt"></i> Change Password</button>
                </form>
            </div>
        </div>

        <!-- Danger Zone -->
        <div class="form-card">
            <div class="form-card-head">
                <i class="fas fa-sign-out-alt" style="color:var(--red);"></i>
                <h3 class="form-card-title" style="color:var(--red);">Sign Out</h3>
            </div>
            <div class="form-card-body">
                <p style="font-size:13px;color:var(--muted);margin-bottom:16px;">
                    You will be logged out of your account and redirected to the login page.
                </p>
                <button class="btn-danger-outline" onclick="if(confirm('Are you sure you want to sign out?')) window.location.href='/auth/logout.php'">
                    <i class="fas fa-sign-out-alt"></i> Sign Out
                </button>
            </div>
        </div>

    </main>
</div>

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
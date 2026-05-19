<?php
require_once __DIR__ . '/../auth/auth_check.php';
if (!isLoggedIn()) { header('Location: /auth/login.php'); exit; }
if (!isAdmin())    { header('Location: /pages/user_dashboard.php'); exit; }
require_once __DIR__ . '/../config/database.php';

// ══════════════════════════════════════════
//  CSRF TOKEN
// ══════════════════════════════════════════
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ══════════════════════════════════════════
//  SCHEMA MIGRATION  — run once, safely
// ══════════════════════════════════════════
// Helper: get full column definition
function getColumnDef($conn, $table, $column) {
    $r = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
    return ($r && $r->num_rows > 0) ? $r->fetch_assoc() : null;
}

// ── status column ──────────────────────────────────────────────────────
$statusDef = getColumnDef($conn, 'users', 'status');
if (!$statusDef) {
    // Column doesn't exist at all — create it
    $conn->query("ALTER TABLE users ADD COLUMN `status` ENUM('active','banned') NOT NULL DEFAULT 'active'");
} else {
    // Column exists — check if 'banned' is a valid value in the ENUM
    $typeStr = strtolower($statusDef['Type']); // e.g. enum('active','inactive')
    if (strpos($typeStr, 'banned') === false) {
        // Determine current allowed values and append 'banned'
        // Extract values between the parentheses
        preg_match("/enum\((.+)\)/i", $typeStr, $m);
        $existing = $m[1] ?? "'active'";
        // Add 'banned' if not already present
        $newEnum = $existing . ",'banned'";
        $conn->query("ALTER TABLE users MODIFY COLUMN `status` ENUM($newEnum) NOT NULL DEFAULT 'active'");
    }
    // If 'active' is also missing somehow, add it
    if (strpos($typeStr, 'active') === false) {
        $conn->query("ALTER TABLE users MODIFY COLUMN `status` ENUM('active','banned') NOT NULL DEFAULT 'active'");
    }
}

// ── role column ────────────────────────────────────────────────────────
$roleDef = getColumnDef($conn, 'users', 'role');
if (!$roleDef) {
    $conn->query("ALTER TABLE users ADD COLUMN `role` ENUM('user','admin') NOT NULL DEFAULT 'user'");
} else {
    $roleTypeStr = strtolower($roleDef['Type']);
    if (strpos($roleTypeStr, 'admin') === false || strpos($roleTypeStr, 'user') === false) {
        $conn->query("ALTER TABLE users MODIFY COLUMN `role` ENUM('user','admin') NOT NULL DEFAULT 'user'");
    }
}

// ── Re-check which columns exist after migration ───────────────────────
$hasStatusCol = (bool)getColumnDef($conn, 'users', 'status');
$hasRoleCol   = (bool)getColumnDef($conn, 'users', 'role');

// ══════════════════════════════════════════
//  FLASH MESSAGES
// ══════════════════════════════════════════
$message = ''; $messageType = '';
if (!empty($_SESSION['flash_message'])) {
    $message     = $_SESSION['flash_message'];
    $messageType = $_SESSION['flash_type'] ?? 'success';
    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
}

// ══════════════════════════════════════════
//  POST ACTIONS  (PRG — redirect after POST)
// ══════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF check
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_message'] = 'Invalid request. Please try again.';
        $_SESSION['flash_type']    = 'danger';
        header('Location: ' . $_SERVER['PHP_SELF'] . '?' . http_build_query(array_intersect_key($_GET, array_flip(['search','role','status','page']))));
        exit;
    }

    $action = $_POST['action'] ?? '';
    $userId = (int)($_POST['user_id'] ?? 0);

    if ($userId === (int)$_SESSION['user_id']) {
        $_SESSION['flash_message'] = 'You cannot modify your own account.';
        $_SESSION['flash_type']    = 'danger';
    } elseif ($userId > 0) {
        try {
            if ($action === 'ban') {
                if (!$hasStatusCol) throw new Exception("Column 'status' missing — schema migration may have failed.");
                // Use a direct column value check before updating
                $stmt = $conn->prepare("UPDATE users SET `status` = 'banned' WHERE id = ?");
                $stmt->bind_param("i", $userId);
                $stmt->execute();
                if ($stmt->affected_rows === 0) {
                    // Row exists but value didn't change (already banned) — that's fine
                }
                $_SESSION['flash_message'] = 'User has been banned successfully.';
                $_SESSION['flash_type']    = 'danger';

            } elseif ($action === 'activate') {
                if (!$hasStatusCol) throw new Exception("Column 'status' missing — schema migration may have failed.");
                $stmt = $conn->prepare("UPDATE users SET `status` = 'active' WHERE id = ?");
                $stmt->bind_param("i", $userId);
                $stmt->execute();
                $_SESSION['flash_message'] = 'User has been activated successfully.';
                $_SESSION['flash_type']    = 'success';

            } elseif ($action === 'make_admin') {
                if (!$hasRoleCol) throw new Exception("Column 'role' missing — schema migration may have failed.");
                $stmt = $conn->prepare("UPDATE users SET `role` = 'admin' WHERE id = ?");
                $stmt->bind_param("i", $userId);
                $stmt->execute();
                $_SESSION['flash_message'] = 'User has been promoted to admin.';
                $_SESSION['flash_type']    = 'success';

            } elseif ($action === 'remove_admin') {
                if (!$hasRoleCol) throw new Exception("Column 'role' missing — schema migration may have failed.");
                $stmt = $conn->prepare("UPDATE users SET `role` = 'user' WHERE id = ?");
                $stmt->bind_param("i", $userId);
                $stmt->execute();
                $_SESSION['flash_message'] = 'Admin role removed from user.';
                $_SESSION['flash_type']    = 'warning';

            } elseif ($action === 'delete') {
                // Delete related records safely
                $conn->query("DELETE FROM items WHERE user_id = $userId");
                // Try all possible FK column names in claims
                foreach (['user_id','claimer_id','claimant_id','submitted_by'] as $col) {
                    $chk = $conn->query("SHOW COLUMNS FROM claims LIKE '$col'");
                    if ($chk && $chk->num_rows > 0) {
                        $conn->query("DELETE FROM claims WHERE `$col` = $userId");
                        break;
                    }
                }
                $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
                $stmt->bind_param("i", $userId);
                $stmt->execute();
                $_SESSION['flash_message'] = 'User and all their data have been permanently deleted.';
                $_SESSION['flash_type']    = 'success';
            }
        } catch (Exception $e) {
            error_log("manage_users action error: " . $e->getMessage());
            $_SESSION['flash_message'] = 'Database error: ' . $e->getMessage();
            $_SESSION['flash_type']    = 'danger';
        }
    }

    // PRG redirect — preserve current filters
    $qs = http_build_query(array_filter([
        'search' => $_GET['search'] ?? '',
        'role'   => $_GET['role']   ?? '',
        'status' => $_GET['status'] ?? '',
        'page'   => $_GET['page']   ?? '',
    ]));
    header('Location: ' . $_SERVER['PHP_SELF'] . ($qs ? '?' . $qs : ''));
    exit;
}

// ══════════════════════════════════════════
//  FILTERS & PAGINATION
// ══════════════════════════════════════════
$search  = trim($_GET['search'] ?? '');
$roleF   = $_GET['role']   ?? 'all';
$statusF = $_GET['status'] ?? 'all';
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;
$offset  = ($page - 1) * $perPage;

$where = []; $params = []; $types = '';
if ($roleF   !== 'all' && $hasRoleCol)   { $where[] = "u.role = ?";   $params[] = $roleF;   $types .= 's'; }
if ($statusF !== 'all' && $hasStatusCol) { $where[] = "u.status = ?"; $params[] = $statusF; $types .= 's'; }
if ($search !== '') {
    $where[] = "(u.username LIKE ? OR u.email LIKE ?)";
    $s = "%$search%"; $params[] = $s; $params[] = $s; $types .= 'ss';
}
$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// ── Detect FK column names dynamically ────────────────────────────────
$claimsUserCol = null;
$colCheck = $conn->query("SHOW COLUMNS FROM claims");
if ($colCheck) {
    while ($col = $colCheck->fetch_assoc()) {
        if (in_array($col['Field'], ['user_id','claimer_id','claimant_id','submitted_by'])) {
            $claimsUserCol = $col['Field']; break;
        }
    }
}
$claimSubquery = $claimsUserCol
    ? "(SELECT COUNT(*) FROM claims cl WHERE cl.`$claimsUserCol` = u.id)"
    : "0";

$itemsUserCol = 'user_id';
$itemColCheck = $conn->query("SHOW COLUMNS FROM items");
if ($itemColCheck) {
    while ($col = $itemColCheck->fetch_assoc()) {
        if (in_array($col['Field'], ['user_id','owner_id','reported_by','submitted_by'])) {
            $itemsUserCol = $col['Field']; break;
        }
    }
}
$itemSubquery = "(SELECT COUNT(*) FROM items it WHERE it.`$itemsUserCol` = u.id)";

// ══════════════════════════════════════════
//  DATA QUERIES
// ══════════════════════════════════════════
$users = []; $total = 0;

try {
    // Count
    $csql = "SELECT COUNT(*) as c FROM users u $whereSQL";
    if ($params) {
        $cs = $conn->prepare($csql);
        $cs->bind_param($types, ...$params);
        $cs->execute();
        $total = (int)($cs->get_result()->fetch_assoc()['c'] ?? 0);
    } else {
        $total = (int)($conn->query($csql)->fetch_assoc()['c'] ?? 0);
    }

    $statusSelect = $hasStatusCol ? "u.status"          : "'active' AS status";
    $roleSelect   = $hasRoleCol   ? "u.role"             : "'user'   AS role";

    $mainSQL = "
        SELECT u.id, u.username, u.email, u.created_at,
               $statusSelect,
               $roleSelect,
               $itemSubquery  AS item_count,
               $claimSubquery AS claim_count
        FROM users u
        $whereSQL
        ORDER BY u.created_at DESC
        LIMIT ? OFFSET ?
    ";

    $allParams = array_merge($params, [$perPage, $offset]);
    $allTypes  = $types . 'ii';

    $stmt = $conn->prepare($mainSQL);
    $stmt->bind_param($allTypes, ...$allParams);
    $stmt->execute();
    $users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

} catch (Exception $e) {
    error_log("manage_users query error: " . $e->getMessage());
    $message = 'Error loading users: ' . $e->getMessage();
    $messageType = 'danger';
}

// Stats
$totalUsers  = (int)($conn->query("SELECT COUNT(*) AS c FROM users")->fetch_assoc()['c'] ?? 0);
$totalAdmins = $hasRoleCol
    ? (int)($conn->query("SELECT COUNT(*) AS c FROM users WHERE `role` = 'admin'")->fetch_assoc()['c'] ?? 0)
    : 0;
$totalBanned = $hasStatusCol
    ? (int)($conn->query("SELECT COUNT(*) AS c FROM users WHERE `status` = 'banned'")->fetch_assoc()['c'] ?? 0)
    : 0;
$newToday    = (int)($conn->query("SELECT COUNT(*) AS c FROM users WHERE DATE(created_at) = CURDATE()")->fetch_assoc()['c'] ?? 0);

$totalPages = $total > 0 ? (int)ceil($total / $perPage) : 1;

// ══════════════════════════════════════════
//  HELPERS
// ══════════════════════════════════════════
function uAgo($dt) {
    if (!$dt) return 'Unknown';
    $d = time() - strtotime($dt);
    if ($d < 60)     return 'Just now';
    if ($d < 3600)   return round($d / 60)    . ' min ago';
    if ($d < 86400)  return round($d / 3600)  . ' hrs ago';
    if ($d < 604800) return round($d / 86400) . ' days ago';
    return date('M d, Y', strtotime($dt));
}

function avatarColor($username) {
    $colors = ['#0ea5e9','#14b8a6','#8b5cf6','#f59e0b','#ec4899','#10b981','#ef4444','#3b82f6'];
    return $colors[ord($username[0]) % count($colors)];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users — iBaLikPH Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
        :root {
            --bg: #0f172a; --bg2: #1a2847; --card: #1e293b;
            --accent: #0ea5e9; --accent2: #14b8a6;
            --text: #cbd5e1; --muted: #94a3b8; --border: #334155; --hover: #253555;
            --green: #10b981; --red: #ef4444; --yellow: #f59e0b;
            --sidebar-w: 260px; --header-h: 64px;
        }
        body { background: var(--bg); color: var(--text); font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; overflow-x: hidden; }

        /* ── Sidebar ── */
        .admin-sidebar { position: fixed; inset: 0 auto 0 0; width: var(--sidebar-w); background: linear-gradient(180deg, #080e1f, #0f1e3a); border-right: 1px solid var(--border); z-index: 1100; display: flex; flex-direction: column; overflow: hidden; transition: transform .3s; }
        @media(max-width:991px) { .admin-sidebar { transform: translateX(-100%); } .admin-sidebar.open { transform: translateX(0); } }
        .sb-logo { display: flex; align-items: center; gap: 10px; padding: 18px 20px 16px; border-bottom: 1px solid var(--border); flex-shrink: 0; }
        .sb-logo-icon { width: 36px; height: 36px; border-radius: 8px; background: linear-gradient(135deg, var(--accent), var(--accent2)); display: flex; align-items: center; justify-content: center; color: #fff; font-size: 16px; flex-shrink: 0; }
        .sb-logo-name { font-size: 17px; font-weight: 700; background: linear-gradient(135deg, var(--accent), var(--accent2)); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; }
        .sb-logo-tag { margin-left: auto; background: rgba(14,165,233,.15); color: var(--accent); font-size: 9px; font-weight: 700; letter-spacing: 1px; padding: 3px 7px; border-radius: 4px; border: 1px solid rgba(14,165,233,.3); }
        .sb-close { display: none; position: absolute; top: 14px; right: 14px; background: none; border: none; color: var(--muted); font-size: 18px; cursor: pointer; padding: 4px 8px; border-radius: 6px; }
        @media(max-width:991px) { .sb-close { display: block; } }
        .sb-user { display: flex; align-items: center; gap: 10px; padding: 14px 20px; border-bottom: 1px solid var(--border); flex-shrink: 0; }
        .sb-avatar { width: 38px; height: 38px; border-radius: 50%; background: linear-gradient(135deg, var(--accent), var(--accent2)); display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 700; font-size: 15px; flex-shrink: 0; }
        .sb-uname { font-size: 13px; font-weight: 600; color: #fff; } .sb-urole { font-size: 10px; color: var(--accent); font-weight: 600; }
        .sb-nav { flex: 1; overflow-y: auto; padding: 10px 0; } .sb-nav::-webkit-scrollbar { width: 4px; } .sb-nav::-webkit-scrollbar-thumb { background: var(--border); border-radius: 2px; }
        .sb-section { padding: 10px 20px 4px; font-size: 10px; font-weight: 700; letter-spacing: 1.2px; text-transform: uppercase; color: var(--muted); }
        .sb-link { display: flex; align-items: center; gap: 10px; padding: 10px 20px; color: var(--text); text-decoration: none; font-size: 13.5px; font-weight: 500; border-left: 3px solid transparent; transition: all .15s; }
        .sb-link i { width: 18px; text-align: center; font-size: 14px; color: var(--accent); flex-shrink: 0; }
        .sb-link:hover, .sb-link.active { background: rgba(14,165,233,.1); color: var(--accent); border-left-color: var(--accent); }
        .sb-divider { height: 1px; background: var(--border); margin: 8px 0; }
        .sb-footer { flex-shrink: 0; border-top: 1px solid var(--border); padding: 8px 0; }
        .sb-link.logout { color: #f87171; } .sb-link.logout i { color: #f87171; } .sb-link.logout:hover { background: rgba(239,68,68,.1); color: #f87171; border-left-color: #f87171; }
        .sb-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.55); z-index: 1099; } .sb-overlay.show { display: block; }

        /* ── Main layout ── */
        .main-wrap { margin-left: var(--sidebar-w); min-height: 100vh; display: flex; flex-direction: column; }
        @media(max-width:991px) { .main-wrap { margin-left: 0; } }
        .top-bar { height: var(--header-h); background: var(--bg2); border-bottom: 1px solid var(--border); position: sticky; top: 0; z-index: 900; display: flex; align-items: center; justify-content: space-between; padding: 35px; gap: 16px; }
        .tb-left { display: flex; align-items: center; gap: 12px; }
        .ham-btn { display: none; background: none; border: 1px solid var(--border); color: var(--text); padding: 6px 10px; border-radius: 6px; cursor: pointer; font-size: 16px; }
        @media(max-width:991px) { .ham-btn { display: flex; align-items: center; } }
        .tb-title { font-size: 17px; font-weight: 600; color: #fff; }

        /* ── Profile dropdown ── */
        .prof-wrap { position: relative; }
        .prof-btn { display: flex; align-items: center; gap: 10px; background: none; border: 1px solid var(--border); border-radius: 8px; padding: 6px 12px 6px 6px; cursor: pointer; color: var(--text); }
        .prof-av { width: 32px; height: 32px; border-radius: 50%; background: linear-gradient(135deg, var(--accent), var(--accent2)); display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 700; font-size: 13px; }
        .prof-name { font-size: 13px; font-weight: 600; color: #fff; } .prof-role { font-size: 10px; color: var(--accent); font-weight: 600; } .prof-caret { font-size: 11px; color: var(--muted); margin-left: 4px; }
        .prof-dd { position: absolute; top: calc(100% + 8px); right: 0; background: var(--card); border: 1px solid var(--border); border-radius: 10px; min-width: 210px; box-shadow: 0 10px 30px rgba(0,0,0,.3); z-index: 2000; overflow: hidden; opacity: 0; visibility: hidden; transform: translateY(-6px); transition: all .2s; }
        .prof-dd.open { opacity: 1; visibility: visible; transform: translateY(0); }
        .pdd-head { padding: 14px 16px 12px; border-bottom: 1px solid var(--border); } .pdd-uname { font-size: 13px; font-weight: 700; color: #fff; } .pdd-sub { font-size: 11px; color: var(--muted); }
        .pdd-item { display: flex; align-items: center; gap: 10px; padding: 10px 16px; color: var(--text); text-decoration: none; font-size: 13px; font-weight: 500; transition: all .2s; border: none; background: none; width: 100%; text-align: left; cursor: pointer; }
        .pdd-item:hover { background: var(--hover); color: var(--accent); } .pdd-item i { width: 16px; text-align: center; color: var(--accent); } .pdd-div { height: 1px; background: var(--border); }
        .pdd-item.logout { color: #f87171; } .pdd-item.logout i { color: #f87171; } .pdd-item.logout:hover { background: rgba(239,68,68,.08); }

        /* ── Content ── */
        .content { flex: 1; padding: 28px; } @media(max-width:768px) { .content { padding: 16px; } }
        .page-header { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 24px; }
        .page-title { font-size: 22px; font-weight: 700; color: #fff; margin: 0; } .page-sub { font-size: 13px; color: var(--muted); margin-top: 4px; }

        /* ── Alerts ── */
        .alert-bar { display: flex; align-items: center; gap: 10px; padding: 13px 18px; border-radius: 8px; margin-bottom: 20px; font-size: 14px; font-weight: 500; animation: fadeDown .3s ease; }
        @keyframes fadeDown { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
        .alert-bar.success { background: rgba(16,185,129,.15); border: 1px solid rgba(16,185,129,.4); color: var(--green); }
        .alert-bar.danger  { background: rgba(239,68,68,.15);  border: 1px solid rgba(239,68,68,.4);  color: var(--red); }
        .alert-bar.warning { background: rgba(245,158,11,.15); border: 1px solid rgba(245,158,11,.4); color: var(--yellow); }

        /* ── Stats row ── */
        .stats-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 14px; margin-bottom: 22px; }
        .stat-card { background: var(--card); border: 1px solid var(--border); border-radius: 10px; padding: 16px 18px; }
        .stat-num { font-size: 26px; font-weight: 700; color: #fff; }
        .stat-label { font-size: 11px; color: var(--muted); text-transform: uppercase; letter-spacing: .6px; margin-top: 2px; }
        .stat-icon { font-size: 20px; margin-bottom: 8px; }

        /* ── Filters ── */
        .filters { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px; }
        .filter-input { background: var(--card); border: 1px solid var(--border); border-radius: 8px; color: var(--text); font-size: 13px; padding: 9px 14px; flex: 1; min-width: 200px; outline: none; transition: border-color .2s; }
        .filter-input:focus { border-color: var(--accent); }
        .filter-input::placeholder { color: var(--muted); }
        .filter-select { background: var(--card); border: 1px solid var(--border); border-radius: 8px; color: var(--text); font-size: 13px; padding: 9px 14px; outline: none; cursor: pointer; }
        .filter-btn { background: var(--accent); border: none; border-radius: 8px; color: #fff; font-size: 13px; font-weight: 600; padding: 9px 18px; cursor: pointer; display: flex; align-items: center; gap: 6px; text-decoration: none; }
        .filter-btn:hover { opacity: .85; }
        .filter-btn.reset { background: var(--card); border: 1px solid var(--border); color: var(--muted); }
        .filter-btn.reset:hover { border-color: var(--accent); color: var(--accent); }

        /* ── Table card ── */
        .card2 { background: var(--card); border: 1px solid var(--border); border-radius: 12px; overflow: hidden; }
        .card2-head { padding: 16px 20px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; }
        .card2-title { font-size: 15px; font-weight: 600; color: #fff; margin: 0; }

        /* ── Schema notice banner ── */
        .schema-notice { display: flex; align-items: center; gap: 10px; padding: 11px 16px; background: rgba(14,165,233,.08); border: 1px solid rgba(14,165,233,.25); border-radius: 8px; margin-bottom: 18px; font-size: 13px; color: var(--accent); }
        .schema-notice code { background: rgba(14,165,233,.15); padding: 2px 6px; border-radius: 4px; font-size: 12px; }

        .ct { width: 100%; border-collapse: collapse; font-size: 13px; }
        .ct thead tr { background: rgba(14,165,233,.06); }
        .ct th { padding: 11px 14px; text-align: left; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .6px; color: var(--muted); border-bottom: 1px solid var(--border); white-space: nowrap; }
        .ct td { padding: 13px 14px; border-bottom: 1px solid rgba(51,65,85,.6); vertical-align: middle; }
        .ct tbody tr:last-child td { border-bottom: none; }
        .ct tbody tr:hover { background: rgba(14,165,233,.04); }
        .cn { font-weight: 600; color: #fff; font-size: 13px; }
        .cs { font-size: 11px; color: var(--muted); margin-top: 2px; }

        /* ── Badges ── */
        .bdg { display: inline-flex; align-items: center; padding: 3px 10px; border-radius: 5px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; }
        .bdg-active  { background: rgba(16,185,129,.18);  color: #34d399; }
        .bdg-banned  { background: rgba(239,68,68,.18);   color: #f87171; }
        .bdg-admin   { background: rgba(14,165,233,.18);  color: #38bdf8; }
        .bdg-user    { background: rgba(148,163,184,.12); color: var(--muted); }

        /* ── User avatar ── */
        .u-av { width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 700; font-size: 14px; flex-shrink: 0; }

        /* ── Action buttons ── */
        .ba { display: inline-flex; align-items: center; gap: 4px; padding: 5px 10px; border-radius: 5px; font-size: 11px; font-weight: 600; cursor: pointer; border: 1px solid; background: transparent; transition: all .15s; white-space: nowrap; }
        .ba-danger  { border-color: var(--red);    color: var(--red);    } .ba-danger:hover  { background: var(--red);    color: #fff; }
        .ba-success { border-color: var(--green);  color: var(--green);  } .ba-success:hover { background: var(--green);  color: #fff; }
        .ba-warn    { border-color: var(--yellow); color: var(--yellow); } .ba-warn:hover    { background: var(--yellow); color: #1a1a1a; }
        .ba-accent  { border-color: var(--accent); color: var(--accent); } .ba-accent:hover  { background: var(--accent); color: #fff; }
        .ag { display: flex; gap: 5px; flex-wrap: wrap; }

        /* ── Empty / Pagination ── */
        .empty { text-align: center; padding: 56px 20px; color: var(--muted); } .empty i { font-size: 44px; color: var(--border); margin-bottom: 14px; display: block; } .empty p { font-size: 14px; }
        .pag { display: flex; gap: 6px; justify-content: center; padding: 20px; flex-wrap: wrap; }
        .pag a, .pag span { display: inline-flex; align-items: center; justify-content: center; width: 34px; height: 34px; border-radius: 6px; font-size: 13px; font-weight: 600; text-decoration: none; border: 1px solid var(--border); color: var(--muted); transition: all .2s; }
        .pag a:hover { border-color: var(--accent); color: var(--accent); } .pag span.cur { background: var(--accent); border-color: var(--accent); color: #fff; }

        /* ── Confirm modal ── */
        .modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.65); z-index: 3000; align-items: center; justify-content: center; }
        .modal-overlay.show { display: flex; }
        .modal-box { background: var(--card); border: 1px solid var(--border); border-radius: 14px; padding: 28px 30px; max-width: 420px; width: 90%; box-shadow: 0 20px 60px rgba(0,0,0,.5); animation: modalPop .2s ease; }
        @keyframes modalPop { from { opacity: 0; transform: scale(.95); } to { opacity: 1; transform: scale(1); } }
        .modal-icon { width: 52px; height: 52px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 22px; margin: 0 auto 16px; }
        .modal-icon.danger  { background: rgba(239,68,68,.15);  color: var(--red); }
        .modal-icon.warning { background: rgba(245,158,11,.15); color: var(--yellow); }
        .modal-icon.success { background: rgba(14,165,233,.15); color: var(--accent); }
        .modal-title2 { font-size: 17px; font-weight: 700; color: #fff; text-align: center; margin-bottom: 8px; }
        .modal-msg { font-size: 13px; color: var(--muted); text-align: center; margin-bottom: 24px; line-height: 1.6; }
        .modal-actions { display: flex; gap: 10px; }
        .modal-btn { flex: 1; padding: 11px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; border: none; transition: opacity .2s; }
        .modal-btn:hover { opacity: .85; }
        .modal-btn.cancel { background: var(--border); color: var(--text); }
        .modal-btn.confirm-danger  { background: var(--red);    color: #fff; }
        .modal-btn.confirm-warning { background: var(--yellow); color: #1a1a1a; }
        .modal-btn.confirm-success { background: var(--accent); color: #fff; }
    </style>
</head>
<body>

<!-- ══ CONFIRM MODAL ══ -->
<div class="modal-overlay" id="confirmModal">
    <div class="modal-box">
        <div class="modal-icon" id="modalIcon"><i class="fas fa-question-circle"></i></div>
        <div class="modal-title2" id="modalTitle">Confirm Action</div>
        <div class="modal-msg"   id="modalMsg">Are you sure?</div>
        <div class="modal-actions">
            <button class="modal-btn cancel" onclick="closeModal()">Cancel</button>
            <form method="POST" id="modalForm" style="flex:1;display:flex;">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="user_id" id="modalUserId">
                <input type="hidden" name="action"  id="modalAction">
                <button type="submit" class="modal-btn" id="modalConfirmBtn" style="flex:1;">Confirm</button>
            </form>
        </div>
    </div>
</div>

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
        <a href="/pages/found_items.php"        class="sb-link"><i class="fas fa-check-circle"></i> Found Items</a>
        <a href="/pages/lost_items.php"         class="sb-link"><i class="fas fa-exclamation-circle"></i> Lost Items</a>
        <a href="/pages/manage_claims.php"      class="sb-link"><i class="fas fa-handshake"></i> Claims</a>
        <a href="/pages/manage_users.php"       class="sb-link active"><i class="fas fa-users"></i> Users</a>
        <a href="/pages/manage_categories.php"  class="sb-link"><i class="fas fa-tags"></i> Categories</a>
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
        <div class="alert-bar <?php echo htmlspecialchars($messageType); ?>">
            <i class="fas fa-<?php echo $messageType === 'success' ? 'check-circle' : ($messageType === 'danger' ? 'times-circle' : 'exclamation-circle'); ?>"></i>
            <?php echo htmlspecialchars($message); ?>
        </div>
        <?php endif; ?>

        <div class="page-header">
            <div>
                <h1 class="page-title"><i class="fas fa-users" style="color:var(--accent);margin-right:10px;"></i>Manage Users</h1>
                <p class="page-sub">View, manage roles, and moderate all registered accounts</p>
            </div>
        </div>

        <!-- Stats -->
        <div class="stats-row">
            <div class="stat-card">
                <div class="stat-icon" style="color:var(--accent)"><i class="fas fa-users"></i></div>
                <div class="stat-num"><?php echo $totalUsers; ?></div>
                <div class="stat-label">Total Users</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="color:#8b5cf6"><i class="fas fa-user-shield"></i></div>
                <div class="stat-num"><?php echo $totalAdmins; ?></div>
                <div class="stat-label">Admins</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="color:var(--red)"><i class="fas fa-ban"></i></div>
                <div class="stat-num"><?php echo $totalBanned; ?></div>
                <div class="stat-label">Banned</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="color:var(--green)"><i class="fas fa-user-plus"></i></div>
                <div class="stat-num"><?php echo $newToday; ?></div>
                <div class="stat-label">New Today</div>
            </div>
        </div>

        <!-- Filters -->
        <form method="GET" class="filters">
            <input type="text" name="search" class="filter-input"
                   placeholder="Search by username or email…"
                   value="<?php echo htmlspecialchars($search); ?>">
            <select name="role" class="filter-select">
                <option value="all"   <?php echo $roleF === 'all'   ? 'selected' : ''; ?>>All Roles</option>
                <option value="admin" <?php echo $roleF === 'admin'  ? 'selected' : ''; ?>>Admin</option>
                <option value="user"  <?php echo $roleF === 'user'   ? 'selected' : ''; ?>>User</option>
            </select>
            <select name="status" class="filter-select">
                <option value="all"    <?php echo $statusF === 'all'    ? 'selected' : ''; ?>>All Status</option>
                <option value="active" <?php echo $statusF === 'active' ? 'selected' : ''; ?>>Active</option>
                <option value="banned" <?php echo $statusF === 'banned' ? 'selected' : ''; ?>>Banned</option>
            </select>
            <button type="submit" class="filter-btn"><i class="fas fa-search"></i> Search</button>
            <?php if ($search || $roleF !== 'all' || $statusF !== 'all'): ?>
            <a href="/pages/manage_users.php" class="filter-btn reset"><i class="fas fa-times"></i> Reset</a>
            <?php endif; ?>
        </form>

        <!-- Users table -->
        <div class="card2">
            <div class="card2-head">
                <h3 class="card2-title">
                    All Users
                    <span style="font-weight:400;color:var(--muted);font-size:13px;">
                        (<?php echo $total; ?> <?php echo $total === 1 ? 'user' : 'users'; ?><?php echo $search ? ' found' : ' total'; ?>)
                    </span>
                </h3>
            </div>

            <?php if (!empty($users)): ?>
            <div style="overflow-x:auto;">
                <table class="ct">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Items</th>
                            <th>Claims</th>
                            <th>Joined</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($users as $u):
                        $isSelf  = ((int)$u['id'] === (int)$_SESSION['user_id']);
                        $status  = $u['status'] ?? 'active';
                        $role    = $u['role']   ?? 'user';
                        $initial = strtoupper(substr($u['username'], 0, 1));
                        $avColor = avatarColor($u['username']);
                    ?>
                    <tr>
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <div class="u-av" style="background:<?php echo $avColor; ?>;"><?php echo $initial; ?></div>
                                <div>
                                    <div class="cn">
                                        <?php echo htmlspecialchars($u['username']); ?>
                                        <?php if ($isSelf): ?>
                                        <span style="font-size:10px;color:var(--accent);font-weight:400;">(you)</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="cs">ID #<?php echo $u['id']; ?></div>
                                </div>
                            </div>
                        </td>
                        <td style="color:var(--muted);font-size:12px;"><?php echo htmlspecialchars($u['email']); ?></td>
                        <td><span class="bdg bdg-<?php echo htmlspecialchars($role); ?>"><?php echo ucfirst($role); ?></span></td>
                        <td><span class="bdg bdg-<?php echo htmlspecialchars($status); ?>"><?php echo ucfirst($status); ?></span></td>
                        <td><span style="font-weight:600;color:var(--accent);"><?php echo (int)($u['item_count'] ?? 0); ?></span></td>
                        <td><span style="font-weight:600;color:var(--accent2);"><?php echo (int)($u['claim_count'] ?? 0); ?></span></td>
                        <td style="white-space:nowrap;font-size:12px;color:var(--muted);"><?php echo uAgo($u['created_at'] ?? ''); ?></td>
                        <td>
                            <?php if (!$isSelf): ?>
                            <div class="ag">
                                <?php if ($status === 'active'): ?>
                                <button type="button" class="ba ba-danger"
                                    onclick="openModal('ban',<?php echo $u['id']; ?>,'<?php echo addslashes(htmlspecialchars($u['username'])); ?>')">
                                    <i class="fas fa-ban"></i> Ban
                                </button>
                                <?php else: ?>
                                <button type="button" class="ba ba-success"
                                    onclick="openModal('activate',<?php echo $u['id']; ?>,'<?php echo addslashes(htmlspecialchars($u['username'])); ?>')">
                                    <i class="fas fa-check"></i> Activate
                                </button>
                                <?php endif; ?>

                                <?php if ($role === 'user'): ?>
                                <button type="button" class="ba ba-accent"
                                    onclick="openModal('make_admin',<?php echo $u['id']; ?>,'<?php echo addslashes(htmlspecialchars($u['username'])); ?>')">
                                    <i class="fas fa-user-shield"></i> Admin
                                </button>
                                <?php else: ?>
                                <button type="button" class="ba ba-warn"
                                    onclick="openModal('remove_admin',<?php echo $u['id']; ?>,'<?php echo addslashes(htmlspecialchars($u['username'])); ?>')">
                                    <i class="fas fa-user-minus"></i> Remove
                                </button>
                                <?php endif; ?>

                                <button type="button" class="ba ba-danger"
                                    onclick="openModal('delete',<?php echo $u['id']; ?>,'<?php echo addslashes(htmlspecialchars($u['username'])); ?>')">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                            <?php else: ?>
                            <span style="font-size:11px;color:var(--muted);">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
            <div class="pag">
                <?php for ($p = 1; $p <= $totalPages; $p++):
                    $q = http_build_query(['search' => $search, 'role' => $roleF, 'status' => $statusF, 'page' => $p]);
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
                <i class="fas fa-users"></i>
                <p>No users found<?php echo $search ? ' matching "' . htmlspecialchars($search) . '"' : ''; ?></p>
                <?php if ($search || $roleF !== 'all' || $statusF !== 'all'): ?>
                <a href="/pages/manage_users.php" style="color:var(--accent);font-size:13px;text-decoration:none;margin-top:8px;display:inline-block;">Clear filters</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// ── Sidebar ──
const sidebar = document.getElementById('adminSidebar');
const overlay = document.getElementById('sbOverlay');
const openSb  = () => { sidebar.classList.add('open'); overlay.classList.add('show'); document.body.style.overflow = 'hidden'; };
const closeSb = () => { sidebar.classList.remove('open'); overlay.classList.remove('show'); document.body.style.overflow = ''; };
document.getElementById('hamBtn')?.addEventListener('click', openSb);
document.getElementById('sbClose')?.addEventListener('click', closeSb);
overlay?.addEventListener('click', closeSb);
document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeSb(); closeModal(); } });

// ── Profile dropdown ──
const profBtn = document.getElementById('profBtn');
const profDd  = document.getElementById('profDd');
profBtn?.addEventListener('click', e => { e.stopPropagation(); profDd.classList.toggle('open'); });
document.addEventListener('click', () => profDd?.classList.remove('open'));

// ── Auto-dismiss alerts ──
document.querySelectorAll('.alert-bar').forEach(el => {
    setTimeout(() => {
        el.style.transition = 'opacity .5s';
        el.style.opacity = '0';
        setTimeout(() => el.remove(), 500);
    }, 5000);
});

// ── Confirm modal ──
const modalConfigs = {
    ban: {
        icon: 'danger', iconClass: 'fas fa-ban',
        title: 'Ban User',
        msg: n => `Are you sure you want to ban <strong>${n}</strong>? They will no longer be able to log in.`,
        btnClass: 'confirm-danger', btnText: 'Yes, Ban User'
    },
    activate: {
        icon: 'success', iconClass: 'fas fa-check-circle',
        title: 'Activate User',
        msg: n => `Restore access for <strong>${n}</strong>? They will be able to log in again.`,
        btnClass: 'confirm-success', btnText: 'Yes, Activate'
    },
    make_admin: {
        icon: 'success', iconClass: 'fas fa-user-shield',
        title: 'Promote to Admin',
        msg: n => `Give <strong>${n}</strong> full admin privileges?`,
        btnClass: 'confirm-success', btnText: 'Yes, Make Admin'
    },
    remove_admin: {
        icon: 'warning', iconClass: 'fas fa-user-minus',
        title: 'Remove Admin Role',
        msg: n => `Remove admin privileges from <strong>${n}</strong>?`,
        btnClass: 'confirm-warning', btnText: 'Yes, Demote'
    },
    delete: {
        icon: 'danger', iconClass: 'fas fa-trash',
        title: 'Delete User',
        msg: n => `Permanently delete <strong>${n}</strong> and all their data? <br><em style="font-size:11px;color:#f87171;">This cannot be undone.</em>`,
        btnClass: 'confirm-danger', btnText: 'Yes, Delete Permanently'
    }
};

function openModal(action, userId, username) {
    const cfg = modalConfigs[action];
    if (!cfg) return;
    document.getElementById('modalIcon').className    = `modal-icon ${cfg.icon}`;
    document.getElementById('modalIcon').innerHTML    = `<i class="${cfg.iconClass}"></i>`;
    document.getElementById('modalTitle').textContent = cfg.title;
    document.getElementById('modalMsg').innerHTML     = cfg.msg(username);
    document.getElementById('modalUserId').value      = userId;
    document.getElementById('modalAction').value      = action;
    const btn = document.getElementById('modalConfirmBtn');
    btn.className   = `modal-btn ${cfg.btnClass}`;
    btn.textContent = cfg.btnText;
    document.getElementById('confirmModal').classList.add('show');
}

function closeModal() {
    document.getElementById('confirmModal').classList.remove('show');
}

document.getElementById('confirmModal')?.addEventListener('click', function(e) {
    if (e.target === this) closeModal();
});
</script>
</body>
</html>
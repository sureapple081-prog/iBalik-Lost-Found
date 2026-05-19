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

// Flash message from redirect
if (!empty($_SESSION['flash_message'])) {
    $message     = $_SESSION['flash_message'];
    $messageType = $_SESSION['flash_type'] ?? 'success';
    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
}

// ══════════════════════════════════════════
//  HELPERS  (defined early — used in queries below)
// ══════════════════════════════════════════
function timeAgo($dt) {
    $d = time() - strtotime($dt);
    if ($d < 60)     return "Just now";
    if ($d < 3600)   return round($d / 60)    . "m ago";
    if ($d < 86400)  return round($d / 3600)  . "h ago";
    if ($d < 604800) return round($d / 86400) . "d ago";
    return date('M d, Y', strtotime($dt));
}

function statusBadgeClass($s) {
    return [
        'pending'  => 'bdg-warning',
        'active'   => 'bdg-info',
        'resolved' => 'bdg-success',
        'rejected' => 'bdg-danger',
        'claimed'  => 'bdg-success',
        'found'    => 'bdg-info',
        'lost'     => 'bdg-danger',
    ][strtolower($s)] ?? 'bdg-secondary';
}

function feedIcon($type, $itemType = '') {
    if ($type === 'claim')      return ['fas fa-handshake',          '#f59e0b'];
    if ($itemType === 'found')  return ['fas fa-check-circle',       '#10b981'];
    return                             ['fas fa-exclamation-circle', '#ef4444'];
}

function safeImg($path) {
    return !empty($path) ? htmlspecialchars($path) : '';
}

// FIX: modalId kept as a helper; feed_type prefix prevents ID collisions
// between items and claims that share the same numeric ref_id.
function modalId($feedType, $refId, $idx) {
    return 'modal_' . $feedType . '_' . (int)$refId . '_' . (int)$idx;
}

// ══════════════════════════════════════════
//  POST ACTIONS  (PRG pattern)
// ══════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF check
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_message'] = 'Invalid request. Please try again.';
        $_SESSION['flash_type']    = 'danger';
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }

    $action  = $_POST['action']   ?? '';
    $claimId = intval($_POST['claim_id'] ?? 0);
    $itemId  = intval($_POST['item_id']  ?? 0);

    try {

        // ── APPROVE CLAIM ──────────────────────────────────────────────
        if ($action === 'approve_claim' && $claimId) {

            $stmt = $conn->prepare("SELECT item_id, claimer_id FROM claims WHERE id = ?");
            $stmt->bind_param("i", $claimId);
            $stmt->execute();
            $claim = $stmt->get_result()->fetch_assoc();

            if ($claim) {
                // Mark this claim resolved, reject all other claims on the same item
                $stmt2 = $conn->prepare(
                    "UPDATE claims
                     SET claim_status = CASE WHEN id = ? THEN 'resolved' ELSE 'rejected' END,
                         updated_at = NOW()
                     WHERE item_id = ?"
                );
                $stmt2->bind_param("ii", $claimId, $claim['item_id']);
                $stmt2->execute();

                // Mark the item as claimed
                $upd = $conn->prepare("UPDATE items SET status = 'claimed', updated_at = NOW() WHERE id = ?");
                $upd->bind_param("i", $claim['item_id']);
                $upd->execute();

                if (function_exists('sendNotification')) {
                    sendNotification($claim['claimer_id'], 'claim_approved', 'Your claim has been approved!', $claim['item_id']);
                }
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['user_id'], 'Claim Approved', $claimId, "Admin approved claim #$claimId");
                }
            }
            $_SESSION['flash_message'] = 'Claim approved and item marked as claimed.';
            $_SESSION['flash_type']    = 'success';

        // ── REJECT CLAIM ───────────────────────────────────────────────
        } elseif ($action === 'reject_claim' && $claimId) {

            $stmt = $conn->prepare("UPDATE claims SET claim_status = 'rejected', updated_at = NOW() WHERE id = ?");
            $stmt->bind_param("i", $claimId);
            $stmt->execute();

            $_SESSION['flash_message'] = 'Claim rejected.';
            $_SESSION['flash_type']    = 'danger';

        // ── REVERT CLAIM ───────────────────────────────────────────────
        } elseif ($action === 'revert_claim' && $claimId) {

            $stmt = $conn->prepare("SELECT item_id, claim_status FROM claims WHERE id = ?");
            $stmt->bind_param("i", $claimId);
            $stmt->execute();
            $claimRow = $stmt->get_result()->fetch_assoc();

            // Revert this claim to pending
            $stmt2 = $conn->prepare("UPDATE claims SET claim_status = 'pending', updated_at = NOW() WHERE id = ?");
            $stmt2->bind_param("i", $claimId);
            $stmt2->execute();

            // If the claim was previously resolved, revert the item status too
            if ($claimRow && $claimRow['claim_status'] === 'resolved') {
                $chk = $conn->prepare(
                    "SELECT COUNT(*) AS c FROM claims
                     WHERE item_id = ? AND claim_status = 'resolved' AND id != ?"
                );
                $chk->bind_param("ii", $claimRow['item_id'], $claimId);
                $chk->execute();
                $chkRow = $chk->get_result()->fetch_assoc();

                if ((int)$chkRow['c'] === 0) {
                    $upd = $conn->prepare(
                        "UPDATE items SET status = 'found', updated_at = NOW() WHERE id = ? AND item_type = 'found'"
                    );
                    $upd->bind_param("i", $claimRow['item_id']);
                    $upd->execute();
                }
            }
            $_SESSION['flash_message'] = 'Claim reverted to pending.';
            $_SESSION['flash_type']    = 'warning';

        // ── APPROVE ITEM ───────────────────────────────────────────────
    } elseif ($action === 'approve_item' && $itemId) {
    // Read item_type to determine the correct approved status
    $stmt = $conn->prepare("SELECT item_type, user_id FROM items WHERE id = ?");
    $stmt->bind_param("i", $itemId);
    $stmt->execute();
    $itRow = mysqli_fetch_assoc($stmt->get_result());

    if ($itRow) {
        // item_type is 'lost' or 'found' — that becomes the new status
        $newStatus = $itRow['item_type'];
        $stmt2 = $conn->prepare("UPDATE items SET status = ? WHERE id = ?");
        $stmt2->bind_param("si", $newStatus, $itemId);
        $stmt2->execute();

        if (function_exists('sendNotification')) {
            sendNotification($itRow['user_id'], 'item_approved', 'Your reported item has been approved and is now live!', $itemId);
        }
        
        // LOG WITHOUT FOREIGN KEY CONSTRAINT ISSUE
        if (function_exists('logActivity')) {
            try {
                logActivity($_SESSION['user_id'], 'Item Approved', null, "Admin approved item #$itemId");
            } catch (Exception $e) {
                error_log("logActivity error: " . $e->getMessage());
            }
        }
    }
    $message     = 'Item approved and published.';
    $messageType = 'success';
        // ── REJECT ITEM ────────────────────────────────────────────────
        } elseif ($action === 'reject_item' && $itemId) {

            $stmt = $conn->prepare("UPDATE items SET status = 'rejected', updated_at = NOW() WHERE id = ?");
            $stmt->bind_param("i", $itemId);
            $stmt->execute();

            $_SESSION['flash_message'] = 'Item rejected.';
            $_SESSION['flash_type']    = 'danger';
        }

    } catch (Exception $e) {
        error_log("Admin action error: " . $e->getMessage());
        $_SESSION['flash_message'] = 'Error processing action: ' . $e->getMessage();
        $_SESSION['flash_type']    = 'danger';
    }

    $redirectTab = in_array($_POST['redirect_tab'] ?? '', ['overview', 'pending', 'claims'])
        ? '#' . $_POST['redirect_tab']
        : '';
    header('Location: ' . $_SERVER['PHP_SELF'] . $redirectTab);
    exit;
}

// ══════════════════════════════════════════
//  STATS
// ══════════════════════════════════════════
$stats = [
    'found_items'    => 0,
    'lost_items'     => 0,
    'pending_claims' => 0,
    'active_users'   => 0,
    'pending_items'  => 0,
    'resolved_today' => 0,
];

try {
    $statQueries = [
        'found_items'   => "SELECT COUNT(*) AS c FROM items
                            WHERE item_type = 'found' AND status IN ('found','claimed')",

        'lost_items'    => "SELECT COUNT(*) AS c FROM items
                            WHERE item_type = 'lost' AND status = 'lost'",

        'pending_claims' => "SELECT COUNT(*) AS c FROM claims
                             WHERE claim_status IN ('pending','active')",

        'active_users'  => "SELECT COUNT(*) AS c FROM users WHERE status = 'active'",

        'pending_items' => "SELECT COUNT(*) AS c FROM items WHERE status = 'pending'",

        'resolved_today' => "SELECT COUNT(*) AS c FROM claims
                              WHERE claim_status = 'resolved'
                                AND DATE(COALESCE(updated_at, created_at)) = CURDATE()",
    ];

    foreach ($statQueries as $key => $q) {
        $r = $conn->query($q);
        if ($r) {
            $stats[$key] = (int)($r->fetch_assoc()['c'] ?? 0);
        }
    }
} catch (Exception $e) {
    error_log("Stats error: " . $e->getMessage());
}

// ══════════════════════════════════════════
//  RECENT ACTIVITIES
// ══════════════════════════════════════════
$activities = [];
try {
    $s = $conn->prepare("
        SELECT * FROM (
            SELECT
                'item'                              AS feed_type,
                i.id                                AS ref_id,
                i.item_name                         AS title,
                i.description,
                i.location,
                i.status,
                i.item_type,
                i.category,
                i.date_lost_or_found,
                i.image_path,
                i.created_at,
                u.id                                AS user_id,
                u.username,
                u.email,
                NULL                                AS phone,
                NULL                                AS claim_message,
                NULL                                AS item_name_ref,
                NULL                                AS owner_username
            FROM items i
            JOIN users u ON i.user_id = u.id

            UNION ALL

            SELECT
                'claim'                             AS feed_type,
                c.id                                AS ref_id,
                CONCAT('Claim on: ', i.item_name)   AS title,
                c.claim_message                     AS description,
                i.location,
                c.claim_status                      AS status,
                i.item_type,
                i.category,
                i.date_lost_or_found,
                i.image_path,
                c.created_at,
                u.id                                AS user_id,
                u.username,
                u.email,
                NULL                                AS phone,
                c.claim_message,
                i.item_name                         AS item_name_ref,
                owner.username                      AS owner_username
            FROM claims c
            JOIN items i      ON c.item_id   = i.id
            JOIN users u      ON c.claimer_id = u.id
            JOIN users owner  ON i.user_id   = owner.id
        ) AS activity_feed
        ORDER BY created_at DESC
        LIMIT 20
    ");
    $s->execute();
    $activities = $s->get_result()->fetch_all(MYSQLI_ASSOC);
} catch (Exception $e) {
    error_log("Activity error: " . $e->getMessage());
}

// ══════════════════════════════════════════
//  ALL CLAIMS
// ══════════════════════════════════════════
$allClaims = [];
try {
    $s = $conn->prepare("
        SELECT
            c.id,
            c.claim_message,
            c.claim_status      AS status,
            c.created_at,
            i.id                AS item_id,
            i.item_name,
            i.image_path        AS item_image,
            i.location,
            i.item_type,
            i.category,
            i.date_lost_or_found,
            u.id                AS user_id,
            u.username,
            u.email,
            NULL                AS phone,
            owner.username      AS item_owner
        FROM claims c
        JOIN items i      ON c.item_id   = i.id
        JOIN users u      ON c.claimer_id = u.id
        JOIN users owner  ON i.user_id   = owner.id
        ORDER BY
            FIELD(c.claim_status, 'pending', 'active', 'resolved', 'rejected'),
            c.created_at DESC
    ");
    $s->execute();
    $allClaims = $s->get_result()->fetch_all(MYSQLI_ASSOC);
} catch (Exception $e) {
    error_log("Claims error: " . $e->getMessage());
}

// ══════════════════════════════════════════
//  PENDING ITEMS
// ══════════════════════════════════════════
$pendingItems = [];
try {
    $s = $conn->prepare("
        SELECT
            i.id, i.item_name, i.description, i.category,
            i.item_type, i.location, i.date_lost_or_found, i.image_path,
            i.created_at, i.status,
            u.username, u.email,
            NULL AS phone
        FROM items i
        JOIN users u ON i.user_id = u.id
        WHERE i.status = 'pending'
        ORDER BY i.created_at DESC
    ");
    $s->execute();
    $pendingItems = $s->get_result()->fetch_all(MYSQLI_ASSOC);
} catch (Exception $e) {
    error_log("Pending items error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard — iBaLikPH</title>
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

        /* ── SIDEBAR ── */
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

        /* ── MAIN ── */
        .main-wrap { margin-left:var(--sidebar-w); min-height:100vh; display:flex; flex-direction:column; }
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

        /* ── ALERTS ── */
        .alert-bar { display:flex; align-items:center; gap:10px; padding:13px 18px; border-radius:8px; margin-bottom:20px; font-size:14px; font-weight:500; animation:fadeDown .3s ease; }
        @keyframes fadeDown { from{opacity:0;transform:translateY(-10px)} to{opacity:1;transform:translateY(0)} }
        .alert-bar.success { background:rgba(16,185,129,.15); border:1px solid rgba(16,185,129,.4); color:var(--green); }
        .alert-bar.danger  { background:rgba(239,68,68,.15);  border:1px solid rgba(239,68,68,.4);  color:var(--red); }
        .alert-bar.warning { background:rgba(245,158,11,.15); border:1px solid rgba(245,158,11,.4); color:var(--yellow); }

        /* ── WELCOME ── */
        .welcome { background:linear-gradient(135deg,#0c4a7a,#0e6a5e); border:1px solid rgba(14,165,233,.25); border-radius:14px; padding:26px 30px; margin-bottom:24px; color:#fff; position:relative; overflow:hidden; }
        .welcome::before { content:''; position:absolute; top:-40px; right:-40px; width:180px; height:180px; border-radius:50%; background:rgba(14,165,233,.1); pointer-events:none; }
        .welcome h2 { font-size:22px; font-weight:700; margin:0 0 4px; position:relative; }
        .welcome p  { font-size:13px; opacity:.8; margin:0; position:relative; }

        /* ── STATS ── */
        .stats-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:28px; }
        @media(max-width:1100px){ .stats-grid{grid-template-columns:repeat(2,1fr);} }
        @media(max-width:480px) { .stats-grid{grid-template-columns:1fr 1fr;} }
        .stat-card { background:var(--card); border:1px solid var(--border); border-radius:12px; padding:20px; position:relative; overflow:hidden; transition:all .25s; cursor:default; }
        .stat-card:hover { border-color:var(--accent); transform:translateY(-3px); box-shadow:0 8px 24px rgba(14,165,233,.12); }
        .stat-bg-icon { position:absolute; top:-14px; right:-14px; width:90px; height:90px; border-radius:50%; background:rgba(14,165,233,.07); display:flex; align-items:center; justify-content:center; font-size:36px; color:rgba(14,165,233,.2); pointer-events:none; }
        .stat-lbl { font-size:11px; font-weight:700; letter-spacing:.8px; text-transform:uppercase; color:var(--muted); margin-bottom:6px; }
        .stat-val { font-size:30px; font-weight:800; color:#fff; line-height:1; }
        .stat-val.g { color:var(--green); }
        .stat-val.r { color:var(--red); }
        .stat-val.y { color:var(--yellow); }
        .stat-val.b { color:var(--accent); }
        .stat-foot { font-size:11px; color:var(--muted); margin-top:6px; }

        /* ── TABS ── */
        .tabs { display:flex; border-bottom:1px solid var(--border); margin-bottom:24px; gap:4px; overflow-x:auto; }
        .tab-btn { display:flex; align-items:center; gap:8px; padding:12px 18px; font-size:13px; font-weight:600; color:var(--muted); background:none; border:none; border-bottom:2px solid transparent; margin-bottom:-1px; cursor:pointer; transition:all .2s; white-space:nowrap; }
        .tab-btn:hover { color:var(--accent); }
        .tab-btn.active { color:var(--accent); border-bottom-color:var(--accent); }
        .tab-cnt { background:rgba(14,165,233,.2); color:var(--accent); font-size:11px; padding:1px 7px; border-radius:10px; }
        .tab-cnt.red { background:rgba(239,68,68,.2); color:var(--red); }
        .tab-pane { display:none; }
        .tab-pane.active { display:block; }

        /* ── CARDS ── */
        .crd { background:var(--card); border:1px solid var(--border); border-radius:12px; overflow:hidden; }
        .crd-head { padding:16px 20px; border-bottom:1px solid var(--border); display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; }
        .crd-title { font-size:15px; font-weight:600; color:#fff; margin:0; }
        .crd-body { padding:20px; }

        /* ── OVERVIEW GRID ── */
        .ov-grid { display:grid; grid-template-columns:1fr 320px; gap:20px; }
        @media(max-width:900px){ .ov-grid{grid-template-columns:1fr;} }

        /* ── ACTIVITY FEED ── */
        .act-list { list-style:none; padding:0; margin:0; }
        .act-row { display:flex; align-items:flex-start; gap:12px; padding:14px 8px; border-bottom:1px solid var(--border); cursor:pointer; transition:background .15s; border-radius:6px; }
        .act-row:last-child { border-bottom:none; }
        .act-row:hover { background:rgba(14,165,233,.06); }
        .act-icon { width:36px; height:36px; border-radius:10px; flex-shrink:0; display:flex; align-items:center; justify-content:center; font-size:15px; }
        .act-body { flex:1; min-width:0; }
        .act-title { font-size:13px; font-weight:600; color:#fff; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .act-meta  { font-size:11px; color:var(--muted); margin-top:2px; }
        .act-meta strong { color:var(--accent); }
        .act-right { display:flex; flex-direction:column; align-items:flex-end; gap:4px; flex-shrink:0; }
        .act-time  { font-size:11px; color:var(--muted); white-space:nowrap; }
        .act-click-hint { font-size:10px; color:var(--accent); opacity:0; transition:opacity .2s; }
        .act-row:hover .act-click-hint { opacity:1; }

        /* ── BADGES ── */
        .bdg { display:inline-flex; align-items:center; padding:3px 9px; border-radius:5px; font-size:10px; font-weight:700; text-transform:uppercase; }
        .bdg-warning  { background:rgba(245,158,11,.2);   color:var(--yellow); }
        .bdg-info     { background:rgba(14,165,233,.2);   color:var(--accent); }
        .bdg-success  { background:rgba(16,185,129,.2);   color:var(--green); }
        .bdg-danger   { background:rgba(239,68,68,.2);    color:var(--red); }
        .bdg-secondary{ background:rgba(148,163,184,.15); color:var(--muted); }

        /* ── QUICK ACTIONS ── */
        .qa { display:flex; align-items:center; justify-content:space-between; gap:10px; padding:12px 14px; background:rgba(14,165,233,.05); border:1px solid var(--border); border-radius:8px; color:var(--text); text-decoration:none; font-size:13px; font-weight:500; transition:all .2s; margin-bottom:8px; }
        .qa:hover { background:rgba(14,165,233,.12); border-color:var(--accent); color:var(--accent); }
        .qa:last-child { margin-bottom:0; }
        .qa .qa-icon { color:var(--accent); font-size:13px; width:16px; text-align:center; margin-right:8px; }
        .qa .qa-arr  { color:var(--accent); font-size:11px; }
        .qa-badge { background:rgba(239,68,68,.2); color:var(--red); font-size:10px; font-weight:700; padding:2px 7px; border-radius:10px; margin-left:auto; margin-right:6px; }

        /* ── TABLE ── */
        .ct { width:100%; border-collapse:collapse; font-size:13px; }
        .ct thead tr { background:rgba(14,165,233,.07); }
        .ct th { padding:11px 12px; text-align:left; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.6px; color:var(--muted); border-bottom:1px solid var(--border); white-space:nowrap; }
        .ct td { padding:12px; border-bottom:1px solid var(--border); vertical-align:middle; }
        .ct tbody tr { transition:background .15s; }
        .ct tbody tr:hover { background:rgba(14,165,233,.04); }
        .cn { font-weight:600; color:#fff; font-size:13px; }
        .cs { font-size:11px; color:var(--muted); margin-top:2px; }

        /* ── ACTION BUTTONS ── */
        .ba { display:inline-flex; align-items:center; gap:4px; padding:5px 10px; border-radius:5px; font-size:11px; font-weight:600; cursor:pointer; border:1px solid; background:transparent; transition:all .2s; text-decoration:none; white-space:nowrap; }
        .ba-approve { border-color:var(--green);  color:var(--green);  } .ba-approve:hover { background:var(--green);  color:#fff; }
        .ba-reject  { border-color:var(--red);    color:var(--red);    } .ba-reject:hover  { background:var(--red);    color:#fff; }
        .ba-revert  { border-color:var(--yellow); color:var(--yellow); } .ba-revert:hover  { background:var(--yellow); color:#fff; }
        .ba-view    { border-color:var(--accent); color:var(--accent); } .ba-view:hover    { background:var(--accent); color:#fff; }
        .ag { display:flex; gap:5px; flex-wrap:wrap; }

        /* ── THUMBNAILS ── */
        .item-thumb { width:42px; height:42px; border-radius:8px; object-fit:cover; border:1px solid var(--border); flex-shrink:0; }
        .item-thumb-placeholder { width:42px; height:42px; border-radius:8px; background:var(--hover); border:1px solid var(--border); display:flex; align-items:center; justify-content:center; font-size:18px; color:var(--border); flex-shrink:0; }

        /* ── EMPTY STATE ── */
        .empty { text-align:center; padding:48px 20px; color:var(--muted); }
        .empty i { font-size:42px; color:var(--border); margin-bottom:12px; display:block; }
        .empty p { font-size:14px; margin:0; }

        /* ── FILTER BAR ── */
        .filter-bar { display:flex; gap:8px; flex-wrap:wrap; }
        .f-btn { padding:6px 14px; border-radius:20px; font-size:12px; font-weight:600; border:1px solid var(--border); background:transparent; color:var(--muted); cursor:pointer; transition:all .2s; }
        .f-btn:hover { border-color:var(--accent); color:var(--accent); }
        .f-btn.active { background:rgba(14,165,233,.15); border-color:var(--accent); color:var(--accent); }

        /* ── MODALS ── */
        .modal-content { background:var(--card); border:1px solid var(--border); color:var(--text); }
        .modal-header  { border-bottom:1px solid var(--border); }
        .modal-footer  { border-top:1px solid var(--border); }
        .modal-title   { color:#fff; font-weight:600; font-size:16px; }
        .btn-close     { filter:invert(1) opacity(.6); }
        .form-label    { font-size:11px; font-weight:700; color:var(--muted); text-transform:uppercase; letter-spacing:.5px; margin-bottom:5px; display:block; }
        .form-control  { background:rgba(255,255,255,.05); border:1px solid var(--border); color:var(--text); font-size:13px; border-radius:8px; padding:9px 12px; width:100%; outline:none; }
        .form-control:focus    { background:rgba(14,165,233,.08); border-color:var(--accent); color:#fff; box-shadow:0 0 0 3px rgba(14,165,233,.15); }
        .form-control:disabled { opacity:.7; cursor:default; }
        .modal-img { width:100%; max-height:220px; object-fit:contain; border-radius:10px; border:1px solid var(--border); margin-bottom:16px; }
        .modal-section { font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.7px; color:var(--accent); margin:18px 0 10px; border-bottom:1px solid var(--border); padding-bottom:6px; }
        .detail-grid { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
        @media(max-width:500px){ .detail-grid{grid-template-columns:1fr;} }

        /* ── LIVE DOT ── */
        .live-dot { display:inline-block; width:7px; height:7px; border-radius:50%; background:var(--green); margin-right:6px; animation:pulse 2s infinite; }
        @keyframes pulse { 0%,100%{opacity:1;transform:scale(1)} 50%{opacity:.5;transform:scale(1.3)} }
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
        <a href="/pages/admin_dashboard.php"  class="sb-link active"><i class="fas fa-chart-line"></i> Dashboard</a>
        <a href="/pages/found_items.php"       class="sb-link"><i class="fas fa-check-circle"></i> Found Items</a>
        <a href="/pages/lost_items.php"        class="sb-link"><i class="fas fa-exclamation-circle"></i> Lost Items</a>
        <a href="/pages/manage_claims.php"     class="sb-link"><i class="fas fa-handshake"></i> Claims</a>
        <a href="/pages/manage_users.php"      class="sb-link"><i class="fas fa-users"></i> Users</a>
        <a href="/pages/manage_categories.php" class="sb-link"><i class="fas fa-tags"></i> Categories</a>
        <div class="sb-divider"></div>
        <div class="sb-section">My Account</div>
        <a href="/pages/my_lost_items.php"  class="sb-link"><i class="fas fa-search-minus"></i> My Lost Items</a>
        <a href="/pages/my_found_items.php" class="sb-link"><i class="fas fa-search-plus"></i> My Found Items</a>
        <a href="/pages/my_claims.php"      class="sb-link"><i class="fas fa-file-alt"></i> My Claims</a>
        <a href="/pages/profile.php"        class="sb-link"><i class="fas fa-user"></i> My Profile</a>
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

        <?php
        // FIX: use a whitelist for messageType so it can never inject arbitrary CSS classes
        $safeType = in_array($messageType, ['success', 'danger', 'warning']) ? $messageType : 'success';
        ?>
        <?php if (!empty($message)): ?>
        <div class="alert-bar <?php echo $safeType; ?>" id="flashAlert">
            <i class="fas fa-<?php echo $safeType === 'success' ? 'check-circle' : ($safeType === 'danger' ? 'times-circle' : 'exclamation-circle'); ?>"></i>
            <?php echo htmlspecialchars($message); ?>
        </div>
        <?php endif; ?>

        <!-- Welcome Banner -->
        <div class="welcome">
            <h2>Welcome back, <?php echo htmlspecialchars($_SESSION['username']); ?>!</h2>
        </div>

        <!-- ══ STAT CARDS ══ -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-bg-icon"><i class="fas fa-check-circle"></i></div>
                <div class="stat-lbl">Found Items</div>
                <div class="stat-val g"><?php echo $stats['found_items']; ?></div>
                <div class="stat-foot">Active on platform</div>
            </div>
            <div class="stat-card">
                <div class="stat-bg-icon"><i class="fas fa-exclamation-circle"></i></div>
                <div class="stat-lbl">Lost Items</div>
                <div class="stat-val r"><?php echo $stats['lost_items']; ?></div>
                <div class="stat-foot">Awaiting resolution</div>
            </div>
            <div class="stat-card">
                <div class="stat-bg-icon"><i class="fas fa-clock"></i></div>
                <div class="stat-lbl">Pending Approval</div>
                <div class="stat-val y"><?php echo $stats['pending_items']; ?></div>
                <div class="stat-foot">Items need review</div>
            </div>
            <div class="stat-card">
                <div class="stat-bg-icon"><i class="fas fa-handshake"></i></div>
                <div class="stat-lbl">Pending Claims</div>
                <div class="stat-val b"><?php echo $stats['pending_claims']; ?></div>
                <div class="stat-foot">Awaiting verification</div>
            </div>
        </div>

        <!-- ══ TABS ══ -->
        <div class="tabs">
            <button class="tab-btn active" data-tab="overview">
                <i class="fas fa-chart-line"></i> Overview
            </button>
            <button class="tab-btn" data-tab="pending">
                <i class="fas fa-clock"></i> Pending Items
                <?php if ($stats['pending_items'] > 0): ?>
                <span class="tab-cnt red"><?php echo $stats['pending_items']; ?></span>
                <?php endif; ?>
            </button>
            <button class="tab-btn" data-tab="claims">
                <i class="fas fa-handshake"></i> Manage Claims
                <?php if (count($allClaims) > 0): ?>
                <span class="tab-cnt"><?php echo count($allClaims); ?></span>
                <?php endif; ?>
            </button>
        </div>

        <!-- ══ OVERVIEW TAB ══ -->
        <div class="tab-pane active" id="tab-overview">
            <div class="ov-grid">

                <!-- Activity Feed -->
                <div class="crd">
                    <div class="crd-head">
                        <h3 class="crd-title"><span class="live-dot"></span>Recent Activity</h3>
                        <span style="font-size:12px;color:var(--muted);">Click any row for details</span>
                    </div>
                    <div style="padding:0 12px;">
                        <?php if (!empty($activities)): ?>
                        <ul class="act-list">
                            <?php foreach ($activities as $idx => $a):
                                [$icon, $iconColor] = feedIcon($a['feed_type'], $a['item_type'] ?? '');
                                $mid = modalId($a['feed_type'], $a['ref_id'], $idx);
                            ?>
                            <li class="act-row" data-bs-toggle="modal" data-bs-target="#<?php echo $mid; ?>">
                                <div class="act-icon" style="background:<?php echo $iconColor; ?>22;">
                                    <i class="<?php echo $icon; ?>" style="color:<?php echo $iconColor; ?>;"></i>
                                </div>
                                <div class="act-body">
                                    <div class="act-title"><?php echo htmlspecialchars($a['title']); ?></div>
                                    <div class="act-meta">
                                        by <strong><?php echo htmlspecialchars($a['username']); ?></strong>
                                        <?php if ($a['feed_type'] === 'item'): ?>
                                            &mdash; <?php echo ucfirst($a['item_type'] ?? ''); ?> item reported
                                        <?php else: ?>
                                            &mdash; submitted a claim
                                        <?php endif; ?>
                                        <?php if (!empty($a['location'])): ?>
                                            &mdash; <?php echo htmlspecialchars($a['location']); ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="act-right">
                                    <span class="act-time"><?php echo timeAgo($a['created_at']); ?></span>
                                    <span class="bdg <?php echo statusBadgeClass($a['status']); ?>"><?php echo ucfirst($a['status']); ?></span>
                                    <span class="act-click-hint"><i class="fas fa-eye"></i> View</span>
                                </div>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php else: ?>
                        <div class="empty"><i class="fas fa-inbox"></i><p>No recent activity yet</p></div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Right Column -->
                <div>
                    <div class="crd" style="margin-bottom:16px;">
                        <div class="crd-head"><h3 class="crd-title">Quick Actions</h3></div>
                        <div class="crd-body">
                            <a href="/pages/manage_categories.php" class="qa">
                                <span><i class="qa-icon fas fa-plus"></i>Add New Category</span>
                                <i class="qa-arr fas fa-arrow-right"></i>
                            </a>
                            <a href="/pages/manage_users.php" class="qa">
                                <span><i class="qa-icon fas fa-users"></i>Manage Users</span>
                                <i class="qa-arr fas fa-arrow-right"></i>
                            </a>
                            <a href="/pages/found_items.php" class="qa">
                                <span><i class="qa-icon fas fa-check-circle"></i>View Found Items</span>
                                <i class="qa-arr fas fa-arrow-right"></i>
                            </a>
                            <a href="/pages/lost_items.php" class="qa">
                                <span><i class="qa-icon fas fa-exclamation-circle"></i>View Lost Items</span>
                                <i class="qa-arr fas fa-arrow-right"></i>
                            </a>
                            <!-- FIX: onclick now calls the global switchTab() which is defined outside DOMContentLoaded -->
                            <a href="#pending" class="qa" onclick="switchTab('pending');return false;">
                                <span><i class="qa-icon fas fa-clock"></i>Pending Items</span>
                                <?php if ($stats['pending_items'] > 0): ?>
                                <span class="qa-badge"><?php echo $stats['pending_items']; ?> new</span>
                                <?php endif; ?>
                                <i class="qa-arr fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>

                    <div class="crd">
                        <div class="crd-head"><h3 class="crd-title">Today</h3></div>
                        <div class="crd-body" style="padding:16px;">
                            <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--border);">
                                <span style="font-size:13px;color:var(--muted);">Resolved today</span>
                                <span style="font-size:18px;font-weight:700;color:var(--green);"><?php echo $stats['resolved_today']; ?></span>
                            </div>
                            <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--border);">
                                <span style="font-size:13px;color:var(--muted);">Active users</span>
                                <span style="font-size:18px;font-weight:700;color:var(--accent);"><?php echo $stats['active_users']; ?></span>
                            </div>
                            <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;">
                                <span style="font-size:13px;color:var(--muted);">Total activity</span>
                                <span style="font-size:18px;font-weight:700;color:#fff;"><?php echo count($activities); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        <!-- ══ PENDING ITEMS TAB ══ -->
        <div class="tab-pane" id="tab-pending">
            <div class="crd">
                <div class="crd-head">
                    <h3 class="crd-title">
                        Items Awaiting Approval
                        <span style="font-weight:400;color:var(--muted);font-size:13px;">(<?php echo count($pendingItems); ?> total)</span>
                    </h3>
                </div>
                <?php if (!empty($pendingItems)): ?>
                <div style="overflow-x:auto;">
                    <table class="ct">
                        <thead>
                            <tr>
                                <th>Item</th><th>Type</th><th>Category</th>
                                <th>Reported By</th><th>Location</th><th>Date</th><th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($pendingItems as $pi): ?>
                        <tr>
                            <td>
                                <div style="display:flex;align-items:center;gap:10px;">
                                    <?php if (!empty($pi['image_path'])): ?>
                                    <img src="<?php echo safeImg($pi['image_path']); ?>" class="item-thumb" alt="">
                                    <?php else: ?>
                                    <div class="item-thumb-placeholder"><i class="fas fa-image"></i></div>
                                    <?php endif; ?>
                                    <div>
                                        <div class="cn"><?php echo htmlspecialchars($pi['item_name']); ?></div>
                                        <!-- FIX: null-safe the description before mb_substr/mb_strlen -->
                                        <div class="cs"><?php
                                            $desc = $pi['description'] ?? '';
                                            echo htmlspecialchars(mb_substr($desc, 0, 40));
                                            if (mb_strlen($desc) > 40) echo '…';
                                        ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="bdg <?php echo $pi['item_type'] === 'found' ? 'bdg-success' : 'bdg-danger'; ?>">
                                    <?php echo ucfirst($pi['item_type']); ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars(ucfirst($pi['category'])); ?></td>
                            <td>
                                <div class="cn"><?php echo htmlspecialchars($pi['username']); ?></div>
                                <div class="cs"><?php echo htmlspecialchars($pi['email']); ?></div>
                            </td>
                            <td><?php echo htmlspecialchars($pi['location']); ?></td>
                            <td style="white-space:nowrap;"><?php echo timeAgo($pi['created_at']); ?></td>
                            <td>
                                <div class="ag">
                                    <form method="POST" autocomplete="off" style="display:inline;" onsubmit="return confirm('Approve and publish this item?');">
                                        <input type="hidden" name="csrf_token"   value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="item_id"      value="<?php echo $pi['id']; ?>">
                                        <input type="hidden" name="action"       value="approve_item">
                                        <input type="hidden" name="redirect_tab" value="pending">
                                        <button type="submit" class="ba ba-approve"><i class="fas fa-check"></i> Approve</button>
                                    </form>
                                    <form method="POST" autocomplete="off" style="display:inline;" onsubmit="return confirm('Reject this item?');">
                                        <input type="hidden" name="csrf_token"   value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="item_id"      value="<?php echo $pi['id']; ?>">
                                        <input type="hidden" name="action"       value="reject_item">
                                        <input type="hidden" name="redirect_tab" value="pending">
                                        <button type="submit" class="ba ba-reject"><i class="fas fa-times"></i> Reject</button>
                                    </form>
                                    <button type="button" class="ba ba-view"
                                            data-bs-toggle="modal"
                                            data-bs-target="#piModal<?php echo $pi['id']; ?>">
                                        <i class="fas fa-eye"></i> View
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="empty">
                    <i class="fas fa-check-double"></i>
                    <p>All caught up — no items pending approval</p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ══ CLAIMS TAB ══ -->
        <div class="tab-pane" id="tab-claims">
            <div class="crd">
                <div class="crd-head">
                    <h3 class="crd-title">
                        All Claims
                        <span style="font-weight:400;color:var(--muted);font-size:13px;">(<?php echo count($allClaims); ?> total)</span>
                    </h3>
                    <div class="filter-bar" id="claimFilter">
                        <button class="f-btn active" data-filter="all">All</button>
                        <button class="f-btn" data-filter="pending">Pending</button>
                        <button class="f-btn" data-filter="resolved">Resolved</button>
                        <button class="f-btn" data-filter="rejected">Rejected</button>
                    </div>
                </div>
                <?php if (!empty($allClaims)): ?>
                <div style="overflow-x:auto;">
                    <!-- FIX: modals moved OUTSIDE the <table> below — Bootstrap modals inside
                         <tbody> are invalid HTML and caused the filter's display:none toggle
                         to also hide rows that were not supposed to be hidden. -->
                    <table class="ct" id="claimsTable">
                        <thead>
                            <tr>
                                <th>Item</th><th>Claimant</th><th>Owner</th>
                                <th>Message</th><th>Status</th><th>Submitted</th><th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($allClaims as $c): ?>
                        <tr data-status="<?php echo strtolower(htmlspecialchars($c['status'])); ?>">
                            <td>
                                <div style="display:flex;align-items:center;gap:10px;">
                                    <?php if (!empty($c['item_image'])): ?>
                                    <img src="<?php echo safeImg($c['item_image']); ?>" class="item-thumb" alt="">
                                    <?php else: ?>
                                    <div class="item-thumb-placeholder"><i class="fas fa-image"></i></div>
                                    <?php endif; ?>
                                    <div>
                                        <div class="cn"><?php echo htmlspecialchars($c['item_name']); ?></div>
                                        <div class="cs">#<?php echo (int)$c['item_id']; ?> &mdash; <?php echo ucfirst($c['item_type']); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="cn"><?php echo htmlspecialchars($c['username']); ?></div>
                                <div class="cs"><?php echo htmlspecialchars($c['email']); ?></div>
                            </td>
                            <td><div class="cn"><?php echo htmlspecialchars($c['item_owner']); ?></div></td>
                            <td>
                                <?php
                                // FIX: null-safe claim_message before mb_strlen
                                $cm = $c['claim_message'] ?? '';
                                echo '<span title="' . htmlspecialchars($cm) . '" style="cursor:help;">';
                                echo htmlspecialchars(mb_substr($cm, 0, 40));
                                if (mb_strlen($cm) > 40) echo '…';
                                echo '</span>';
                                ?>
                            </td>
                            <td>
                                <span class="bdg <?php echo statusBadgeClass($c['status']); ?>">
                                    <?php echo ucfirst($c['status']); ?>
                                </span>
                            </td>
                            <td style="white-space:nowrap;"><?php echo timeAgo($c['created_at']); ?></td>
                            <td>
                                <div class="ag">
                                    <?php if (in_array($c['status'], ['pending', 'active'])): ?>
                                    <form method="POST" autocomplete="off" style="display:inline;" onsubmit="return confirm('Approve this claim? All other claims on this item will be rejected.');">
                                        <input type="hidden" name="csrf_token"   value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="claim_id"     value="<?php echo (int)$c['id']; ?>">
                                        <input type="hidden" name="action"       value="approve_claim">
                                        <input type="hidden" name="redirect_tab" value="claims">
                                        <button type="submit" class="ba ba-approve"><i class="fas fa-check"></i> Approve</button>
                                    </form>
                                    <form method="POST" autocomplete="off" style="display:inline;" onsubmit="return confirm('Reject this claim?');">
                                        <input type="hidden" name="csrf_token"   value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="claim_id"     value="<?php echo (int)$c['id']; ?>">
                                        <input type="hidden" name="action"       value="reject_claim">
                                        <input type="hidden" name="redirect_tab" value="claims">
                                        <button type="submit" class="ba ba-reject"><i class="fas fa-times"></i> Reject</button>
                                    </form>
                                    <?php else: ?>
                                    <form method="POST" autocomplete="off" style="display:inline;" onsubmit="return confirm('Revert this claim to pending?');">
                                        <input type="hidden" name="csrf_token"   value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="claim_id"     value="<?php echo (int)$c['id']; ?>">
                                        <input type="hidden" name="action"       value="revert_claim">
                                        <input type="hidden" name="redirect_tab" value="claims">
                                        <button type="submit" class="ba ba-revert"><i class="fas fa-undo"></i> Undo</button>
                                    </form>
                                    <?php endif; ?>
                                    <button type="button" class="ba ba-view"
                                            data-bs-toggle="modal"
                                            data-bs-target="#claimModal<?php echo (int)$c['id']; ?>">
                                        <i class="fas fa-eye"></i> View
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="empty"><i class="fas fa-inbox"></i><p>No claims found</p></div>
                <?php endif; ?>
            </div>
        </div>

    </main>
</div><!-- /.main-wrap   FIX: this closing tag was missing in the original -->

<!-- ══════════════════════════════════════════════════════════
     ALL MODALS RENDERED OUTSIDE MAIN CONTENT / TABLE ELEMENTS
     FIX: Bootstrap modals must be at the top level of <body>
          (not inside <table>, <aside>, or deeply nested divs)
          to avoid z-index, overflow:hidden, and DOM-parsing bugs.
     ══════════════════════════════════════════════════════════ -->

<!-- Pending Item Detail Modals -->
<?php foreach ($pendingItems as $pi): ?>
<div class="modal fade" id="piModal<?php echo (int)$pi['id']; ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-<?php echo $pi['item_type'] === 'found' ? 'check-circle' : 'exclamation-circle'; ?>"
                       style="color:<?php echo $pi['item_type'] === 'found' ? 'var(--green)' : 'var(--red)'; ?>;margin-right:8px;"></i>
                    <?php echo htmlspecialchars($pi['item_name']); ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php if (!empty($pi['image_path'])): ?>
                <img src="<?php echo safeImg($pi['image_path']); ?>" class="modal-img" alt="Item photo">
                <?php endif; ?>
                <div class="modal-section">Item Details</div>
                <div class="detail-grid">
                    <div><label class="form-label">Item Name</label><input class="form-control" value="<?php echo htmlspecialchars($pi['item_name']); ?>" disabled></div>
                    <div><label class="form-label">Type</label><input class="form-control" value="<?php echo ucfirst($pi['item_type']); ?>" disabled></div>
                    <div><label class="form-label">Category</label><input class="form-control" value="<?php echo htmlspecialchars(ucfirst($pi['category'])); ?>" disabled></div>
                    <div><label class="form-label">Location</label><input class="form-control" value="<?php echo htmlspecialchars($pi['location']); ?>" disabled></div>
                    <div><label class="form-label">Date Lost/Found</label><input class="form-control" value="<?php echo htmlspecialchars($pi['date_lost_or_found']); ?>" disabled></div>
                    <div><label class="form-label">Submitted</label><input class="form-control" value="<?php echo date('M d, Y h:i A', strtotime($pi['created_at'])); ?>" disabled></div>
                </div>
                <div style="margin-top:12px;">
                    <label class="form-label">Description</label>
                    <textarea class="form-control" rows="3" disabled><?php echo htmlspecialchars($pi['description'] ?? ''); ?></textarea>
                </div>
                <div class="modal-section">Reported By</div>
                <div class="detail-grid">
                    <div><label class="form-label">Username</label><input class="form-control" value="<?php echo htmlspecialchars($pi['username']); ?>" disabled></div>
                    <div><label class="form-label">Email</label><input class="form-control" value="<?php echo htmlspecialchars($pi['email']); ?>" disabled></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <form method="POST" autocomplete="off" style="display:inline;" onsubmit="return confirm('Approve?');">
                    <input type="hidden" name="csrf_token"   value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="item_id"      value="<?php echo (int)$pi['id']; ?>">
                    <input type="hidden" name="action"       value="approve_item">
                    <input type="hidden" name="redirect_tab" value="pending">
                    <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-check"></i> Approve</button>
                </form>
                <form method="POST" autocomplete="off" style="display:inline;" onsubmit="return confirm('Reject?');">
                    <input type="hidden" name="csrf_token"   value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="item_id"      value="<?php echo (int)$pi['id']; ?>">
                    <input type="hidden" name="action"       value="reject_item">
                    <input type="hidden" name="redirect_tab" value="pending">
                    <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-times"></i> Reject</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>

<!-- Claim Detail Modals -->
<?php foreach ($allClaims as $c): ?>
<div class="modal fade" id="claimModal<?php echo (int)$c['id']; ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-handshake" style="color:var(--yellow);margin-right:8px;"></i>
                    Claim #<?php echo (int)$c['id']; ?> — <?php echo htmlspecialchars($c['item_name']); ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php if (!empty($c['item_image'])): ?>
                <img src="<?php echo safeImg($c['item_image']); ?>" class="modal-img" alt="Item photo">
                <?php endif; ?>
                <div class="modal-section">Item Information</div>
                <div class="detail-grid">
                    <div><label class="form-label">Item Name</label><input class="form-control" value="<?php echo htmlspecialchars($c['item_name']); ?>" disabled></div>
                    <div><label class="form-label">Type</label><input class="form-control" value="<?php echo ucfirst($c['item_type']); ?>" disabled></div>
                    <div><label class="form-label">Category</label><input class="form-control" value="<?php echo htmlspecialchars(ucfirst($c['category'])); ?>" disabled></div>
                    <div><label class="form-label">Location</label><input class="form-control" value="<?php echo htmlspecialchars($c['location']); ?>" disabled></div>
                    <div><label class="form-label">Date Lost/Found</label><input class="form-control" value="<?php echo htmlspecialchars($c['date_lost_or_found']); ?>" disabled></div>
                    <div><label class="form-label">Item Owner</label><input class="form-control" value="<?php echo htmlspecialchars($c['item_owner']); ?>" disabled></div>
                </div>
                <div class="modal-section">Claimant Information</div>
                <div class="detail-grid">
                    <div><label class="form-label">Username</label><input class="form-control" value="<?php echo htmlspecialchars($c['username']); ?>" disabled></div>
                    <div><label class="form-label">Email</label><input class="form-control" value="<?php echo htmlspecialchars($c['email']); ?>" disabled></div>
                    <div><label class="form-label">Claim Status</label><input class="form-control" value="<?php echo ucfirst($c['status']); ?>" disabled></div>
                    <div><label class="form-label">Submitted</label><input class="form-control" value="<?php echo date('M d, Y g:i A', strtotime($c['created_at'])); ?>" disabled></div>
                </div>
                <div class="modal-section">Claim Message</div>
                <textarea class="form-control" rows="4" disabled><?php echo htmlspecialchars($c['claim_message'] ?? ''); ?></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <?php if (in_array($c['status'], ['pending', 'active'])): ?>
                <form method="POST" autocomplete="off" style="display:inline;" onsubmit="return confirm('Approve this claim? All other claims on this item will be rejected.');">
                    <input type="hidden" name="csrf_token"   value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="claim_id"     value="<?php echo (int)$c['id']; ?>">
                    <input type="hidden" name="action"       value="approve_claim">
                    <input type="hidden" name="redirect_tab" value="claims">
                    <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-check"></i> Approve</button>
                </form>
                <form method="POST" autocomplete="off" style="display:inline;" onsubmit="return confirm('Reject this claim?');">
                    <input type="hidden" name="csrf_token"   value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="claim_id"     value="<?php echo (int)$c['id']; ?>">
                    <input type="hidden" name="action"       value="reject_claim">
                    <input type="hidden" name="redirect_tab" value="claims">
                    <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-times"></i> Reject</button>
                </form>
                <?php else: ?>
                <form method="POST" autocomplete="off" style="display:inline;" onsubmit="return confirm('Revert to pending?');">
                    <input type="hidden" name="csrf_token"   value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="claim_id"     value="<?php echo (int)$c['id']; ?>">
                    <input type="hidden" name="action"       value="revert_claim">
                    <input type="hidden" name="redirect_tab" value="claims">
                    <button type="submit" class="btn btn-warning btn-sm"><i class="fas fa-undo"></i> Revert to Pending</button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>

<!-- Activity Detail Modals -->
<?php foreach ($activities as $idx => $a):
    [$icon, $iconColor] = feedIcon($a['feed_type'], $a['item_type'] ?? '');
    $mid = modalId($a['feed_type'], $a['ref_id'], $idx);
?>
<div class="modal fade" id="<?php echo $mid; ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="<?php echo $icon; ?>" style="color:<?php echo $iconColor; ?>;margin-right:8px;"></i>
                    <?php echo htmlspecialchars($a['title']); ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php if (!empty($a['image_path'])): ?>
                <img src="<?php echo safeImg($a['image_path']); ?>" class="modal-img" alt="Item photo">
                <?php endif; ?>

                <div class="modal-section"><?php echo $a['feed_type'] === 'claim' ? 'Claim' : 'Item'; ?> Details</div>
                <div class="detail-grid">
                    <?php if ($a['feed_type'] === 'item'): ?>
                    <div><label class="form-label">Item Name</label><input class="form-control" value="<?php echo htmlspecialchars($a['title']); ?>" disabled></div>
                    <div><label class="form-label">Type</label><input class="form-control" value="<?php echo ucfirst($a['item_type'] ?? ''); ?>" disabled></div>
                    <div><label class="form-label">Category</label><input class="form-control" value="<?php echo htmlspecialchars(ucfirst($a['category'] ?? '')); ?>" disabled></div>
                    <div><label class="form-label">Location</label><input class="form-control" value="<?php echo htmlspecialchars($a['location'] ?? ''); ?>" disabled></div>
                    <div><label class="form-label">Date Lost/Found</label><input class="form-control" value="<?php echo htmlspecialchars($a['date_lost_or_found'] ?? ''); ?>" disabled></div>
                    <div><label class="form-label">Status</label><input class="form-control" value="<?php echo ucfirst($a['status']); ?>" disabled></div>
                    <?php else: ?>
                    <div><label class="form-label">Item</label><input class="form-control" value="<?php echo htmlspecialchars($a['item_name_ref'] ?? ''); ?>" disabled></div>
                    <div><label class="form-label">Item Owner</label><input class="form-control" value="<?php echo htmlspecialchars($a['owner_username'] ?? ''); ?>" disabled></div>
                    <div><label class="form-label">Location</label><input class="form-control" value="<?php echo htmlspecialchars($a['location'] ?? ''); ?>" disabled></div>
                    <div><label class="form-label">Claim Status</label><input class="form-control" value="<?php echo ucfirst($a['status']); ?>" disabled></div>
                    <?php endif; ?>
                    <div><label class="form-label">Submitted</label><input class="form-control" value="<?php echo date('F j, Y \a\t g:i A', strtotime($a['created_at'])); ?>" disabled></div>
                </div>

                <?php if ($a['feed_type'] === 'claim' && !empty($a['claim_message'])): ?>
                <div style="margin-top:12px;">
                    <label class="form-label">Claim Message</label>
                    <textarea class="form-control" rows="3" disabled><?php echo htmlspecialchars($a['claim_message']); ?></textarea>
                </div>
                <?php endif; ?>

                <?php if (!empty($a['description']) && $a['feed_type'] === 'item'): ?>
                <div style="margin-top:12px;">
                    <label class="form-label">Description</label>
                    <textarea class="form-control" rows="3" disabled><?php echo htmlspecialchars($a['description']); ?></textarea>
                </div>
                <?php endif; ?>

                <div class="modal-section">Submitted By</div>
                <div class="detail-grid">
                    <div><label class="form-label">Username</label><input class="form-control" value="<?php echo htmlspecialchars($a['username']); ?>" disabled></div>
                    <div><label class="form-label">Email</label><input class="form-control" value="<?php echo htmlspecialchars($a['email']); ?>" disabled></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <?php if ($a['feed_type'] === 'item' && $a['status'] === 'pending'): ?>
                <!-- FIX: added redirect_tab to activity modal forms so the page returns to the correct tab -->
                <form method="POST" autocomplete="off" style="display:inline;" onsubmit="return confirm('Approve this item?');">
                    <input type="hidden" name="csrf_token"   value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="item_id"      value="<?php echo (int)$a['ref_id']; ?>">
                    <input type="hidden" name="action"       value="approve_item">
                    <input type="hidden" name="redirect_tab" value="overview">
                    <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-check"></i> Approve Item</button>
                </form>
                <form method="POST" autocomplete="off" style="display:inline;" onsubmit="return confirm('Reject this item?');">
                    <input type="hidden" name="csrf_token"   value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="item_id"      value="<?php echo (int)$a['ref_id']; ?>">
                    <input type="hidden" name="action"       value="reject_item">
                    <input type="hidden" name="redirect_tab" value="overview">
                    <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-times"></i> Reject Item</button>
                </form>
                <?php elseif ($a['feed_type'] === 'claim' && in_array($a['status'], ['pending', 'active'])): ?>
                <form method="POST" autocomplete="off" style="display:inline;" onsubmit="return confirm('Approve this claim?');">
                    <input type="hidden" name="csrf_token"   value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="claim_id"     value="<?php echo (int)$a['ref_id']; ?>">
                    <input type="hidden" name="action"       value="approve_claim">
                    <input type="hidden" name="redirect_tab" value="overview">
                    <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-check"></i> Approve Claim</button>
                </form>
                <form method="POST" autocomplete="off" style="display:inline;" onsubmit="return confirm('Reject this claim?');">
                    <input type="hidden" name="csrf_token"   value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="claim_id"     value="<?php echo (int)$a['ref_id']; ?>">
                    <input type="hidden" name="action"       value="reject_claim">
                    <input type="hidden" name="redirect_tab" value="overview">
                    <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-times"></i> Reject Claim</button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>

<!--
    ══ REQUIRED DB MIGRATION (run once if columns don't exist) ══
    ALTER TABLE claims ADD COLUMN IF NOT EXISTS updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP;
    ALTER TABLE items  ADD COLUMN IF NOT EXISTS updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP;
-->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// FIX: switchTab defined in global scope (outside DOMContentLoaded) so that
// inline onclick="switchTab('pending')" attributes can call it before the
// DOMContentLoaded event fires and also after — order of execution is guaranteed.
function switchTab(tabName) {
    document.querySelectorAll('.tab-btn').forEach(b  => b.classList.remove('active'));
    document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
    const btn  = document.querySelector(`.tab-btn[data-tab="${tabName}"]`);
    const pane = document.getElementById('tab-' + tabName);
    if (btn)  btn.classList.add('active');
    if (pane) pane.classList.add('active');
    history.replaceState(null, '', '#' + tabName);
}

document.addEventListener('DOMContentLoaded', function () {

    // ── Sidebar toggle ──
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

    // ── Tabs ──
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.addEventListener('click', function () { switchTab(this.dataset.tab); });
    });

    // ── Claims filter ──
    // FIX: selector is now #claimsTable tbody tr[data-status] — since modals are
    // no longer inside the <tbody>, this correctly targets only data rows.
    document.querySelectorAll('#claimFilter .f-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            document.querySelectorAll('#claimFilter .f-btn').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            const filter = this.dataset.filter;
            document.querySelectorAll('#claimsTable tbody tr[data-status]').forEach(row => {
                row.style.display = (filter === 'all' || row.dataset.status === filter) ? '' : 'none';
            });
        });
    });

    // ── Auto-dismiss flash alert ──
    const flash = document.getElementById('flashAlert');
    if (flash) {
        setTimeout(() => {
            flash.style.transition = 'opacity .5s';
            flash.style.opacity    = '0';
            setTimeout(() => flash.remove(), 500);
        }, 5000);
    }

    // ── Restore tab from URL hash ──
    const hash = (window.location.hash || '').replace('#', '');
    if (['pending', 'claims', 'overview'].includes(hash)) {
        switchTab(hash);
    }
});
</script>
</body>
</html>
<?php
require_once '../config/database.php';
require_once '../auth/auth_check.php';

requireLogin();

$claim_id = isset($_GET['id']) ? intval($_GET['id']) : null;

if (!$claim_id) {
    header("Location: ../pages/user_dashboard.php");
    exit();
}

// FIX: prepared statement — no string interpolation
$isAdmin   = isAdmin() ? 1 : 0;
$user_id   = (int)$_SESSION['user_id'];

$stmt = $conn->prepare("
    SELECT c.*, i.item_name, i.item_type, i.category, i.location,
           i.claim_location, i.claim_schedule, i.claim_details,
           i.date_lost_or_found, i.image_path,
           u.username, u.email
    FROM claims c
    JOIN items i  ON c.item_id   = i.id
    JOIN users u  ON c.claimer_id = u.id
    WHERE c.id = ?
      AND (c.claimer_id = ? OR i.user_id = ? OR ? = 1)
");
$stmt->bind_param("iiii", $claim_id, $user_id, $user_id, $isAdmin);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: ../pages/user_dashboard.php?error=Claim not found");
    exit();
}
$claim = $result->fetch_assoc();
$stmt->close();

// Status config for display
$statusConfig = [
    'pending'  => ['color' => '#fbbf24', 'bg' => 'rgba(245,158,11,.15)',  'icon' => 'fa-clock',        'label' => 'Pending Review'],
    'active'   => ['color' => '#60a5fa', 'bg' => 'rgba(96,165,250,.15)',  'icon' => 'fa-spinner',      'label' => 'Active'],
    'resolved' => ['color' => '#34d399', 'bg' => 'rgba(52,211,153,.15)',  'icon' => 'fa-check-circle', 'label' => 'Resolved'],
    'rejected' => ['color' => '#f87171', 'bg' => 'rgba(248,113,113,.15)', 'icon' => 'fa-times-circle', 'label' => 'Rejected'],
];
$claimStatus = strtolower($claim['claim_status'] ?? 'pending');
$sc = $statusConfig[$claimStatus] ?? $statusConfig['pending'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Claim Details — iBaLikPH</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }

        :root {
            --dark-bg:           #0f172a;
            --dark-bg-secondary: #1a2847;
            --dark-bg-tertiary:  #253555;
            --primary-blue:      #0ea5e9;
            --accent-teal:       #14b8a6;
            --text-primary:      #ffffff;
            --text-secondary:    #cbd5e1;
            --text-tertiary:     #94a3b8;
            --border-color:      #334155;
            --green:             #10b981;
            --red:               #ef4444;
            --yellow:            #f59e0b;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--dark-bg);
            color: var(--text-primary);
            min-height: 100vh;
        }

        .page-wrapper {
            max-width: 760px;
            margin: 60px auto 80px;
            padding: 0 20px;
        }

        /* ── Back link ── */
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--text-tertiary);
            font-size: 14px;
            font-weight: 500;
            text-decoration: none;
            margin-bottom: 28px;
            transition: color .2s;
        }
        .back-link:hover { color: var(--primary-blue); }

        /* ── Main card ── */
        .details-card {
            background: var(--dark-bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 16px;
            overflow: hidden;
        }

        .details-card-header {
            padding: 28px 32px 24px;
            border-bottom: 1px solid var(--border-color);
            background: linear-gradient(135deg, var(--dark-bg-tertiary), var(--dark-bg-secondary));
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
        }
        .header-title { font-size: 22px; font-weight: 700; color: var(--text-primary); margin: 0 0 4px; }
        .header-title span {
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-teal));
            -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;
        }
        .header-sub { font-size: 13px; color: var(--text-tertiary); }

        /* ── Status banner ── */
        .status-banner {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 18px 24px;
            border-radius: 12px;
            border: 1px solid;
            margin: 28px 32px 0;
        }
        .status-icon {
            width: 44px; height: 44px; border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 18px; flex-shrink: 0;
        }
        .status-label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .7px; opacity: .7; margin-bottom: 2px; }
        .status-value { font-size: 16px; font-weight: 700; }

        /* ── Item image ── */
        .item-image-wrap {
            margin: 24px 32px 0;
            border-radius: 12px;
            overflow: hidden;
            border: 1px solid var(--border-color);
            max-height: 280px;
        }
        .item-image-wrap img { width: 100%; height: 280px; object-fit: cover; display: block; }
        .item-image-placeholder {
            height: 160px;
            background: var(--dark-bg-tertiary);
            display: flex; align-items: center; justify-content: center;
            font-size: 48px; color: var(--border-color);
        }

        /* ── Sections ── */
        .details-body { padding: 28px 32px; }

        .section {
            margin-bottom: 28px;
            padding-bottom: 28px;
            border-bottom: 1px solid var(--border-color);
        }
        .section:last-child { margin-bottom: 0; padding-bottom: 0; border-bottom: none; }

        .section-title {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .8px;
            color: var(--primary-blue);
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }
        @media (max-width: 520px) { .info-grid { grid-template-columns: 1fr; } }

        .info-field-label {
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: .5px;
            color: var(--text-tertiary);
            margin-bottom: 4px;
        }
        .info-field-value {
            font-size: 14px;
            font-weight: 500;
            color: var(--text-primary);
        }

        /* ── Proof box ── */
        .proof-box {
            background: var(--dark-bg-tertiary);
            border: 1px solid var(--border-color);
            border-radius: 10px;
            padding: 18px 20px;
            font-size: 14px;
            color: var(--text-secondary);
            line-height: 1.7;
            position: relative;
            overflow: hidden;
        }
        .proof-box::before {
            content: '';
            position: absolute;
            left: 0; top: 0; bottom: 0; width: 4px;
            background: linear-gradient(180deg, var(--primary-blue), var(--accent-teal));
        }

        /* ── Collection box ── */
        .collection-box {
            background: rgba(16,185,129,.06);
            border: 1px solid rgba(16,185,129,.2);
            border-radius: 10px;
            padding: 20px;
        }
        .collection-row {
            display: flex;
            gap: 12px;
            padding: 10px 0;
            border-bottom: 1px solid rgba(16,185,129,.1);
        }
        .collection-row:last-child { border-bottom: none; padding-bottom: 0; }
        .collection-row i { color: var(--green); width: 18px; flex-shrink: 0; margin-top: 2px; }
        .collection-row-text { font-size: 14px; color: var(--text-secondary); }
        .collection-row-label { font-size: 11px; font-weight: 700; color: var(--green); text-transform: uppercase; letter-spacing: .5px; margin-bottom: 2px; }

        /* ── Badges ── */
        .badge-type {
            display: inline-flex; align-items: center; gap: 5px;
            padding: 4px 10px; border-radius: 6px;
            font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px;
        }
        .badge-lost    { background: rgba(239,68,68,.15);  color: #f87171; }
        .badge-found   { background: rgba(16,185,129,.15); color: #34d399; }
        .badge-claimed { background: rgba(99,102,241,.15); color: #818cf8; }

        /* ── Back button ── */
        .btn-back-bottom {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 11px 28px;
            border: 1px solid var(--border-color);
            border-radius: 10px;
            background: transparent;
            color: var(--text-secondary);
            font-size: 14px;
            font-weight: 600;
            font-family: 'Inter', sans-serif;
            cursor: pointer;
            text-decoration: none;
            transition: all .2s;
        }
        .btn-back-bottom:hover { border-color: var(--primary-blue); color: var(--primary-blue); }

        @media (max-width: 600px) {
            .details-card-header, .details-body { padding: 20px; }
            .item-image-wrap, .status-banner { margin-left: 20px; margin-right: 20px; }
        }
    </style>
</head>
<body>
    <?php include '../includes/navbar.php'; ?>

    <div class="page-wrapper">
        <a href="javascript:history.back()" class="back-link">
            <i class="fas fa-arrow-left"></i> Back
        </a>

        <div class="details-card">

            <!-- Header -->
            <div class="details-card-header">
                <div>
                    <div class="header-title">
                        <i class="fas fa-handshake" style="margin-right:10px;font-size:19px;"></i>Claim <span>#<?php echo (int)$claim_id; ?></span>
                    </div>
                    <div class="header-sub">Submitted <?php echo date('F j, Y \a\t g:i A', strtotime($claim['claim_date'])); ?></div>
                </div>
                <?php
                $typeClass = $claim['item_type'] === 'found' ? 'badge-found' : 'badge-lost';
                $typeIcon  = $claim['item_type'] === 'found' ? 'fa-check-circle' : 'fa-exclamation-circle';
                ?>
                <span class="badge-type <?php echo $typeClass; ?>">
                    <i class="fas <?php echo $typeIcon; ?>"></i>
                    <?php echo ucfirst($claim['item_type']); ?> Item
                </span>
            </div>

            <!-- Status Banner -->
            <div class="status-banner" style="background:<?php echo $sc['bg']; ?>;border-color:<?php echo $sc['color']; ?>33;">
                <div class="status-icon" style="background:<?php echo $sc['bg']; ?>;color:<?php echo $sc['color']; ?>;">
                    <i class="fas <?php echo $sc['icon']; ?>"></i>
                </div>
                <div>
                    <div class="status-label" style="color:<?php echo $sc['color']; ?>;">Claim Status</div>
                    <div class="status-value" style="color:<?php echo $sc['color']; ?>;"><?php echo $sc['label']; ?></div>
                </div>
            </div>

            <!-- Item image -->
            <?php if (!empty($claim['image_path'])): ?>
            <div class="item-image-wrap" style="margin-top:24px;">
                <img src="<?php echo htmlspecialchars($claim['image_path']); ?>"
                     alt="<?php echo htmlspecialchars($claim['item_name']); ?>">
            </div>
            <?php else: ?>
            <div class="item-image-wrap" style="margin-top:24px;">
                <div class="item-image-placeholder"><i class="fas fa-box"></i></div>
            </div>
            <?php endif; ?>

            <div class="details-body">

                <!-- Item Info -->
                <div class="section">
                    <div class="section-title">
                        <i class="fas fa-box"></i> Item Information
                    </div>
                    <div class="info-grid">
                        <div>
                            <div class="info-field-label">Item Name</div>
                            <div class="info-field-value"><?php echo htmlspecialchars($claim['item_name']); ?></div>
                        </div>
                        <div>
                            <div class="info-field-label">Category</div>
                            <div class="info-field-value"><?php echo htmlspecialchars(ucfirst($claim['category'] ?? '—')); ?></div>
                        </div>
                        <div>
                            <div class="info-field-label">Location</div>
                            <div class="info-field-value"><?php echo htmlspecialchars($claim['location']); ?></div>
                        </div>
                        <div>
                            <div class="info-field-label">Date Lost / Found</div>
                            <div class="info-field-value"><?php echo date('M d, Y', strtotime($claim['date_lost_or_found'])); ?></div>
                        </div>
                    </div>
                </div>

                <!-- Claimer Info -->
                <div class="section">
                    <div class="section-title">
                        <i class="fas fa-user"></i> Claimer Information
                    </div>
                    <div class="info-grid">
                        <div>
                            <div class="info-field-label">Username</div>
                            <div class="info-field-value"><?php echo htmlspecialchars($claim['username']); ?></div>
                        </div>
                        <div>
                            <div class="info-field-label">Email</div>
                            <div class="info-field-value"><?php echo htmlspecialchars($claim['email']); ?></div>
                        </div>
                        <div>
                            <div class="info-field-label">Claim Date</div>
                            <div class="info-field-value"><?php echo date('M d, Y g:i A', strtotime($claim['claim_date'])); ?></div>
                        </div>
                    </div>
                </div>

                <!-- Proof of Ownership -->
                <div class="section">
                    <div class="section-title">
                        <i class="fas fa-file-alt"></i> Proof of Ownership
                    </div>
                    <div class="proof-box">
                        <?php echo nl2br(htmlspecialchars($claim['claim_message'] ?? $claim['claim_proof'] ?? '—')); ?>
                    </div>
                </div>

                <!-- Collection Details (only if approved/resolved) -->
                <?php if (!empty($claim['claim_location'])): ?>
                <div class="section">
                    <div class="section-title">
                        <i class="fas fa-map-marker-alt"></i> Collection Details
                    </div>
                    <div class="collection-box">
                        <?php if (!empty($claim['claim_location'])): ?>
                        <div class="collection-row">
                            <i class="fas fa-map-pin"></i>
                            <div>
                                <div class="collection-row-label">Pickup Location</div>
                                <div class="collection-row-text"><?php echo htmlspecialchars($claim['claim_location']); ?></div>
                            </div>
                        </div>
                        <?php endif; ?>
                        <?php if (!empty($claim['claim_schedule'])): ?>
                        <div class="collection-row">
                            <i class="fas fa-calendar-alt"></i>
                            <div>
                                <div class="collection-row-label">Schedule</div>
                                <div class="collection-row-text"><?php echo htmlspecialchars($claim['claim_schedule']); ?></div>
                            </div>
                        </div>
                        <?php endif; ?>
                        <?php if (!empty($claim['claim_details'])): ?>
                        <div class="collection-row">
                            <i class="fas fa-info-circle"></i>
                            <div>
                                <div class="collection-row-label">Instructions</div>
                                <div class="collection-row-text"><?php echo nl2br(htmlspecialchars($claim['claim_details'])); ?></div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Back button -->
                <a href="javascript:history.back()" class="btn-back-bottom">
                    <i class="fas fa-arrow-left"></i> Go Back
                </a>

            </div><!-- /.details-body -->
        </div><!-- /.details-card -->
    </div>

    <?php include '../includes/footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
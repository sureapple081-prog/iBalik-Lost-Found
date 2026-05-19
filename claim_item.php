<?php
require_once '../config/database.php';
require_once '../auth/auth_check.php';

requireLogin();

$item_id = isset($_GET['id']) ? intval($_GET['id']) : null;
$error   = '';
$success = '';

if (!$item_id) {
    header("Location: ../index.php");
    exit();
}

// FIX: prepared statement — no more string interpolation
$stmt = $conn->prepare("SELECT i.*, u.username FROM items i JOIN users u ON i.user_id = u.id WHERE i.id = ?");
$stmt->bind_param("i", $item_id);
$stmt->execute();
$item_result = $stmt->get_result();

if ($item_result->num_rows === 0) {
    header("Location: ../index.php?error=Item not found");
    exit();
}
$item = $item_result->fetch_assoc();
$stmt->close();

// Check if already claimed
$stmt2 = $conn->prepare("SELECT id FROM claims WHERE item_id = ? AND claimer_id = ?");
$stmt2->bind_param("ii", $item_id, $_SESSION['user_id']);
$stmt2->execute();
$claim_exists = $stmt2->get_result()->num_rows > 0;
$stmt2->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $claim_proof    = trim($_POST['claim_proof']    ?? '');
    $contact_method = trim($_POST['contact_method'] ?? '');

    if (empty($claim_proof) || empty($contact_method)) {
        $error = "Please fill in all required fields.";
    } elseif ($claim_exists) {
        $error = "You have already submitted a claim for this item.";
    } else {
        $user_id      = $_SESSION['user_id'];
        $claim_status = 'pending';
        // Store contact method inside claim_message since the schema has that column
        $claim_message = "[Contact: $contact_method] $claim_proof";

        $ins = $conn->prepare("INSERT INTO claims (item_id, claimer_id, claim_message, claim_status) VALUES (?, ?, ?, ?)");
        $ins->bind_param("iiss", $item_id, $user_id, $claim_message, $claim_status);

        if ($ins->execute()) {
            $success = "Claim submitted successfully! Awaiting admin approval.";
            $claim_exists = true;

            if (function_exists('sendNotification')) {
                sendNotification($item['user_id'], 'new_claim',
                    "Someone has claimed your item: " . htmlspecialchars($item['item_name']),
                    $item_id);
            }
            if (function_exists('logActivity')) {
                logActivity($user_id, 'Item Claimed', $item_id, "Claimed: " . htmlspecialchars($item['item_name']));
            }

            header("refresh:2;url=../pages/user_dashboard.php?section=my_claims");
        } else {
            $error = "Error submitting claim. Please try again.";
        }
        $ins->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Claim Item — iBaLikPH</title>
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

        /* ── Page wrapper ── */
        .page-wrapper {
            max-width: 720px;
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

        /* ── Card ── */
        .claim-card {
            background: var(--dark-bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 16px;
            overflow: hidden;
        }

        .claim-card-header {
            padding: 28px 32px 24px;
            border-bottom: 1px solid var(--border-color);
            background: linear-gradient(135deg, var(--dark-bg-tertiary), var(--dark-bg-secondary));
        }
        .claim-card-header h2 {
            font-size: 22px;
            font-weight: 700;
            color: var(--text-primary);
            margin: 0;
        }
        .claim-card-header h2 span {
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-teal));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .claim-card-header p {
            font-size: 13px;
            color: var(--text-tertiary);
            margin: 6px 0 0;
        }

        .claim-card-body { padding: 32px; }

        /* ── Alerts ── */
        .alert-custom {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 14px 18px;
            border-radius: 10px;
            margin-bottom: 24px;
            font-size: 14px;
            font-weight: 500;
        }
        .alert-custom i { margin-top: 1px; flex-shrink: 0; }
        .alert-danger  { background: rgba(239,68,68,.12);  border: 1px solid rgba(239,68,68,.3);  color: #fca5a5; }
        .alert-success { background: rgba(16,185,129,.12); border: 1px solid rgba(16,185,129,.3); color: #6ee7b7; }
        .alert-warning { background: rgba(245,158,11,.12); border: 1px solid rgba(245,158,11,.3); color: #fcd34d; }

        /* ── Item Preview ── */
        .item-preview {
            background: var(--dark-bg-tertiary);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 20px 24px;
            margin-bottom: 28px;
            position: relative;
            overflow: hidden;
        }
        .item-preview::before {
            content: '';
            position: absolute;
            left: 0; top: 0; bottom: 0;
            width: 4px;
            background: linear-gradient(180deg, var(--primary-blue), var(--accent-teal));
            border-radius: 4px 0 0 4px;
        }
        .item-preview-title {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .8px;
            color: var(--primary-blue);
            margin-bottom: 14px;
        }
        .item-preview-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px 24px;
        }
        @media (max-width: 500px) { .item-preview-grid { grid-template-columns: 1fr; } }
        .preview-field-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .5px;
            color: var(--text-tertiary);
            margin-bottom: 3px;
        }
        .preview-field-value {
            font-size: 14px;
            font-weight: 500;
            color: var(--text-primary);
        }

        /* ── Status badges ── */
        .badge-status {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .5px;
        }
        .badge-lost    { background: rgba(239,68,68,.15);  color: #f87171; }
        .badge-found   { background: rgba(16,185,129,.15); color: #34d399; }
        .badge-claimed { background: rgba(99,102,241,.15); color: #818cf8; }
        .badge-pending { background: rgba(245,158,11,.15); color: #fbbf24; }

        /* ── Info box ── */
        .info-box {
            background: rgba(14,165,233,.08);
            border: 1px solid rgba(14,165,233,.2);
            border-radius: 10px;
            padding: 14px 18px;
            margin-bottom: 28px;
            font-size: 13px;
            color: var(--text-secondary);
            display: flex;
            gap: 10px;
            align-items: flex-start;
        }
        .info-box i { color: var(--primary-blue); flex-shrink: 0; margin-top: 2px; }

        /* ── Form ── */
        .form-section-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .7px;
            color: var(--primary-blue);
            margin-bottom: 8px;
            display: block;
        }
        .form-group { margin-bottom: 22px; }

        .form-control,
        .form-select {
            width: 100%;
            background: var(--dark-bg);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            color: var(--text-primary);
            font-size: 14px;
            padding: 11px 14px;
            font-family: 'Inter', sans-serif;
            transition: all .2s;
        }
        .form-control::placeholder { color: var(--text-tertiary); }
        .form-control:focus,
        .form-select:focus {
            outline: none;
            border-color: var(--primary-blue);
            background: var(--dark-bg-tertiary);
            box-shadow: 0 0 0 3px rgba(14,165,233,.12);
            color: var(--text-primary);
        }
        .form-select option { background: var(--dark-bg); color: var(--text-primary); }
        .form-hint { font-size: 12px; color: var(--text-tertiary); margin-top: 6px; }

        /* ── Buttons ── */
        .btn-submit {
            width: 100%;
            padding: 13px;
            border: none;
            border-radius: 10px;
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-teal));
            color: #fff;
            font-size: 15px;
            font-weight: 700;
            font-family: 'Inter', sans-serif;
            cursor: pointer;
            transition: all .3s;
            box-shadow: 0 8px 24px rgba(14,165,233,.25);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-bottom: 12px;
        }
        .btn-submit:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 32px rgba(14,165,233,.4);
        }
        .btn-back-form {
            width: 100%;
            padding: 11px;
            border: 1px solid var(--border-color);
            border-radius: 10px;
            background: transparent;
            color: var(--text-secondary);
            font-size: 14px;
            font-weight: 600;
            font-family: 'Inter', sans-serif;
            cursor: pointer;
            transition: all .2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .btn-back-form:hover { border-color: var(--primary-blue); color: var(--primary-blue); }

        /* ── Already claimed state ── */
        .already-claimed {
            text-align: center;
            padding: 32px 20px;
        }
        .already-claimed i {
            font-size: 48px;
            color: var(--yellow);
            margin-bottom: 16px;
            display: block;
        }
        .already-claimed h4 { font-size: 18px; font-weight: 700; margin-bottom: 8px; }
        .already-claimed p  { font-size: 14px; color: var(--text-tertiary); margin-bottom: 24px; }
    </style>
</head>
<body>
    <?php include '../includes/navbar.php'; ?>

    <div class="page-wrapper">
        <a href="javascript:history.back()" class="back-link">
            <i class="fas fa-arrow-left"></i> Back
        </a>

        <div class="claim-card">
            <div class="claim-card-header">
                <h2><i class="fas fa-handshake" style="margin-right:10px;font-size:20px;"></i>Submit a <span>Claim</span></h2>
                <p>Fill in the details below to claim ownership of this item.</p>
            </div>

            <div class="claim-card-body">

                <?php if ($error): ?>
                <div class="alert-custom alert-danger">
                    <i class="fas fa-times-circle"></i>
                    <span><?php echo htmlspecialchars($error); ?></span>
                </div>
                <?php endif; ?>

                <?php if ($success): ?>
                <div class="alert-custom alert-success">
                    <i class="fas fa-check-circle"></i>
                    <span><?php echo htmlspecialchars($success); ?> Redirecting to your dashboard…</span>
                </div>
                <?php endif; ?>

                <!-- Item Preview -->
                <div class="item-preview">
                    <div class="item-preview-title"><i class="fas fa-box" style="margin-right:6px;"></i>Item Details</div>
                    <div class="item-preview-grid">
                        <div>
                            <div class="preview-field-label">Item Name</div>
                            <div class="preview-field-value"><?php echo htmlspecialchars($item['item_name']); ?></div>
                        </div>
                        <div>
                            <div class="preview-field-label">Type</div>
                            <div class="preview-field-value">
                                <?php
                                $typeClass = $item['item_type'] === 'found' ? 'badge-found' : 'badge-lost';
                                $typeIcon  = $item['item_type'] === 'found' ? 'fa-check-circle' : 'fa-exclamation-circle';
                                ?>
                                <span class="badge-status <?php echo $typeClass; ?>">
                                    <i class="fas <?php echo $typeIcon; ?>"></i>
                                    <?php echo ucfirst($item['item_type']); ?>
                                </span>
                            </div>
                        </div>
                        <div>
                            <div class="preview-field-label">Location</div>
                            <div class="preview-field-value"><?php echo htmlspecialchars($item['location']); ?></div>
                        </div>
                        <div>
                            <div class="preview-field-label">Date</div>
                            <div class="preview-field-value"><?php echo date('M d, Y', strtotime($item['date_lost_or_found'])); ?></div>
                        </div>
                        <div>
                            <div class="preview-field-label">Reported by</div>
                            <div class="preview-field-value"><?php echo htmlspecialchars($item['username']); ?></div>
                        </div>
                        <div>
                            <div class="preview-field-label">Category</div>
                            <div class="preview-field-value"><?php echo htmlspecialchars(ucfirst($item['category'])); ?></div>
                        </div>
                    </div>
                </div>

                <!-- Info box -->
                <div class="info-box">
                    <i class="fas fa-info-circle"></i>
                    <span>Provide detailed information about how this item belongs to you. Be specific about identifying marks, serial numbers, or unique characteristics. The admin will review your claim before approval.</span>
                </div>

                <?php if ($claim_exists && !$success): ?>
                    <!-- Already claimed -->
                    <div class="already-claimed">
                        <i class="fas fa-clock"></i>
                        <h4>Claim Already Submitted</h4>
                        <p>You've already submitted a claim for this item. Check your dashboard for the current status.</p>
                        <a href="../pages/user_dashboard.php?section=my_claims" class="btn-submit" style="text-decoration:none;max-width:280px;margin:0 auto;">
                            <i class="fas fa-list"></i> View My Claims
                        </a>
                    </div>
                <?php elseif (!$success): ?>
                    <!-- Claim Form -->
                    <form method="POST" autocomplete="off">

                        <div class="form-group">
                            <label for="contact_method" class="form-section-label">
                                <i class="fas fa-phone" style="margin-right:5px;"></i>Preferred Contact Method *
                            </label>
                            <select class="form-select" id="contact_method" name="contact_method" required>
                                <option value="">— Select a method —</option>
                                <option value="email">Email</option>
                                <option value="phone">Phone</option>
                                <option value="messaging">In-App Messaging</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="claim_proof" class="form-section-label">
                                <i class="fas fa-file-alt" style="margin-right:5px;"></i>Proof of Ownership *
                            </label>
                            <textarea class="form-control" id="claim_proof" name="claim_proof" rows="6"
                                placeholder="Describe specific details that prove this item belongs to you (e.g., serial number, unique marks, color, brand, where/when you lost it, etc.)"
                                required></textarea>
                            <div class="form-hint">Be as specific as possible. Vague claims may be rejected.</div>
                        </div>

                        <button type="submit" class="btn-submit">
                            <i class="fas fa-paper-plane"></i> Submit Claim
                        </button>
                        <button type="button" class="btn-back-form" onclick="window.history.back()">
                            <i class="fas fa-arrow-left"></i> Go Back
                        </button>
                    </form>
                <?php endif; ?>

            </div><!-- /.claim-card-body -->
        </div><!-- /.claim-card -->
    </div>

    <?php include '../includes/footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
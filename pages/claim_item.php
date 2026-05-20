<?php
// ═══════════════════════════════════════════════════════════════
// CLAIM ITEM PAGE
// Allows users to claim ownership of lost/found items
// ═══════════════════════════════════════════════════════════════

// Include database configuration
require_once '../config/database.php';
// Include authentication functions
require_once '../auth/auth_check.php';

// Require user to be logged in
requireLogin();

// Get item ID from URL parameter
$item_id = isset($_GET['id']) ? intval($_GET['id']) : null;
// Initialize error message
$error   = '';
// Initialize success message
$success = '';

// Check if item ID is not provided
if (!$item_id) {
    // Redirect to home page
    header("Location: ../index.php");
    exit();
}

// Use prepared statement to prevent SQL injection
$stmt = $conn->prepare("SELECT i.*, u.username FROM items i JOIN users u ON i.user_id = u.id WHERE i.id = ?");
// Bind integer parameter for item_id
$stmt->bind_param("i", $item_id);
// Execute the prepared statement
$stmt->execute();
// Get the result set
$item_result = $stmt->get_result();

// Check if item was not found
if ($item_result->num_rows === 0) {
    // Redirect with error message
    header("Location: ../index.php?error=Item not found");
    exit();
}
// Fetch item data as associative array
$item = $item_result->fetch_assoc();
// Close the statement
$stmt->close();

// Check if user already has a claim for this item
$stmt2 = $conn->prepare("SELECT id FROM claims WHERE item_id = ? AND claimer_id = ?");
// Bind parameters: item_id and current user_id
$stmt2->bind_param("ii", $item_id, $_SESSION['user_id']);
// Execute the prepared statement
$stmt2->execute();
// Check if any existing claims found
$claim_exists = $stmt2->get_result()->num_rows > 0;
// Close the statement
$stmt2->close();

// Check if form was submitted via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get and trim claim proof text from form
    $claim_proof    = trim($_POST['claim_proof']    ?? '');
    // Get and trim contact method from form
    $contact_method = trim($_POST['contact_method'] ?? '');

    // Check if any required field is empty
    if (empty($claim_proof) || empty($contact_method)) {
        // Set error message
        $error = "Please fill in all required fields.";
    } // Check if user already has a claim for this item
    elseif ($claim_exists) {
        // Set error message
        $error = "You have already submitted a claim for this item.";
    } else {
        // Get current user ID
        $user_id      = $_SESSION['user_id'];
        // Set initial claim status to pending
        $claim_status = 'pending';
        // Combine contact method and proof into message
        $claim_message = "[Contact: $contact_method] $claim_proof";

        // Prepare SQL INSERT statement for new claim
        $ins = $conn->prepare("INSERT INTO claims (item_id, claimer_id, claim_message, claim_status) VALUES (?, ?, ?, ?)");
        // Bind parameters: item_id, user_id, message, status
        $ins->bind_param("iiss", $item_id, $user_id, $claim_message, $claim_status);

        // Execute the insert statement
        if ($ins->execute()) {
            // Set success message
            $success = "Claim submitted successfully! Awaiting admin approval.";
            // Update flag so UI shows claim already submitted
            $claim_exists = true;

            // Check if sendNotification function exists
            if (function_exists('sendNotification')) {
                // Send notification to item owner about new claim
                sendNotification($item['user_id'], 'new_claim',
                    "Someone has claimed your item: " . htmlspecialchars($item['item_name']),
                    $item_id);
            }
            // Check if logActivity function exists
            if (function_exists('logActivity')) {
                // Log the claim activity for audit trail
                logActivity($user_id, 'Item Claimed', $item_id, "Claimed: " . htmlspecialchars($item['item_name']));
            }

            // Redirect to user dashboard after 2 seconds
            header("refresh:2;url=../pages/user_dashboard.php?section=my_claims");
        } else {
            // Set error message if insert fails
            $error = "Error submitting claim. Please try again.";
        }
        // Close the insert statement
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
    <!-- Bootstrap CSS framework -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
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

        /* Page wrapper container */
        .page-wrapper {
            max-width: 720px;
            margin: 60px auto 80px;
            padding: 0 20px;
        }

        /* Back link styling */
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

        /* Claim card styling */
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

        /* Alert styling */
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

        /* Form styling */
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
    </style>
</head>
<body>
    <!-- Include navigation bar -->
    <?php include '../includes/navbar.php'; ?>

    <div class="page-wrapper">
        <!-- Back link button -->
        <a href="javascript:history.back()" class="back-link">
            <i class="fas fa-arrow-left"></i> Back
        </a>

        <div class="claim-card">
            <!-- Card header with title -->
            <div class="claim-card-header">
                <h2><i class="fas fa-handshake" style="margin-right:10px;font-size:20px;"></i>Submit a <span>Claim</span></h2>
                <p>Fill in the details below to claim ownership of this item.</p>
            </div>

            <div class="claim-card-body">

                <!-- Display error message if validation fails -->
                <?php if ($error): ?>
                <div class="alert-custom alert-danger">
                    <i class="fas fa-times-circle"></i>
                    <span><?php echo htmlspecialchars($error); ?></span>
                </div>
                <?php endif; ?>

                <!-- Display success message if claim submitted -->
                <?php if ($success): ?>
                <div class="alert-custom alert-success">
                    <i class="fas fa-check-circle"></i>
                    <span><?php echo htmlspecialchars($success); ?> Redirecting to your dashboard…</span>
                </div>
                <?php endif; ?>

                <!-- Item preview section -->
                <div style="background: var(--dark-bg-tertiary); border: 1px solid var(--border-color); border-radius: 12px; padding: 20px 24px; margin-bottom: 28px; position: relative; overflow: hidden;">
                    <div style="content: ''; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: linear-gradient(180deg, var(--primary-blue), var(--accent-teal));" ></div>
                    <!-- Item name -->
                    <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .8px; color: var(--primary-blue); margin-bottom: 14px;">
                        <i class="fas fa-box" style="margin-right:6px;"></i>Item Details
                    </div>
                    <!-- Item details grid -->
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px 24px;">
                        <!-- Item name field -->
                        <div>
                            <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; color: var(--text-tertiary); margin-bottom: 3px;">Item Name</div>
                            <div style="font-size: 14px; font-weight: 500; color: var(--text-primary);"><?php echo htmlspecialchars($item['item_name']); ?></div>
                        </div>
                        <!-- Item type field -->
                        <div>
                            <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; color: var(--text-tertiary); margin-bottom: 3px;">Type</div>
                            <div style="font-size: 14px; font-weight: 500; color: var(--text-primary);"><?php echo ucfirst($item['item_type']); ?></div>
                        </div>
                        <!-- Location field -->
                        <div>
                            <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; color: var(--text-tertiary); margin-bottom: 3px;">Location</div>
                            <div style="font-size: 14px; font-weight: 500; color: var(--text-primary);"><?php echo htmlspecialchars($item['location']); ?></div>
                        </div>
                        <!-- Date field -->
                        <div>
                            <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; color: var(--text-tertiary); margin-bottom: 3px;">Date</div>
                            <div style="font-size: 14px; font-weight: 500; color: var(--text-primary);"><?php echo date('M d, Y', strtotime($item['date_lost_or_found'])); ?></div>
                        </div>
                        <!-- Reported by field -->
                        <div>
                            <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; color: var(--text-tertiary); margin-bottom: 3px;">Reported by</div>
                            <div style="font-size: 14px; font-weight: 500; color: var(--text-primary);"><?php echo htmlspecialchars($item['username']); ?></div>
                        </div>
                        <!-- Category field -->
                        <div>
                            <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; color: var(--text-tertiary); margin-bottom: 3px;">Category</div>
                            <div style="font-size: 14px; font-weight: 500; color: var(--text-primary);"><?php echo htmlspecialchars(ucfirst($item['category'])); ?></div>
                        </div>
                    </div>
                </div>

                <!-- Info box with instructions -->
                <div style="background: rgba(14,165,233,.08); border: 1px solid rgba(14,165,233,.2); border-radius: 10px; padding: 14px 18px; margin-bottom: 28px; font-size: 13px; color: var(--text-secondary); display: flex; gap: 10px; align-items: flex-start;">
                    <i class="fas fa-info-circle" style="color: var(--primary-blue); flex-shrink: 0; margin-top: 2px;"></i>
                    <span>Provide detailed information about how this item belongs to you. Be specific about identifying marks, serial numbers, or unique characteristics.</span>
                </div>

                <!-- Show if claim already exists -->
                <?php if ($claim_exists && !$success): ?>
                    <div style="text-align: center; padding: 32px 20px;">
                        <i class="fas fa-clock" style="font-size: 48px; color: var(--yellow); margin-bottom: 16px; display: block;"></i>
                        <h4 style="font-size: 18px; font-weight: 700; margin-bottom: 8px;">Claim Already Submitted</h4>
                        <p style="font-size: 14px; color: var(--text-tertiary); margin-bottom: 24px;">You've already submitted a claim for this item. Check your dashboard for the current status.</p>
                        <a href="../pages/user_dashboard.php?section=my_claims" class="btn-submit" style="text-decoration:none;max-width:280px;margin:0 auto; display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 13px; border: none; border-radius: 10px; background: linear-gradient(135deg, var(--primary-blue), var(--accent-teal)); color: #fff; font-size: 15px; font-weight: 700; cursor: pointer;">
                            <i class="fas fa-list"></i> View My Claims
                        </a>
                    </div>
                <!-- Show form if no existing claim -->
                <?php elseif (!$success): ?>
                    <!-- Claim submission form -->
                    <form method="POST" autocomplete="off">

                        <!-- Contact method selection -->
                        <div style="margin-bottom: 22px;">
                            <label for="contact_method" style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .7px; color: var(--primary-blue); margin-bottom: 8px; display: block;">
                                <i class="fas fa-phone" style="margin-right:5px;"></i>Preferred Contact Method *
                            </label>
                            <select class="form-select" id="contact_method" name="contact_method" required>
                                <option value="">— Select a method —</option>
                                <option value="email">Email</option>
                                <option value="phone">Phone</option>
                                <option value="messaging">In-App Messaging</option>
                            </select>
                        </div>

                        <!-- Claim proof textarea -->
                        <div style="margin-bottom: 22px;">
                            <label for="claim_proof" style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .7px; color: var(--primary-blue); margin-bottom: 8px; display: block;">
                                <i class="fas fa-file-alt" style="margin-right:5px;"></i>Proof of Ownership *
                            </label>
                            <textarea class="form-control" id="claim_proof" name="claim_proof" rows="6"
                                placeholder="Describe specific details that prove this item belongs to you (e.g., serial number, unique marks, color, brand, where/when you lost it, etc.)"
                                required></textarea>
                            <div style="font-size: 12px; color: var(--text-tertiary); margin-top: 6px;">Be as specific as possible. Vague claims may be rejected.</div>
                        </div>

                        <!-- Submit button -->
                        <button type="submit" class="btn-submit" style="display: inline-flex; align-items: center; justify-content: center; gap: 8px; width: 100%; padding: 13px; border: none; border-radius: 10px; background: linear-gradient(135deg, var(--primary-blue), var(--accent-teal)); color: #fff; font-size: 15px; font-weight: 700; font-family: 'Inter', sans-serif; cursor: pointer; transition: all .3s; box-shadow: 0 8px 24px rgba(14,165,233,.25); margin-bottom: 12px;">
                            <i class="fas fa-paper-plane"></i> Submit Claim
                        </button>
                        <!-- Back button -->
                        <button type="button" style="display: inline-flex; align-items: center; justify-content: center; gap: 8px; width: 100%; padding: 11px; border: 1px solid var(--border-color); border-radius: 10px; background: transparent; color: var(--text-secondary); font-size: 14px; font-weight: 600; font-family: 'Inter', sans-serif; cursor: pointer; transition: all .2s;" onclick="window.history.back()">
                            <i class="fas fa-arrow-left"></i> Go Back
                        </button>
                    </form>
                <?php endif; ?>

            </div><!-- /.claim-card-body -->
        </div><!-- /.claim-card -->
    </div>

    <!-- Include footer -->
    <?php include '../includes/footer.php'; ?>
    <!-- Bootstrap JS framework -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
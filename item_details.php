<?php
require_once '../config/database.php';
require_once '../auth/auth_check.php';

$item_id = isset($_GET['id']) ? intval($_GET['id']) : null;

if (!$item_id) {
    header("Location: ../index.php");
    exit();
}

$query = "SELECT i.*, u.username, u.email FROM items i 
          JOIN users u ON i.user_id = u.id 
          WHERE i.id = '$item_id'";
$result = $conn->query($query);

if ($result->num_rows === 0) {
    header("Location: ../index.php?error=Item not found");
    exit();
}

$item = $result->fetch_assoc();

// Get claims for this item
$claims_query = "SELECT c.*, u.username FROM claims c 
                 JOIN users u ON c.claimer_id = u.id 
                 WHERE c.item_id = '$item_id' ORDER BY c.claim_date DESC";
$claims_result = $conn->query($claims_query);
$claims = [];
while ($row = $claims_result->fetch_assoc()) {
    $claims[] = $row;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($item['item_name']); ?> - iBaLikPH Lost and Found</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/style.css">
    <style>
        :root {
            --dark-bg: #0f172a;
            --dark-bg-secondary: #1a2847;
            --dark-bg-tertiary: #253555;
            --primary-blue: #0ea5e9;
            --primary-blue-hover: #0284c7;
            --accent-teal: #14b8a6;
            --accent-cyan: #06b6d4;
            --text-primary: #ffffff;
            --text-secondary: #cbd5e1;
            --text-tertiary: #94a3b8;
            --border-color: #334155;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--dark-bg);
            color: var(--text-primary);
            line-height: 1.6;
        }

        .container {
            margin-top: 40px;
            margin-bottom: 40px;
        }

        .item-header {
            background: var(--dark-bg-secondary);
            padding: 30px;
            border-radius: 10px;
            border: 1px solid var(--border-color);
            margin-bottom: 30px;
        }

        .item-image-section {
            background: linear-gradient(135deg, var(--dark-bg-tertiary) 0%, var(--dark-bg-secondary) 100%);
            border-radius: 10px;
            height: 400px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 100px;
            color: var(--text-tertiary);
            overflow: hidden;
            margin-bottom: 20px;
            border: 1px solid var(--border-color);
        }

        .item-image-section img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .item-info {
            background: var(--dark-bg-secondary);
            padding: 30px;
            border-radius: 10px;
            border: 1px solid var(--border-color);
        }

        .item-type-badge {
            display: inline-block;
            padding: 8px 16px;
            border-radius: 25px;
            font-weight: bold;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .item-type-badge.lost {
            background: linear-gradient(135deg, #ef4444, #f87171);
            color: white;
        }

        .item-type-badge.found {
            background: linear-gradient(135deg, #10b981, #34d399);
            color: white;
        }

        .item-title {
            font-size: 36px;
            font-weight: bold;
            color: var(--text-primary);
            margin-bottom: 20px;
        }

        .info-row {
            display: flex;
            margin-bottom: 20px;
            padding-bottom: 20px;
            border-bottom: 1px solid var(--border-color);
        }

        .info-row:last-child {
            border-bottom: none;
        }

        .info-label {
            font-weight: bold;
            color: var(--primary-blue);
            min-width: 150px;
        }

        .info-value {
            color: var(--text-secondary);
            flex: 1;
        }

        .status-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .status-pending {
            background: #92400e;
            color: #fcd34d;
        }

        .status-approved {
            background: #065f46;
            color: #86efac;
        }

        .status-claimed {
            background: #0c4a6e;
            color: #7dd3fc;
        }

        .description-section {
            background: var(--dark-bg-tertiary);
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            border: 1px solid var(--border-color);
        }

        .description-section h4 {
            color: var(--primary-blue);
            margin-bottom: 15px;
        }

        .claim-details-box {
            background: var(--dark-bg-tertiary);
            padding: 20px;
            border-left: 4px solid var(--primary-blue);
            border-radius: 5px;
            margin-bottom: 20px;
            border: 1px solid var(--border-color);
        }

        .claim-details-box h5 {
            color: var(--primary-blue);
            margin-bottom: 15px;
        }

        .btn-custom {
            padding: 12px 30px;
            border: none;
            border-radius: 5px;
            font-weight: bold;
            cursor: pointer;
            margin-right: 10px;
            transition: all 0.3s;
        }

        .btn-claim {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--accent-teal) 100%);
            color: white;
        }

        .btn-claim:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(14, 165, 233, 0.4);
            color: white;
        }

        .btn-back {
            background: var(--border-color);
            color: var(--text-primary);
        }

        .btn-back:hover {
            background: var(--dark-bg-tertiary);
            color: var(--text-primary);
        }

        .contact-box {
            background: var(--dark-bg-secondary);
            padding: 20px;
            border-radius: 10px;
            border: 1px solid var(--border-color);
            margin-bottom: 20px;
        }

        .contact-box h5 {
            color: var(--primary-blue);
            margin-bottom: 15px;
        }

        .contact-info {
            margin-bottom: 10px;
        }

        .contact-info strong {
            color: var(--text-primary);
        }

        .contact-info {
            color: var(--text-secondary);
        }

        .claims-section {
            background: var(--dark-bg-secondary);
            padding: 30px;
            border-radius: 10px;
            border: 1px solid var(--border-color);
            margin-top: 30px;
        }

        .claims-section h3 {
            color: var(--primary-blue);
            margin-bottom: 20px;
        }

        .claim-item {
            background: var(--dark-bg-tertiary);
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 15px;
            border-left: 4px solid var(--primary-blue);
            border: 1px solid var(--border-color);
        }

        .empty-claims {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-tertiary);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-teal));
            color: white;
            border: none;
            transition: all 0.3s ease;
        }

        .btn-primary:hover {
            color: white;
            box-shadow: 0 5px 15px rgba(14, 165, 233, 0.4);
        }

        .btn-outline-primary {
            color: var(--primary-blue);
            border: 2px solid var(--primary-blue);
            background: transparent;
        }

        .btn-outline-primary:hover {
            background: var(--primary-blue);
            color: var(--dark-bg);
        }

        .btn-outline-danger {
            color: #ef4444;
            border: 2px solid #ef4444;
            background: transparent;
        }

        .btn-outline-danger:hover {
            background: #ef4444;
            color: white;
        }

        @media (max-width: 768px) {
            .item-title {
                font-size: 24px;
            }

            .item-image-section {
                height: 250px;
            }

            .info-label {
                min-width: 120px;
            }
        }
    </style>
</head>
<body>
    <?php include '../includes/navbar.php'; ?>

    <div class="container">
        <!-- Back Button -->
        <div style="margin-bottom: 20px;">
            <button class="btn-custom btn-back" onclick="window.history.back()">
                <i class="fas fa-arrow-left"></i> Go Back
            </button>
        </div>

        <div class="row">
            <div class="col-lg-8">
                <!-- Item Image -->
                <div class="item-header">
                    <div class="item-image-section">
                        <?php if ($item['image_path']): ?>
                            <img src="<?php echo htmlspecialchars($item['image_path']); ?>" alt="<?php echo htmlspecialchars($item['item_name']); ?>">
                        <?php else: ?>
                            <i class="fas fa-box"></i>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Item Information -->
                <div class="item-info">
                    <span class="item-type-badge <?php echo $item['item_type']; ?>">
                        <?php echo strtoupper($item['item_type']); ?>
                    </span>
                    
                    <h1 class="item-title"><?php echo htmlspecialchars($item['item_name']); ?></h1>

                    <div class="info-row">
                        <span class="info-label"><i class="fas fa-circle-info"></i> Status:</span>
                        <span class="status-badge status-<?php echo $item['status']; ?>">
                            <?php echo strtoupper($item['status']); ?>
                        </span>
                    </div>

                    <div class="info-row">
                        <span class="info-label"><i class="fas fa-tag"></i> Category:</span>
                        <span class="info-value"><?php echo htmlspecialchars(ucfirst($item['category'])); ?></span>
                    </div>

                    <div class="info-row">
                        <span class="info-label"><i class="fas fa-map-pin"></i> Location:</span>
                        <span class="info-value"><?php echo htmlspecialchars($item['location']); ?></span>
                    </div>

                    <div class="info-row">
                        <span class="info-label"><i class="fas fa-calendar"></i> Date:</span>
                        <span class="info-value"><?php echo date('F d, Y', strtotime($item['date_lost_or_found'])); ?></span>
                    </div>

                    <div class="info-row">
                        <span class="info-label"><i class="fas fa-clock"></i> Reported:</span>
                        <span class="info-value"><?php echo date('F d, Y H:i', strtotime($item['created_at'])); ?></span>
                    </div>

                    <!-- Description -->
                    <div class="description-section">
                        <h4><i class="fas fa-pen"></i> Description</h4>
                        <p><?php echo htmlspecialchars($item['description']); ?></p>
                    </div>

                    <!-- Claim Details (if available) -->
                    <?php if ($item['claim_location']): ?>
                        <div class="claim-details-box">
                            <h5><i class="fas fa-gift"></i> Claim Information</h5>
                            <div class="info-row">
                                <span class="info-label">Location:</span>
                                <span class="info-value"><?php echo htmlspecialchars($item['claim_location']); ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Schedule:</span>
                                <span class="info-value"><?php echo htmlspecialchars($item['claim_schedule']); ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Instructions:</span>
                                <span class="info-value"><?php echo htmlspecialchars($item['claim_details']); ?></span>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Action Buttons -->
                    <div style="margin-top: 30px;">
                        <?php if (isLoggedIn() && $item['status'] === 'approved'): ?>
                            <button class="btn-custom btn-claim" onclick="claimItem(<?php echo $item['id']; ?>)">
                                <i class="fas fa-handshake"></i> Claim This Item
                            </button>
                        <?php elseif (!isLoggedIn()): ?>
                            <p style="color: #fbbf24; font-weight: bold;">
                                <i class="fas fa-info-circle"></i> <a href="../auth/login.php" style="color: var(--primary-blue); text-decoration: none;">Login</a> to claim this item
                            </p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Claims Section (Admin only) -->
                <?php if (isAdmin()): ?>
                    <div class="claims-section">
                        <h3><i class="fas fa-gift"></i> Claims for This Item (<?php echo count($claims); ?>)</h3>
                        <?php if (count($claims) > 0): ?>
                            <?php foreach ($claims as $claim): ?>
                                <div class="claim-item">
                                    <strong><?php echo htmlspecialchars($claim['username']); ?></strong>
                                    <br>
                                    <small>Status: <span class="status-badge status-<?php echo $claim['claim_status']; ?>"><?php echo strtoupper($claim['claim_status']); ?></span></small>
                                    <br>
                                    <small>Claimed: <?php echo date('M d, Y H:i', strtotime($claim['claim_date'])); ?></small>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-claims">
                                <p>No claims for this item yet</p>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Sidebar -->
            <div class="col-lg-4">
                <!-- Posted By -->
                <div class="contact-box">
                    <h5><i class="fas fa-user"></i> Posted By</h5>
                    <div class="contact-info">
                        <strong>Username:</strong> <?php echo htmlspecialchars($item['username']); ?>
                    </div>
                    <div class="contact-info">
                        <strong>Email:</strong> <?php echo htmlspecialchars($item['email']); ?>
                    </div>
                    <button class="btn btn-primary w-100" onclick="contactUser('<?php echo htmlspecialchars($item['email']); ?>')">
                        <i class="fas fa-envelope"></i> Contact User
                    </button>
                </div>

                <!-- Share -->
                <div class="contact-box">
                    <h5><i class="fas fa-share"></i> Share</h5>
                    <button class="btn btn-outline-primary w-100" onclick="shareItem()">
                        <i class="fas fa-link"></i> Share This Item
                    </button>
                </div>

                <!-- Report Item -->
                <div class="contact-box">
                    <h5><i class="fas fa-flag"></i> Report Issue</h5>
                    <button class="btn btn-outline-danger w-100" onclick="reportItem()">
                        <i class="fas fa-triangle-exclamation"></i> Report Item
                    </button>
                </div>
            </div>
        </div>
    </div>

    <?php include '../includes/footer.php'; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function claimItem(itemId) {
            window.location.href = `/pages/claim_item.php?id=${itemId}`;
        }

        function contactUser(email) {
            window.location.href = `mailto:${email}`;
        }

        function shareItem() {
            const url = window.location.href;
            if (navigator.share) {
                navigator.share({
                    title: 'iBaLikPH Lost and Found',
                    text: 'Check out this item on iBaLikPH!',
                    url: url
                });
            } else {
                alert('Share link: ' + url);
            }
        }

        function reportItem() {
            alert('Report feature coming soon!');
        }
    </script>
</body>
</html>
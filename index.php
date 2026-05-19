<?php
require_once 'config/database.php';
require_once 'auth/auth_check.php';

// Get filter parameters
$item_type = isset($_GET['type'])     ? $_GET['type']     : '';
$filter    = isset($_GET['filter'])   ? $_GET['filter']   : '';
$search    = isset($_GET['search'])   ? $_GET['search']   : '';
$category  = isset($_GET['category']) ? $_GET['category'] : '';

// 'filter' param takes priority (used by navbar links)
if ($filter) {
    $item_type = $filter;
}

// Build WHERE clause parts and bind values
$whereParts = ["i.status IN ('lost', 'found')"];
$bindTypes  = '';
$bindValues = [];

if ($item_type === 'lost' || $item_type === 'found') {
    $whereParts[] = "i.item_type = ?";
    $bindTypes   .= 's';
    $bindValues[] = $item_type;
}

if ($search !== '') {
    $whereParts[] = "(i.item_name LIKE ? OR i.description LIKE ? OR i.location LIKE ?)";
    $bindTypes   .= 'sss';
    $like         = '%' . $search . '%';
    $bindValues[] = $like;
    $bindValues[] = $like;
    $bindValues[] = $like;
}

$allowedCategories = ['electronics', 'jewelry', 'clothing', 'documents', 'other'];
if (in_array($category, $allowedCategories)) {
    $whereParts[] = "i.category = ?";
    $bindTypes   .= 's';
    $bindValues[] = $category;
}

$whereSQL = implode(' AND ', $whereParts);

$sql  = "SELECT i.*, u.username
        FROM items i
        JOIN users u ON i.user_id = u.id
        WHERE $whereSQL
        ORDER BY i.created_at DESC
        LIMIT 100";

$stmt = $conn->prepare($sql);
if (!empty($bindValues)) {
    $stmt->bind_param($bindTypes, ...$bindValues);
}
$stmt->execute();
$result = $stmt->get_result();
$items  = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Stats
$stats_query = "SELECT
    (SELECT COUNT(*) FROM items WHERE status = 'lost')    AS total_lost,
    (SELECT COUNT(*) FROM items WHERE status = 'found')   AS total_found,
    (SELECT COUNT(*) FROM items WHERE status = 'claimed') AS total_claimed,
    (SELECT COUNT(*) FROM items WHERE status = 'pending') AS total_pending";
$stats = $conn->query($stats_query)->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>iBaLikPH - Lost and Found Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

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
            color: var(--text-primary);
            background-color: var(--dark-bg);
            line-height: 1.6;
            overflow-x: hidden;
        }

        /* ── Hero ── */
        .hero-section {
            position: relative;
            padding: 120px 0 80px;
            overflow: hidden;
            background: linear-gradient(135deg, var(--dark-bg) 0%, var(--dark-bg-secondary) 100%);
            min-height: 600px;
            display: flex;
            align-items: center;
        }
        .hero-background {
            position: absolute; top: 0; left: 0;
            width: 100%; height: 100%; opacity: 0.05;
            background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%230ea5e9' fill-opacity='0.1'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
            z-index: 0;
        }

        .hero-content {
            position: relative;
            z-index: 1;
            text-align: center;
            display: flex;
            flex-direction: column;
            align-items: center;
            width: 100%;
        }

        .hero-title { font-size: 56px; font-weight: 800; margin-bottom: 20px; line-height: 1.2; }
        .hero-title .gradient-text {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--accent-teal) 100%);
            -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;
        }
        .hero-subtitle {
            font-size: 18px; color: var(--text-secondary); margin-bottom: 40px;
            max-width: 600px;
        }

        .hero-buttons {
            display: flex;
            gap: 16px;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
            width: 100%;
            max-width: 520px;
            margin: 0 auto;
        }

        .btn-hero-primary {
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-teal));
            color: white;
            border: none;
            padding: 14px 32px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 15px;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 10px 30px rgba(14, 165, 233, 0.3);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            white-space: nowrap;
            flex: 1;
            min-width: 200px;
        }
        .btn-hero-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 40px rgba(14, 165, 233, 0.5);
            color: white;
            text-decoration: none;
        }

        .btn-hero-secondary {
            background: transparent;
            color: var(--primary-blue);
            border: 2px solid var(--primary-blue);
            padding: 12px 32px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 15px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            white-space: nowrap;
            flex: 1;
            min-width: 200px;
        }
        .btn-hero-secondary:hover {
            background: var(--primary-blue);
            color: var(--dark-bg);
            box-shadow: 0 10px 30px rgba(14, 165, 233, 0.4);
            text-decoration: none;
        }

        /* Search/filter submit button */
        .btn-search {
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-teal));
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            height: 46px;
        }
        .btn-search:hover {
            box-shadow: 0 6px 20px rgba(14, 165, 233, 0.4);
            transform: translateY(-1px);
        }

        /* ── Stats ── */
        .hero-stats {
            display: flex;
            gap: 30px;
            justify-content: center;
            margin-top: 60px;
            flex-wrap: wrap;
        }
        .stat-item {
            background: var(--dark-bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 16px;
            padding: 24px 32px;
            min-width: 180px;
            text-align: center;
            transition: all 0.3s ease;
        }
        .stat-item:hover {
            transform: translateY(-5px);
            border-color: var(--primary-blue);
            box-shadow: 0 10px 25px rgba(14, 165, 233, 0.2);
            background: var(--dark-bg-tertiary);
        }
        .stat-number {
            font-size: 42px;
            font-weight: 800;
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-teal));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 8px;
            line-height: 1.2;
        }
        .stat-label {
            font-size: 14px;
            font-weight: 600;
            color: var(--text-secondary);
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        /* ── Items Section ── */
        .items-section {
            padding: 80px 0;
            background: linear-gradient(180deg, var(--dark-bg) 0%, var(--dark-bg-secondary) 100%);
        }
        .section-title { font-size: 42px; font-weight: 800; margin-bottom: 15px; text-align: center; }
        .section-title .gradient-text {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--accent-teal) 100%);
            -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;
        }
        .section-subtitle { text-align: center; color: var(--text-secondary); font-size: 16px; margin-bottom: 50px; }

        /* ── Filter Section ── */
        .filter-section {
            background: var(--dark-bg-secondary);
            padding: 28px 30px;
            border-radius: 12px;
            border: 1px solid var(--border-color);
            margin-bottom: 40px;
        }
        .filter-section .row {
            align-items: flex-end;
        }
        .form-control, .form-select {
            width: 100%;
            padding: 12px 16px;
            background: var(--dark-bg);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            color: var(--text-primary);
            font-size: 14px;
            transition: all 0.3s ease;
            font-family: inherit;
            height: 46px;
        }
        .form-control::placeholder { color: var(--text-tertiary); }
        .form-control:focus, .form-select:focus {
            outline: none;
            border-color: var(--primary-blue);
            background: var(--dark-bg-tertiary);
            box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.1);
            color: var(--text-primary);
        }
        .form-select option { background: var(--dark-bg); color: var(--text-primary); }

        /* ── Cards ── */
        .items-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 24px;
            margin: 40px 0;
        }
        .item-card {
            background: var(--dark-bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            overflow: hidden;
            transition: all 0.3s ease;
            display: flex;
            flex-direction: column;
        }
        .item-card:hover {
            border-color: var(--primary-blue);
            box-shadow: 0 15px 40px rgba(14, 165, 233, 0.2);
            transform: translateY(-6px);
        }
        .item-image {
            width: 100%; height: 200px;
            background: linear-gradient(135deg, var(--dark-bg-tertiary) 0%, var(--dark-bg-secondary) 100%);
            display: flex; align-items: center; justify-content: center;
            font-size: 48px; color: var(--text-tertiary); overflow: hidden; position: relative;
        }
        .item-image img { width: 100%; height: 100%; object-fit: cover; }
        .item-type-badge {
            position: absolute; top: 12px; right: 12px;
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-teal));
            color: white; padding: 6px 12px; border-radius: 6px;
            font-size: 12px; font-weight: 700; text-transform: uppercase;
        }
        .item-type-badge.lost  { background: linear-gradient(135deg, #ef4444, #f87171); }
        .item-type-badge.found { background: linear-gradient(135deg, #10b981, #34d399); }

        .item-content { padding: 20px; flex: 1; display: flex; flex-direction: column; }
        .item-name { font-size: 18px; font-weight: 700; margin-bottom: 10px; color: var(--text-primary); }
        .item-description { font-size: 14px; color: var(--text-secondary); margin-bottom: 12px; flex: 1; }
        .item-meta {
            display: flex; flex-direction: column; gap: 8px;
            padding-top: 12px; border-top: 1px solid var(--border-color); margin-bottom: 15px;
        }
        .item-meta-row { display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--text-tertiary); }
        .item-meta-row span:first-child { color: var(--primary-blue); min-width: 20px; }

        /* ── Card Action Buttons ── */
        .item-actions { display: flex; gap: 10px; }
        .item-actions button {
            flex: 1;
            padding: 10px;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            font-size: 13px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }
        .item-actions .btn-view {
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-teal));
            color: white;
        }
        .item-actions .btn-view:hover { box-shadow: 0 5px 15px rgba(14, 165, 233, 0.4); }
        .item-actions .btn-claim {
            background: transparent;
            border: 1.5px solid var(--primary-blue);
            color: var(--primary-blue);
        }
        .item-actions .btn-claim:hover { background: var(--primary-blue); color: var(--dark-bg); }
        .item-actions .btn-claimed {
            background: transparent;
            border: 1.5px solid #6366f1;
            color: #818cf8;
            cursor: not-allowed;
        }

        .empty-state { text-align: center; padding: 60px 20px; color: var(--text-tertiary); }
        .empty-state p { font-size: 18px; }

        /* ── Responsive ── */
        @media (max-width: 768px) {
            .hero-title { font-size: 36px; }
            .hero-buttons {
                flex-direction: column;
                align-items: stretch;
                padding: 0 20px;
                max-width: 100%;
            }
            .btn-hero-primary, .btn-hero-secondary {
                min-width: unset;
                width: 100%;
                flex: unset;
            }
            .items-grid { grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); }
            .section-title { font-size: 28px; }
            .hero-stats { gap: 15px; }
            .stat-item { padding: 16px 20px; min-width: 140px; }
            .stat-number { font-size: 32px; }
        }
        @media (max-width: 576px) {
            .hero-section { padding: 60px 20px; min-height: auto; }
            .hero-title { font-size: 28px; }
            .items-grid { grid-template-columns: 1fr; }
            .stat-item { width: 100%; max-width: 200px; }
            .filter-section { padding: 20px; }
        }
    </style>
</head>
<body>
    <?php include 'includes/navbar.php'; ?>

    <!-- ── HERO SECTION ── -->
    <section class="hero-section">
        <div class="hero-background"></div>
        <div class="container-fluid" style="padding: 0 2rem;">
            <div class="hero-content">
                <h1 class="hero-title">
                    Find What <span class="gradient-text">Matters</span>
                </h1>
                <p class="hero-subtitle">
                    Lost something valuable? Help others find what's theirs.<br>
                    Join our community in reuniting lost items with their rightful owners.
                </p>

                <!-- Hero buttons -->
                <div class="hero-buttons">
                    <?php if (isLoggedIn()): ?>
                        <a href="/pages/report_item.php?type=lost" class="btn-hero-primary">
                            <i class="fas fa-map-marker-alt"></i> Report a Lost Item
                        </a>
                        <a href="/pages/report_item.php?type=found" class="btn-hero-primary">
                            <i class="fas fa-check-circle"></i> Report a Found Item
                        </a>
                    <?php else: ?>
                        <a href="/auth/register.php" class="btn-hero-primary">
                            <i class="fas fa-map-marker-alt"></i> Report a Lost Item
                        </a>
                        <a href="/auth/register.php" class="btn-hero-primary">
                            <i class="fas fa-check-circle"></i> Report a Found Item
                        </a>
                    <?php endif; ?>
                </div>

                <!-- Stats -->
                <div class="hero-stats">
                    <div class="stat-item">
                        <div class="stat-number"><?php echo (int)$stats['total_lost']; ?></div>
                        <div class="stat-label">Lost Items</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number"><?php echo (int)$stats['total_found']; ?></div>
                        <div class="stat-label">Found Items</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number"><?php echo (int)$stats['total_claimed']; ?></div>
                        <div class="stat-label">Successfully Claimed</div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ── ITEMS SECTION ── -->
    <section class="items-section" id="items-section">
        <div class="container-fluid" style="padding: 0 2rem;">
            <h2 class="section-title">Browse <span class="gradient-text">Items</span></h2>
            <p class="section-subtitle">Recently reported lost and found items in your community</p>

            <!-- Filter Section -->
            <div class="filter-section">
                <!--
                    FIX: Use action="/" so the filter always submits to index.php.
                    This ensures the PHP $item_type variable is populated correctly
                    and the right items are fetched server-side.
                -->
                <form method="GET" action="/">
                    <div class="row g-3">
                        <div class="col-12 col-md-3">
                            <input type="text" class="form-control" name="search"
                                placeholder="Search items..."
                                value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                        <div class="col-12 col-md-3">
                            <select class="form-select" name="filter">
                                <option value="">All Items</option>
                                <option value="lost"  <?php echo $item_type === 'lost'  ? 'selected' : ''; ?>>Lost Items</option>
                                <option value="found" <?php echo $item_type === 'found' ? 'selected' : ''; ?>>Found Items</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-3">
                            <select class="form-select" name="category">
                                <option value="">All Categories</option>
                                <option value="electronics" <?php echo $category === 'electronics' ? 'selected' : ''; ?>>Electronics</option>
                                <option value="jewelry"     <?php echo $category === 'jewelry'     ? 'selected' : ''; ?>>Jewelry</option>
                                <option value="clothing"    <?php echo $category === 'clothing'    ? 'selected' : ''; ?>>Clothing</option>
                                <option value="documents"   <?php echo $category === 'documents'   ? 'selected' : ''; ?>>Documents</option>
                                <option value="other"       <?php echo $category === 'other'       ? 'selected' : ''; ?>>Other</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-3">
                            <button type="submit" class="btn-search">
                                <i class="fas fa-search"></i> Search
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Items Grid -->
            <?php if (count($items) > 0): ?>
                <div class="items-grid">
                    <?php foreach ($items as $item): ?>
                        <div class="item-card">
                            <div class="item-image">
                                <?php if (!empty($item['image_path'])): ?>
                                    <img src="<?php echo htmlspecialchars($item['image_path']); ?>"
                                        alt="<?php echo htmlspecialchars($item['item_name']); ?>">
                                <?php else: ?>
                                    <i class="fas fa-box"></i>
                                <?php endif; ?>
                                <span class="item-type-badge <?php echo $item['item_type']; ?>">
                                    <?php echo ucfirst($item['item_type']); ?>
                                </span>
                            </div>
                            <div class="item-content">
                                <h5 class="item-name"><?php echo htmlspecialchars($item['item_name']); ?></h5>
                                <p class="item-description">
                                    <?php
                                    $desc = $item['description'] ?? '';
                                    echo htmlspecialchars(mb_substr($desc, 0, 80));
                                    if (mb_strlen($desc) > 80) echo '...';
                                    ?>
                                </p>
                                <div class="item-meta">
                                    <div class="item-meta-row">
                                        <span><i class="fas fa-map-marker-alt"></i></span>
                                        <?php echo htmlspecialchars($item['location']); ?>
                                    </div>
                                    <div class="item-meta-row">
                                        <span><i class="fas fa-calendar"></i></span>
                                        <?php echo date('M d, Y', strtotime($item['date_lost_or_found'])); ?>
                                    </div>
                                    <div class="item-meta-row">
                                        <span><i class="fas fa-user"></i></span>
                                        <?php echo htmlspecialchars($item['username']); ?>
                                    </div>
                                </div>
                                <div class="item-actions">
                                    <button class="btn-view" onclick="viewItem(<?php echo (int)$item['id']; ?>)">
                                        <i class="fas fa-eye"></i> View Details
                                    </button>
                                    <?php if (isLoggedIn()): ?>
                                        <button class="btn-claim" onclick="claimItem(<?php echo (int)$item['id']; ?>)">
                                            <i class="fas fa-handshake"></i> Claim
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-inbox" style="font-size: 48px; color: var(--text-tertiary); margin-bottom: 20px; display: block;"></i>
                    <p>No items found. Try adjusting your search filters.</p>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- ── ABOUT SECTION ── -->
    <section id="about" style="padding: 100px 0; background: linear-gradient(180deg, var(--dark-bg-secondary) 0%, var(--dark-bg) 100%);">
        <div class="container-fluid" style="padding: 0 2rem;">

            <div style="text-align: center; margin-bottom: 60px;">
                <span style="display: inline-block; background: rgba(14,165,233,.12); border: 1px solid rgba(14,165,233,.3); color: var(--primary-blue); font-size: 12px; font-weight: 700; letter-spacing: 1.5px; text-transform: uppercase; padding: 6px 18px; border-radius: 20px; margin-bottom: 18px;">
                    About Us
                </span>
                <h2 style="font-size: 42px; font-weight: 800; color: var(--text-primary); margin-bottom: 16px; line-height: 1.2;">
                    What is <span style="background: linear-gradient(135deg, var(--primary-blue), var(--accent-teal)); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;">iBaLikPH</span>?
                </h2>
                <p style="color: var(--text-secondary); font-size: 17px; max-width: 580px; margin: 0 auto; line-height: 1.8;">
                    A modern, community-driven platform dedicated to reuniting people with their lost items across the Philippines.
                </p>
            </div>

            <div style="max-width: 900px; margin: 0 auto 60px; background: var(--dark-bg-secondary); border: 1px solid var(--border-color); border-radius: 20px; overflow: hidden;">
                <div style="height: 4px; background: linear-gradient(90deg, var(--primary-blue), var(--accent-teal));"></div>
                <div style="padding: 48px 52px;">
                    <div style="display: flex; align-items: center; gap: 16px; margin-bottom: 28px;">
                        <div style="width: 52px; height: 52px; border-radius: 14px; background: linear-gradient(135deg, var(--primary-blue), var(--accent-teal)); display: flex; align-items: center; justify-content: center; font-size: 22px; color: white; flex-shrink: 0;">
                            <i class="fas fa-search"></i>
                        </div>
                        <div>
                            <div style="font-size: 22px; font-weight: 800; color: var(--text-primary);">iBaLikPH Lost &amp; Found</div>
                            <div style="font-size: 13px; color: var(--text-tertiary);">Community-Driven Recovery Platform</div>
                        </div>
                    </div>
                    <p style="color: var(--text-secondary); font-size: 15px; line-height: 1.9; margin-bottom: 24px;">
                        <strong style="color: var(--text-primary);">iBaLikPH</strong> is an online lost and found management system built to help Filipinos recover their lost belongings and return found items to their rightful owners. We believe that technology, combined with community cooperation, can bridge the gap between loss and recovery.
                    </p>
                    <p style="color: var(--text-secondary); font-size: 15px; line-height: 1.9; margin-bottom: 36px;">
                        Whether you've lost your wallet, phone, ID, or any other valuable item — or you've found something that belongs to someone else — iBaLikPH gives you a safe, organized, and easy-to-use space to post, search, and claim items. Every report goes through admin review to ensure accuracy and prevent fraud.
                    </p>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px;">
                        <div style="background: var(--dark-bg-tertiary); border: 1px solid var(--border-color); border-radius: 12px; padding: 22px 20px;">
                            <div style="width: 40px; height: 40px; border-radius: 10px; background: rgba(14,165,233,.15); display: flex; align-items: center; justify-content: center; color: var(--primary-blue); font-size: 17px; margin-bottom: 14px;"><i class="fas fa-shield-alt"></i></div>
                            <div style="font-size: 15px; font-weight: 700; color: var(--text-primary); margin-bottom: 8px;">Admin-Verified</div>
                            <div style="font-size: 13px; color: var(--text-tertiary); line-height: 1.6;">Every item is reviewed and approved by an admin before going live on the platform.</div>
                        </div>
                        <div style="background: var(--dark-bg-tertiary); border: 1px solid var(--border-color); border-radius: 12px; padding: 22px 20px;">
                            <div style="width: 40px; height: 40px; border-radius: 10px; background: rgba(20,184,166,.15); display: flex; align-items: center; justify-content: center; color: var(--accent-teal); font-size: 17px; margin-bottom: 14px;"><i class="fas fa-users"></i></div>
                            <div style="font-size: 15px; font-weight: 700; color: var(--text-primary); margin-bottom: 8px;">Community-Powered</div>
                            <div style="font-size: 13px; color: var(--text-tertiary); line-height: 1.6;">Real people helping real people — built on trust, transparency, and shared responsibility.</div>
                        </div>
                        <div style="background: var(--dark-bg-tertiary); border: 1px solid var(--border-color); border-radius: 12px; padding: 22px 20px;">
                            <div style="width: 40px; height: 40px; border-radius: 10px; background: rgba(16,185,129,.15); display: flex; align-items: center; justify-content: center; color: #10b981; font-size: 17px; margin-bottom: 14px;"><i class="fas fa-handshake"></i></div>
                            <div style="font-size: 15px; font-weight: 700; color: var(--text-primary); margin-bottom: 8px;">Easy Claims</div>
                            <div style="font-size: 13px; color: var(--text-tertiary); line-height: 1.6;">Submit a claim with proof of ownership and get notified once an admin approves your request.</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Contact + Hours row -->
            <div style="max-width: 900px; margin: 0 auto; display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px;">
                <div style="background: var(--dark-bg-secondary); border: 1px solid var(--border-color); border-radius: 14px; padding: 28px; display: flex; align-items: flex-start; gap: 16px;">
                    <div style="width: 44px; height: 44px; border-radius: 12px; background: rgba(14,165,233,.12); display: flex; align-items: center; justify-content: center; color: var(--primary-blue); font-size: 18px; flex-shrink: 0;"><i class="fas fa-envelope"></i></div>
                    <div>
                        <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .7px; color: var(--text-tertiary); margin-bottom: 4px;">Email</div>
                        <div style="font-size: 15px; font-weight: 600; color: var(--text-primary);">support@ibalikph.com</div>
                    </div>
                </div>
                <div style="background: var(--dark-bg-secondary); border: 1px solid var(--border-color); border-radius: 14px; padding: 28px; display: flex; align-items: flex-start; gap: 16px;">
                    <div style="width: 44px; height: 44px; border-radius: 12px; background: rgba(14,165,233,.12); display: flex; align-items: center; justify-content: center; color: var(--primary-blue); font-size: 18px; flex-shrink: 0;"><i class="fas fa-phone"></i></div>
                    <div>
                        <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .7px; color: var(--text-tertiary); margin-bottom: 4px;">Phone</div>
                        <div style="font-size: 15px; font-weight: 600; color: var(--text-primary);">+63 (0)2 1234 5678</div>
                    </div>
                </div>
                <div style="background: var(--dark-bg-secondary); border: 1px solid var(--border-color); border-radius: 14px; padding: 28px; display: flex; align-items: flex-start; gap: 16px;">
                    <div style="width: 44px; height: 44px; border-radius: 12px; background: rgba(14,165,233,.12); display: flex; align-items: center; justify-content: center; color: var(--primary-blue); font-size: 18px; flex-shrink: 0;"><i class="fas fa-clock"></i></div>
                    <div>
                        <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .7px; color: var(--text-tertiary); margin-bottom: 4px;">Availability</div>
                        <div style="font-size: 15px; font-weight: 600; color: var(--text-primary);">24/7 Available</div>
                    </div>
                </div>
            </div>

        </div>
    </section>

    <?php include 'includes/footer.php'; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function viewItem(itemId) {
            window.location.href = `/pages/item_details.php?id=${itemId}`;
        }
        function claimItem(itemId) {
            window.location.href = `/pages/claim_item.php?id=${itemId}`;
        }

        document.addEventListener('DOMContentLoaded', function () {

            // About smooth scroll
            document.querySelectorAll('a[href="#about"], a[href="/#about"]').forEach(function (link) {
                link.addEventListener('click', function (e) {
                    const target = document.getElementById('about');
                    if (target) {
                        e.preventDefault();
                        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                });
            });

            // Auto-scroll to items section if a filter/search is active
            const hasFilter = <?php echo ($item_type !== '' || $search !== '' || $category !== '') ? 'true' : 'false'; ?>;
            if (hasFilter) {
                const section = document.getElementById('items-section');
                if (section) {
                    setTimeout(function () {
                        section.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }, 100);
                }
            }
        });
    </script>
</body>
</html>
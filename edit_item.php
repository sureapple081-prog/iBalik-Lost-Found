<?php
require_once '../config/database.php';
require_once '../auth/auth_check.php';

requireLogin();

$item_id = isset($_GET['id']) ? intval($_GET['id']) : null;
$error = '';
$success = '';

if (!$item_id) {
    header("Location: ../pages/user_dashboard.php");
    exit();
}

// Get item details
$query = "SELECT * FROM items WHERE id = '$item_id' AND user_id = '" . $_SESSION['user_id'] . "'";
$result = $conn->query($query);

if ($result->num_rows === 0) {
    header("Location: ../pages/user_dashboard.php?error=Item not found or access denied");
    exit();
}

$item = $result->fetch_assoc();

// Only allow editing if status is pending
if ($item['status'] !== 'pending') {
    header("Location: ../pages/user_dashboard.php?error=Can only edit pending items");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $item_name = sanitize($_POST['item_name']);
    $description = sanitize($_POST['description']);
    $category = sanitize($_POST['category']);
    $date_lost_or_found = sanitize($_POST['date_lost_or_found']);
    $location = sanitize($_POST['location']);
    
    if (empty($item_name) || empty($description) || empty($category) || empty($date_lost_or_found) || empty($location)) {
        $error = "All fields are required!";
    } else {
        // Handle file upload
        $image_path = $item['image_path'];
        if (isset($_FILES['image']) && $_FILES['image']['size'] > 0) {
            $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
            $max_size = 5 * 1024 * 1024; // 5MB
            
            if (!in_array($_FILES['image']['type'], $allowed_types)) {
                $error = "Invalid image type. Only JPG, PNG, and GIF are allowed!";
            } elseif ($_FILES['image']['size'] > $max_size) {
                $error = "Image size must not exceed 5MB!";
            } else {
                $upload_dir = '../uploads/';
                $filename = 'item_' . $_SESSION['user_id'] . '_' . time() . '.' . pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
                if (move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $filename)) {
                    // Delete old image if exists
                    if ($item['image_path'] && file_exists('..' . $item['image_path'])) {
                        unlink('..' . $item['image_path']);
                    }
                    $image_path = '/uploads/' . $filename;
                } else {
                    $error = "Error uploading image!";
                }
            }
        }
        
        if (!$error) {
            $update_query = "UPDATE items SET 
                            item_name = '$item_name',
                            description = '$description',
                            category = '$category',
                            date_lost_or_found = '$date_lost_or_found',
                            location = '$location',
                            image_path = '$image_path'
                            WHERE id = '$item_id' AND user_id = '" . $_SESSION['user_id'] . "'";
            
            if ($conn->query($update_query)) {
                $success = "Item updated successfully!";
                logActivity($_SESSION['user_id'], 'Item Updated', $item_id, "Updated: $item_name");
                
                // Refresh item data
                $result = $conn->query($query);
                $item = $result->fetch_assoc();
            } else {
                $error = "Error updating item: " . $conn->error;
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Item - iBaLikPH Lost and Found</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../css/style.css">
    <style>
        :root {
            --primary: #667eea;
            --secondary: #764ba2;
        }
        
        body {
            background-color: #f8f9fa;
        }
        
        .container {
            margin-top: 40px;
            margin-bottom: 40px;
        }
        
        .form-container {
            background: white;
            padding: 40px;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            max-width: 600px;
            margin: 0 auto;
        }
        
        .form-container h2 {
            color: var(--primary);
            margin-bottom: 30px;
            font-weight: bold;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-label {
            font-weight: bold;
            color: #333;
            margin-bottom: 8px;
        }
        
        .form-control, .form-select {
            border-radius: 5px;
            border: 1px solid #e0e0e0;
            padding: 10px 15px;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }
        
        .btn-submit {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            border: none;
            padding: 12px 30px;
            border-radius: 5px;
            color: white;
            font-weight: bold;
            width: 100%;
            margin-top: 20px;
        }
        
        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
            color: white;
        }
        
        .alert {
            border-radius: 5px;
            margin-bottom: 20px;
        }
        
        .form-text {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }
        
        .current-image {
            margin-bottom: 20px;
        }
        
        .current-image img {
            max-width: 100%;
            max-height: 200px;
            border-radius: 5px;
        }
    </style>
</head>
<body>
    <?php include '../includes/navbar.php'; ?>

    <div class="container">
        <div class="form-container">
            <h2>✏️ Edit Item Report</h2>

            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <strong>Error!</strong> <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <strong>Success!</strong> <?php echo $success; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data">
                <div class="form-group">
                    <label for="item_name" class="form-label">Item Name *</label>
                    <input type="text" class="form-control" id="item_name" name="item_name" 
                           value="<?php echo htmlspecialchars($item['item_name']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="category" class="form-label">Category *</label>
                    <select class="form-select" id="category" name="category" required>
                        <option value="">-- Select Category --</option>
                        <option value="electronics" <?php echo $item['category'] === 'electronics' ? 'selected' : ''; ?>>Electronics</option>
                        <option value="jewelry" <?php echo $item['category'] === 'jewelry' ? 'selected' : ''; ?>>Jewelry</option>
                        <option value="clothing" <?php echo $item['category'] === 'clothing' ? 'selected' : ''; ?>>Clothing</option>
                        <option value="documents" <?php echo $item['category'] === 'documents' ? 'selected' : ''; ?>>Documents</option>
                        <option value="other" <?php echo $item['category'] === 'other' ? 'selected' : ''; ?>>Other</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="description" class="form-label">Description *</label>
                    <textarea class="form-control" id="description" name="description" rows="4" required><?php echo htmlspecialchars($item['description']); ?></textarea>
                    <small class="form-text">Include color, size, distinctive marks, etc.</small>
                </div>

                <div class="form-group">
                    <label for="date_lost_or_found" class="form-label">Date Lost/Found *</label>
                    <input type="date" class="form-control" id="date_lost_or_found" name="date_lost_or_found" 
                           value="<?php echo $item['date_lost_or_found']; ?>" required>
                </div>

                <div class="form-group">
                    <label for="location" class="form-label">Location *</label>
                    <input type="text" class="form-control" id="location" name="location" 
                           value="<?php echo htmlspecialchars($item['location']); ?>" required>
                </div>

                <!-- Current Image -->
                <?php if ($item['image_path']): ?>
                    <div class="current-image">
                        <label class="form-label">Current Image</label>
                        <img src="<?php echo htmlspecialchars($item['image_path']); ?>" alt="Current item image">
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="image" class="form-label">Update Image (Optional)</label>
                    <input type="file" class="form-control" id="image" name="image" accept="image/*">
                    <small class="form-text">Max 5MB. Supported: JPG, PNG, GIF</small>
                </div>

                <button type="submit" class="btn-submit">💾 Save Changes</button>
                <button type="button" class="btn btn-outline-secondary w-100" style="margin-top: 10px;" onclick="window.history.back()">← Cancel</button>
            </form>
        </div>
    </div>

    <?php include '../includes/footer.php'; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
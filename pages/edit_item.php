<?php
// ════════════════════════════════���══════════════════════════════
// EDIT ITEM PAGE
// Allows users to edit their own lost/found item reports
// ═══════════════════════════════════════════════════════════════

// Include database configuration
require_once '../config/database.php';
// Include authentication functions
require_once '../auth/auth_check.php';

// Require user to be logged in to access this page
requireLogin();

// Get item ID from URL parameter and convert to integer
$item_id = isset($_GET['id']) ? intval($_GET['id']) : null;
// Initialize error message variable
$error = '';
// Initialize success message variable
$success = '';

// Check if item ID is not provided
if (!$item_id) {
    // Redirect to dashboard if no ID provided
    header("Location: ../pages/user_dashboard.php");
    exit();
}

// Prepare SQL query to fetch item details for current user only
$query = "SELECT * FROM items WHERE id = '$item_id' AND user_id = '" . $_SESSION['user_id'] . "'";
// Execute the query
$result = $conn->query($query);

// Check if item was not found for this user
if ($result->num_rows === 0) {
    // Redirect with error - item not found or user not authorized
    header("Location: ../pages/user_dashboard.php?error=Item not found or access denied");
    exit();
}

// Fetch item data as associative array
$item = $result->fetch_assoc();

// Only allow editing if item status is 'pending' (not yet approved)
if ($item['status'] !== 'pending') {
    // Redirect with error if item status is not pending
    header("Location: ../pages/user_dashboard.php?error=Can only edit pending items");
    exit();
}

// Check if form was submitted via POST method
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Sanitize and get item name from form
    $item_name = sanitize($_POST['item_name']);
    // Sanitize and get description from form
    $description = sanitize($_POST['description']);
    // Sanitize and get category from form
    $category = sanitize($_POST['category']);
    // Sanitize and get date lost/found from form
    $date_lost_or_found = sanitize($_POST['date_lost_or_found']);
    // Sanitize and get location from form
    $location = sanitize($_POST['location']);
    
    // Check if any required field is empty
    if (empty($item_name) || empty($description) || empty($category) || empty($date_lost_or_found) || empty($location)) {
        // Set error message if fields are missing
        $error = "All fields are required!";
    } else {
        // Initialize image path to existing value
        $image_path = $item['image_path'];
        // Check if a new image file was uploaded
        if (isset($_FILES['image']) && $_FILES['image']['size'] > 0) {
            // Define allowed image MIME types
            $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
            // Define maximum file size (5MB)
            $max_size = 5 * 1024 * 1024;
            
            // Check if uploaded file type is not allowed
            if (!in_array($_FILES['image']['type'], $allowed_types)) {
                // Set error message for invalid image type
                $error = "Invalid image type. Only JPG, PNG, and GIF are allowed!";
            } // Check if uploaded file exceeds maximum size
            elseif ($_FILES['image']['size'] > $max_size) {
                // Set error message for file too large
                $error = "Image size must not exceed 5MB!";
            } else {
                // Set directory where image will be uploaded
                $upload_dir = '../uploads/';
                // Generate unique filename using user ID and timestamp
                $filename = 'item_' . $_SESSION['user_id'] . '_' . time() . '.' . pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
                // Try to move uploaded file to server
                if (move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $filename)) {
                    // Delete old image if it exists
                    if ($item['image_path'] && file_exists('..' . $item['image_path'])) {
                        // Remove old image file from server
                        unlink('..' . $item['image_path']);
                    }
                    // Update image path to new file location
                    $image_path = '/uploads/' . $filename;
                } else {
                    // Set error message if file upload fails
                    $error = "Error uploading image!";
                }
            }
        }
        
        // Check if no errors occurred during processing
        if (!$error) {
            // Build SQL UPDATE query with new item values
            $update_query = "UPDATE items SET 
                            item_name = '$item_name',
                            description = '$description',
                            category = '$category',
                            date_lost_or_found = '$date_lost_or_found',
                            location = '$location',
                            image_path = '$image_path'
                            WHERE id = '$item_id' AND user_id = '" . $_SESSION['user_id'] . "'";
            
            // Execute the UPDATE query
            if ($conn->query($update_query)) {
                // Set success message if update succeeds
                $success = "Item updated successfully!";
                // Log the update activity for audit trail
                logActivity($_SESSION['user_id'], 'Item Updated', $item_id, "Updated: $item_name");
                
                // Refresh item data from database
                $result = $conn->query($query);
                // Fetch updated item data
                $item = $result->fetch_assoc();
            } else {
                // Set error message if update fails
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
    <!-- Bootstrap CSS framework -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Link to main stylesheet -->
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
    <!-- Include navigation bar -->
    <?php include '../includes/navbar.php'; ?>

    <div class="container">
        <div class="form-container">
            <h2>✏️ Edit Item Report</h2>

            <!-- Display error message if validation fails -->
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <strong>Error!</strong> <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Display success message if update succeeds -->
            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <strong>Success!</strong> <?php echo $success; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Form to edit item details -->
            <form method="POST" enctype="multipart/form-data">
                <!-- Item name input field -->
                <div class="form-group">
                    <label for="item_name" class="form-label">Item Name *</label>
                    <input type="text" class="form-control" id="item_name" name="item_name" 
                           value="<?php echo htmlspecialchars($item['item_name']); ?>" required>
                </div>

                <!-- Category selection dropdown -->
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

                <!-- Description textarea -->
                <div class="form-group">
                    <label for="description" class="form-label">Description *</label>
                    <textarea class="form-control" id="description" name="description" rows="4" required><?php echo htmlspecialchars($item['description']); ?></textarea>
                    <small class="form-text">Include color, size, distinctive marks, etc.</small>
                </div>

                <!-- Date lost/found input field -->
                <div class="form-group">
                    <label for="date_lost_or_found" class="form-label">Date Lost/Found *</label>
                    <input type="date" class="form-control" id="date_lost_or_found" name="date_lost_or_found" 
                           value="<?php echo $item['date_lost_or_found']; ?>" required>
                </div>

                <!-- Location input field -->
                <div class="form-group">
                    <label for="location" class="form-label">Location *</label>
                    <input type="text" class="form-control" id="location" name="location" 
                           value="<?php echo htmlspecialchars($item['location']); ?>" required>
                </div>

                <!-- Display current image if exists -->
                <?php if ($item['image_path']): ?>
                    <div class="current-image">
                        <label class="form-label">Current Image</label>
                        <img src="<?php echo htmlspecialchars($item['image_path']); ?>" alt="Current item image">
                    </div>
                <?php endif; ?>

                <!-- Image upload field (optional) -->
                <div class="form-group">
                    <label for="image" class="form-label">Update Image (Optional)</label>
                    <input type="file" class="form-control" id="image" name="image" accept="image/*">
                    <small class="form-text">Max 5MB. Supported: JPG, PNG, GIF</small>
                </div>

                <!-- Submit button to save changes -->
                <button type="submit" class="btn-submit">💾 Save Changes</button>
                <!-- Cancel button to go back -->
                <button type="button" class="btn btn-outline-secondary w-100" style="margin-top: 10px;" onclick="window.history.back()">← Cancel</button>
            </form>
        </div>
    </div>

    <!-- Include footer -->
    <?php include '../includes/footer.php'; ?>

    <!-- Bootstrap JS framework -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
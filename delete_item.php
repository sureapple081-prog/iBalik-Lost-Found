<?php
require_once '../config/database.php';
require_once '../auth/auth_check.php';

$item_id = isset($_GET['id']) ? intval($_GET['id']) : null;

if (!$item_id) {
    header("Location: ../index.php");
    exit();
}

// Check if admin or owner
if (isAdmin()) {
    // Admin can delete any item
    $query = "SELECT image_path FROM items WHERE id = '$item_id'";
} else {
    requireLogin();
    // User can only delete their own items
    $query = "SELECT image_path FROM items WHERE id = '$item_id' AND user_id = '" . $_SESSION['user_id'] . "'";
}

$result = $conn->query($query);

if ($result->num_rows === 0) {
    header("Location: ../index.php?error=Item not found or access denied");
    exit();
}

$item = $result->fetch_assoc();

// Delete image if exists
if ($item['image_path'] && file_exists('..' . $item['image_path'])) {
    unlink('..' . $item['image_path']);
}

// Delete item
$delete_query = "DELETE FROM items WHERE id = '$item_id'";

if ($conn->query($delete_query)) {
    logActivity($_SESSION['user_id'] ?? null, 'Item Deleted', $item_id, "Deleted item");
    header("Location: ../pages/user_dashboard.php?success=Item deleted");
} else {
    header("Location: ../pages/user_dashboard.php?error=Error deleting item");
}
exit();
?>
<?php
// ═══════════════════════════════════════════════════════════════
// DELETE ITEM PAGE
// Handles deletion of lost/found items with permission checks
// ═══════════════════════════════════════════════════════════════

// Include database configuration and connection
require_once '../config/database.php';
// Include authentication check functions
require_once '../auth/auth_check.php';

// Get item ID from URL parameter
$item_id = isset($_GET['id']) ? intval($_GET['id']) : null;

// Check if item ID is not provided
if (!$item_id) {
    // Redirect to home page if no ID provided
    header("Location: ../index.php");
    exit();
}

// Check if user is admin or owner of the item
if (isAdmin()) {
    // Admin can delete any item - query without user_id restriction
    $query = "SELECT image_path FROM items WHERE id = '$item_id'";
} else {
    // Non-admin must be logged in
    requireLogin();
    // Regular user can only delete their own items - add user_id check
    $query = "SELECT image_path FROM items WHERE id = '$item_id' AND user_id = '" . $_SESSION['user_id'] . "'";
}

// Execute the SELECT query to get item details
$result = $conn->query($query);

// Check if query returned no results
if ($result->num_rows === 0) {
    // Redirect to home with error - item not found or user not authorized
    header("Location: ../index.php?error=Item not found or access denied");
    exit();
}

// Fetch the item data as associative array
$item = $result->fetch_assoc();

// Delete associated image file if it exists
if ($item['image_path'] && file_exists('..' . $item['image_path'])) {
    // Delete the image file from server storage
    unlink('..' . $item['image_path']);
}

// Build SQL query to delete the item from database
$delete_query = "DELETE FROM items WHERE id = '$item_id'";

// Execute the delete query
if ($conn->query($delete_query)) {
    // Log the deletion activity with user ID, action, item ID, and details
    logActivity($_SESSION['user_id'] ?? null, 'Item Deleted', $item_id, "Deleted item");
    // Redirect to dashboard with success message
    header("Location: ../pages/user_dashboard.php?success=Item deleted");
} else {
    // If deletion fails, redirect with error message
    header("Location: ../pages/user_dashboard.php?error=Error deleting item");
}
// Stop script execution
exit();
?>
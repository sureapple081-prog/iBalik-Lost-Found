<?php
// ═══════════════════════════════════════════════════════════════
// DATABASE CONFIGURATION AND CONNECTION
// ═══════════════════════════════════════════════════════════════

// Database hostname
define('DB_HOST', 'localhost');
// Database username
define('DB_USER', 'root');
// Database password
define('DB_PASS', 'Micha1234.');
// Database name
define('DB_NAME', 'ibalikph_lost_found');

// Create MySQL connection using mysqli
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check if connection failed
if ($conn->connect_error) {
    // Exit and display error message if connection fails
    die("Connection failed: " . $conn->connect_error);
}

// Set character encoding to UTF-8 for proper text handling
$conn->set_charset("utf8");

// ═══════════════════════════════════════════════════════════════
// SANITIZE FUNCTION - Prevents SQL Injection
// ═══════════════════════════════════════════════════════════════
function sanitize($data) {
    // Access global database connection
    global $conn;
    // Escape string to prevent SQL injection and convert HTML entities
    return htmlspecialchars($conn->real_escape_string($data));
}

// ═══════════════════════════════════════════════════════════════
// LOG ACTIVITY FUNCTION - Records user actions in database
// ═══════════════════════════════════════════════════════════════
function logActivity($user_id, $action, $item_id = null, $details = null) {
    // Access global database connection
    global $conn;
    
    // Convert 0 to NULL to satisfy foreign key constraint
    $user_id = ($user_id && $user_id !== 0) ? intval($user_id) : null;
    // Sanitize the action string to prevent injection
    $action = sanitize($action);
    // Convert item_id to integer, or NULL if not provided
    $item_id = $item_id ? intval($item_id) : null;
    // Sanitize details string to prevent injection
    $details = $details ? sanitize($details) : null;
    
    // Build SQL query to insert activity log
    $query = "INSERT INTO activity_logs (user_id, action, item_id, details) 
              VALUES (" . ($user_id ? "'$user_id'" : "NULL") . ", '$action', " . ($item_id ? "'$item_id'" : "NULL") . ", " . ($details ? "'$details'" : "NULL") . ")";
    
    // Execute the query and return result
    return $conn->query($query);
}

// ═══════════════════════════════════════════════════════════════
// SEND NOTIFICATION FUNCTION - Notifies users of important events
// ═══════════════════════════════════════════════════════════════
function sendNotification($user_id, $type, $message, $item_id = null) {
    // Access global database connection
    global $conn;
    
    // Convert user_id to integer
    $user_id = intval($user_id);
    // Sanitize notification type
    $type = sanitize($type);
    // Sanitize notification message
    $message = sanitize($message);
    // Convert item_id to integer, or NULL if not provided
    $item_id = $item_id ? intval($item_id) : null;
    
    // Build SQL query to insert notification
    $query = "INSERT INTO notifications (user_id, item_id, type, message) 
              VALUES ('$user_id', " . ($item_id ? "'$item_id'" : "NULL") . ", '$type', '$message')";
    
    // Execute the query and return result
    return $conn->query($query);
}

?>
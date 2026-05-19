<?php
// Database Configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', 'Micha1234.');
define('DB_NAME', 'ibalikph_lost_found');

// Create Connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check Connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set charset to utf8
$conn->set_charset("utf8");

// Function to escape user input
function sanitize($data) {
    global $conn;
    return htmlspecialchars($conn->real_escape_string($data));
}

// Function to log activities
function logActivity($user_id, $action, $item_id = null, $details = null) {
    global $conn;
    
    // ✅ Convert 0 to NULL to satisfy foreign key constraint
    $user_id = ($user_id && $user_id !== 0) ? intval($user_id) : null;
    $action = sanitize($action);
    $item_id = $item_id ? intval($item_id) : null;
    $details = $details ? sanitize($details) : null;
    
    $query = "INSERT INTO activity_logs (user_id, action, item_id, details) 
              VALUES (" . ($user_id ? "'$user_id'" : "NULL") . ", '$action', " . ($item_id ? "'$item_id'" : "NULL") . ", " . ($details ? "'$details'" : "NULL") . ")";
    
    return $conn->query($query);
}

// Function to send notification
function sendNotification($user_id, $type, $message, $item_id = null) {
    global $conn;
    
    $user_id = intval($user_id);
    $type = sanitize($type);
    $message = sanitize($message);
    $item_id = $item_id ? intval($item_id) : null;
    
    $query = "INSERT INTO notifications (user_id, item_id, type, message) 
              VALUES ('$user_id', " . ($item_id ? "'$item_id'" : "NULL") . ", '$type', '$message')";
    
    return $conn->query($query);
}

?>
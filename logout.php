<?php
require_once '../config/database.php';
require_once './auth_check.php';

// Log the logout activity before destroying the session
if (isset($_SESSION['user_id'])) {
    logActivity($_SESSION['user_id'], 'User Logout', null, "User logged out");
}
logout();
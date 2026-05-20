<?php
// ═══════════════════════════════════════════════════════════════
// AUTHENTICATION AND AUTHORIZATION CHECK
// Handles user session management and role-based access control
// ═══════════════════════════════════════════════════════════════

// Check if session has not been started
if (session_status() === PHP_SESSION_NONE) {
    // Start the session to access $_SESSION variables
    session_start();
}

// ═══════════════════════════════════════════════════════════════
// ROLE VERIFICATION FUNCTIONS
// ═══════════════════════════════════════════════════════════════

// Function to check if user is logged in
function isLoggedIn(): bool {
    // Return true if both user_id and user_role are set in session
    return isset($_SESSION['user_id'], $_SESSION['user_role']);
}

// Function to check if logged-in user is an admin
function isAdmin(): bool {
    // Check if user is logged in AND their role is 'admin'
    return isLoggedIn() && $_SESSION['user_role'] === 'admin';
}

// Function to check if logged-in user is a regular user
function isUser(): bool {
    // Check if user is logged in AND their role is 'user'
    return isLoggedIn() && $_SESSION['user_role'] === 'user';
}

// ═══════════════════════════════════════════════════════════════
// ACCESS CONTROL GUARD FUNCTIONS
// Redirect unauthorized users to appropriate pages
// ═══════════════════════════════════════════════════════════════

// Function to require user to be logged in
function requireLogin(): void {
    // Check if user is not logged in
    if (!isLoggedIn()) {
        // Encode the current page URL for redirect after login
        $redirect = urlencode($_SERVER['REQUEST_URI'] ?? '/');
        // Redirect to login page with return URL
        header("Location: /auth/login.php?redirect=" . $redirect);
        // Stop script execution
        exit();
    }
}

// Function to require user to be an admin
function requireAdmin(): void {
    // Check if user is not an admin
    if (!isAdmin()) {
        // Redirect non-admin users to home page with error
        header("Location: /index.php?error=access_denied");
        // Stop script execution
        exit();
    }
}

// ═══════════════════════════════════════════════════════════════
// LOGOUT FUNCTION - Securely destroys user session
// ═══════════════════════════════════════════════════════════════

function logout(): void {
    // Check if session has not been started
    if (session_status() === PHP_SESSION_NONE) {
        // Start the session
        session_start();
    }

    // Step 1: Clear all session variables immediately
    $_SESSION = [];

    // Step 2: Regenerate session ID to prevent session fixation attacks
    if (session_status() === PHP_SESSION_ACTIVE) {
        // true = delete old session file from server
        session_regenerate_id(true);
    }

    // Step 3: Expire the session cookie in the browser
    if (ini_get("session.use_cookies")) {
        // Get current session cookie parameters
        $params = session_get_cookie_params();
        // Set cookie to expire 24 hours ago (removes it from browser)
        setcookie(
            session_name(),
            '',
            time() - 86400,
            $params["path"]   ?: '/',
            $params["domain"] ?: '',
            $params["secure"],
            $params["httponly"]
        );
    }

    // Step 4: Destroy the session on the server
    session_destroy();

    // Step 5: Redirect user to home page
    header("Location: /index.php");
    // Stop script execution
    exit();
}

// ═══════════════════════════════════════════════════════════════
// LEGACY GET-PARAMETER LOGOUT HANDLER
// Handles legacy ?logout=1 URL parameter
// ═══════════════════════════════════════════════════════════════

// Check if logout parameter is set in URL AND headers have not been sent
if (isset($_GET['logout']) && !headers_sent()) {
    // Call logout function to destroy session
    logout();
}
?>
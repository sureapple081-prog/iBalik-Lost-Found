<?php
/**
 * auth/auth_check.php
 *
 * FIXES APPLIED:
 *  1. session_status() guard — prevents double session_start()
 *  2. sanitize() is defined in config/database.php — NOT redeclared here
 *  3. logout() regenerates session ID before destroying (prevents replay)
 *  4. Cookie expiry corrected to time() - 86400 (24 h in the past)
 *  5. Legacy GET-param logout guarded with headers_sent() check
 *
 * NOTE: sanitize() lives in config/database.php (line 20).
 * index.php loads database.php BEFORE auth_check.php, so it is
 * always available — no need to declare it here.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ─────────────────────────────────────────────────────────────
//  Role helpers
// ─────────────────────────────────────────────────────────────
function isLoggedIn(): bool {
    return isset($_SESSION['user_id'], $_SESSION['user_role']);
}

function isAdmin(): bool {
    return isLoggedIn() && $_SESSION['user_role'] === 'admin';
}

function isUser(): bool {
    return isLoggedIn() && $_SESSION['user_role'] === 'user';
}

// ─────────────────────────────────────────────────────────────
//  Access guards
// ─────────────────────────────────────────────────────────────
function requireLogin(): void {
    if (!isLoggedIn()) {
        $redirect = urlencode($_SERVER['REQUEST_URI'] ?? '/');
        header("Location: /auth/login.php?redirect=" . $redirect);
        exit();
    }
}

function requireAdmin(): void {
    if (!isAdmin()) {
        header("Location: /index.php?error=access_denied");
        exit();
    }
}

// ─────────────────────────────────────────────────────────────
//  Logout
// ─────────────────────────────────────────────────────────────
function logout(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    // 1. Clear all session variables immediately
    $_SESSION = [];

    // 2. Regenerate session ID — invalidates old session file on server
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true); // true = delete old session file
    }

    // 3. Expire the session cookie in the browser
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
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

    // 4. Destroy the session on the server
    session_destroy();

    // 5. Redirect to home
    header("Location: /index.php");
    exit();
}

// ─────────────────────────────────────────────────────────────
//  Legacy GET-param logout (?logout=1)
//  Only fires when headers have not been sent yet
// ─────────────────────────────────────────────────────────────
if (isset($_GET['logout']) && !headers_sent()) {
    logout();
}
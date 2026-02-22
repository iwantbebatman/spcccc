<?php
/**
 * Authentication Check
 * Include this at the top of pages requiring login
 * 
 * USAGE: 
 * require_once(INCLUDES_PATH . '/auth_check.php');
 * checkAuth([ROLE_DOCTOR, ROLE_ADMIN]); // Optional: check specific roles
 */

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Check if user is authenticated
 * Redirect to login if not
 */
function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: ' . WEB_ROOT . '/login.php');
        exit;
    }
}

/**
 * Check if user has required role(s)
 * 
 * @param array|string $required_roles Role or array of roles
 * @return void
 */
function checkAuth($required_roles = null) {
    // Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        die('Unauthorized. Please login first.');
    }
    
    // If specific roles are required, check them
    if ($required_roles !== null) {
        $required_roles = is_array($required_roles) ? $required_roles : [$required_roles];
        
        if (!in_array($_SESSION['user_role'], $required_roles)) {
            http_response_code(403);
            die('Forbidden. Insufficient permissions.');
        }
    }
}

/**
 * Get current user information
 * 
 * @return array|null User data from session
 */
function getCurrentUser() {
    if (!isset($_SESSION['user_id'])) {
        return null;
    }
    
    return [
        'user_id' => $_SESSION['user_id'],
        'username' => $_SESSION['username'] ?? null,
        'user_name' => $_SESSION['user_name'] ?? null,
        'email' => $_SESSION['email'] ?? null,
        'role' => $_SESSION['user_role'] ?? null,
    ];
}

/**
 * Logout current user
 */
function logout() {
    // Unset all session variables
    $_SESSION = array();

    // If session uses cookies, remove the session cookie
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }

    // Destroy the session
    session_unset();
    session_destroy();

    // Redirect to login page
    header('Location: ' . WEB_ROOT . '/public/login.php');
    exit;
}

<?php
/**
 * Login Processing
 * Handles POST request for user login
 */

// Load configuration
require_once(__DIR__ . '/../../config/constants.php');
require_once(__DIR__ . '/../../config/database.php');
require_once(__DIR__ . '/../../includes/sanitize.php');
require_once(__DIR__ . '/../../classes/User.php');

session_start();

// Process login only on POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(400);
    die('Invalid request method');
}

// CSRF protection
if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    die('CSRF token validation failed');
}

// Get and sanitize input
$username = sanitize($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

// Validation
$errors = [];

if (empty($username)) {
    $errors[] = 'Username is required';
}

if (empty($password)) {
    $errors[] = 'Password is required';
}

// If validation passes, attempt authentication
if (empty($errors)) {
    try {
        $user = new User($conn);
        
        if ($user->authenticate($username, $password)) {
            // Set session variables
            $_SESSION['user_id'] = $user->user_id;
            $_SESSION['username'] = $user->username;
            $_SESSION['user_name'] = $user->first_name . ' ' . $user->last_name;
            $_SESSION['email'] = $user->email;
            $_SESSION['user_role'] = $user->role;
            $_SESSION['login_time'] = time();
            
            // Log successful login
            error_log("[LOGIN SUCCESS] User: {$user->username} ({$user->user_id})");
            
            // Log login activity to system_logs
            try {
                $log_stmt = $conn->prepare("INSERT INTO system_logs (user_id, action_type, entity_type, table_affected, ip_address, status) VALUES (:user_id, 'LOGIN', 'auth', 'users', :ip, 'success')");
                $log_stmt->bindValue(':user_id', $user->user_id, PDO::PARAM_INT);
                $log_stmt->bindValue(':ip', $_SERVER['REMOTE_ADDR'] ?? null);
                $log_stmt->execute();
            } catch (Exception $e) {
                error_log("[LOGIN] System log insert failed: " . $e->getMessage());
            }
            
            // Redirect based on role
            $redirects = [
                'Admin' => 'public/admin/dashboard.php',
                'Doctor' => 'public/doctor/dashboard.php',
                'Staff' => 'public/staff/dashboard.php',
                'Student' => 'public/student/dashboard.php',
            ];
            
            $redirect = $redirects[$user->role] ?? 'public/index.php';
            header('Location: ' . WEB_ROOT . '/' . $redirect);
            exit;
        } else {
            $errors[] = 'Invalid username or password';
            error_log("[LOGIN FAILED] Username: {$username}");
        }
    } catch (Exception $e) {
        error_log("[LOGIN ERROR] " . $e->getMessage());
        $errors[] = 'An error occurred. Please try again.';
    }
}

// Return errors (typically via JavaScript/AJAX)
if (!empty($errors)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'errors' => $errors]);
    exit;
}

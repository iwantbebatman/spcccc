<?php
/**
 * Get User Data (AJAX)
 * Returns user information in JSON format for editing
 */

require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

// Security: Check if user is admin
checkAuth(ROLE_ADMIN);

header('Content-Type: application/json');

$user_id = (int)($_GET['user_id'] ?? 0);

if ($user_id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid user ID']);
    exit;
}

try {
    $query = "SELECT u.user_id, u.username, u.email, u.first_name, u.last_name, 
                     u.phone_number, u.status,
                     r.role_name,
                     d.specialization, d.license_number, d.department_id as doc_department,
                     s.job_title, s.department_id as staff_department
              FROM users u
              LEFT JOIN user_roles ur ON u.user_id = ur.user_id
              LEFT JOIN roles r ON ur.role_id = r.role_id
              LEFT JOIN doctors d ON u.user_id = d.user_id
              LEFT JOIN staff s ON u.user_id = s.user_id
              WHERE u.user_id = :user_id";
    
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':user_id', $user_id);
    $stmt->execute();
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        http_response_code(404);
        echo json_encode(['error' => 'User not found']);
        exit;
    }
    
    echo json_encode($user);
} catch (Exception $e) {
    error_log('Get User Data Error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Database error']);
}

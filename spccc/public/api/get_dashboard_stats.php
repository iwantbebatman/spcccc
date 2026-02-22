<?php
/**
 * API Endpoint: Get Dashboard Statistics
 * Returns JSON with current statistics
 * 
 * USAGE: GET /api/get_dashboard_stats.php
 */

// Load configuration
require_once(__DIR__ . '/../private/config/constants.php');
require_once(__DIR__ . '/../private/config/database.php');
require_once(__DIR__ . '/../private/includes/auth_check.php');

// Security: Check if user is logged in
requireLogin();

// Set JSON header
header('Content-Type: application/json');

$response = [
    'success' => false,
    'data' => [],
    'message' => ''
];

try {
    // Total Students/Patients
    $query = "SELECT COUNT(*) as count FROM students_patients WHERE status = 'active'";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $response['data']['total_students'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // Total Appointments
    $query = "SELECT COUNT(*) as count FROM appointments WHERE status IN ('scheduled', 'completed')";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $response['data']['total_appointments'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // Total Prescriptions
    $query = "SELECT COUNT(*) as count FROM prescriptions WHERE status IN ('issued', 'filled')";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $response['data']['total_prescriptions'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // Total Doctors
    $query = "SELECT COUNT(*) as count FROM doctors WHERE availability_status = 'available'";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $response['data']['total_doctors'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // Total Users
    $query = "SELECT COUNT(*) as count FROM users WHERE status = 'active'";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $response['data']['total_users'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    $response['success'] = true;
    $response['message'] = 'Statistics retrieved successfully';
    
} catch (Exception $e) {
    error_log('Dashboard Stats API Error: ' . $e->getMessage());
    $response['message'] = 'Error retrieving statistics';
    http_response_code(500);
}

echo json_encode($response);
exit;

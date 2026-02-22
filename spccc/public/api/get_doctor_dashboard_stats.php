<?php
/**
 * Doctor Dashboard API Endpoint
 * 
 * Purpose: Provides AJAX data for real-time dashboard updates
 * Endpoint: /api/get_doctor_dashboard_stats.php
 * Method: POST (recommended for data requests)
 * Authentication: Required (session-based)
 * Response: JSON
 * 
 * Usage Example:
 * $.ajax({
 *     url: '/spccc/api/get_doctor_dashboard_stats.php',
 *     type: 'POST',
 *     dataType: 'json',
 *     success: function(data) {
 *         if (data.success) {
 *             $('#total-patients').text(data.data.total_patients);
 *         }
 *     }
 * });
 */

// Load configuration
require_once(__DIR__ . '/../private/config/constants.php');
require_once(__DIR__ . '/../private/config/database.php');
require_once(__DIR__ . '/../private/includes/auth_check.php');

// Set response header to JSON
header('Content-Type: application/json');

// Initialize response structure
$response = [
    'success' => false,
    'message' => '',
    'data' => null
];

try {
    // ========================================================================
    // SECURITY CHECK #1: VERIFY SESSION EXISTS
    // ========================================================================
    // Check if session has valid user_id. If not, session is invalid.
    // This prevents unauthorized access to the API.
    
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
        http_response_code(401);
        $response['message'] = 'Unauthorized: No valid session';
        echo json_encode($response);
        exit;
    }
    
    // ========================================================================
    // SECURITY CHECK #2: VERIFY USER ROLE IS DOCTOR
    // ========================================================================
    // Only doctors should access this endpoint for their own stats.
    // Check that role matches ROLE_DOCTOR constant.
    
    if ($_SESSION['role'] != ROLE_DOCTOR) {
        http_response_code(403);
        $response['message'] = 'Forbidden: This endpoint is for doctors only';
        echo json_encode($response);
        exit;
    }
    
    $user_id = $_SESSION['user_id'];
    
    // Initialize statistics
    $stats = [
        'total_patients' => 0,
        'total_appointments' => 0,
        'total_prescriptions' => 0,
        'appointments_today' => 0,
    ];
    
    // ========================================================================
    // QUERY #1: TOTAL PATIENTS
    // ========================================================================
    // Same as main dashboard query
    // Prepared statement prevents SQL injection
    // :doctor_id parameter comes from verified session
    
    $query = "SELECT COUNT(*) as count 
              FROM students_patients 
              WHERE doctor_id = :doctor_id 
              AND status = 'active'";
    
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':doctor_id', $user_id, PDO::PARAM_INT);
    $stmt->execute();
    $stats['total_patients'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // ========================================================================
    // QUERY #2: TOTAL APPOINTMENTS
    // ========================================================================
    // Same as main dashboard query
    // Filters for this doctor only
    
    $query = "SELECT COUNT(*) as count 
              FROM appointments 
              WHERE doctor_id = :doctor_id 
              AND status IN ('scheduled', 'completed')";
    
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':doctor_id', $user_id, PDO::PARAM_INT);
    $stmt->execute();
    $stats['total_appointments'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // ========================================================================
    // QUERY #3: TOTAL PRESCRIPTIONS
    // ========================================================================
    // Same as main dashboard query
    // Only prescriptions written by this doctor
    
    $query = "SELECT COUNT(*) as count 
              FROM prescriptions 
              WHERE doctor_id = :doctor_id 
              AND status IN ('issued', 'filled')";
    
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':doctor_id', $user_id, PDO::PARAM_INT);
    $stmt->execute();
    $stats['total_prescriptions'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // ========================================================================
    // QUERY #4: APPOINTMENTS TODAY
    // ========================================================================
    // Same as main dashboard query
    // Uses CURDATE() for today's date
    
    $query = "SELECT COUNT(*) as count 
              FROM appointments 
              WHERE doctor_id = :doctor_id 
              AND status = 'scheduled'
              AND DATE(appointment_date) = CURDATE()";
    
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':doctor_id', $user_id, PDO::PARAM_INT);
    $stmt->execute();
    $stats['appointments_today'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // Success response with statistics
    $response['success'] = true;
    $response['message'] = 'Statistics retrieved successfully';
    $response['data'] = $stats;
    
} catch (Exception $e) {
    // ========================================================================
    // ERROR HANDLING & SECURITY
    // ========================================================================
    // Log the actual error (for debugging)
    error_log('Doctor Dashboard API Error: ' . $e->getMessage());
    
    // Send generic error message to client (don't expose details)
    http_response_code(500);
    $response['message'] = 'An error occurred while fetching statistics';
}

// Return JSON response
echo json_encode($response);
exit;

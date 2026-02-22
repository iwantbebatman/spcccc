<?php
/**
 * Save Consultation Record
 * Handles saving new consultation records for patients
 */

require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_DOCTOR);

header('Content-Type: application/json');

$response = ['success' => false, 'message' => 'Invalid request'];

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode($response);
        exit;
    }

    $user_id = $_SESSION['user_id'];
    $patient_id = (int)($_POST['patient_id'] ?? 0);
    $consultation_date = $_POST['consultation_date'] ?? '';
    $consultation_time = $_POST['consultation_time'] ?? '';
    $visit_type = $_POST['visit_type'] ?? '';
    $symptoms = trim($_POST['symptoms'] ?? '');
    $diagnosis = trim($_POST['diagnosis'] ?? '');
    $treatment_plan = trim($_POST['treatment_plan'] ?? '');
    $follow_up = trim($_POST['follow_up'] ?? '');

    // Validate inputs
    if ($patient_id <= 0 || empty($consultation_date) || empty($consultation_time) || empty($visit_type) || empty($symptoms) || empty($diagnosis)) {
        $response['message'] = 'Missing required fields';
        echo json_encode($response);
        exit;
    }

    // Get doctor ID
    $conn = getDBConnection();
    $doctor_query = "SELECT doctor_id FROM doctors WHERE user_id = :user_id";
    $doctor_stmt = $conn->prepare($doctor_query);
    $doctor_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
    $doctor_stmt->execute();
    $doctor_result = $doctor_stmt->fetch(PDO::FETCH_ASSOC);
    $doctor_id = $doctor_result['doctor_id'] ?? null;

    if (!$doctor_id) {
        $response['message'] = 'Doctor profile not found';
        echo json_encode($response);
        exit;
    }

    // Verify patient belongs to this doctor's consultations
    $verify_query = "SELECT student_patient_id FROM students_patients WHERE student_patient_id = :patient_id AND status = 'active'";
    $verify_stmt = $conn->prepare($verify_query);
    $verify_stmt->bindParam(':patient_id', $patient_id);
    $verify_stmt->execute();
    
    if ($verify_stmt->rowCount() === 0) {
        $response['message'] = 'Patient not found';
        echo json_encode($response);
        exit;
    }

    // Insert consultation record
    $conn->beginTransaction();
    
    $insert_query = "INSERT INTO consultations 
                    (student_patient_id, doctor_id, consultation_date, consultation_time, visit_type, 
                     symptoms, diagnosis, treatment_plan, follow_up_notes, created_at, updated_at)
                    VALUES 
                    (:patient_id, :doctor_id, :consultation_date, :consultation_time, :visit_type,
                     :symptoms, :diagnosis, :treatment_plan, :follow_up, NOW(), NOW())";
    
    $insert_stmt = $conn->prepare($insert_query);
    $insert_stmt->bindParam(':patient_id', $patient_id);
    $insert_stmt->bindParam(':doctor_id', $doctor_id);
    $insert_stmt->bindParam(':consultation_date', $consultation_date);
    $insert_stmt->bindParam(':consultation_time', $consultation_time);
    $insert_stmt->bindParam(':visit_type', $visit_type);
    $insert_stmt->bindParam(':symptoms', $symptoms);
    $insert_stmt->bindParam(':diagnosis', $diagnosis);
    $insert_stmt->bindParam(':treatment_plan', $treatment_plan);
    $insert_stmt->bindParam(':follow_up', $follow_up);
    
    $insert_stmt->execute();
    
    $conn->commit();
    
    $response['success'] = true;
    $response['message'] = 'Consultation saved successfully';

} catch (Exception $e) {
    if (isset($conn) && $conn) {
        $conn->rollBack();
    }
    error_log('Save Consultation Error: ' . $e->getMessage());
    $response['message'] = 'Database error: ' . $e->getMessage();
}

echo json_encode($response);

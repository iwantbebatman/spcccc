<?php
/**
 * Admin Patient Records Management Page
 * 
 * Features:
 * - View all patient records with medical history
 * - Create new patient records
 * - Edit patient information
 * - View consultations, appointments, and prescriptions
 * - Export/Print patient records
 * - Role-based access control
 */

// Load configuration and security
require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');
require_once(__DIR__ . '/../../private/classes/User.php');

// Security: Check if user is admin
checkAuth(ROLE_ADMIN);

// Get current user information
$current_user = null;
try {
    $user_id = $_SESSION['user_id'] ?? null;
    if ($user_id) {
        $query = "SELECT u.user_id, u.first_name, u.last_name, u.username, u.email, r.role_name
                  FROM users u
                  LEFT JOIN user_roles ur ON u.user_id = ur.user_id
                  LEFT JOIN roles r ON ur.role_id = r.role_id
                  WHERE u.user_id = :user_id";
        $stmt = $conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
        $stmt->execute();
        $current_user = $stmt->fetch(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log('Get Current User Error: ' . $e->getMessage());
}

// Initialize variables
$action = $_GET['action'] ?? 'list';
$success_message = '';
$error_message = '';
$edit_patient = null;
$patient_details = null;

// ========== CREATE PATIENT RECORD FUNCTION ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_patient'])) {
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone_number'] ?? '');
    $date_of_birth = $_POST['date_of_birth'] ?? '';
    $gender = $_POST['gender'] ?? '';
    $blood_type = $_POST['blood_type'] ?? '';
    $address = trim($_POST['address'] ?? '');
    $allergies = trim($_POST['allergies'] ?? '');
    $student_id = trim($_POST['student_id'] ?? '');
    
    // Validate inputs
    $errors = [];
    
    if (empty($first_name)) $errors[] = 'First name is required';
    if (empty($last_name)) $errors[] = 'Last name is required';
    if (empty($email)) $errors[] = 'Email is required';
    if (empty($date_of_birth)) $errors[] = 'Date of birth is required';
    if (empty($gender)) $errors[] = 'Gender is required';
    if (empty($blood_type)) $errors[] = 'Blood type is required';
    
    // Validate email format
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Invalid email format';
    }
    
    // Check if student_id already has a patient record
    if (!empty($student_id)) {
        try {
            $check_query = "SELECT sp.student_patient_id FROM students_patients sp 
                           INNER JOIN users u ON sp.user_id = u.user_id
                           WHERE u.username = :student_id AND sp.status = 'active'";
            $check_stmt = $conn->prepare($check_query);
            $check_stmt->bindParam(':student_id', $student_id);
            $check_stmt->execute();
            
            if ($check_stmt->rowCount() > 0) {
                $errors[] = 'This student already has an active patient record';
            }
        } catch (Exception $e) {
            error_log('Check Patient Error: ' . $e->getMessage());
        }
    }
    
    if (empty($errors)) {
        try {
            $conn->beginTransaction();
            
            // If student_id is provided, get user_id from student
            $patient_user_id = null;
            if (!empty($student_id)) {
                $user_query = "SELECT user_id FROM users WHERE username = :username";
                $user_stmt = $conn->prepare($user_query);
                $user_stmt->bindParam(':username', $student_id);
                $user_stmt->execute();
                $user_result = $user_stmt->fetch(PDO::FETCH_ASSOC);
                if ($user_result) {
                    $patient_user_id = $user_result['user_id'];
                }
            }
            
            // Insert into students_patients table
            $patient_query = "INSERT INTO students_patients (user_id, date_of_birth, gender, blood_group, allergies, status, registration_date, created_at)
                             VALUES (:user_id, :dob, :gender, :blood_group, :allergies, 'active', CURDATE(), NOW())";
            $patient_stmt = $conn->prepare($patient_query);
            $patient_stmt->bindParam(':user_id', $patient_user_id, PDO::PARAM_INT);
            $patient_stmt->bindParam(':dob', $date_of_birth);
            $patient_stmt->bindParam(':gender', $gender);
            $patient_stmt->bindParam(':blood_group', $blood_type);
            $patient_stmt->bindParam(':allergies', $allergies);
            $patient_stmt->execute();
            
            $conn->commit();
            $success_message = 'Patient record created successfully!';
            $_POST = [];
            $action = 'list';
        } catch (Exception $e) {
            $conn->rollBack();
            error_log('Create Patient Error: ' . $e->getMessage());
            $error_message = 'Failed to create patient record. Please try again.';
        }
    } else {
        $error_message = implode('<br>', $errors);
    }
}

// ========== UPDATE PATIENT RECORD FUNCTION ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_patient'])) {
    $patient_id = (int)($_POST['patient_id'] ?? 0);
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone_number'] ?? '');
    $date_of_birth = $_POST['date_of_birth'] ?? '';
    $gender = $_POST['gender'] ?? '';
    $blood_type = $_POST['blood_type'] ?? '';
    $address = trim($_POST['address'] ?? '');
    $allergies = trim($_POST['allergies'] ?? '');
    $status = $_POST['status'] ?? 'active';
    
    $errors = [];
    
    if ($patient_id <= 0) $errors[] = 'Invalid patient';
    if (empty($first_name)) $errors[] = 'First name is required';
    if (empty($last_name)) $errors[] = 'Last name is required';
    if (empty($email)) $errors[] = 'Email is required';
    if (empty($date_of_birth)) $errors[] = 'Date of birth is required';
    
    if (empty($errors)) {
        try {
            $conn->beginTransaction();
            
            $update_query = "UPDATE students_patients SET date_of_birth = :dob, gender = :gender,
                            blood_group = :blood_group, allergies = :allergies, status = :status
                            WHERE student_patient_id = :student_patient_id";
            $update_stmt = $conn->prepare($update_query);
            $update_stmt->bindParam(':dob', $date_of_birth);
            $update_stmt->bindParam(':gender', $gender);
            $update_stmt->bindParam(':blood_group', $blood_type);
            $update_stmt->bindParam(':allergies', $allergies);
            $update_stmt->bindParam(':status', $status);
            $update_stmt->bindParam(':student_patient_id', $patient_id);
            $update_stmt->execute();
            
            $conn->commit();
            $success_message = 'Patient information updated successfully!';
            $action = 'list';
        } catch (Exception $e) {
            $conn->rollBack();
            error_log('Update Patient Error: ' . $e->getMessage());
            $error_message = 'Failed to update patient. Please try again.';
        }
    } else {
        $error_message = implode('<br>', $errors);
    }
}

// ========== DEACTIVATE PATIENT FUNCTION ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['deactivate_patient'])) {
    $patient_id = (int)($_POST['patient_id'] ?? 0);
    
    if ($patient_id > 0) {
        try {
            // Soft delete - just deactivate
            $deactivate_query = "UPDATE students_patients SET status = 'inactive' WHERE student_patient_id = :student_patient_id";
            $deactivate_stmt = $conn->prepare($deactivate_query);
            $deactivate_stmt->bindParam(':student_patient_id', $patient_id);
            $deactivate_stmt->execute();
            
            $success_message = 'Patient record has been deactivated successfully!';
            $action = 'list';
        } catch (Exception $e) {
            error_log('Deactivate Patient Error: ' . $e->getMessage());
            $error_message = 'Failed to deactivate patient record. Please try again.';
        }
    }
}

// ========== GET ALL PATIENTS ==========
$patients = [];
try {
    $query = "SELECT sp.student_patient_id as patient_id, u.first_name, u.last_name, u.email, u.phone_number,
                     sp.date_of_birth, sp.gender, sp.blood_group as blood_type, sp.status, sp.created_at, sp.user_id,
                     u.username, 
                     COUNT(DISTINCT c.consultation_id) as total_consultations,
                     COUNT(DISTINCT pr.prescription_id) as total_prescriptions,
                     COUNT(DISTINCT a.appointment_id) as total_appointments
              FROM students_patients sp
              INNER JOIN users u ON sp.user_id = u.user_id
              LEFT JOIN consultations c ON sp.student_patient_id = c.student_patient_id
              LEFT JOIN prescriptions pr ON c.consultation_id = pr.consultation_id
              LEFT JOIN appointments a ON sp.student_patient_id = a.student_patient_id
              GROUP BY sp.student_patient_id
              ORDER BY sp.created_at DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $patients = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Get Patients Error: ' . $e->getMessage());
}

// ========== GET EDIT PATIENT DATA ==========
if ($action === 'edit' && isset($_GET['patient_id'])) {
    $edit_patient_id = (int)$_GET['patient_id'];
    try {
        $edit_query = "SELECT sp.student_patient_id as patient_id, u.first_name, u.last_name, u.email, u.phone_number,
                              sp.date_of_birth, sp.gender, sp.blood_group as blood_type, sp.allergies, 
                              sp.status, sp.user_id, u.username
                       FROM students_patients sp
                       INNER JOIN users u ON sp.user_id = u.user_id
                       WHERE sp.student_patient_id = :student_patient_id";
        $edit_stmt = $conn->prepare($edit_query);
        $edit_stmt->bindParam(':student_patient_id', $edit_patient_id);
        $edit_stmt->execute();
        $edit_patient = $edit_stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log('Get Edit Patient Error: ' . $e->getMessage());
    }
}

// ========== GET PATIENT DETAILS (VIEW MODE) ==========
if ($action === 'view' && isset($_GET['patient_id'])) {
    $view_patient_id = (int)$_GET['patient_id'];
    try {
        $detail_query = "SELECT sp.student_patient_id as patient_id, u.first_name, u.last_name, u.email, u.phone_number,
                                sp.date_of_birth, sp.gender, sp.blood_group as blood_type, sp.allergies, 
                                sp.status, sp.created_at, sp.user_id, u.username
                         FROM students_patients sp
                         INNER JOIN users u ON sp.user_id = u.user_id
                         WHERE sp.student_patient_id = :student_patient_id";
        $detail_stmt = $conn->prepare($detail_query);
        $detail_stmt->bindParam(':student_patient_id', $view_patient_id);
        $detail_stmt->execute();
        $patient_details = $detail_stmt->fetch(PDO::FETCH_ASSOC);
        
        // Get consultations
        if ($patient_details) {
            $consult_query = "SELECT c.consultation_id, c.consultation_date, c.preliminary_diagnosis as diagnosis, 
                                     c.chief_complaint as symptoms, c.physical_examination as clinical_findings, 
                                     u.first_name as doctor_fname, u.last_name as doctor_lname
                              FROM consultations c
                              LEFT JOIN doctors d ON c.doctor_id = d.doctor_id
                              LEFT JOIN users u ON d.user_id = u.user_id
                              WHERE c.student_patient_id = :student_patient_id
                              ORDER BY c.consultation_date DESC
                              LIMIT 10";
            $consult_stmt = $conn->prepare($consult_query);
            $consult_stmt->bindParam(':student_patient_id', $view_patient_id);
            $consult_stmt->execute();
            $patient_details['consultations'] = $consult_stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get prescriptions
            $prescript_query = "SELECT pr.prescription_id, pr.issued_date as created_at,
                                       pli.medicine_name, pli.dosage, pli.frequency, pli.duration
                                FROM prescriptions pr
                                LEFT JOIN prescription_line_items pli ON pr.prescription_id = pli.prescription_id
                                WHERE pr.student_patient_id = :student_patient_id
                                ORDER BY pr.issued_date DESC
                                LIMIT 10";
            $prescript_stmt = $conn->prepare($prescript_query);
            $prescript_stmt->bindParam(':student_patient_id', $view_patient_id);
            $prescript_stmt->execute();
            $patient_details['prescriptions'] = $prescript_stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get appointments
            $appt_query = "SELECT a.appointment_id, a.appointment_date, a.appointment_time,
                                  a.reason_for_visit as reason, a.status, u.first_name as doctor_fname, u.last_name as doctor_lname
                           FROM appointments a
                           LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
                           LEFT JOIN users u ON d.user_id = u.user_id
                           WHERE a.student_patient_id = :student_patient_id
                           ORDER BY a.appointment_date DESC
                           LIMIT 10";
            $appt_stmt = $conn->prepare($appt_query);
            $appt_stmt->bindParam(':student_patient_id', $view_patient_id);
            $appt_stmt->execute();
            $patient_details['appointments'] = $appt_stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Exception $e) {
        error_log('Get Patient Details Error: ' . $e->getMessage());
    }
}

// ========== GET AVAILABLE STUDENTS (for linking) ==========
$available_students = [];
try {
    $student_query = "SELECT u.user_id, u.username, u.first_name, u.last_name, u.email
                      FROM users u
                      INNER JOIN user_roles ur ON u.user_id = ur.user_id
                      INNER JOIN roles r ON ur.role_id = r.role_id
                      WHERE r.role_name = 'Student' AND u.status = 'active'
                      AND u.user_id NOT IN (SELECT user_id FROM students_patients WHERE user_id IS NOT NULL AND status = 'active')
                      ORDER BY u.first_name, u.last_name";
    $student_stmt = $conn->prepare($student_query);
    $student_stmt->execute();
    $available_students = $student_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Get Available Students Error: ' . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="<?php echo WEB_ROOT; ?>/public/assets/css/sidebar.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> | Patient Records</title>
    
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');

        :root {
            /* Professional Clinic Color Palette */
            --primary-teal: #00ACB1;
            --teal-dark: #013047;
            --forest-green: #013047;
            --kelly-green: #00ACB1;
            --mint: #6F640B;
            --pistachio: #CAFC1;
            
            /* Gray Scale - G Series */
            --g88: #1F6C75;
            --g72: #47878E;
            --g56: #70A2A7;
            --g40: #99BDC1;
            --g32: #ADD9CD;
            --g24: #C2D70A;
            --g16: #D5E4E6;
            --g10: #E8EEEF;
            --g8: #EBF2F3;
            --g6: #F0F5F6;
            --g4: #F5F9F9;
            --g2: #FAFCFC;
            
            /* Theme Colors */
            --bg-primary: #f0f5f7;
            --bg-secondary: #e8ecf1;
            --bg-card: #ffffff;
            --white: #ffffff;
            --text-dark: #013047;
            --text-gray: #47878E;
            --text-light: #70A2A7;
            --border-color: #D5E4E6;
            --success: #00ACB1;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #00ACB1;
            --gradient-1: linear-gradient(135deg, #00ACB1 0%, #1F6C75 100%);
            --gradient-2: linear-gradient(135deg, #47878E 0%, #00ACB1 100%);
            --gradient-3: linear-gradient(135deg, #1F6C75 0%, #00ACB1 100%);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', 'Segoe UI', 'Helvetica Neue', -apple-system, BlinkMacSystemFont, sans-serif;
        }

        html, body {
            height: 100%;
            width: 100%;
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.05) 0%, rgba(31, 108, 117, 0.05) 100%);
            color: var(--text-dark);
            overflow-x: hidden;
        }

        body {
            background-image: none;
            letter-spacing: 0.2px;
        }

        #space-canvas {
            display: none;
        }

        .dashboard-wrapper {
            position: relative;
            z-index: 2;
            min-height: 100vh;
            display: flex;
            flex-direction: row;
            background: transparent;
        }

        .main-content {
            margin-left: 280px;
            flex: 1;
            transition: margin-left 0.3s ease;
            padding-top: 40px;
            padding-bottom: 40px;
            background: linear-gradient(180deg, rgba(0, 172, 177, 0.02) 0%, rgba(31, 108, 117, 0.02) 100%);
        }

        .dashboard-wrapper.sidebar-expanded .main-content {
            margin-left: 280px;
        }

        .page-header {
            text-align: left;
            margin-bottom: 40px;
            padding: 32px 40px;
            margin-right: 0;
            background: linear-gradient(135deg, var(--white) 0%, rgba(0, 172, 177, 0.03) 100%);
            border-radius: 16px;
            border: 1px solid var(--border-color);
            position: relative;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
            animation: fadeInUp 0.6s ease-out;
        }
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -10%;
            width: 250px;
            height: 250px;
            background: radial-gradient(circle, rgba(0, 172, 177, 0.08) 0%, transparent 70%);
            border-radius: 50%;
            pointer-events: none;
            animation: pulse 3s ease-in-out infinite;
        }

        .page-header h1 {
            font-size: 2rem;
            font-weight: 700;
            background: var(--gradient-1);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 6px;
            letter-spacing: -0.5px;
            position: relative;
            z-index: 1;
        }

        .page-header p {
            color: var(--text-gray);
            font-size: 14px;
            font-weight: 400;
            position: relative;
            z-index: 1;
        }

        .container-dashboard {
            max-width: 1320px;
            margin: 0 auto;
            padding: 0 24px;
        }

        .page-header-left {
            flex: 1;
        }

        /* Alert Messages */
        .alert {
            padding: 16px 20px;
            border-radius: 12px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideIn 0.3s ease;
            font-size: 14px;
            font-weight: 500;
        }

        @keyframes slideIn {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes pulse {
            0%, 100% {
                opacity: 1;
            }
            50% {
                opacity: 0.8;
            }
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .alert-success {
            background: rgba(0, 172, 177, 0.08);
            border: 1px solid rgba(0, 172, 177, 0.2);
            color: #00ACB1;
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.08);
            border: 1px solid rgba(239, 68, 68, 0.2);
            color: #dc2626;
        }

        /* Toolbar */
        .toolbar {
            display: flex;
            gap: 16px;
            align-items: center;
            margin-bottom: 28px;
            flex-wrap: wrap;
            background: var(--white);
            padding: 20px 24px;
            border-radius: 12px;
            border: 1px solid var(--border-color);
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        .search-box {
            flex: 1;
            min-width: 280px;
            position: relative;
            display: flex;
            align-items: center;
        }

        .search-box input {
            width: 100%;
            padding: 10px 16px 10px 38px;
            background: var(--bg-primary);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            color: var(--text-dark);
            font-size: 13px;
            transition: all 0.2s ease;
        }

        .search-box input::placeholder {
            color: var(--text-light);
        }

        .search-box input:focus {
            outline: none;
            background: var(--white);
            border-color: #00ACB1;
            box-shadow: 0 0 0 3px rgba(0, 172, 177, 0.1);
        }

        .search-icon {
            position: absolute;
            left: 12px;
            color: var(--text-light);
            font-size: 14px;
            pointer-events: none;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 12px;
            margin-left: auto;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .btn {
            padding: 10px 18px;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }

        .btn-primary {
            background: linear-gradient(135deg, #00ACB1 0%, #1F6C75 100%);
            color: white;
            box-shadow: 0 2px 8px rgba(0, 172, 177, 0.2);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 172, 177, 0.3);
        }

        .btn-secondary {
            background: var(--bg-primary);
            color: var(--text-dark);
            border: 1px solid var(--border-color);
        }

        .btn-secondary:hover {
            background: var(--white);
            border-color: #00ACB1;
            color: #00ACB1;
            box-shadow: 0 2px 8px rgba(0, 172, 177, 0.1);
        }

        .btn-danger {
            background: rgba(239, 68, 68, 0.08);
            color: #dc2626;
            border: 1px solid rgba(239, 68, 68, 0.2);
        }

        .btn-danger:hover {
            background: rgba(239, 68, 68, 0.15);
            border-color: rgba(239, 68, 68, 0.4);
        }

        .btn-small {
            padding: 8px 12px;
            font-size: 12px;
            gap: 4px;
        }

        /* Table Styles */
        .table-container {
            background: var(--white);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            overflow: auto;
            margin-bottom: 30px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1000px;
        }

        thead {
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.03) 0%, rgba(31, 108, 117, 0.03) 100%);
            border-bottom: 1px solid var(--border-color);
            position: sticky;
            top: 0;
        }

        th {
            padding: 14px 16px;
            text-align: left;
            font-size: 12px;
            font-weight: 700;
            color: var(--text-gray);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            white-space: nowrap;
        }

        th:nth-child(1) { width: 18%; }
        th:nth-child(2) { width: 15%; }
        th:nth-child(3) { width: 14%; }
        th:nth-child(4) { width: 10%; }
        th:nth-child(5) { width: 10%; }
        th:nth-child(6) { width: 13%; }
        th:nth-child(7) { width: 10%; }
        th:nth-child(8) { width: 10%; }

        th:last-child { text-align: center; }

        tbody tr {
            border-bottom: 1px solid var(--border-color);
            transition: all 0.2s ease;
        }

        tbody tr:hover {
            background: rgba(0, 172, 177, 0.02);
        }

        tbody tr:last-child {
            border-bottom: none;
        }

        td {
            padding: 14px 16px;
            font-size: 13px;
            color: var(--text-dark);
            overflow: hidden;
            text-overflow: ellipsis;
        }

        td:last-child {
            text-align: center;
        }

        .patient-name-cell {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .patient-name {
            font-weight: 600;
            color: var(--text-dark);
        }

        .patient-meta {
            font-size: 12px;
            color: var(--text-gray);
        }

        .blood-type-badge {
            display: inline-block;
            padding: 4px 10px;
            background: rgba(0, 172, 177, 0.1);
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            color: #00ACB1;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        .patient-status {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            text-transform: capitalize;
            letter-spacing: 0.3px;
        }

        .patient-status.active {
            background: rgba(0, 172, 177, 0.1);
            color: #00ACB1;
        }

        .patient-status.inactive {
            background: rgba(107, 114, 128, 0.1);
            color: #6b7280;
        }

        .patient-stats {
            display: flex;
            gap: 12px;
            font-size: 12px;
        }

        .patient-stats div {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 2px;
        }

        .patient-stats-value {
            font-weight: 700;
            color: #00ACB1;
        }

        .patient-stats-label {
            color: var(--text-gray);
        }

        .table-actions {
            display: flex;
            gap: 8px;
            justify-content: flex-end;
        }

        .table-actions form {
            display: inline;
        }

        /* Modal/Form Styles */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.3);
            backdrop-filter: blur(4px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            animation: fadeIn 0.2s ease;
        }

        .modal-overlay.show {
            display: flex;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
            }
            to {
                opacity: 1;
            }
        }

        .form-container {
            background: var(--white);
            border: 1px solid var(--border-color);
            border-radius: 14px;
            padding: 32px;
            max-width: 600px;
            width: 90%;
            max-height: 88vh;
            overflow-y: auto;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
            animation: slideUp 0.3s ease;
        }

        @keyframes slideUp {
            from {
                transform: translateY(20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .form-header {
            margin-bottom: 24px;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--border-color);
        }

        .form-header h2 {
            font-size: 18px;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 4px;
        }

        .form-header p {
            color: var(--text-gray);
            font-size: 13px;
        }

        .form-group {
            margin-bottom: 16px;
        }

        .form-group label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px 14px;
            background: var(--bg-primary);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            color: var(--text-dark);
            font-size: 13px;
            transition: all 0.2s ease;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            background: var(--white);
            border-color: #00ACB1;
            box-shadow: 0 0 0 3px rgba(0, 172, 177, 0.1);
        }

        .form-group input::placeholder,
        .form-group textarea::placeholder {
            color: var(--text-light);
        }

        .form-group small {
            display: block;
            color: var(--text-gray);
            font-size: 11px;
            margin-top: 4px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        .form-actions {
            display: flex;
            gap: 12px;
            margin-top: 24px;
            padding-top: 16px;
            border-top: 1px solid var(--border-color);
        }

        .form-actions .btn {
            flex: 1;
        }

        .modal-close-btn {
            position: absolute;
            top: 16px;
            right: 16px;
            background: none;
            border: none;
            color: var(--text-light);
            font-size: 22px;
            cursor: pointer;
            transition: color 0.2s ease;
            padding: 0;
            width: 28px;
            height: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-close-btn:hover {
            color: var(--text-dark);
        }

        /* Detail View Styles */
        .detail-container {
            background: var(--white);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 28px;
            margin-bottom: 24px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        .detail-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 28px;
            padding-bottom: 24px;
            border-bottom: 1px solid var(--border-color);
        }

        .detail-info h3 {
            font-size: 1.4rem;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 8px;
        }

        .detail-info p {
            color: var(--text-gray);
            font-size: 13px;
        }

        .detail-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
            margin-bottom: 24px;
        }

        .detail-item label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            color: var(--text-gray);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
        }

        .detail-item p {
            font-size: 14px;
            color: var(--text-dark);
            font-weight: 500;
        }

        .records-section {
            margin-top: 24px;
        }

        .records-section h4 {
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 16px;
            color: var(--text-dark);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .empty-state {
            text-align: center;
            padding: 48px 32px;
            color: var(--text-gray);
        }

        .empty-state-icon {
            font-size: 3rem;
            margin-bottom: 12px;
            opacity: 0.4;
        }

        .empty-state-text {
            font-size: 14px;
        }

        @media (max-width: 1024px) {
            .main-content {
                margin-left: 280px;
            }

            .toolbar {
                flex-direction: column;
                align-items: stretch;
                gap: 14px;
            }

            .action-buttons {
                margin-left: 0;
                justify-content: flex-start;
            }

            .search-box {
                min-width: 100%;
            }

            .detail-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .table-actions {
                gap: 6px;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                margin-top: 70px;
                padding-top: 20px;
                padding-bottom: 30px;
            }

            .page-header {
                flex-direction: column;
                align-items: flex-start;
                padding: 24px 20px;
            }

            .page-header h1 {
                font-size: 1.6rem;
            }

            table {
                font-size: 12px;
                min-width: 800px;
            }

            td, th {
                padding: 10px 12px;
            }

            .form-row {
                grid-template-columns: 1fr;
            }

            .form-container {
                padding: 22px;
                max-width: 95%;
            }

            .container-dashboard {
                padding: 0 16px;
            }

            .toolbar {
                padding: 14px 16px;
                gap: 12px;
            }

            .search-box input {
                padding: 9px 12px 9px 32px;
                font-size: 12px;
            }

            .btn {
                padding: 8px 12px;
                font-size: 12px;
            }

            .blood-type-badge {
                padding: 3px 7px;
                font-size: 10px;
            }

            .alert {
                padding: 12px 16px;
                font-size: 13px;
            }

            .detail-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <canvas id="space-canvas"></canvas>

    <div class="dashboard-wrapper">
        <!-- Sidebar -->
        <?php require_once __DIR__ . '/../../private/includes/sidebar.php'; ?>

        <!-- Main Content -->
        <main class="main-content">
            <div class="container-dashboard">
                <!-- Page Header -->
                <div class="page-header">
                    <div class="page-header-left">
                        <h1>Patient Records</h1>
                        <p>Manage and view patient records, consultations, and medical history</p>
                    </div>
                </div>

                <!-- Messages -->
                <?php if ($success_message): ?>
                    <div class="alert alert-success">
                        <span>✓</span>
                        <span><?php echo $success_message; ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($error_message): ?>
                    <div class="alert alert-error">
                        <span>✕</span>
                        <span><?php echo $error_message; ?></span>
                    </div>
                <?php endif; ?>

                <!-- VIEW PATIENT DETAILS -->
                <?php if ($action === 'view' && $patient_details): ?>
                    <div style="display: flex; gap: 10px; margin-bottom: 24px;">
                        <a href="?action=list" class="btn btn-secondary btn-small">← Back to List</a>
                    </div>

                    <div class="detail-container">
                        <div class="detail-header">
                            <div class="detail-info">
                                <h3><?php echo htmlspecialchars($patient_details['first_name'] . ' ' . $patient_details['last_name']); ?></h3>
                                <p><?php echo htmlspecialchars($patient_details['email']); ?></p>
                            </div>
                            <div>
                                <span class="patient-status <?php echo $patient_details['status']; ?>">
                                    <?php echo ucfirst($patient_details['status']); ?>
                                </span>
                            </div>
                        </div>

                        <div class="detail-grid">
                            <div class="detail-item">
                                <label>Date of Birth</label>
                                <p><?php echo date('F d, Y', strtotime($patient_details['date_of_birth'])); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Gender</label>
                                <p><?php echo ucfirst($patient_details['gender']); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Blood Type</label>
                                <p><span class="blood-type-badge"><?php echo htmlspecialchars($patient_details['blood_type']); ?></span></p>
                            </div>
                            <div class="detail-item">
                                <label>Phone Number</label>
                                <p><?php echo htmlspecialchars($patient_details['phone_number'] ?? 'N/A'); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Address</label>
                                <p><?php echo htmlspecialchars($patient_details['address'] ?? 'N/A'); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Allergies</label>
                                <p><?php echo htmlspecialchars($patient_details['allergies'] ?? 'None'); ?></p>
                            </div>
                        </div>

                        <div style="display: flex; gap: 10px;">
                            <a href="?action=edit&patient_id=<?php echo $patient_details['patient_id']; ?>" class="btn btn-primary btn-small">Edit</a>
                            <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to deactivate this patient record?');">
                                <input type="hidden" name="patient_id" value="<?php echo $patient_details['patient_id']; ?>">
                                <button type="submit" name="deactivate_patient" class="btn btn-danger btn-small">Deactivate</button>
                            </form>
                        </div>
                    </div>

                    <!-- Consultations -->
                    <div class="detail-container">
                        <div class="records-section">
                            <h4>Recent Consultations</h4>
                            <?php if (!empty($patient_details['consultations'])): ?>
                                <div class="table-container">
                                    <table>
                                        <thead>
                                            <tr>
                                                <th>Date</th>
                                                <th>Doctor</th>
                                                <th>Diagnosis</th>
                                                <th>Symptoms</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($patient_details['consultations'] as $consult): ?>
                                                <tr>
                                                    <td><?php echo date('M d, Y', strtotime($consult['consultation_date'])); ?></td>
                                                    <td><?php echo htmlspecialchars($consult['doctor_fname'] . ' ' . $consult['doctor_lname'] ?? 'N/A'); ?></td>
                                                    <td><?php echo htmlspecialchars($consult['diagnosis'] ?? 'N/A'); ?></td>
                                                    <td><?php echo htmlspecialchars(substr($consult['symptoms'] ?? '', 0, 30) . '...'); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="empty-state">
                                    <div class="empty-state-icon">📋</div>
                                    <div class="empty-state-text">No consultations found</div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Prescriptions -->
                    <div class="detail-container">
                        <div class="records-section">
                            <h4>Recent Prescriptions</h4>
                            <?php if (!empty($patient_details['prescriptions'])): ?>
                                <div class="table-container">
                                    <table>
                                        <thead>
                                            <tr>
                                                <th>Date</th>
                                                <th>Medicine</th>
                                                <th>Dosage</th>
                                                <th>Frequency</th>
                                                <th>Duration</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($patient_details['prescriptions'] as $rx): ?>
                                                <tr>
                                                    <td><?php echo date('M d, Y', strtotime($rx['created_at'])); ?></td>
                                                    <td><?php echo htmlspecialchars($rx['medicine_name']); ?></td>
                                                    <td><?php echo htmlspecialchars($rx['dosage']); ?></td>
                                                    <td><?php echo htmlspecialchars($rx['frequency']); ?></td>
                                                    <td><?php echo htmlspecialchars($rx['duration']); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="empty-state">
                                    <div class="empty-state-icon">💊</div>
                                    <div class="empty-state-text">No prescriptions found</div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Appointments -->
                    <div class="detail-container">
                        <div class="records-section">
                            <h4>Recent Appointments</h4>
                            <?php if (!empty($patient_details['appointments'])): ?>
                                <div class="table-container">
                                    <table>
                                        <thead>
                                            <tr>
                                                <th>Date</th>
                                                <th>Time</th>
                                                <th>Doctor</th>
                                                <th>Reason</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($patient_details['appointments'] as $appt): ?>
                                                <tr>
                                                    <td><?php echo date('M d, Y', strtotime($appt['appointment_date'])); ?></td>
                                                    <td><?php echo date('h:i A', strtotime($appt['appointment_time'])); ?></td>
                                                    <td><?php echo htmlspecialchars($appt['doctor_fname'] . ' ' . $appt['doctor_lname'] ?? 'N/A'); ?></td>
                                                    <td><?php echo htmlspecialchars($appt['reason'] ?? 'N/A'); ?></td>
                                                    <td><span class="patient-status <?php echo strtolower($appt['status']); ?>"><?php echo ucfirst($appt['status']); ?></span></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="empty-state">
                                    <div class="empty-state-icon">📅</div>
                                    <div class="empty-state-text">No appointments found</div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                <?php elseif ($action === 'edit' && $edit_patient): ?>
                    <!-- EDIT PATIENT FORM -->
                    <div style="display: flex; gap: 10px; margin-bottom: 24px;">
                        <a href="?action=list" class="btn btn-secondary btn-small">← Back to List</a>
                    </div>

                    <div class="detail-container">
                        <h3 style="margin-bottom: 24px;">Edit Patient Record</h3>
                        <form method="POST">
                            <input type="hidden" name="patient_id" value="<?php echo $edit_patient['patient_id']; ?>">

                            <div class="form-row">
                                <div class="form-group">
                                    <label>First Name</label>
                                    <input type="text" name="first_name" value="<?php echo htmlspecialchars($edit_patient['first_name']); ?>" required>
                                </div>
                                <div class="form-group">
                                    <label>Last Name</label>
                                    <input type="text" name="last_name" value="<?php echo htmlspecialchars($edit_patient['last_name']); ?>" required>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Email</label>
                                    <input type="email" name="email" value="<?php echo htmlspecialchars($edit_patient['email']); ?>" required>
                                </div>
                                <div class="form-group">
                                    <label>Phone Number</label>
                                    <input type="tel" name="phone_number" value="<?php echo htmlspecialchars($edit_patient['phone_number'] ?? ''); ?>">
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Date of Birth</label>
                                    <input type="date" name="date_of_birth" value="<?php echo $edit_patient['date_of_birth']; ?>" required>
                                </div>
                                <div class="form-group">
                                    <label>Gender</label>
                                    <select name="gender" required>
                                        <option value="">Select Gender</option>
                                        <option value="Male" <?php echo $edit_patient['gender'] === 'Male' ? 'selected' : ''; ?>>Male</option>
                                        <option value="Female" <?php echo $edit_patient['gender'] === 'Female' ? 'selected' : ''; ?>>Female</option>
                                        <option value="Other" <?php echo $edit_patient['gender'] === 'Other' ? 'selected' : ''; ?>>Other</option>
                                    </select>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Blood Type</label>
                                    <select name="blood_type" required>
                                        <option value="">Select Blood Type</option>
                                        <option value="O+" <?php echo $edit_patient['blood_type'] === 'O+' ? 'selected' : ''; ?>>O+</option>
                                        <option value="O-" <?php echo $edit_patient['blood_type'] === 'O-' ? 'selected' : ''; ?>>O-</option>
                                        <option value="A+" <?php echo $edit_patient['blood_type'] === 'A+' ? 'selected' : ''; ?>>A+</option>
                                        <option value="A-" <?php echo $edit_patient['blood_type'] === 'A-' ? 'selected' : ''; ?>>A-</option>
                                        <option value="B+" <?php echo $edit_patient['blood_type'] === 'B+' ? 'selected' : ''; ?>>B+</option>
                                        <option value="B-" <?php echo $edit_patient['blood_type'] === 'B-' ? 'selected' : ''; ?>>B-</option>
                                        <option value="AB+" <?php echo $edit_patient['blood_type'] === 'AB+' ? 'selected' : ''; ?>>AB+</option>
                                        <option value="AB-" <?php echo $edit_patient['blood_type'] === 'AB-' ? 'selected' : ''; ?>>AB-</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Status</label>
                                    <select name="status" required>
                                        <option value="active" <?php echo $edit_patient['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                                        <option value="inactive" <?php echo $edit_patient['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                    </select>
                                </div>
                            </div>

                            <div class="form-group">
                                <label>Address</label>
                                <input type="text" name="address" value="<?php echo htmlspecialchars($edit_patient['address'] ?? ''); ?>">
                            </div>

                            <div class="form-group">
                                <label>Allergies</label>
                                <textarea name="allergies" rows="3"><?php echo htmlspecialchars($edit_patient['allergies'] ?? ''); ?></textarea>
                                <small>Enter any known allergies or medical conditions separated by commas</small>
                            </div>

                            <div class="form-actions">
                                <a href="?action=list" class="btn btn-secondary">Cancel</a>
                                <button type="submit" name="update_patient" class="btn btn-primary">Update Patient</button>
                            </div>
                        </form>
                    </div>

                <?php else: ?>
                    <!-- LIST ALL PATIENTS -->
                    <!-- Toolbar -->
                    <div class="toolbar">
                        <div class="search-box">
                            <span class="search-icon">🔍</span>
                            <input type="text" id="searchInput" placeholder="Search by name, email, or ID...">
                        </div>
                        <div class="action-buttons">
                            <button class="btn btn-primary" onclick="openCreateModal()">+ New Patient</button>
                        </div>
                    </div>

                    <!-- Patients Table -->
                    <?php if (count($patients) > 0): ?>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Patient Name</th>
                                        <th>Email</th>
                                        <th>Phone</th>
                                        <th>Blood Type</th>
                                        <th>Age</th>
                                        <th>Medical Records</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($patients as $patient): 
                                        $age = date_diff(date_create($patient['date_of_birth']), date_create('today'))->y;
                                    ?>
                                        <tr>
                                            <td>
                                                <div class="patient-name-cell">
                                                    <span class="patient-name"><?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?></span>
                                                    <span class="patient-meta"><?php echo htmlspecialchars($patient['username'] ?? 'N/A'); ?></span>
                                                </div>
                                            </td>
                                            <td><?php echo htmlspecialchars($patient['email']); ?></td>
                                            <td><?php echo htmlspecialchars($patient['phone_number'] ?? 'N/A'); ?></td>
                                            <td><span class="blood-type-badge"><?php echo htmlspecialchars($patient['blood_type']); ?></span></td>
                                            <td><?php echo $age; ?></td>
                                            <td>
                                                <div class="patient-stats">
                                                    <div>
                                                        <div class="patient-stats-value"><?php echo $patient['total_consultations']; ?></div>
                                                        <div class="patient-stats-label">Consults</div>
                                                    </div>
                                                    <div>
                                                        <div class="patient-stats-value"><?php echo $patient['total_prescriptions']; ?></div>
                                                        <div class="patient-stats-label">Rx</div>
                                                    </div>
                                                    <div>
                                                        <div class="patient-stats-value"><?php echo $patient['total_appointments']; ?></div>
                                                        <div class="patient-stats-label">Appts</div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td><span class="patient-status <?php echo $patient['status']; ?>"><?php echo ucfirst($patient['status']); ?></span></td>
                                            <td>
                                                <div class="table-actions">
                                                    <a href="?action=view&patient_id=<?php echo $patient['patient_id']; ?>" class="btn btn-secondary btn-small">View</a>
                                                    <a href="?action=edit&patient_id=<?php echo $patient['patient_id']; ?>" class="btn btn-secondary btn-small">Edit</a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="detail-container">
                            <div class="empty-state">
                                <div class="empty-state-icon">👥</div>
                                <div class="empty-state-text">No patient records found. Click "New Patient" to create one.</div>
                            </div>
                        </div>
                    <?php endif; ?>

                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- CREATE PATIENT MODAL -->
    <div id="patientModal" class="modal-overlay">
        <div class="form-container" style="position: relative;">
            <button type="button" class="modal-close-btn" onclick="closeModal()">✕</button>
            
            <div class="form-header">
                <h2>Create New Patient Record</h2>
                <p>Enter patient information to create a new medical record</p>
            </div>

            <form method="POST">
                <div class="form-row">
                    <div class="form-group">
                        <label>First Name *</label>
                        <input type="text" name="first_name" placeholder="Enter first name" required>
                    </div>
                    <div class="form-group">
                        <label>Last Name *</label>
                        <input type="text" name="last_name" placeholder="Enter last name" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Email *</label>
                        <input type="email" name="email" placeholder="Enter email" required>
                    </div>
                    <div class="form-group">
                        <label>Phone Number</label>
                        <input type="tel" name="phone_number" placeholder="Enter phone number">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Date of Birth *</label>
                        <input type="date" name="date_of_birth" required>
                    </div>
                    <div class="form-group">
                        <label>Gender *</label>
                        <select name="gender" required>
                            <option value="">Select Gender</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Blood Type *</label>
                        <select name="blood_type" required>
                            <option value="">Select Blood Type</option>
                            <option value="O+">O+</option>
                            <option value="O-">O-</option>
                            <option value="A+">A+</option>
                            <option value="A-">A-</option>
                            <option value="B+">B+</option>
                            <option value="B-">B-</option>
                            <option value="AB+">AB+</option>
                            <option value="AB-">AB-</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Linked Student ID</label>
                        <select name="student_id">
                            <option value="">No Link (Optional)</option>
                            <?php foreach ($available_students as $student): ?>
                                <option value="<?php echo htmlspecialchars($student['username']); ?>">
                                    <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small>Link this patient record to a student account</small>
                    </div>
                </div>

                <div class="form-group">
                    <label>Address</label>
                    <input type="text" name="address" placeholder="Enter address">
                </div>

                <div class="form-group">
                    <label>Allergies</label>
                    <textarea name="allergies" placeholder="Enter known allergies" rows="3"></textarea>
                    <small>Enter any known allergies or medical conditions separated by commas</small>
                </div>

                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                    <button type="submit" name="create_patient" class="btn btn-primary">Create Patient</button>
                </div>
            </form>
        </div>
    </div>

    <script src="<?php echo ASSETS_URL; ?>/js/jquery-3.6.0.min.js"></script>
    
    <script>
        function openCreateModal() {
            document.getElementById('patientModal').classList.add('show');
        }

        function closeModal() {
            document.getElementById('patientModal').classList.remove('show');
        }

        // Close modal when clicking outside
        document.getElementById('patientModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });

        // Search functionality
        document.getElementById('searchInput')?.addEventListener('keyup', function() {
            const searchTerm = this.value.toLowerCase();
            const rows = document.querySelectorAll('tbody tr');
            
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(searchTerm) ? '' : 'none';
            });
        });

        // Canvas Background Animation
        const canvas = document.getElementById('space-canvas');
        const ctx = canvas.getContext('2d');
        let stars = [];
        let shootingStars = [];

        function init() {
            canvas.width = window.innerWidth;
            canvas.height = window.innerHeight;
            stars = [];
            shootingStars = [];

            for (let i = 0; i < 100; i++) {
                stars.push({
                    x: Math.random() * canvas.width,
                    y: Math.random() * canvas.height,
                    radius: Math.random() * 1.5,
                    opacity: Math.random() * 0.5 + 0.5,
                    twinkleSpeed: Math.random() * 0.02 + 0.01
                });
            }
        }

        class ShootingStar {
            constructor() {
                this.x = Math.random() * canvas.width;
                this.y = Math.random() * canvas.height * 0.5;
                this.vx = Math.random() * 4 + 3;
                this.vy = Math.random() * 2 + 1;
                this.length = Math.random() * 80 + 40;
                this.opacity = 1;
                this.life = 1;
            }

            update() {
                this.x += this.vx;
                this.y += this.vy;
                this.life -= 0.01;
                this.opacity = this.life;
            }

            draw() {
                ctx.strokeStyle = `rgba(255, 255, 255, ${this.opacity * 0.8})`;
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.moveTo(this.x, this.y);
                ctx.lineTo(this.x - this.vx * this.length / Math.sqrt(this.vx ** 2 + this.vy ** 2), 
                          this.y - this.vy * this.length / Math.sqrt(this.vx ** 2 + this.vy ** 2));
                ctx.stroke();
            }
        }

        function animate() {
            ctx.fillStyle = 'rgba(11, 11, 14, 0.1)';
            ctx.fillRect(0, 0, canvas.width, canvas.height);

            stars.forEach(star => {
                star.opacity += Math.sin(Date.now() * star.twinkleSpeed) * 0.01;
                star.opacity = Math.max(0.2, Math.min(1, star.opacity));
                ctx.fillStyle = `rgba(255, 255, 255, ${star.opacity})`;
                ctx.beginPath();
                ctx.arc(star.x, star.y, star.radius, 0, Math.PI * 2);
                ctx.fill();
            });

            if (Math.random() < 0.01) {
                shootingStars.push(new ShootingStar());
            }

            shootingStars = shootingStars.filter(ss => ss.life > 0);
            shootingStars.forEach(ss => {
                ss.update();
                ss.draw();
            });

            requestAnimationFrame(animate);
        }

        window.addEventListener('resize', init);
        init();
        animate();
    </script>
</body>
</html>

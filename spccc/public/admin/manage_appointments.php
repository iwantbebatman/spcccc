<?php
/**
 * Admin Appointments Management Page
 * 
 * Features:
 * - View all clinic appointments
 * - Create new appointments
 * - Assign doctors to appointments
 * - Update appointment status (pending, confirmed, completed, cancelled)
 * - Edit appointment details
 * - Delete appointments
 * - Filter by status and doctor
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
$status_filter = $_GET['status'] ?? 'all';
$success_message = '';
$error_message = '';
$edit_appointment = null;
$appointment_details = null;

// ========== CREATE APPOINTMENT FUNCTION ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_appointment'])) {
    $student_patient_id = (int)($_POST['patient_id'] ?? 0);
    $doctor_id = $_POST['doctor_id'] ?? '';
    $appointment_date = $_POST['appointment_date'] ?? '';
    $appointment_time = $_POST['appointment_time'] ?? '';
    $reason = trim($_POST['reason'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $status = 'scheduled';
    
    // Validate inputs
    $errors = [];
    
    if ($student_patient_id <= 0) $errors[] = 'Please select a patient';
    if (empty($appointment_date)) $errors[] = 'Appointment date is required';
    if (empty($appointment_time)) $errors[] = 'Appointment time is required';
    if (empty($reason)) $errors[] = 'Reason for appointment is required';
    
    // Validate date is not in the past
    $appointment_datetime = new DateTime($appointment_date . ' ' . $appointment_time);
    if ($appointment_datetime < new DateTime()) {
        $errors[] = 'Appointment cannot be scheduled in the past';
    }
    
    // Check if patient exists
    if ($student_patient_id > 0) {
        try {
            $patient_check = "SELECT student_patient_id FROM students_patients WHERE student_patient_id = :student_patient_id AND status = 'active'";
            $patient_stmt = $conn->prepare($patient_check);
            $patient_stmt->bindParam(':student_patient_id', $student_patient_id);
            $patient_stmt->execute();
            if ($patient_stmt->rowCount() === 0) {
                $errors[] = 'Patient not found or inactive';
            }
        } catch (Exception $e) {
            error_log('Patient Check Error: ' . $e->getMessage());
        }
    }
    
    if (empty($errors)) {
        try {
            $conn->beginTransaction();
            
            // Insert into appointments table
            $appt_query = "INSERT INTO appointments (student_patient_id, doctor_id, appointment_date, appointment_time, 
                          reason_for_visit, notes, status, created_by)
                          VALUES (:student_patient_id, :doctor_id, :appointment_date, :appointment_time, 
                          :reason, :notes, :status, :created_by)";
            $appt_stmt = $conn->prepare($appt_query);
            $appt_stmt->bindParam(':student_patient_id', $student_patient_id);
            $appt_stmt->bindValue(':doctor_id', $doctor_id !== '' ? (int)$doctor_id : null, 
                                 $doctor_id !== '' ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $appt_stmt->bindParam(':appointment_date', $appointment_date);
            $appt_stmt->bindParam(':appointment_time', $appointment_time);
            $appt_stmt->bindParam(':reason', $reason);
            $appt_stmt->bindParam(':notes', $notes);
            $appt_stmt->bindParam(':status', $status);
            $appt_stmt->bindParam(':created_by', $user_id, PDO::PARAM_INT);
            $appt_stmt->execute();
            
            $conn->commit();
            $success_message = 'Appointment created successfully!';
            $_POST = [];
            $action = 'list';
        } catch (Exception $e) {
            $conn->rollBack();
            error_log('Create Appointment Error: ' . $e->getMessage());
            $error_message = 'Failed to create appointment. Please try again.';
        }
    } else {
        $error_message = implode('<br>', $errors);
    }
}

// ========== UPDATE APPOINTMENT FUNCTION ==========
// POLICY: Admin cannot force schedule changes (doctor, date, time) without doctor's approval.
// Admin may only update: status, reason, notes — for operational monitoring.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_appointment'])) {
    $appointment_id = (int)($_POST['appointment_id'] ?? 0);
    $student_patient_id = (int)($_POST['patient_id'] ?? 0);
    $reason = trim($_POST['reason'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $status = $_POST['status'] ?? 'scheduled';
    
    $errors = [];
    
    if ($appointment_id <= 0) $errors[] = 'Invalid appointment';
    if ($student_patient_id <= 0) $errors[] = 'Please select a patient';
    if (empty($reason)) $errors[] = 'Reason is required';
    
    if (empty($errors)) {
        try {
            $conn->beginTransaction();
            // Do NOT update doctor_id, appointment_date, appointment_time — requires doctor approval
            $update_query = "UPDATE appointments SET student_patient_id = :student_patient_id, 
                            reason_for_visit = :reason, notes = :notes, status = :status, updated_at = NOW()
                            WHERE appointment_id = :appointment_id";
            $update_stmt = $conn->prepare($update_query);
            $update_stmt->bindParam(':student_patient_id', $student_patient_id);
            $update_stmt->bindParam(':reason', $reason);
            $update_stmt->bindParam(':notes', $notes);
            $update_stmt->bindParam(':status', $status);
            $update_stmt->bindParam(':appointment_id', $appointment_id);
            $update_stmt->execute();
            
            $conn->commit();
            $success_message = 'Appointment updated successfully!';
            $action = 'list';
        } catch (Exception $e) {
            $conn->rollBack();
            error_log('Update Appointment Error: ' . $e->getMessage());
            $error_message = 'Failed to update appointment. Please try again.';
        }
    } else {
        $error_message = implode('<br>', $errors);
    }
}

// ========== UPDATE APPOINTMENT STATUS FUNCTION ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $appointment_id = (int)($_POST['appointment_id'] ?? 0);
    $new_status = $_POST['new_status'] ?? '';
    
    if ($appointment_id > 0 && !empty($new_status)) {
        try {
            $status_query = "UPDATE appointments SET status = :status, updated_at = NOW() 
                            WHERE appointment_id = :appointment_id";
            $status_stmt = $conn->prepare($status_query);
            $status_stmt->bindParam(':status', $new_status);
            $status_stmt->bindParam(':appointment_id', $appointment_id);
            $status_stmt->execute();
            
            $success_message = 'Appointment status updated successfully!';
        } catch (Exception $e) {
            error_log('Update Status Error: ' . $e->getMessage());
            $error_message = 'Failed to update appointment status. Please try again.';
        }
    }
}

// ========== CANCEL/DELETE APPOINTMENT FUNCTION ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_appointment'])) {
    $appointment_id = (int)($_POST['appointment_id'] ?? 0);
    
    if ($appointment_id > 0) {
        try {
            $cancel_query = "UPDATE appointments SET status = 'cancelled', updated_at = NOW() 
                           WHERE appointment_id = :appointment_id";
            $cancel_stmt = $conn->prepare($cancel_query);
            $cancel_stmt->bindParam(':appointment_id', $appointment_id);
            $cancel_stmt->execute();
            
            $success_message = 'Appointment cancelled successfully!';
            $action = 'list';
        } catch (Exception $e) {
            error_log('Cancel Appointment Error: ' . $e->getMessage());
            $error_message = 'Failed to cancel appointment. Please try again.';
        }
    }
}

// ========== GET ALL APPOINTMENTS ==========
$appointments = [];
try {
    $query = "SELECT a.appointment_id, a.student_patient_id, a.doctor_id, a.appointment_date, 
                     a.appointment_time, a.reason_for_visit as reason, a.status, a.created_at, a.updated_at,
                     u.first_name as patient_fname, u.last_name as patient_lname, u.email as patient_email,
                     du.first_name as doctor_fname, du.last_name as doctor_lname, d.specialization
              FROM appointments a
              LEFT JOIN students_patients sp ON a.student_patient_id = sp.student_patient_id
              LEFT JOIN users u ON sp.user_id = u.user_id
              LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
              LEFT JOIN users du ON d.user_id = du.user_id
              WHERE 1=1";
    
    // Filter by status
    if ($status_filter !== 'all') {
        $query .= " AND a.status = :status";
    }
    
    $query .= " ORDER BY a.appointment_date DESC, a.appointment_time DESC";
    
    $stmt = $conn->prepare($query);
    
    if ($status_filter !== 'all') {
        $stmt->bindParam(':status', $status_filter);
    }
    
    $stmt->execute();
    $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Get Appointments Error: ' . $e->getMessage());
}

// ========== GET EDIT APPOINTMENT DATA ==========
if ($action === 'edit' && isset($_GET['appointment_id'])) {
    $edit_appt_id = (int)$_GET['appointment_id'];
    try {
        $edit_query = "SELECT a.appointment_id, a.student_patient_id as patient_id, a.doctor_id, a.appointment_date, 
                              a.appointment_time, a.reason_for_visit as reason, a.notes, a.status,
                              u.first_name as patient_fname, u.last_name as patient_lname,
                              du.first_name as doctor_fname, du.last_name as doctor_lname
                       FROM appointments a
                       LEFT JOIN students_patients sp ON a.student_patient_id = sp.student_patient_id
                       LEFT JOIN users u ON sp.user_id = u.user_id
                       LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
                       LEFT JOIN users du ON d.user_id = du.user_id
                       WHERE a.appointment_id = :appointment_id";
        $edit_stmt = $conn->prepare($edit_query);
        $edit_stmt->bindParam(':appointment_id', $edit_appt_id);
        $edit_stmt->execute();
        $edit_appointment = $edit_stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log('Get Edit Appointment Error: ' . $e->getMessage());
    }
}

// ========== GET APPOINTMENT DETAILS (VIEW MODE) ==========
if ($action === 'view' && isset($_GET['appointment_id'])) {
    $view_appt_id = (int)$_GET['appointment_id'];
    try {
        $detail_query = "SELECT a.appointment_id, a.student_patient_id, a.doctor_id, a.appointment_date, 
                                a.appointment_time, a.reason_for_visit as reason, a.notes, a.status, a.created_at, a.updated_at,
                                u.first_name as patient_fname, u.last_name as patient_lname, 
                                u.email as patient_email, u.phone_number as patient_phone,
                                sp.blood_group as blood_type, sp.date_of_birth, sp.gender,
                                du.first_name as doctor_fname, du.last_name as doctor_lname, 
                                d.specialization, d.license_number
                         FROM appointments a
                         LEFT JOIN students_patients sp ON a.student_patient_id = sp.student_patient_id
                         LEFT JOIN users u ON sp.user_id = u.user_id
                         LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
                         LEFT JOIN users du ON d.user_id = du.user_id
                         WHERE a.appointment_id = :appointment_id";
        $detail_stmt = $conn->prepare($detail_query);
        $detail_stmt->bindParam(':appointment_id', $view_appt_id);
        $detail_stmt->execute();
        $appointment_details = $detail_stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log('Get Appointment Details Error: ' . $e->getMessage());
    }
}

// ========== GET ALL PATIENTS ==========
$patients = [];
try {
    $patient_query = "SELECT sp.student_patient_id as patient_id, u.first_name, u.last_name, u.email 
                     FROM students_patients sp
                     INNER JOIN users u ON sp.user_id = u.user_id
                     WHERE sp.status = 'active' AND u.status = 'active'
                     ORDER BY u.first_name, u.last_name";
    $patient_stmt = $conn->prepare($patient_query);
    $patient_stmt->execute();
    $patients = $patient_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Get Patients Error: ' . $e->getMessage());
}

// ========== GET ALL DOCTORS ==========
$doctors = [];
try {
    $doctor_query = "SELECT d.doctor_id, u.first_name, u.last_name, d.specialization
                    FROM doctors d
                    INNER JOIN users u ON d.user_id = u.user_id
                    WHERE u.status = 'active'
                    ORDER BY u.first_name, u.last_name";
    $doctor_stmt = $conn->prepare($doctor_query);
    $doctor_stmt->execute();
    $doctors = $doctor_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Get Doctors Error: ' . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="<?php echo WEB_ROOT; ?>/public/assets/css/sidebar.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> | Manage Appointments</title>
    
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');

        :root {
            /* WellNest Medical Design Palette */
            --primary-teal: #06b6d4;
            --teal-light: #a5f3fc;
            --teal-dark: #0891b2;
            --teal-accent: #14b8a6;
            --charcoal: #1a1f2e;
            --charcoal-light: #2d3142;
            --bg-primary: #f0f5f7;
            --bg-secondary: #e8ecf1;
            --white: #ffffff;
            --text-dark: #1a1f2e;
            --text-gray: #6b7280;
            --text-light: #9ca3af;
            --border-color: #e5e7eb;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #3b82f6;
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
            background-color: var(--bg-primary);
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
            background-color: var(--bg-primary);
        }

        .main-content {
            margin-left: 280px;
            flex: 1;
            transition: margin-left 0.3s ease;
            padding-top: 40px;
            padding-bottom: 40px;
            background: linear-gradient(180deg, var(--bg-primary) 0%, rgba(6, 182, 212, 0.02) 100%);
        }

        .dashboard-wrapper.sidebar-expanded .main-content {
            margin-left: 280px;
        }

        .page-header {
            text-align: left;
            margin-bottom: 40px;
            padding: 32px 40px;
            margin-right: 0;
            background: linear-gradient(135deg, var(--white) 0%, rgba(6, 182, 212, 0.03) 100%);
            border-radius: 16px;
            border: 1px solid var(--border-color);
            position: relative;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -10%;
            width: 250px;
            height: 250px;
            background: radial-gradient(circle, rgba(6, 182, 212, 0.05) 0%, transparent 70%);
            border-radius: 50%;
            pointer-events: none;
        }

        .page-header h1 {
            font-size: 2rem;
            font-weight: 700;
            color: var(--text-dark);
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

        .alert-success {
            background: rgba(16, 185, 129, 0.08);
            border: 1px solid rgba(16, 185, 129, 0.2);
            color: #059669;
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
            border-color: var(--primary-teal);
            box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.1);
        }

        .search-icon {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-light);
            pointer-events: none;
            font-size: 14px;
        }

        .toolbar-filters {
            display: flex;
            gap: 12px;
        }

        .filter-select {
            padding: 10px 14px;
            background: var(--bg-primary);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            color: var(--text-dark);
            font-size: 13px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .filter-select:focus {
            outline: none;
            background: var(--white);
            border-color: var(--primary-teal);
            box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.1);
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
            background: linear-gradient(135deg, var(--primary-teal) 0%, var(--teal-accent) 100%);
            color: white;
            box-shadow: 0 2px 8px rgba(6, 182, 212, 0.2);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(6, 182, 212, 0.3);
        }

        .btn-secondary {
            background: var(--bg-primary);
            color: var(--text-dark);
            border: 1px solid var(--border-color);
        }

        .btn-secondary:hover {
            background: var(--white);
            border-color: var(--primary-teal);
            color: var(--primary-teal);
            box-shadow: 0 2px 8px rgba(6, 182, 212, 0.1);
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

        .btn-success {
            background: rgba(16, 185, 129, 0.08);
            color: #10b981;
            border: 1px solid rgba(16, 185, 129, 0.2);
        }

        .btn-success:hover {
            background: rgba(16, 185, 129, 0.15);
            border-color: rgba(16, 185, 129, 0.4);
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
            background: linear-gradient(135deg, rgba(6, 182, 212, 0.03) 0%, rgba(20, 184, 166, 0.03) 100%);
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

        th:nth-child(1) { width: 14%; }
        th:nth-child(2) { width: 12%; }
        th:nth-child(3) { width: 13%; }
        th:nth-child(4) { width: 13%; }
        th:nth-child(5) { width: 12%; }
        th:nth-child(6) { width: 12%; }
        th:nth-child(7) { width: 10%; }
        th:nth-child(8) { width: 12%; }

        th:last-child { text-align: center; }

        tbody tr {
            border-bottom: 1px solid var(--border-color);
            transition: all 0.2s ease;
        }

        tbody tr:hover {
            background: rgba(6, 182, 212, 0.02);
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

        .appt-patient-cell {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .appt-patient-name {
            font-weight: 600;
            color: var(--text-dark);
        }

        .appt-patient-meta {
            font-size: 12px;
            color: var(--text-gray);
        }

        .appt-time-cell {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .appt-date {
            font-weight: 600;
            color: var(--text-dark);
        }

        .appt-time {
            font-size: 12px;
            color: var(--text-gray);
        }

        .appt-status {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            text-transform: capitalize;
            letter-spacing: 0.3px;
        }

        .appt-status.scheduled {
            background: rgba(59, 130, 246, 0.1);
            color: #2563eb;
        }

        .appt-status.completed {
            background: rgba(16, 185, 129, 0.1);
            color: #059669;
        }

        .appt-status.cancelled {
            background: rgba(239, 68, 68, 0.1);
            color: #dc2626;
        }

        .appt-status.no_show {
            background: rgba(107, 114, 128, 0.1);
            color: #4b5563;
        }

        .table-actions {
            display: flex;
            gap: 6px;
            justify-content: center;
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
            border-color: var(--primary-teal);
            box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.1);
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

        .empty-state {
            text-align: center;
            padding: 48px 32px;
            background: var(--white);
            border: 2px dashed var(--border-color);
            border-radius: 12px;
            margin-bottom: 30px;
        }

        .empty-state-icon {
            font-size: 3rem;
            margin-bottom: 14px;
            opacity: 0.4;
        }

        .empty-state-text {
            font-size: 14px;
            color: var(--text-gray);
            margin-bottom: 22px;
        }

        @media (max-width: 1024px) {
            .main-content {
                margin-left: 280px;
            }

            .detail-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding-top: 20px;
            }

            .page-header {
                padding: 20px 20px;
                margin-bottom: 20px;
            }

            .page-header h1 {
                font-size: 1.5rem;
            }

            .toolbar {
                flex-direction: column;
                gap: 12px;
            }

            .search-box {
                min-width: auto;
                width: 100%;
            }

            .action-buttons {
                width: 100%;
            }

            .btn {
                flex: 1;
            }

            th:nth-child(3),
            th:nth-child(4),
            td:nth-child(3),
            td:nth-child(4) {
                display: none;
            }

            .form-row {
                grid-template-columns: 1fr;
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
                        <h1>Appointments Management</h1>
                        <p>Schedule, manage, and track all clinic appointments</p>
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

                <!-- Policy: Doctor controls schedule; Admin monitoring only -->
                <div class="alert" style="background: rgba(0, 172, 177, 0.08); border: 1px solid rgba(0, 172, 177, 0.2); color: #013047;">
                    <span>ℹ️</span>
                    <span><strong>Operational policy:</strong> Doctor controls own availability. Schedule changes (doctor, date, time) require doctor approval. Admin may update status, reason, notes for monitoring.</span>
                </div>

                <!-- VIEW APPOINTMENT DETAILS -->
                <?php if ($action === 'view' && $appointment_details): ?>
                    <div style="display: flex; gap: 10px; margin-bottom: 24px;">
                        <a href="?action=list" class="btn btn-secondary btn-small">← Back to List</a>
                    </div>

                    <div class="detail-container">
                        <div class="detail-header">
                            <div class="detail-info">
                                <h3>Appointment Details</h3>
                                <p><?php echo date('F d, Y \a\t g:i A', strtotime($appointment_details['appointment_date'] . ' ' . $appointment_details['appointment_time'])); ?></p>
                            </div>
                            <div>
                                <span class="appt-status <?php echo strtolower($appointment_details['status']); ?>">
                                    <?php echo ucfirst($appointment_details['status']); ?>
                                </span>
                            </div>
                        </div>

                        <div class="detail-grid">
                            <div class="detail-item">
                                <label>Patient Name</label>
                                <p><?php echo htmlspecialchars($appointment_details['patient_fname'] . ' ' . $appointment_details['patient_lname']); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Email</label>
                                <p><?php echo htmlspecialchars($appointment_details['patient_email']); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Phone</label>
                                <p><?php echo htmlspecialchars($appointment_details['patient_phone']); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Blood Type</label>
                                <p><?php echo htmlspecialchars($appointment_details['blood_type']); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Gender</label>
                                <p><?php echo ucfirst($appointment_details['gender']); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Age</label>
                                <p><?php echo date_diff(date_create($appointment_details['date_of_birth']), date_create('today'))->y; ?> years</p>
                            </div>
                        </div>

                        <div style="border-top: 1px solid var(--border-color); padding-top: 24px; margin-bottom: 24px;">
                            <h4 style="margin-bottom: 16px; font-size: 14px; font-weight: 700; color: var(--light-text);">Doctor Assignment</h4>
                            <div class="detail-grid">
                                <div class="detail-item">
                                    <label>Doctor Name</label>
                                    <p><?php echo $appointment_details['doctor_fname'] ? htmlspecialchars($appointment_details['doctor_fname'] . ' ' . $appointment_details['doctor_lname']) : 'Not Assigned'; ?></p>
                                </div>
                                <div class="detail-item">
                                    <label>Specialization</label>
                                    <p><?php echo htmlspecialchars($appointment_details['specialization'] ?? 'N/A'); ?></p>
                                </div>
                                <div class="detail-item">
                                    <label>License Number</label>
                                    <p><?php echo htmlspecialchars($appointment_details['license_number'] ?? 'N/A'); ?></p>
                                </div>
                            </div>
                        </div>

                        <div style="border-top: 1px solid var(--border-color); padding-top: 24px; margin-bottom: 24px;">
                            <h4 style="margin-bottom: 16px; font-size: 14px; font-weight: 700; color: var(--light-text);">Appointment Information</h4>
                            <div class="detail-item" style="margin-bottom: 16px;">
                                <label>Reason for Visit</label>
                                <p><?php echo htmlspecialchars($appointment_details['reason']); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Additional Notes</label>
                                <p><?php echo htmlspecialchars($appointment_details['notes'] ?? 'None'); ?></p>
                            </div>
                        </div>

                        <div style="display: flex; gap: 10px;">
                            <a href="?action=edit&appointment_id=<?php echo $appointment_details['appointment_id']; ?>" class="btn btn-primary btn-small">Edit</a>
                            <?php if ($appointment_details['status'] !== 'completed' && $appointment_details['status'] !== 'cancelled'): ?>
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="appointment_id" value="<?php echo $appointment_details['appointment_id']; ?>">
                                    <input type="hidden" name="new_status" value="completed">
                                    <button type="submit" name="update_status" class="btn btn-success btn-small">Mark Completed</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($appointment_details['status'] !== 'cancelled'): ?>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to cancel this appointment?');">
                                    <input type="hidden" name="appointment_id" value="<?php echo $appointment_details['appointment_id']; ?>">
                                    <button type="submit" name="cancel_appointment" class="btn btn-danger btn-small">Cancel</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>

                <?php elseif ($action === 'edit' && $edit_appointment): ?>
                    <!-- EDIT APPOINTMENT FORM -->
                    <div style="display: flex; gap: 10px; margin-bottom: 24px;">
                        <a href="?action=list" class="btn btn-secondary btn-small">← Back to List</a>
                    </div>

                    <div class="detail-container">
                        <h3 style="margin-bottom: 24px;">Edit Appointment</h3>
                        <form method="POST">
                            <input type="hidden" name="appointment_id" value="<?php echo $edit_appointment['appointment_id']; ?>">

                            <div class="form-group">
                                <label>Patient *</label>
                                <select name="patient_id" required>
                                    <option value="">Select Patient</option>
                                    <?php foreach ($patients as $patient): ?>
                                        <option value="<?php echo $patient['patient_id']; ?>" 
                                                <?php echo $edit_appointment['patient_id'] === (int)$patient['patient_id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label>Assigned Doctor</label>
                                <div class="form-control" style="background: #f8fafc; cursor: not-allowed;" readonly>
                                    <?php echo $edit_appointment['doctor_fname'] && $edit_appointment['doctor_lname'] ? htmlspecialchars($edit_appointment['doctor_fname'] . ' ' . $edit_appointment['doctor_lname']) : 'Not Assigned'; ?>
                                </div>
                                <small class="text-muted">Schedule changes (doctor, date, time) require doctor approval. Contact doctor for rescheduling.</small>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Appointment Date</label>
                                    <div class="form-control" style="background: #f8fafc; cursor: not-allowed;" readonly><?php echo htmlspecialchars($edit_appointment['appointment_date']); ?></div>
                                </div>
                                <div class="form-group">
                                    <label>Appointment Time</label>
                                    <div class="form-control" style="background: #f8fafc; cursor: not-allowed;" readonly><?php echo htmlspecialchars(date('H:i', strtotime($edit_appointment['appointment_time']))); ?></div>
                                </div>
                            </div>

                            <div class="form-group">
                                <label>Reason for Visit *</label>
                                <textarea name="reason" required><?php echo htmlspecialchars($edit_appointment['reason']); ?></textarea>
                            </div>

                            <div class="form-group">
                                <label>Additional Notes</label>
                                <textarea name="notes" rows="3"><?php echo htmlspecialchars($edit_appointment['notes'] ?? ''); ?></textarea>
                            </div>

                            <div class="form-group">
                                <label>Status</label>
                                <select name="status">
                                    <option value="scheduled" <?php echo $edit_appointment['status'] === 'scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                                    <option value="completed" <?php echo $edit_appointment['status'] === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                    <option value="cancelled" <?php echo $edit_appointment['status'] === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                    <option value="no_show" <?php echo $edit_appointment['status'] === 'no_show' ? 'selected' : ''; ?>>No Show</option>
                                </select>
                            </div>

                            <div class="form-actions">
                                <a href="?action=list" class="btn btn-secondary">Cancel</a>
                                <button type="submit" name="update_appointment" class="btn btn-primary">Update Appointment</button>
                            </div>
                        </form>
                    </div>

                <?php else: ?>
                    <!-- LIST ALL APPOINTMENTS -->
                    <!-- Toolbar -->
                    <div class="toolbar">
                        <div class="search-box">
                            <span class="search-icon">🔍</span>
                            <input type="text" id="searchInput" placeholder="Search by patient name or reason...">
                        </div>
                        <div class="toolbar-filters">
                            <select class="filter-select" onchange="window.location.href = '?status=' + this.value;">
                                <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Status</option>
                                <option value="scheduled" <?php echo $status_filter === 'scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                                <option value="completed" <?php echo $status_filter === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                <option value="cancelled" <?php echo $status_filter === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                <option value="no_show" <?php echo $status_filter === 'no_show' ? 'selected' : ''; ?>>No Show</option>
                            </select>
                        </div>
                        <div class="action-buttons">
                            <button class="btn btn-primary" onclick="openCreateModal()">+ New Appointment</button>
                        </div>
                    </div>

                    <!-- Appointments Table -->
                    <?php if (count($appointments) > 0): ?>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Patient</th>
                                        <th>Doctor</th>
                                        <th>Date</th>
                                        <th>Time</th>
                                        <th>Reason</th>
                                        <th>Status</th>
                                        <th>Created</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($appointments as $appt): ?>
                                        <tr>
                                            <td>
                                                <div class="appt-patient-cell">
                                                    <span class="appt-patient-name"><?php echo htmlspecialchars($appt['patient_fname'] . ' ' . $appt['patient_lname']); ?></span>
                                                    <span class="appt-patient-meta"><?php echo htmlspecialchars($appt['patient_email']); ?></span>
                                                </div>
                                            </td>
                                            <td>
                                                <?php if ($appt['doctor_fname']): ?>
                                                    <div class="appt-patient-cell">
                                                        <span class="appt-patient-name"><?php echo htmlspecialchars($appt['doctor_fname'] . ' ' . $appt['doctor_lname']); ?></span>
                                                        <span class="appt-patient-meta"><?php echo htmlspecialchars($appt['specialization']); ?></span>
                                                    </div>
                                                <?php else: ?>
                                                    <span style="color: var(--muted-text);">Not Assigned</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="appt-time-cell">
                                                    <span class="appt-date"><?php echo date('M d, Y', strtotime($appt['appointment_date'])); ?></span>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="appt-time-cell">
                                                    <span class="appt-time"><?php echo date('h:i A', strtotime($appt['appointment_time'])); ?></span>
                                                </div>
                                            </td>
                                            <td><?php echo htmlspecialchars(substr($appt['reason'], 0, 25) . '...'); ?></td>
                                            <td><span class="appt-status <?php echo strtolower($appt['status']); ?>"><?php echo ucfirst($appt['status']); ?></span></td>
                                            <td><?php echo date('M d, Y', strtotime($appt['created_at'])); ?></td>
                                            <td>
                                                <div class="table-actions">
                                                    <a href="?action=view&appointment_id=<?php echo $appt['appointment_id']; ?>" class="btn btn-secondary btn-small">View</a>
                                                    <a href="?action=edit&appointment_id=<?php echo $appt['appointment_id']; ?>" class="btn btn-secondary btn-small">Edit</a>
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
                                <div class="empty-state-icon">📅</div>
                                <div class="empty-state-text">No appointments found. Click "New Appointment" to create one.</div>
                            </div>
                        </div>
                    <?php endif; ?>

                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- CREATE APPOINTMENT MODAL -->
    <div id="appointmentModal" class="modal-overlay">
        <div class="form-container" style="position: relative;">
            <button type="button" class="modal-close-btn" onclick="closeModal()">✕</button>
            
            <div class="form-header">
                <h2>Create New Appointment</h2>
                <p>Schedule a new clinic appointment for a patient</p>
            </div>

            <form method="POST">
                <div class="form-group">
                    <label>Patient *</label>
                    <select name="patient_id" required>
                        <option value="">Select Patient</option>
                        <?php foreach ($patients as $patient): ?>
                            <option value="<?php echo $patient['patient_id']; ?>">
                                <?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Assigned Doctor</label>
                    <select name="doctor_id">
                        <option value="">Not Assigned (Optional)</option>
                        <?php foreach ($doctors as $doctor): ?>
                            <option value="<?php echo $doctor['doctor_id']; ?>">
                                <?php echo htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name'] . ' - ' . $doctor['specialization']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small>Doctor can be assigned later or automatically assigned</small>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Appointment Date *</label>
                        <input type="date" name="appointment_date" required>
                    </div>
                    <div class="form-group">
                        <label>Appointment Time *</label>
                        <input type="time" name="appointment_time" required>
                    </div>
                </div>

                <div class="form-group">
                    <label>Reason for Visit *</label>
                    <textarea name="reason" placeholder="e.g., General Checkup, Headache, Follow-up" required></textarea>
                </div>

                <div class="form-group">
                    <label>Additional Notes</label>
                    <textarea name="notes" placeholder="Any additional notes or special requirements" rows="3"></textarea>
                </div>

                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                    <button type="submit" name="create_appointment" class="btn btn-primary">Create Appointment</button>
                </div>
            </form>
        </div>
    </div>

    <script src="<?php echo ASSETS_URL; ?>/js/jquery-3.6.0.min.js"></script>
    
    <script>
        function openCreateModal() {
            document.getElementById('appointmentModal').classList.add('show');
        }

        function closeModal() {
            document.getElementById('appointmentModal').classList.remove('show');
        }

        // Close modal when clicking outside
        document.getElementById('appointmentModal').addEventListener('click', function(e) {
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

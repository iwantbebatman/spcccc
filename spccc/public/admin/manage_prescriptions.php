<?php
/**
 * Admin Prescriptions Management Page
 * 
 * Features:
 * - View all prescriptions
 * - Create new prescriptions (linked to consultations)
 * - Edit prescription details
 * - View prescription with patient and doctor info
 * - Filter by doctor, patient, status
 * - Search prescriptions
 * - Track medicine details, dosage, frequency, duration
 * - Print prescriptions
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
$edit_prescription = null;
$prescription_details = null;

// ========== CREATE PRESCRIPTION FUNCTION ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_prescription'])) {
    $consultation_id = (int)($_POST['consultation_id'] ?? 0);
    $prescription_date = $_POST['prescription_date'] ?? date('Y-m-d');
    $validity_days = (int)($_POST['validity_days'] ?? 30);
    $special_instructions = trim($_POST['special_instructions'] ?? '');
    $status = $_POST['status'] ?? 'issued';
    $refills_allowed = (int)($_POST['refills_allowed'] ?? 0);
    
    // Validate inputs
    $errors = [];
    
    if ($consultation_id <= 0) $errors[] = 'Please select a consultation';
    if (empty($prescription_date)) $errors[] = 'Prescription date is required';
    
    // Check if consultation exists and get doctor and student patient IDs
    $consultation_data = null;
    if ($consultation_id > 0) {
        try {
            $consult_check = "SELECT c.consultation_id, c.doctor_id, c.student_patient_id 
                             FROM consultations c 
                             WHERE c.consultation_id = :consultation_id";
            $consult_stmt = $conn->prepare($consult_check);
            $consult_stmt->bindParam(':consultation_id', $consultation_id);
            $consult_stmt->execute();
            $consultation_data = $consult_stmt->fetch(PDO::FETCH_ASSOC);
            if (!$consultation_data) {
                $errors[] = 'Consultation not found';
            }
        } catch (Exception $e) {
            error_log('Consultation Check Error: ' . $e->getMessage());
            $errors[] = 'Error validating consultation';
        }
    }
    
    if (empty($errors)) {
        try {
            $conn->beginTransaction();
            
            // Calculate validity end date
            $validity_end_date = date('Y-m-d', strtotime("+{$validity_days} days", strtotime($prescription_date)));
            
            // Insert into prescriptions table
            $rx_query = "INSERT INTO prescriptions (consultation_id, doctor_id, student_patient_id, 
                         prescription_date, issued_date, validity_end_date, status, 
                         special_instructions, refills_allowed, refills_remaining, created_at, updated_at)
                         VALUES (:consultation_id, :doctor_id, :student_patient_id, 
                         :prescription_date, NOW(), :validity_end_date, :status, 
                         :special_instructions, :refills_allowed, :refills_allowed, NOW(), NOW())";
            $rx_stmt = $conn->prepare($rx_query);
            $rx_stmt->bindParam(':consultation_id', $consultation_id);
            $rx_stmt->bindParam(':doctor_id', $consultation_data['doctor_id']);
            $rx_stmt->bindParam(':student_patient_id', $consultation_data['student_patient_id']);
            $rx_stmt->bindParam(':prescription_date', $prescription_date);
            $rx_stmt->bindParam(':validity_end_date', $validity_end_date);
            $rx_stmt->bindParam(':status', $status);
            $rx_stmt->bindParam(':special_instructions', $special_instructions);
            $rx_stmt->bindParam(':refills_allowed', $refills_allowed);
            $rx_stmt->execute();
            
            $conn->commit();
            $success_message = 'Prescription created successfully!';
            $_POST = [];
            $action = 'list';
        } catch (Exception $e) {
            $conn->rollBack();
            error_log('Create Prescription Error: ' . $e->getMessage());
            $error_message = 'Failed to create prescription. Please try again.';
        }
    } else {
        $error_message = implode('<br>', $errors);
    }
}

// ========== UPDATE PRESCRIPTION FUNCTION ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_prescription'])) {
    $prescription_id = (int)($_POST['prescription_id'] ?? 0);
    $prescription_date = $_POST['prescription_date'] ?? date('Y-m-d');
    $validity_days = (int)($_POST['validity_days'] ?? 30);
    $special_instructions = trim($_POST['special_instructions'] ?? '');
    $status = $_POST['status'] ?? 'issued';
    $refills_allowed = (int)($_POST['refills_allowed'] ?? 0);
    
    $errors = [];
    
    if ($prescription_id <= 0) $errors[] = 'Invalid prescription';
    if (empty($prescription_date)) $errors[] = 'Prescription date is required';
    
    if (empty($errors)) {
        try {
            $conn->beginTransaction();
            
            // Calculate validity end date
            $validity_end_date = date('Y-m-d', strtotime("+{$validity_days} days", strtotime($prescription_date)));
            
            $update_query = "UPDATE prescriptions SET prescription_date = :prescription_date, 
                            validity_end_date = :validity_end_date,
                            special_instructions = :special_instructions, status = :status, 
                            refills_allowed = :refills_allowed, updated_at = NOW()
                            WHERE prescription_id = :prescription_id";
            $update_stmt = $conn->prepare($update_query);
            $update_stmt->bindParam(':prescription_id', $prescription_id);
            $update_stmt->bindParam(':prescription_date', $prescription_date);
            $update_stmt->bindParam(':validity_end_date', $validity_end_date);
            $update_stmt->bindParam(':special_instructions', $special_instructions);
            $update_stmt->bindParam(':status', $status);
            $update_stmt->bindParam(':refills_allowed', $refills_allowed);
            $update_stmt->execute();
            
            $conn->commit();
            $success_message = 'Prescription updated successfully!';
            $action = 'list';
        } catch (Exception $e) {
            $conn->rollBack();
            error_log('Update Prescription Error: ' . $e->getMessage());
            $error_message = 'Failed to update prescription. Please try again.';
        }
    } else {
        $error_message = implode('<br>', $errors);
    }
}

// ========== DELETE PRESCRIPTION FUNCTION ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_prescription'])) {
    $prescription_id = (int)($_POST['prescription_id'] ?? 0);
    
    if ($prescription_id > 0) {
        try {
            $delete_query = "DELETE FROM prescriptions WHERE prescription_id = :prescription_id";
            $delete_stmt = $conn->prepare($delete_query);
            $delete_stmt->bindParam(':prescription_id', $prescription_id);
            $delete_stmt->execute();
            
            $success_message = 'Prescription deleted successfully!';
            $action = 'list';
        } catch (Exception $e) {
            error_log('Delete Prescription Error: ' . $e->getMessage());
            $error_message = 'Failed to delete prescription. Please try again.';
        }
    }
}

// ========== GET ALL PRESCRIPTIONS ==========
$prescriptions = [];
try {
    $query = "SELECT pr.prescription_id, pr.consultation_id, pr.prescription_date, pr.status, pr.issued_date, pr.validity_end_date,
                     c.consultation_date,
                     u.first_name as patient_fname, u.last_name as patient_lname, u.email as patient_email,
                     du.first_name as doctor_fname, du.last_name as doctor_lname, d.specialization,
                     COUNT(pi.item_id) as total_medications,
                     GROUP_CONCAT(pi.medication_name SEPARATOR ', ') as medications
              FROM prescriptions pr
              LEFT JOIN consultations c ON pr.consultation_id = c.consultation_id
              LEFT JOIN students_patients sp ON pr.student_patient_id = sp.student_patient_id
              LEFT JOIN users u ON sp.user_id = u.user_id
              LEFT JOIN doctors d ON pr.doctor_id = d.doctor_id
              LEFT JOIN users du ON d.user_id = du.user_id
              LEFT JOIN prescription_items pi ON pr.prescription_id = pi.prescription_id
              WHERE 1=1";
    
    // Filter by status
    if ($status_filter !== 'all') {
        $query .= " AND pr.status = :status";
    }
    
    $query .= " GROUP BY pr.prescription_id ORDER BY pr.issued_date DESC";
    
    $stmt = $conn->prepare($query);
    
    if ($status_filter !== 'all') {
        $stmt->bindParam(':status', $status_filter);
    }
    
    $stmt->execute();
    $prescriptions = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Get Prescriptions Error: ' . $e->getMessage());
}

// ========== GET EDIT PRESCRIPTION DATA ==========
if ($action === 'edit' && isset($_GET['prescription_id'])) {
    $edit_rx_id = (int)$_GET['prescription_id'];
    try {
        $edit_query = "SELECT pr.prescription_id, pr.consultation_id, pr.prescription_date, pr.issued_date, 
                              pr.validity_end_date, pr.special_instructions, pr.status, pr.refills_allowed, pr.refills_remaining,
                              c.consultation_date, u.first_name as patient_fname, u.last_name as patient_lname,
                              du.first_name as doctor_fname, du.last_name as doctor_lname
                       FROM prescriptions pr
                       LEFT JOIN consultations c ON pr.consultation_id = c.consultation_id
                       LEFT JOIN students_patients sp ON pr.student_patient_id = sp.student_patient_id
                       LEFT JOIN users u ON sp.user_id = u.user_id
                       LEFT JOIN doctors d ON pr.doctor_id = d.doctor_id
                       LEFT JOIN users du ON d.user_id = du.user_id
                       WHERE pr.prescription_id = :prescription_id";
        $edit_stmt = $conn->prepare($edit_query);
        $edit_stmt->bindParam(':prescription_id', $edit_rx_id);
        $edit_stmt->execute();
        $edit_prescription = $edit_stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log('Get Edit Prescription Error: ' . $e->getMessage());
    }
}

// ========== GET PRESCRIPTION DETAILS (VIEW MODE) ==========
if ($action === 'view' && isset($_GET['prescription_id'])) {
    $view_rx_id = (int)$_GET['prescription_id'];
    try {
        $detail_query = "SELECT pr.prescription_id, pr.consultation_id, pr.prescription_date, pr.issued_date, pr.validity_end_date,
                                pr.special_instructions, pr.status, pr.refills_allowed, pr.refills_remaining,
                                c.consultation_date, c.chief_complaint, c.preliminary_diagnosis,
                                sp.student_patient_id, u.first_name as patient_fname, u.last_name as patient_lname, 
                                u.email as patient_email,
                                sp.blood_group, sp.date_of_birth, sp.gender, sp.allergies,
                                d.doctor_id, du.first_name as doctor_fname, du.last_name as doctor_lname, 
                                d.specialization
                         FROM prescriptions pr
                         LEFT JOIN consultations c ON pr.consultation_id = c.consultation_id
                         LEFT JOIN students_patients sp ON pr.student_patient_id = sp.student_patient_id
                         LEFT JOIN users u ON sp.user_id = u.user_id
                         LEFT JOIN doctors d ON pr.doctor_id = d.doctor_id
                         LEFT JOIN users du ON d.user_id = du.user_id
                         WHERE pr.prescription_id = :prescription_id";
        $detail_stmt = $conn->prepare($detail_query);
        $detail_stmt->bindParam(':prescription_id', $view_rx_id);
        $detail_stmt->execute();
        $prescription_details = $detail_stmt->fetch(PDO::FETCH_ASSOC);
        
        // Get associated prescription items
        if ($prescription_details) {
            $items_query = "SELECT item_id, medication_name, dose, unit, frequency, duration, route, quantity_dispensed, is_refillable, notes
                           FROM prescription_items
                           WHERE prescription_id = :prescription_id
                           ORDER BY item_id";
            $items_stmt = $conn->prepare($items_query);
            $items_stmt->bindParam(':prescription_id', $view_rx_id);
            $items_stmt->execute();
            $prescription_details['items'] = $items_stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Exception $e) {
        error_log('Get Prescription Details Error: ' . $e->getMessage());
    }
}

// ========== GET ALL CONSULTATIONS ==========
$consultations = [];
try {
    $consult_query = "SELECT c.consultation_id, c.consultation_date, c.chief_complaint,
                             u.first_name as patient_fname, u.last_name as patient_lname,
                             du.first_name as doctor_fname, du.last_name as doctor_lname
                      FROM consultations c
                      LEFT JOIN students_patients sp ON c.student_patient_id = sp.student_patient_id
                      LEFT JOIN users u ON sp.user_id = u.user_id
                      LEFT JOIN doctors d ON c.doctor_id = d.doctor_id
                      LEFT JOIN users du ON d.user_id = du.user_id
                      ORDER BY c.consultation_date DESC
                      LIMIT 100";
    $consult_stmt = $conn->prepare($consult_query);
    $consult_stmt->execute();
    $consultations = $consult_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Get Consultations Error: ' . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="<?php echo WEB_ROOT; ?>/public/assets/css/sidebar.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> | Manage Prescriptions</title>
    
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
            background-color: var(--bg-primary);
            color: var(--text-dark);
            overflow-x: hidden;
        }

        body {
            background-image: none;
            letter-spacing: 0.2px;
            background: linear-gradient(135deg, #f0f5f7 0%, #e8ecf1 100%);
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
            background: linear-gradient(180deg, #f0f5f7 0%, #e8ecf1 100%);
        }

        .dashboard-wrapper.sidebar-expanded .main-content {
            margin-left: 280px;
        }

        .page-header {
            text-align: left;
            margin-bottom: 40px;
            padding: 40px 40px;
            margin-right: 0;
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.08) 0%, rgba(31, 108, 117, 0.04) 100%);
            border-radius: 16px;
            border: 1px solid var(--border-color);
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0, 172, 177, 0.1);
            animation: fadeInUp 0.6s ease-out;
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -10%;
            width: 300px;
            height: 300px;
            background: radial-gradient(circle, rgba(0, 172, 177, 0.15) 0%, transparent 70%);
            border-radius: 50%;
            pointer-events: none;
            animation: pulse 3s ease-in-out infinite;
        }

        .page-header h1 {
            font-size: 2.2rem;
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

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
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
            box-shadow: 0 0 0 3px rgba(0, 172, 177, 0.1);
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
            box-shadow: 0 0 0 3px rgba(0, 172, 177, 0.1);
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
            box-shadow: 0 4px 12px rgba(0, 172, 177, 0.2);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 172, 177, 0.3);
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
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.06) 0%, rgba(31, 108, 117, 0.03) 100%);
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

        th:nth-child(1) { width: 13%; }
        th:nth-child(2) { width: 12%; }
        th:nth-child(3) { width: 15%; }
        th:nth-child(4) { width: 13%; }
        th:nth-child(5) { width: 10%; }
        th:nth-child(6) { width: 10%; }
        th:nth-child(7) { width: 10%; }
        th:nth-child(8) { width: 12%; }

        th:last-child { text-align: center; }

        tbody tr {
            border-bottom: 1px solid var(--border-color);
            transition: all 0.2s ease;
        }

        tbody tr:hover {
            background: rgba(0, 172, 177, 0.03);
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

        .rx-patient-cell {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .rx-patient-name {
            font-weight: 600;
            color: var(--text-dark);
        }

        .rx-patient-meta {
            font-size: 12px;
            color: var(--text-gray);
        }

        .medicine-badge {
            display: inline-block;
            padding: 4px 10px;
            background: rgba(0, 172, 177, 0.1);
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            color: var(--primary-teal);
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        .rx-status {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            text-transform: capitalize;
            letter-spacing: 0.3px;
        }

        .rx-status.active {
            background: rgba(0, 172, 177, 0.1);
            color: #00ACB1;
        }

        .rx-status.inactive {
            background: rgba(107, 114, 128, 0.1);
            color: #6b7280;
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

        .prescription-box {
            background: rgba(0, 172, 177, 0.05);
            border: 1px solid rgba(0, 172, 177, 0.2);
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 16px;
        }

        .prescription-label {
            font-size: 11px;
            font-weight: 700;
            color: var(--text-gray);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }

        .prescription-value {
            font-size: 16px;
            font-weight: 700;
            color: var(--primary-teal);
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

            th:nth-child(4),
            th:nth-child(5),
            td:nth-child(4),
            td:nth-child(5) {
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
                        <h1>Manage Prescriptions</h1>
                        <p>Track and manage all clinic prescriptions and medications</p>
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

                <!-- VIEW PRESCRIPTION DETAILS -->
                <?php if ($action === 'view' && $prescription_details): ?>
                    <div style="display: flex; gap: 10px; margin-bottom: 24px;">
                        <a href="?action=list" class="btn btn-secondary btn-small">← Back to List</a>
                        <button class="btn btn-primary btn-small" onclick="window.print()">🖨️ Print</button>
                    </div>

                    <div class="detail-container">
                        <div class="detail-header">
                            <div class="detail-info">
                                <h3>Prescription Details</h3>
                                <p><?php echo date('F d, Y \a\t g:i A', strtotime($prescription_details['created_at'])); ?></p>
                            </div>
                            <div>
                                <span class="rx-status <?php echo $prescription_details['status']; ?>">
                                    <?php echo ucfirst($prescription_details['status']); ?>
                                </span>
                            </div>
                        </div>

                        <div class="detail-grid">
                            <div class="detail-item">
                                <label>Patient Name</label>
                                <p><?php echo htmlspecialchars($prescription_details['patient_fname'] . ' ' . $prescription_details['patient_lname']); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Email</label>
                                <p><?php echo htmlspecialchars($prescription_details['patient_email']); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Phone</label>
                                <p><?php echo htmlspecialchars($prescription_details['patient_phone']); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Blood Type</label>
                                <p><?php echo htmlspecialchars($prescription_details['blood_type']); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Gender</label>
                                <p><?php echo ucfirst($prescription_details['gender']); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Allergies</label>
                                <p><?php echo htmlspecialchars($prescription_details['allergies'] ?? 'None'); ?></p>
                            </div>
                        </div>

                        <div style="border-top: 1px solid var(--border-color); padding-top: 24px; margin-bottom: 24px;">
                            <h4 style="margin-bottom: 16px; font-size: 14px; font-weight: 700; color: var(--light-text);">Doctor Information</h4>
                            <div class="detail-grid">
                                <div class="detail-item">
                                    <label>Doctor Name</label>
                                    <p><?php echo htmlspecialchars($prescription_details['doctor_fname'] . ' ' . $prescription_details['doctor_lname']); ?></p>
                                </div>
                                <div class="detail-item">
                                    <label>Specialization</label>
                                    <p><?php echo htmlspecialchars($prescription_details['specialization']); ?></p>
                                </div>
                                <div class="detail-item">
                                    <label>License Number</label>
                                    <p><?php echo htmlspecialchars($prescription_details['license_number']); ?></p>
                                </div>
                            </div>
                        </div>

                        <div style="border-top: 1px solid var(--border-color); padding-top: 24px; margin-bottom: 24px;">
                            <h4 style="margin-bottom: 16px; font-size: 14px; font-weight: 700; color: var(--light-text);">Consultation Information</h4>
                            <div class="detail-grid">
                                <div class="detail-item">
                                    <label>Consultation Date</label>
                                    <p><?php echo date('F d, Y \a\t g:i A', strtotime($prescription_details['consultation_date'])); ?></p>
                                </div>
                                <div class="detail-item" style="grid-column: span 2;">
                                    <label>Diagnosis</label>
                                    <p><?php echo htmlspecialchars($prescription_details['diagnosis']); ?></p>
                                </div>
                            </div>
                            <div style="margin-top: 16px;">
                                <label style="font-size: 12px; font-weight: 600; color: var(--muted-text); text-transform: uppercase; letter-spacing: 0.5px;">Symptoms</label>
                                <p style="font-size: 14px; color: var(--light-text); margin-top: 6px;"><?php echo htmlspecialchars($prescription_details['symptoms']); ?></p>
                            </div>
                        </div>

                        <div style="border-top: 1px solid var(--border-color); padding-top: 24px; margin-bottom: 24px;">
                            <h4 style="margin-bottom: 16px; font-size: 14px; font-weight: 700; color: var(--light-text);">Medication Details</h4>
                            <div class="prescription-box">
                                <div class="prescription-label">Medicine Name</div>
                                <div class="prescription-value"><?php echo htmlspecialchars($prescription_details['medicine_name']); ?></div>
                            </div>

                            <div class="detail-grid">
                                <div class="detail-item">
                                    <label>Dosage</label>
                                    <p><?php echo htmlspecialchars($prescription_details['dosage']); ?></p>
                                </div>
                                <div class="detail-item">
                                    <label>Frequency</label>
                                    <p><?php echo htmlspecialchars($prescription_details['frequency']); ?></p>
                                </div>
                                <div class="detail-item">
                                    <label>Duration</label>
                                    <p><?php echo htmlspecialchars($prescription_details['duration']); ?></p>
                                </div>
                            </div>

                            <?php if ($prescription_details['special_instructions']): ?>
                                <div style="margin-top: 16px;">
                                    <label style="font-size: 12px; font-weight: 600; color: var(--muted-text); text-transform: uppercase; letter-spacing: 0.5px;">Special Instructions</label>
                                    <p style="font-size: 14px; color: var(--light-text); margin-top: 6px; background: rgba(255, 255, 255, 0.02); padding: 12px; border-radius: 6px;"><?php echo htmlspecialchars($prescription_details['special_instructions']); ?></p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div style="display: flex; gap: 10px;">
                            <a href="?action=edit&prescription_id=<?php echo $prescription_details['prescription_id']; ?>" class="btn btn-primary btn-small">Edit</a>
                            <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this prescription?');">
                                <input type="hidden" name="prescription_id" value="<?php echo $prescription_details['prescription_id']; ?>">
                                <button type="submit" name="delete_prescription" class="btn btn-danger btn-small">Delete</button>
                            </form>
                        </div>
                    </div>

                <?php elseif ($action === 'edit' && $edit_prescription): ?>
                    <!-- EDIT PRESCRIPTION FORM -->
                    <div style="display: flex; gap: 10px; margin-bottom: 24px;">
                        <a href="?action=list" class="btn btn-secondary btn-small">← Back to List</a>
                    </div>

                    <div class="detail-container">
                        <h3 style="margin-bottom: 24px;">Edit Prescription</h3>
                        <form method="POST">
                            <input type="hidden" name="prescription_id" value="<?php echo $edit_prescription['prescription_id']; ?>">

                            <div class="form-group">
                                <label>Consultation Reference</label>
                                <input type="text" disabled value="<?php echo htmlspecialchars($edit_prescription['patient_fname'] . ' ' . $edit_prescription['patient_lname'] . ' - ' . $edit_prescription['doctor_fname'] . ' ' . $edit_prescription['doctor_lname']); ?>" style="color: var(--muted-text);">
                                <small>Cannot change consultation after creation</small>
                            </div>

                            <div class="form-group">
                                <label>Medicine Name *</label>
                                <input type="text" name="medicine_name" value="<?php echo htmlspecialchars($edit_prescription['medicine_name']); ?>" required>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Dosage *</label>
                                    <input type="text" name="dosage" value="<?php echo htmlspecialchars($edit_prescription['dosage']); ?>" placeholder="e.g., 500mg" required>
                                </div>
                                <div class="form-group">
                                    <label>Frequency *</label>
                                    <input type="text" name="frequency" value="<?php echo htmlspecialchars($edit_prescription['frequency']); ?>" placeholder="e.g., 3x daily" required>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Duration *</label>
                                    <input type="text" name="duration" value="<?php echo htmlspecialchars($edit_prescription['duration']); ?>" placeholder="e.g., 7 days" required>
                                </div>
                                <div class="form-group">
                                    <label>Status</label>
                                    <select name="status">
                                        <option value="active" <?php echo $edit_prescription['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                                        <option value="inactive" <?php echo $edit_prescription['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                    </select>
                                </div>
                            </div>

                            <div class="form-group">
                                <label>Special Instructions</label>
                                <textarea name="special_instructions" placeholder="e.g., Take with food, avoid alcohol" rows="3"><?php echo htmlspecialchars($edit_prescription['special_instructions'] ?? ''); ?></textarea>
                            </div>

                            <div class="form-actions">
                                <a href="?action=list" class="btn btn-secondary">Cancel</a>
                                <button type="submit" name="update_prescription" class="btn btn-primary">Update Prescription</button>
                            </div>
                        </form>
                    </div>

                <?php else: ?>
                    <!-- LIST ALL PRESCRIPTIONS -->
                    <!-- Toolbar -->
                    <div class="toolbar">
                        <div class="search-box">
                            <span class="search-icon">🔍</span>
                            <input type="text" id="searchInput" placeholder="Search by medicine, patient, or doctor...">
                        </div>
                        <div class="toolbar-filters">
                            <select class="filter-select" onchange="window.location.href = '?status=' + this.value;">
                                <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Status</option>
                                <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                        </div>
                        <div class="action-buttons">
                            <button class="btn btn-primary" onclick="openCreateModal()">+ New Prescription</button>
                        </div>
                    </div>

                    <!-- Prescriptions Table -->
                    <?php if (count($prescriptions) > 0): ?>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Patient</th>
                                        <th>Doctor</th>
                                        <th>Medications</th>
                                        <th>Issued Date</th>
                                        <th>Valid Until</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($prescriptions as $rx): ?>
                                        <tr>
                                            <td>
                                                <div class="rx-patient-cell">
                                                    <span class="rx-patient-name"><?php echo htmlspecialchars($rx['patient_fname'] . ' ' . $rx['patient_lname']); ?></span>
                                                    <span class="rx-patient-meta"><?php echo htmlspecialchars($rx['patient_email']); ?></span>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="rx-patient-cell">
                                                    <span class="rx-patient-name"><?php echo htmlspecialchars($rx['doctor_fname'] . ' ' . $rx['doctor_lname']); ?></span>
                                                    <span class="rx-patient-meta"><?php echo htmlspecialchars($rx['specialization']); ?></span>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="rx-patient-cell">
                                                    <span class="medicine-badge"><?php echo htmlspecialchars($rx['total_medications'] ?? 0); ?> item(s)</span>
                                                    <span class="rx-patient-meta"><?php echo htmlspecialchars(substr($rx['medications'] ?? 'None', 0, 60)); ?><?php echo strlen($rx['medications'] ?? '') > 60 ? '...' : ''; ?></span>
                                                </div>
                                            </td>
                                            <td><?php echo isset($rx['issued_date']) ? date('M d, Y', strtotime($rx['issued_date'])) : 'N/A'; ?></td>
                                            <td><?php echo isset($rx['validity_end_date']) ? date('M d, Y', strtotime($rx['validity_end_date'])) : 'N/A'; ?></td>
                                            <td><span class="rx-status <?php echo $rx['status']; ?>"><?php echo ucfirst($rx['status']); ?></span></td>
                                            <td>
                                                <div class="table-actions">
                                                    <a href="?action=view&prescription_id=<?php echo $rx['prescription_id']; ?>" class="btn btn-secondary btn-small">View</a>
                                                    <a href="?action=edit&prescription_id=<?php echo $rx['prescription_id']; ?>" class="btn btn-secondary btn-small">Edit</a>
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
                                <div class="empty-state-icon">💊</div>
                                <div class="empty-state-text">No prescriptions found. Click "New Prescription" to create one.</div>
                            </div>
                        </div>
                    <?php endif; ?>

                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- CREATE PRESCRIPTION MODAL -->
    <div id="prescriptionModal" class="modal-overlay">
        <div class="form-container" style="position: relative;">
            <button type="button" class="modal-close-btn" onclick="closeModal()">✕</button>
            
            <div class="form-header">
                <h2>Create New Prescription</h2>
                <p>Add a new medication prescription for a patient consultation</p>
            </div>

            <form method="POST">
                <div class="form-group">
                    <label>Consultation *</label>
                    <select name="consultation_id" required>
                        <option value="">Select Consultation</option>
                        <?php foreach ($consultations as $consult): ?>
                            <option value="<?php echo $consult['consultation_id']; ?>">
                                <?php echo htmlspecialchars($consult['patient_fname'] . ' ' . $consult['patient_lname'] . ' - ' . 
                                                           $consult['doctor_fname'] . ' ' . $consult['doctor_lname'] . ' (' . 
                                                           date('M d, Y', strtotime($consult['consultation_date'])) . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small>Select the consultation this prescription is for</small>
                </div>

                <div class="form-group">
                    <label>Prescription Date *</label>
                    <input type="date" name="prescription_date" value="<?php echo date('Y-m-d'); ?>" required>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Valid For (Days) *</label>
                        <input type="number" name="validity_days" value="30" min="1" max="365" required>
                    </div>
                    <div class="form-group">
                        <label>Status *</label>
                        <select name="status" required>
                            <option value="issued">Issued</option>
                            <option value="filled">Filled</option>
                            <option value="partially_filled">Partially Filled</option>
                            <option value="expired">Expired</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label>Refills Allowed</label>
                    <input type="number" name="refills_allowed" value="0" min="0" max="10">
                </div>

                <div class="form-group">
                    <label>Special Instructions</label>
                    <textarea name="special_instructions" placeholder="e.g., Take with food, Complete full course, Contact if no improvement in 48 hours" rows="3"></textarea>
                </div>

                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                    <button type="submit" name="create_prescription" class="btn btn-primary">Create Prescription</button>
                </div>
            </form>
        </div>
    </div>

    <script src="<?php echo ASSETS_URL; ?>/js/jquery-3.6.0.min.js"></script>
    
    <script>
        function openCreateModal() {
            document.getElementById('prescriptionModal').classList.add('show');
        }

        function closeModal() {
            document.getElementById('prescriptionModal').classList.remove('show');
        }

        // Close modal when clicking outside
        document.getElementById('prescriptionModal').addEventListener('click', function(e) {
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

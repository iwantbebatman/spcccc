<?php
/**
 * Admin Consultations Management Page (REFACTORED)
 * 
 * Features:
 * ✅ 1. View All Consultations (System-wide)
 *    - View all consultation records
 *    - Filter by doctor
 *    - Filter by date range
 *    - Filter by diagnosis
 *    - Filter by student/patient
 *    - Purpose: Monitoring, Reporting, Compliance, Audit
 * 
 * ✅ 2. Review Consultation Details (Read-Only for Admin)
 *    - Open consultation record (view only)
 *    - See: Patient info, Doctor info, Diagnosis, Symptoms, Vital signs, Clinical notes, Linked prescriptions
 *    - Cannot edit diagnosis (read-only mode)
 * 
 * ✅ 3. Audit Trail Monitoring
 *    - Show who created consultation
 *    - Timestamp (created_at, updated_at)
 *    - Track if edited (by doctor)
 * 
 * ✅ 4. Generate Reports (Separate page: reports.php)
 *    - Daily consultation report
 *    - Monthly summary
 *    - Doctor performance summary
 *    - Most common illnesses
 *    - Consultation count per department
 *    - Export: PDF, CSV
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
$doctor_filter = $_GET['doctor'] ?? 'all';
$date_filter = $_GET['date'] ?? '';
$diagnosis_filter = $_GET['diagnosis'] ?? '';
$patient_filter = $_GET['patient'] ?? '';
$success_message = '';
$error_message = '';
$edit_consultation = null;
$consultation_details = null;

// ========== REMOVED: CREATE CONSULTATION (Admin cannot create) ==========
// Admin role views only - creation handled by doctors through their interface

// ========== REMOVED: UPDATE CONSULTATION (Admin cannot edit) ==========
// Admin role reviews only - editing handled by doctors through their interface

// ========== REMOVED: DELETE CONSULTATION (Admin cannot delete) ==========
// Admin role reviews only - deletion handled by system with appropriate permissions

// ========== GET ALL CONSULTATIONS (WITH FILTERS) ==========
$consultations = [];
try {
    $query = "SELECT c.consultation_id, c.student_patient_id as patient_id, c.doctor_id, c.consultation_date, 
                     c.preliminary_diagnosis as diagnosis, c.chief_complaint as symptoms, 
                     c.vital_signs_temperature as temperature, c.vital_signs_bp as blood_pressure, c.created_at, c.updated_at,
                     u.first_name as patient_fname, u.last_name as patient_lname, u.email as patient_email,
                     sp.blood_group as blood_type, du.first_name as doctor_fname, du.last_name as doctor_lname, 
                     d.specialization, COUNT(pr.prescription_id) as total_prescriptions,
                     creator.first_name as created_by_fname, creator.last_name as created_by_lname
              FROM consultations c
              LEFT JOIN students_patients sp ON c.student_patient_id = sp.student_patient_id
              LEFT JOIN users u ON sp.user_id = u.user_id
              LEFT JOIN doctors d ON c.doctor_id = d.doctor_id
              LEFT JOIN users du ON d.user_id = du.user_id
              LEFT JOIN prescriptions pr ON c.consultation_id = pr.consultation_id
              LEFT JOIN consultations_audit ca ON c.consultation_id = ca.consultation_id AND ca.action = 'created'
              LEFT JOIN users creator ON ca.created_by = creator.user_id
              WHERE 1=1";
    
    // Filter by doctor
    if ($doctor_filter !== 'all') {
        $query .= " AND c.doctor_id = :doctor_id";
    }
    
    // Filter by date
    if (!empty($date_filter)) {
        $query .= " AND DATE(c.consultation_date) = :date_filter";
    }
    
    // Filter by diagnosis (keyword search)
    if (!empty($diagnosis_filter)) {
        $query .= " AND c.preliminary_diagnosis LIKE :diagnosis_filter";
    }
    
    // Filter by patient
    if (!empty($patient_filter)) {
        $query .= " AND c.student_patient_id = :patient_id";
    }
    
    $query .= " GROUP BY c.consultation_id ORDER BY c.consultation_date DESC";
    
    $stmt = $conn->prepare($query);
    
    if ($doctor_filter !== 'all') {
        $stmt->bindParam(':doctor_id', $doctor_filter);
    }
    if (!empty($date_filter)) {
        $stmt->bindParam(':date_filter', $date_filter);
    }
    if (!empty($diagnosis_filter)) {
        $diagnosis_search = '%' . $diagnosis_filter . '%';
        $stmt->bindParam(':diagnosis_filter', $diagnosis_search);
    }
    if (!empty($patient_filter)) {
        $stmt->bindParam(':patient_id', $patient_filter);
    }
    
    $stmt->execute();
    $consultations = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Get Consultations Error: ' . $e->getMessage());
}

// ========== REMOVED: GET EDIT CONSULTATION DATA (Admin cannot edit) ==========
// Admin can only view consultation records, not edit them

// ========== GET CONSULTATION DETAILS (READ-ONLY) WITH AUDIT TRAIL ==========
if ($action === 'view' && isset($_GET['consultation_id'])) {
    $view_consult_id = (int)$_GET['consultation_id'];
    try {
        $detail_query = "SELECT c.consultation_id, c.student_patient_id as patient_id, c.doctor_id, c.consultation_date, 
                                c.preliminary_diagnosis as diagnosis, c.chief_complaint as symptoms, c.physical_examination as clinical_findings, c.vital_signs_temperature as temperature, 
                                c.vital_signs_bp as blood_pressure, c.vital_signs_heart_rate as heart_rate, c.consultation_notes as notes, c.created_at, c.updated_at,
                                u.first_name as patient_fname, u.last_name as patient_lname, 
                                u.email as patient_email,
                                sp.blood_group as blood_type, sp.date_of_birth, sp.gender, sp.allergies,
                                d.first_name as doctor_fname, d.last_name as doctor_lname, 
                                d.specialization, du.license_number
                         FROM consultations c
                         LEFT JOIN students_patients sp ON c.student_patient_id = sp.student_patient_id
                         LEFT JOIN users u ON sp.user_id = u.user_id
                         LEFT JOIN doctors d ON c.doctor_id = d.doctor_id
                         LEFT JOIN users du ON d.user_id = du.user_id
                         WHERE c.consultation_id = :consultation_id";
        $detail_stmt = $conn->prepare($detail_query);
        $detail_stmt->bindParam(':consultation_id', $view_consult_id);
        $detail_stmt->execute();
        $consultation_details = $detail_stmt->fetch(PDO::FETCH_ASSOC);
        
        // Get associated prescriptions
        if ($consultation_details) {
            $rx_query = "SELECT prescription_id, medicine_name, dosage, frequency, duration, 
                               special_instructions, created_at
                        FROM prescriptions WHERE consultation_id = :consultation_id
                        ORDER BY created_at DESC";
            $rx_stmt = $conn->prepare($rx_query);
            $rx_stmt->bindParam(':consultation_id', $view_consult_id);
            $rx_stmt->execute();
            $consultation_details['prescriptions'] = $rx_stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get audit trail information
            $audit_query = "SELECT ca.audit_id, ca.action, ca.action_timestamp, ca.created_by, ca.notes,
                                   au.first_name, au.last_name
                            FROM consultations_audit ca
                            LEFT JOIN users au ON ca.created_by = au.user_id
                            WHERE ca.consultation_id = :consultation_id
                            ORDER BY ca.action_timestamp DESC";
            $audit_stmt = $conn->prepare($audit_query);
            $audit_stmt->bindParam(':consultation_id', $view_consult_id);
            $audit_stmt->execute();
            $consultation_details['audit_trail'] = $audit_stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Exception $e) {
        error_log('Get Consultation Details Error: ' . $e->getMessage());
    }
}

// ========== GET ALL PATIENTS FOR FILTER DROPDOWN ==========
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

// ========== GET ALL DOCTORS FOR FILTER DROPDOWN ==========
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

// ========== GET UNIQUE DIAGNOSES FOR FILTER DROPDOWN ==========
$diagnoses = [];
try {
    $diagnosis_query = "SELECT DISTINCT LOWER(TRIM(preliminary_diagnosis)) as diagnosis
                        FROM consultations
                        WHERE preliminary_diagnosis IS NOT NULL AND preliminary_diagnosis != ''
                        ORDER BY preliminary_diagnosis
                        LIMIT 50";
    $diagnosis_stmt = $conn->prepare($diagnosis_query);
    $diagnosis_stmt->execute();
    $diagnoses = $diagnosis_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Get Diagnoses Error: ' . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="<?php echo WEB_ROOT; ?>/public/assets/css/sidebar.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> | Consultations</title>
    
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
                opacity: 0;
                transform: translateY(-10px);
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
            font-weight: 500;
        }

        .filter-select:hover {
            border-color: var(--primary-teal);
            background: var(--white);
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
            font-weight: 500;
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

        th:nth-child(1) { width: 14%; }
        th:nth-child(2) { width: 14%; }
        th:nth-child(3) { width: 16%; }
        th:nth-child(4) { width: 18%; }
        th:nth-child(5) { width: 10%; }
        th:nth-child(6) { width: 10%; }
        th:nth-child(7) { width: 12%; }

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

        .consult-patient-cell {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .consult-patient-name {
            font-weight: 600;
            color: var(--text-dark);
        }

        .consult-patient-meta {
            font-size: 12px;
            color: var(--text-gray);
        }

        .consult-diagnosis {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 6px;
            color: #0891b2;
            background: rgba(6, 182, 212, 0.08);
            font-weight: 500;
            font-size: 12px;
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
            max-width: 700px;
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
            padding: 10px 12px;
            background: var(--bg-primary);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            color: var(--text-dark);
            font-size: 13px;
            font-family: inherit;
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
            margin-top: 4px;
            font-size: 12px;
            color: var(--text-gray);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        .form-actions {
            display: flex;
            gap: 12px;
            margin-top: 28px;
            justify-content: flex-end;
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
            color: var(--text-gray);
            font-size: 24px;
            cursor: pointer;
            transition: color 0.2s;
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 6px;
        }

        .modal-close-btn:hover {
            background: var(--bg-primary);
            color: var(--text-dark);
        }

        /* Detail View Styles */
        .detail-container {
            background: var(--white);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 30px;
            margin-bottom: 24px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        .detail-header {
            display: flex;
            justify-content: space-between;
            align-items: start;
            margin-bottom: 28px;
            padding-bottom: 24px;
            border-bottom: 1px solid var(--border-color);
        }

        .detail-info h3 {
            font-size: 18px;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 6px;
        }

        .detail-info p {
            color: var(--text-gray);
            font-size: 13px;
        }

        .detail-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 28px;
            margin-bottom: 28px;
        }

        .detail-item label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: var(--text-gray);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
        }

        .detail-item p {
            font-size: 14px;
            color: var(--text-dark);
            word-break: break-word;
            font-weight: 500;
        }

        .vital-signs {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            padding: 20px;
            background: linear-gradient(135deg, rgba(6, 182, 212, 0.05) 0%, rgba(20, 184, 166, 0.05) 100%);
            border-radius: 8px;
            margin-bottom: 28px;
            border: 1px solid rgba(6, 182, 212, 0.1);
        }

        .vital-item {
            text-align: center;
            padding: 8px;
        }

        .vital-label {
            font-size: 12px;
            color: var(--text-gray);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 600;
        }

        .vital-value {
            font-size: 18px;
            font-weight: 700;
            color: var(--primary-teal);
            margin-top: 6px;
        }

        .clinical-section {
            margin-bottom: 28px;
            padding-bottom: 28px;
            border-bottom: 1px solid var(--border-color);
        }

        .clinical-section h4 {
            font-size: 13px;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .clinical-text {
            font-size: 13px;
            line-height: 1.6;
            color: var(--text-dark);
            background: var(--bg-primary);
            padding: 12px;
            border-radius: 8px;
        }

        .records-section {
            margin-top: 28px;
        }

        .records-section h4 {
            font-size: 13px;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 16px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .empty-state {
            text-align: center;
            padding: 40px 32px;
            color: var(--text-gray);
        }

        .empty-state-icon {
            font-size: 48px;
            margin-bottom: 12px;
            opacity: 0.5;
        }

        .empty-state-text {
            font-size: 14px;
        }

        @media (max-width: 1024px) {
            .detail-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .vital-signs {
                grid-template-columns: 1fr;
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
                padding: 24px 20px;
                margin-bottom: 24px;
            }

            .page-header h1 {
                font-size: 1.5rem;
            }

            .container-dashboard {
                padding: 0 16px;
            }

            .search-box {
                min-width: auto;
                width: 100%;
                margin-bottom: 12px;
            }

            th:nth-child(4),
            td:nth-child(4) {
                display: none;
            }

            .form-row {
                grid-template-columns: 1fr;
            }

            .detail-grid {
                grid-template-columns: 1fr;
                gap: 20px;
            }

            .vital-signs {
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
                        <h1>Consultations</h1>
                        <p>Track and manage all patient consultations and medical records</p>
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

                <!-- VIEW CONSULTATION DETAILS -->
                <?php if ($action === 'view' && $consultation_details): ?>
                    <div style="display: flex; gap: 10px; margin-bottom: 24px;">
                        <a href="?action=list" class="btn btn-secondary btn-small">← Back to List</a>
                    </div>

                    <div class="detail-container">
                        <div class="detail-header">
                            <div class="detail-info">
                                <h3>Consultation Record</h3>
                                <p><?php echo date('F d, Y \a\t g:i A', strtotime($consultation_details['consultation_date'])); ?></p>
                            </div>
                        </div>

                        <div class="detail-grid">
                            <div class="detail-item">
                                <label>Patient Name</label>
                                <p><?php echo htmlspecialchars($consultation_details['patient_fname'] . ' ' . $consultation_details['patient_lname']); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Email</label>
                                <p><?php echo htmlspecialchars($consultation_details['patient_email']); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Phone</label>
                                <p><?php echo htmlspecialchars($consultation_details['patient_phone']); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Blood Type</label>
                                <p><?php echo htmlspecialchars($consultation_details['blood_type']); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Gender</label>
                                <p><?php echo ucfirst($consultation_details['gender']); ?></p>
                            </div>
                            <div class="detail-item">
                                <label>Age</label>
                                <p><?php echo date_diff(date_create($consultation_details['date_of_birth']), date_create('today'))->y; ?> years</p>
                            </div>
                        </div>

                        <div style="border-top: 1px solid var(--border-color); padding-top: 24px; margin-bottom: 24px;">
                            <h4 style="margin-bottom: 16px; font-size: 14px; font-weight: 700; color: var(--light-text);">Doctor Information</h4>
                            <div class="detail-grid">
                                <div class="detail-item">
                                    <label>Doctor Name</label>
                                    <p><?php echo htmlspecialchars($consultation_details['doctor_fname'] . ' ' . $consultation_details['doctor_lname']); ?></p>
                                </div>
                                <div class="detail-item">
                                    <label>Specialization</label>
                                    <p><?php echo htmlspecialchars($consultation_details['specialization']); ?></p>
                                </div>
                                <div class="detail-item">
                                    <label>License Number</label>
                                    <p><?php echo htmlspecialchars($consultation_details['license_number']); ?></p>
                                </div>
                            </div>
                        </div>

                        <?php if ($consultation_details['temperature'] || $consultation_details['blood_pressure'] || $consultation_details['heart_rate']): ?>
                            <div>
                                <h4 style="margin-bottom: 16px; font-size: 14px; font-weight: 700; color: var(--light-text);">Vital Signs</h4>
                                <div class="vital-signs">
                                    <?php if ($consultation_details['temperature']): ?>
                                        <div class="vital-item">
                                            <div class="vital-label">Temperature</div>
                                            <div class="vital-value"><?php echo htmlspecialchars($consultation_details['temperature']); ?>°C</div>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($consultation_details['blood_pressure']): ?>
                                        <div class="vital-item">
                                            <div class="vital-label">Blood Pressure</div>
                                            <div class="vital-value"><?php echo htmlspecialchars($consultation_details['blood_pressure']); ?></div>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($consultation_details['heart_rate']): ?>
                                        <div class="vital-item">
                                            <div class="vital-label">Heart Rate</div>
                                            <div class="vital-value"><?php echo htmlspecialchars($consultation_details['heart_rate']); ?> BPM</div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="clinical-section">
                            <h4>Diagnosis</h4>
                            <div class="clinical-text"><?php echo htmlspecialchars($consultation_details['diagnosis']); ?></div>
                        </div>

                        <div class="clinical-section">
                            <h4>Symptoms</h4>
                            <div class="clinical-text"><?php echo htmlspecialchars($consultation_details['symptoms']); ?></div>
                        </div>

                        <div class="clinical-section">
                            <h4>Clinical Findings</h4>
                            <div class="clinical-text"><?php echo htmlspecialchars($consultation_details['clinical_findings'] ?? 'None recorded'); ?></div>
                        </div>

                        <?php if ($consultation_details['notes']): ?>
                            <div class="clinical-section">
                                <h4>Additional Notes</h4>
                                <div class="clinical-text"><?php echo htmlspecialchars($consultation_details['notes']); ?></div>
                            </div>
                        <?php endif; ?>

                        <div style="display: flex; gap: 10px; margin-top: 24px;">
                            <a href="?action=list" class="btn btn-secondary btn-small">← Back to List</a>
                        </div>
                    </div>

                    <!-- AUDIT TRAIL SECTION -->
                    <?php if (!empty($consultation_details['audit_trail'])): ?>
                        <div class="detail-container">
                            <h4 style="margin-bottom: 16px;">Audit Trail</h4>
                            <div style="overflow-x: auto;">
                                <table style="width: 100%; font-size: 13px;">
                                    <thead>
                                        <tr style="background: linear-gradient(135deg, rgba(0, 172, 177, 0.06) 0%, rgba(31, 108, 117, 0.03) 100%);">
                                            <th style="padding: 12px; text-align: left; font-weight: 600; border-bottom: 1px solid var(--border-color);">Action</th>
                                            <th style="padding: 12px; text-align: left; font-weight: 600; border-bottom: 1px solid var(--border-color);">User</th>
                                            <th style="padding: 12px; text-align: left; font-weight: 600; border-bottom: 1px solid var(--border-color);">Timestamp</th>
                                            <th style="padding: 12px; text-align: left; font-weight: 600; border-bottom: 1px solid var(--border-color);">Notes</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($consultation_details['audit_trail'] as $audit): ?>
                                        <tr style="border-bottom: 1px solid var(--border-color);">
                                            <td style="padding: 12px;">
                                                <span style="display: inline-block; padding: 4px 8px; border-radius: 4px; background: 
                                                    <?php echo $audit['action'] === 'created' ? 'rgba(16, 185, 129, 0.08)' : 'rgba(59, 130, 246, 0.08)'; ?>;
                                                    color: <?php echo $audit['action'] === 'created' ? '#10b981' : '#3b82f6'; ?>;
                                                    font-weight: 600;">
                                                    <?php echo ucfirst($audit['action']); ?>
                                                </span>
                                            </td>
                                            <td style="padding: 12px;"><?php echo htmlspecialchars($audit['first_name'] . ' ' . $audit['last_name']); ?></td>
                                            <td style="padding: 12px;"><?php echo date('M d, Y H:i A', strtotime($audit['action_timestamp'])); ?></td>
                                            <td style="padding: 12px;"><?php echo htmlspecialchars($audit['notes'] ?? '-'); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Prescriptions -->
                    <?php if (!empty($consultation_details['prescriptions'])): ?>
                        <div class="detail-container">
                            <div class="records-section">
                                <h4>Associated Prescriptions</h4>
                                <div class="table-container">
                                    <table>
                                        <thead>
                                            <tr>
                                                <th>Medicine</th>
                                                <th>Dosage</th>
                                                <th>Frequency</th>
                                                <th>Duration</th>
                                                <th>Special Instructions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($consultation_details['prescriptions'] as $rx): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($rx['medicine_name']); ?></td>
                                                    <td><?php echo htmlspecialchars($rx['dosage']); ?></td>
                                                    <td><?php echo htmlspecialchars($rx['frequency']); ?></td>
                                                    <td><?php echo htmlspecialchars($rx['duration']); ?></td>
                                                    <td><?php echo htmlspecialchars($rx['special_instructions'] ?? 'None'); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                <!-- EDIT ACTION REMOVED: Admin cannot edit consultations -->


                <?php else: ?>
                    <!-- LIST ALL CONSULTATIONS -->
                    <!-- Minimalist Filter Section -->
                    <div style="background: var(--white); border: 1px solid var(--border-color); border-radius: 12px; padding: 20px 24px; margin-bottom: 28px; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);">
                        <!-- Search Bar -->
                        <div style="margin-bottom: 16px;">
                            <div class="search-box">
                                <span class="search-icon">🔍</span>
                                <input type="text" id="searchInput" placeholder="Search patient or diagnosis...">
                            </div>
                        </div>

                        <!-- Filter Controls -->
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px;">
                            <select class="filter-select" id="docFilter" onchange="updateFilters();">
                                <option value="all" <?php echo $doctor_filter === 'all' ? 'selected' : ''; ?>>👨‍⚕️ All Doctors</option>
                                <?php foreach ($doctors as $doctor): ?>
                                    <option value="<?php echo $doctor['doctor_id']; ?>" <?php echo $doctor_filter === (string)$doctor['doctor_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <select class="filter-select" id="patientFilter" onchange="updateFilters();">
                                <option value="">👤 All Patients</option>
                                <?php foreach ($patients as $patient): ?>
                                    <option value="<?php echo $patient['patient_id']; ?>" <?php echo $patient_filter === (string)$patient['patient_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <select class="filter-select" id="diagnosisFilter" onchange="updateFilters();">
                                <option value="">🏥 All Diagnoses</option>
                                <?php foreach ($diagnoses as $diagnosis): ?>
                                    <option value="<?php echo htmlspecialchars($diagnosis['diagnosis']); ?>" <?php echo $diagnosis_filter === $diagnosis['diagnosis'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars(ucfirst(substr($diagnosis['diagnosis'], 0, 30))); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <input type="date" class="filter-select" id="dateFilter" value="<?php echo $date_filter; ?>" onchange="updateFilters();" style="font-size: 13px;">
                        </div>

                        <!-- Action Buttons -->
                        <div style="display: flex; gap: 12px; margin-top: 16px; flex-wrap: wrap;">
                            <a href="reports.php" class="btn btn-primary">📊 Reports</a>
                            <button class="btn btn-secondary" onclick="clearFilters()">↻ Reset</button>
                        </div>
                    </div>

                    <!-- Consultations Table -->
                    <?php if (count($consultations) > 0): ?>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Patient</th>
                                        <th>Doctor</th>
                                        <th>Date</th>
                                        <th>Diagnosis</th>
                                        <th>Prescriptions</th>
                                        <th>Created</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($consultations as $consult): ?>
                                        <tr>
                                            <td>
                                                <div class="consult-patient-cell">
                                                    <span class="consult-patient-name"><?php echo htmlspecialchars($consult['patient_fname'] . ' ' . $consult['patient_lname']); ?></span>
                                                    <span class="consult-patient-meta"><?php echo htmlspecialchars($consult['patient_email']); ?></span>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="consult-patient-cell">
                                                    <span class="consult-patient-name"><?php echo htmlspecialchars($consult['doctor_fname'] . ' ' . $consult['doctor_lname']); ?></span>
                                                    <span class="consult-patient-meta"><?php echo htmlspecialchars($consult['specialization']); ?></span>
                                                </div>
                                            </td>
                                            <td><?php echo date('M d, Y', strtotime($consult['consultation_date'])); ?></td>
                                            <td><span class="consult-diagnosis"><?php echo htmlspecialchars(substr($consult['diagnosis'], 0, 20) . '...'); ?></span></td>
                                            <td><strong><?php echo $consult['total_prescriptions']; ?></strong></td>
                                            <td><?php echo date('M d, Y', strtotime($consult['created_at'])); ?></td>
                                            <td>
                                                <div class="table-actions">
                                                    <a href="?action=view&consultation_id=<?php echo $consult['consultation_id']; ?>" class="btn btn-secondary btn-small">View Details</a>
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
                                <div class="empty-state-icon">📋</div>
                                <div class="empty-state-text">No consultations found. Try adjusting your filters.</div>
                            </div>
                        </div>
                    <?php endif; ?>

                <?php endif; ?>
            </div>
        </main>
    </div>

    <script src="<?php echo ASSETS_URL; ?>/js/jquery-3.6.0.min.js"></script>
    
    <script>
        // Update filters and redirect to filtered URL
        function updateFilters() {
            const doctor = document.getElementById('docFilter').value;
            const patient = document.getElementById('patientFilter').value;
            const date = document.getElementById('dateFilter').value;
            const diagnosis = document.getElementById('diagnosisFilter').value;
            
            let url = '?action=list';
            if (doctor !== 'all') url += '&doctor=' + doctor;
            if (patient) url += '&patient=' + patient;
            if (date) url += '&date=' + date;
            if (diagnosis) url += '&diagnosis=' + encodeURIComponent(diagnosis);
            
            window.location.href = url;
        }

        // Clear all filters
        function clearFilters() {
            window.location.href = '?action=list';
        }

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

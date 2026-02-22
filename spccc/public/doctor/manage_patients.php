<?php
/**
 * Doctor - Manage Patients Page
 * 
 * Purpose: Read-only patient list assigned to this doctor
 * Features: View medical history, allergies, past consultations. No deletion or core data editing.
 * 
 * Workflow:
 * 1. Display list of doctor's patients (from appointments/consultations)
 * 2. Show patient basic info: name, ID, date of birth, contact
 * 3. Show patient's medical summary: blood group, allergies, chronic conditions
 * 4. Display consultation count and last consultation date
 * 5. Allow search/filter by patient name or ID
 * 6. Click to view detailed medical history and past consultations
 * 
 * Security: Doctor can only see their own patients
 */

require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_DOCTOR);

$page_title = 'Manage Patients';
$user_id = $_SESSION['user_id'];

// Get doctor ID
$doctor_id = null;
try {
    $conn = getDBConnection();
    $doctor_query = "SELECT doctor_id FROM doctors WHERE user_id = :user_id";
    $doctor_stmt = $conn->prepare($doctor_query);
    $doctor_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
    $doctor_stmt->execute();
    $doctor_result = $doctor_stmt->fetch(PDO::FETCH_ASSOC);
    $doctor_id = $doctor_result['doctor_id'] ?? null;
} catch (Exception $e) {
    error_log('Doctor ID Error: ' . $e->getMessage());
}

// Get search query if provided
$search_query = '';
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search_query = trim($_GET['search']);
}

// Get patients for this doctor
$patients = [];
try {
    $query = "SELECT DISTINCT
                sp.student_patient_id,
                u.user_id,
                u.username,
                u.first_name,
                u.last_name,
                u.phone_number,
                sp.date_of_birth,
                sp.blood_group,
                sp.gender,
                sp.allergies,
                sp.chronic_conditions,
                sp.status,
                MAX(c.consultation_date) as last_consultation_date,
                COUNT(DISTINCT c.consultation_id) as total_consultations,
                COUNT(DISTINCT p.prescription_id) as total_prescriptions
              FROM students_patients sp
              INNER JOIN users u ON sp.user_id = u.user_id
              LEFT JOIN consultations c ON c.doctor_id = :doctor_id AND c.student_patient_id = sp.student_patient_id
              LEFT JOIN appointments a ON a.doctor_id = :doctor_id AND a.student_patient_id = sp.student_patient_id
              LEFT JOIN prescriptions p ON c.consultation_id = p.consultation_id
              WHERE sp.status = 'active' 
              AND (c.doctor_id = :doctor_id OR a.doctor_id = :doctor_id)";
    
    if (!empty($search_query)) {
        $query .= " AND (u.first_name LIKE :search OR u.last_name LIKE :search OR u.username LIKE :search)";
    }
    
    $query .= " GROUP BY sp.student_patient_id
               ORDER BY last_consultation_date DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
    
    if (!empty($search_query)) {
        $search_param = "%{$search_query}%";
        $stmt->bindParam(':search', $search_param, PDO::PARAM_STR);
    }
    
    $stmt->execute();
    $patients = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Patients Query Error: ' . $e->getMessage());
}

$success_message = '';
$error_message = '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="<?php echo WEB_ROOT; ?>/public/assets/css/sidebar.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> | Manage Patients</title>
    
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');

        :root {
            --primary-teal: #00ACB1;
            --teal-dark: #013047;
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
            background: linear-gradient(135deg, #f0f5f7 0%, #e8ecf1 100%);
            letter-spacing: 0.2px;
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

        .page-header {
            text-align: left;
            margin-bottom: 40px;
            padding: 40px 40px;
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

        .page-header p {
            color: var(--text-gray);
            font-size: 14px;
            font-weight: 400;
            position: relative;
            z-index: 1;
        }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.1); }
        }

        @keyframes slideIn {
            from { opacity: 0; transform: translateX(-10px); }
            to { opacity: 1; transform: translateX(0); }
        }

        .container-dashboard {
            max-width: 1320px;
            margin: 0 auto;
            padding: 0 24px;
        }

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

        .table-container {
            background: var(--white);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            overflow: visible;
            margin-bottom: 30px;
            box-shadow: 0 4px 12px rgba(0, 172, 177, 0.08);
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

        th:nth-child(1) { width: 18%; }
        th:nth-child(2) { width: 12%; }
        th:nth-child(3) { width: 12%; }
        th:nth-child(4) { width: 12%; }
        th:nth-child(5) { width: 10%; }
        th:nth-child(6) { width: 12%; }
        th:nth-child(7) { width: 10%; }
        th:nth-child(8) { width: 10%; }
        th:nth-child(9) { width: 8%; }

        th:last-child {
            text-align: center;
        }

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

        .patient-name-cell {
            font-weight: 600;
            color: var(--text-dark);
        }

        .patient-id-cell {
            font-size: 12px;
            color: var(--text-light);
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
            background: rgba(239, 68, 68, 0.1);
            color: #dc2626;
        }

        .badge {
            display: inline-block;
            padding: 4px 10px;
            background: rgba(0, 172, 177, 0.1);
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            color: var(--primary-teal);
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        .badge.blood {
            background: rgba(239, 68, 68, 0.1);
            color: #dc2626;
        }

        .badge.consultations {
            background: rgba(59, 130, 246, 0.1);
            color: #3b82f6;
        }

        .badge.prescriptions {
            background: rgba(16, 185, 129, 0.1);
            color: #10b981;
        }

        .btn {
            padding: 10px 18px;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }

        .btn-action {
            padding: 8px 12px;
            font-size: 11px;
            gap: 4px;
        }

        .table-actions {
            display: flex;
            gap: 6px;
            justify-content: center;
            flex-wrap: wrap;
            position: relative;
        }

        .btn-action-dropdown {
            position: relative;
        }

        .btn-action-dropdown {
            position: relative;
            display: inline-block;
        }

        .btn-action-menu {
            background: var(--white);
            border: 1px solid var(--border-color);
            color: var(--text-gray);
            padding: 8px 10px;
            border-radius: 6px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
        }

        .btn-action-menu:hover {
            border-color: var(--primary-teal);
            color: var(--primary-teal);
            background: rgba(0, 172, 177, 0.05);
        }

        .dropdown-content {
            display: none;
            position: absolute;
            right: -10px;
            background: var(--white);
            min-width: 180px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            box-shadow: 0 10px 32px rgba(0, 0, 0, 0.15);
            z-index: 9999;
            top: 100%;
            margin-top: 8px;
            overflow: hidden;
        }

        .dropdown-content.show {
            display: block;
            animation: dropdownSlide 0.2s ease;
        }

        @keyframes dropdownSlide {
            from {
                opacity: 0;
                transform: translateY(-8px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .dropdown-item {
            color: var(--text-dark);
            padding: 12px 16px;
            text-decoration: none;
            display: block;
            cursor: pointer;
            border: none;
            background: none;
            width: 100%;
            text-align: left;
            font-size: 13px;
            font-weight: 500;
            transition: all 0.2s ease;
        }

        .dropdown-item:hover {
            background: rgba(0, 172, 177, 0.08);
            color: var(--primary-teal);
            padding-left: 20px;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-light);
            font-size: 14px;
        }

        .empty-state-icon {
            font-size: 3rem;
            margin-bottom: 16px;
            opacity: 0.5;
        }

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
        }

        .modal-overlay.show {
            display: flex;
        }

        .modal-content {
            background: var(--white);
            border-radius: 14px;
            padding: 32px;
            max-width: 550px;
            width: 90%;
            max-height: 88vh;
            overflow-y: auto;
            box-shadow: 0 12px 48px rgba(0, 172, 177, 0.15);
            animation: slideUp 0.3s ease;
        }

        @keyframes slideUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .modal-header-custom {
            margin-bottom: 20px;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }

        .modal-header-custom h2 {
            font-size: 18px;
            font-weight: 700;
            background: var(--gradient-1);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin: 0;
        }

        .modal-header-custom p {
            color: var(--text-gray);
            font-size: 13px;
            margin: 4px 0 0 0;
        }

        .modal-close {
            background: none;
            border: none;
            color: var(--text-light);
            font-size: 22px;
            cursor: pointer;
            padding: 0;
            width: 28px;
            height: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: color 0.2s ease;
        }

        .modal-close:hover {
            color: var(--text-dark);
        }

        .tab-container {
            display: flex;
            gap: 8px;
            margin-bottom: 20px;
            border-bottom: 1px solid var(--border-color);
            padding-bottom: 12px;
        }

        .tab-button {
            background: none;
            border: none;
            padding: 8px 16px;
            color: var(--text-gray);
            font-weight: 600;
            font-size: 13px;
            cursor: pointer;
            transition: all 0.2s ease;
            border-bottom: 2px solid transparent;
        }

        .tab-button.active {
            color: var(--primary-teal);
            border-bottom-color: var(--primary-teal);
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        .detail-item {
            margin-bottom: 16px;
        }

        .detail-item label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            color: var(--text-gray);
            text-transform: uppercase;
            margin-bottom: 4px;
        }

        .detail-item p {
            margin: 0;
            color: var(--text-dark);
            font-weight: 500;
        }

        .detail-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin-bottom: 16px;
        }

        .consultation-item {
            padding: 12px;
            background: rgba(0, 172, 177, 0.04);
            border-left: 3px solid var(--primary-teal);
            border-radius: 6px;
            margin-bottom: 12px;
        }

        .consultation-date {
            font-size: 12px;
            color: var(--primary-teal);
            font-weight: 600;
            margin-bottom: 4px;
        }

        .consultation-reason {
            font-size: 13px;
            color: var(--text-dark);
            font-weight: 500;
            margin-bottom: 4px;
        }

        .consultation-notes {
            font-size: 12px;
            color: var(--text-gray);
        }

        .form-group-modal {
            margin-bottom: 16px;
        }

        .form-group-modal label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 6px;
            text-transform: uppercase;
        }

        .form-group-modal input,
        .form-group-modal textarea,
        .form-group-modal select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-family: 'Inter', sans-serif;
            font-size: 13px;
            color: var(--text-dark);
            transition: all 0.2s ease;
        }

        .form-group-modal input:focus,
        .form-group-modal textarea:focus,
        .form-group-modal select:focus {
            outline: none;
            border-color: var(--primary-teal);
            box-shadow: 0 0 0 3px rgba(0, 172, 177, 0.1);
        }

        .form-group-modal input::placeholder,
        .form-group-modal textarea::placeholder {
            color: var(--text-light);
        }

        .form-group-modal textarea {
            resize: vertical;
            min-height: 80px;
        }

        .modal-actions {
            display: flex;
            gap: 12px;
            margin-top: 20px;
            padding-top: 16px;
            border-top: 1px solid var(--border-color);
        }

        .modal-actions button {
            flex: 1;
            padding: 10px;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            font-size: 13px;
            transition: all 0.2s ease;
        }

        .btn-save {
            background: var(--primary-teal);
            color: white;
        }

        .btn-save:hover {
            background: #008B8E;
            transform: translateY(-2px);
        }

        .btn-cancel {
            background: var(--border-color);
            color: var(--text-dark);
        }

        .btn-cancel:hover {
            background: #C0D3D5;
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding-top: 20px;
            }

            .page-header {
                padding: 30px 20px;
                margin-bottom: 30px;
            }

            .page-header h1 {
                font-size: 1.8rem;
            }

            .container-dashboard {
                padding: 0 16px;
            }

            .toolbar {
                flex-direction: column;
                align-items: stretch;
            }

            .search-box {
                width: 100%;
                min-width: auto;
            }

            th:nth-child(6),
            th:nth-child(7),
            th:nth-child(8) {
                display: none;
            }

            td:nth-child(6),
            td:nth-child(7),
            td:nth-child(8) {
                display: none;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper doctor-layout">
        <?php require_once INCLUDES_PATH . '/doctor_sidebar.php'; ?>

        <main class="main-content">
            <div class="container-dashboard">
                <!-- Page Header -->
                <div class="page-header">
                    <h1>👥 Manage Patients</h1>
                    <p>View and manage all your patients</p>
                </div>

                <?php if (!empty($success_message)): ?>
                    <div class="alert alert-success">
                        ✓ <?php echo htmlspecialchars($success_message); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-error">
                        ✕ <?php echo htmlspecialchars($error_message); ?>
                    </div>
                <?php endif; ?>

                <!-- Toolbar with Search -->
                <div class="toolbar">
                    <div class="search-box">
                        <span class="search-icon">🔍</span>
                        <form method="GET" id="searchForm" style="display: contents;">
                            <input type="text" name="search" placeholder="Search by patient name or ID..." 
                                   value="<?php echo htmlspecialchars($search_query); ?>" 
                                   onchange="document.getElementById('searchForm').submit()">
                        </form>
                    </div>
                </div>

                <!-- Patients Table -->
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Patient Name</th>
                                <th>Student ID</th>
                                <th>DOB / Age</th>
                                <th>Contact</th>
                                <th>Blood Group</th>
                                <th>Last Consultation</th>
                                <th>Consultations</th>
                                <th>Prescriptions</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($patients)): ?>
                                <?php foreach ($patients as $patient): 
                                    $date_of_birth = new DateTime($patient['date_of_birth']);
                                    $today = new DateTime();
                                    $age = $today->diff($date_of_birth)->y;
                                    
                                    $last_consultation = $patient['last_consultation_date'] ? 
                                        date('M d, Y', strtotime($patient['last_consultation_date'])) : 'No consultation';
                                ?>
                                    <tr>
                                        <td>
                                            <div class="patient-name-cell">
                                                <?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?>
                                            </div>
                                            <div class="patient-id-cell">
                                                @<?php echo htmlspecialchars($patient['username']); ?>
                                            </div>
                                        </td>
                                        <td><?php echo htmlspecialchars($patient['student_patient_id']); ?></td>
                                        <td>
                                            <div style="font-size: 12px; color: var(--text-gray);">
                                                <?php echo $age; ?> years<br>
                                                <small><?php echo htmlspecialchars($patient['date_of_birth']); ?></small>
                                            </div>
                                        </td>
                                        <td><?php echo htmlspecialchars($patient['phone_number'] ?? 'N/A'); ?></td>
                                        <td>
                                            <?php if (!empty($patient['blood_group'])): ?>
                                                <span class="badge blood"><?php echo htmlspecialchars($patient['blood_group']); ?></span>
                                            <?php else: ?>
                                                <span style="color: var(--text-light);">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo $last_consultation; ?></td>
                                        <td>
                                            <span class="badge consultations"><?php echo $patient['total_consultations']; ?></span>
                                        </td>
                                        <td>
                                            <span class="badge prescriptions"><?php echo $patient['total_prescriptions']; ?></span>
                                        </td>
                                        <td>
                                            <div class="table-actions">
                                                <div class="btn-action-dropdown">
                                                    <button type="button" class="btn-action-menu" onclick="toggleDropdown(event)">⋮</button>
                                                    <div class="dropdown-content">
                                                        <button class="dropdown-item" onclick="loadPatientDetails(<?php echo $patient['student_patient_id']; ?>, '<?php echo htmlspecialchars(addslashes($patient['first_name'] . ' ' . $patient['last_name'])); ?>')">View Profile</button>
                                                        <button class="dropdown-item" onclick="viewPatientConsultations(<?php echo $patient['student_patient_id']; ?>)">View Past Consultations</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9">
                                        <div class="empty-state">
                                            <div class="empty-state-icon">👥</div>
                                            <p>No patients found</p>
                                            <p style="margin-top: 8px; font-size: 12px;">Patients will appear here after their first consultation.</p>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <!-- Patient Details Modal -->
    <div id="patientModal" class="modal-overlay">
        <div class="modal-content" style="position: relative;">
            <div class="modal-header-custom">
                <div>
                    <h2>Patient Details</h2>
                    <p id="patientNameHeader">Medical Information</p>
                </div>
                <button type="button" class="modal-close" onclick="closePatientModal()">✕</button>
            </div>
            
            <div class="tab-container">
                <button class="tab-button active" onclick="switchTab('overview')">Overview</button>
                <button class="tab-button" onclick="switchTab('medical')">Medical</button>
                <button class="tab-button" onclick="switchTab('consultations')">Consultations</button>
            </div>

            <div id="overview-tab" class="tab-content active">
                <div id="patientDetailsContent" style="text-align: center;">
                    <div style="color: var(--primary-teal); font-size: 24px;">⏳</div>
                    <p style="color: var(--text-light); font-size: 13px; margin-top: 8px;">Loading patient details...</p>
                </div>
            </div>

            <div id="medical-tab" class="tab-content">
                <div id="medicalDetailsContent" style="text-align: center;">
                    <div style="color: var(--primary-teal); font-size: 24px;">⏳</div>
                </div>
            </div>

            <div id="consultations-tab" class="tab-content">
                <div id="consultationsContent" style="text-align: center;">
                    <div style="color: var(--primary-teal); font-size: 24px;">⏳</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Consultation Modal -->
    <div id="consultationModal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header-custom">
                <div>
                    <h2>Add Consultation</h2>
                    <p id="consultationPatientName">New Consultation Record</p>
                </div>
                <button type="button" class="modal-close" onclick="closeConsultationModal()">✕</button>
            </div>

            <form method="POST" id="consultationForm" onsubmit="submitConsultation(event)">
                <input type="hidden" name="patient_id" id="consultationPatientId" value="">
                
                <div class="form-group-modal">
                    <label>Consultation Date *</label>
                    <input type="date" name="consultation_date" required>
                </div>

                <div class="form-group-modal">
                    <label>Consultation Time *</label>
                    <input type="time" name="consultation_time" required>
                </div>

                <div class="form-group-modal">
                    <label>Visit Type *</label>
                    <select name="visit_type" required>
                        <option value="">Select Type</option>
                        <option value="follow-up">Follow-up</option>
                        <option value="general">General Checkup</option>
                        <option value="emergency">Emergency</option>
                        <option value="routine">Routine</option>
                    </select>
                </div>

                <div class="form-group-modal">
                    <label>Symptoms / Chief Complaint *</label>
                    <textarea name="symptoms" placeholder="Enter patient symptoms or chief complaint" required></textarea>
                </div>

                <div class="form-group-modal">
                    <label>Diagnosis / Assessment *</label>
                    <textarea name="diagnosis" placeholder="Enter your diagnosis and clinical assessment" required></textarea>
                </div>

                <div class="form-group-modal">
                    <label>Treatment Plan</label>
                    <textarea name="treatment_plan" placeholder="Describe the treatment plan and recommendations"></textarea>
                </div>

                <div class="form-group-modal">
                    <label>Follow-up Instructions</label>
                    <textarea name="follow_up" placeholder="Any follow-up instructions or notes"></textarea>
                </div>

                <div class="modal-actions">
                    <button type="button" class="btn-cancel" onclick="closeConsultationModal()">Cancel</button>
                    <button type="submit" class="btn-save">Save Consultation</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        let currentPatientId = null;

        function toggleDropdown(event) {
            event.preventDefault();
            event.stopPropagation();
            
            const button = event.currentTarget;
            const dropdown = button.nextElementSibling;
            
            // Close all other dropdowns
            document.querySelectorAll('.dropdown-content.show').forEach(el => {
                if (el !== dropdown) {
                    el.classList.remove('show');
                }
            });
            
            // Toggle current
            dropdown.classList.toggle('show');
        }

        // Close dropdowns when clicking outside
        document.addEventListener('click', function(e) {
            if (!e.target.closest('.btn-action-dropdown')) {
                document.querySelectorAll('.dropdown-content').forEach(el => {
                    el.classList.remove('show');
                });
            }
        });

        // Stop propagation when clicking dropdown items
        document.addEventListener('click', function(e) {
            if (e.target.closest('.dropdown-item')) {
                e.stopPropagation();
            }
        });

        function loadPatientDetails(patientId, patientName) {
            closeAllDropdowns();
            currentPatientId = patientId;
            const modal = document.getElementById('patientModal');
            const content = document.getElementById('patientDetailsContent');
            
            document.getElementById('patientNameHeader').textContent = patientName;
            modal.classList.add('show');
            
            const url = '<?php echo WEB_ROOT; ?>/public/doctor/get_patient_details.php?patient_id=' + patientId;
            
            fetch(url)
                .then(response => response.text())
                .then(html => {
                    content.innerHTML = html;
                })
                .catch(error => {
                    console.error('Error:', error);
                    content.innerHTML = '<div style="padding: 20px; text-align: center; color: #dc2626;">❌ Error loading patient details</div>';
                });

            // Load medical details
            loadMedicalDetails(patientId);
            // Load consultations
            loadConsultationHistory(patientId);
        }

        function loadMedicalDetails(patientId) {
            const url = '<?php echo WEB_ROOT; ?>/public/doctor/get_patient_details.php?patient_id=' + patientId + '&section=medical';
            
            fetch(url)
                .then(response => response.text())
                .then(html => {
                    document.getElementById('medicalDetailsContent').innerHTML = html;
                })
                .catch(error => {
                    document.getElementById('medicalDetailsContent').innerHTML = '<div style="color: #dc2626;">Error loading medical details</div>';
                });
        }

        function loadConsultationHistory(patientId) {
            const url = '<?php echo WEB_ROOT; ?>/public/doctor/get_patient_details.php?patient_id=' + patientId + '&section=consultations';
            
            fetch(url)
                .then(response => response.text())
                .then(html => {
                    document.getElementById('consultationsContent').innerHTML = html;
                })
                .catch(error => {
                    document.getElementById('consultationsContent').innerHTML = '<div style="color: #dc2626;">Error loading consultations</div>';
                });
        }

        function switchTab(tabName) {
            // Hide all tabs
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            document.querySelectorAll('.tab-button').forEach(btn => {
                btn.classList.remove('active');
            });
            
            // Show selected tab
            document.getElementById(tabName + '-tab').classList.add('active');
            event.target.classList.add('active');
        }

        function closePatientModal() {
            document.getElementById('patientModal').classList.remove('show');
        }

        function viewPatientConsultations(patientId) {
            closeAllDropdowns();
            loadPatientDetails(patientId);
            setTimeout(() => {
                document.querySelectorAll('.tab-button')[2].click();
            }, 500);
        }

        function openAddConsultationModal(patientId, patientName) {
            closeAllDropdowns();
            document.getElementById('consultationPatientId').value = patientId;
            document.getElementById('consultationPatientName').textContent = 'For: ' + patientName;
            document.getElementById('consultationForm').reset();
            document.getElementById('consultation_date').valueAsDate = new Date();
            document.getElementById('consultationModal').classList.add('show');
        }

        function closeAllDropdowns() {
            document.querySelectorAll('.dropdown-content.show').forEach(el => {
                el.classList.remove('show');
            });
        }

        function closeConsultationModal() {
            document.getElementById('consultationModal').classList.remove('show');
        }

        function submitConsultation(event) {
            event.preventDefault();
            const formData = new FormData(document.getElementById('consultationForm'));
            
            fetch('<?php echo WEB_ROOT; ?>/public/doctor/save_consultation.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('✓ Consultation saved successfully!');
                    closeConsultationModal();
                    if (currentPatientId) {
                        loadConsultationHistory(currentPatientId);
                    }
                } else {
                    alert('✕ Error: ' + (data.message || 'Failed to save consultation'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('✕ Error saving consultation');
            });
        }

        document.getElementById('patientModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closePatientModal();
            }
        });

        document.getElementById('consultationModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeConsultationModal();
            }
        });

        document.addEventListener('DOMContentLoaded', function() {
            const currentPath = window.location.pathname;
            const currentPage = currentPath.split('/').pop() || 'manage_patients.php';
            const currentUrl = window.location.href;

            document.querySelectorAll('.menu-item').forEach(item => {
                item.classList.remove('active');
            });

            document.querySelectorAll('.menu-item').forEach(item => {
                const href = item.getAttribute('href');
                if (href) {
                    if (currentUrl.includes(href.split('?')[0])) {
                        if (href.includes('?')) {
                            if (currentUrl.includes(href)) {
                                item.classList.add('active');
                            }
                        } else {
                            const itemPage = href.split('/').pop().split('?')[0];
                            if (itemPage === currentPage || (currentPage === '' && itemPage === 'dashboard.php')) {
                                item.classList.add('active');
                            }
                        }
                    }
                }
            });
        });
    </script>
</body>
</html>

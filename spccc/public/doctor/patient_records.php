<?php
/**
 * Doctor - Patient Records Page
 * 
 * Purpose: View and manage patient medical records
 * Features: Medical history, diagnoses, treatments, test results
 * 
 * Security: Doctor can only view records for their assigned patients
 */

require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_DOCTOR);

$page_title = 'Patient Records';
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

// Get patient records for this doctor
$records = [];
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
                sp.allergies,
                sp.chronic_conditions,
                sp.status,
                COUNT(DISTINCT c.consultation_id) as total_consultations,
                COUNT(DISTINCT p.prescription_id) as total_prescriptions
              FROM consultations c
              INNER JOIN doctors d ON c.doctor_id = d.doctor_id
              INNER JOIN students_patients sp ON c.student_patient_id = sp.student_patient_id
              INNER JOIN users u ON sp.user_id = u.user_id
              LEFT JOIN prescriptions p ON c.consultation_id = p.consultation_id
              WHERE d.doctor_id = :doctor_id";
    
    if (!empty($search_query)) {
        $query .= " AND (u.first_name LIKE :search OR u.last_name LIKE :search OR sp.allergies LIKE :search OR sp.chronic_conditions LIKE :search)";
    }
    
    $query .= " GROUP BY sp.student_patient_id
               ORDER BY u.first_name, u.last_name";
    
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
    
    if (!empty($search_query)) {
        $search_param = "%{$search_query}%";
        $stmt->bindParam(':search', $search_param, PDO::PARAM_STR);
    }
    
    $stmt->execute();
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Records Query Error: ' . $e->getMessage());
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
    <title><?php echo APP_NAME; ?> | Patient Records</title>
    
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
            overflow: auto;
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
        th:nth-child(2) { width: 14%; }
        th:nth-child(3) { width: 14%; }
        th:nth-child(4) { width: 14%; }
        th:nth-child(5) { width: 12%; }
        th:nth-child(6) { width: 12%; }
        th:nth-child(7) { width: 8%; }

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

        .record-name-cell {
            font-weight: 600;
            color: var(--text-dark);
        }

        .record-id-cell {
            font-size: 12px;
            color: var(--text-light);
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

        .badge.allergy {
            background: rgba(245, 158, 11, 0.1);
            color: #d97706;
        }

        .badge.condition {
            background: rgba(139, 92, 246, 0.1);
            color: #8b5cf6;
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

        .btn-view {
            background: rgba(0, 172, 177, 0.1);
            color: var(--primary-teal);
            border: 1px solid var(--primary-teal);
        }

        .btn-view:hover {
            background: var(--primary-teal);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 172, 177, 0.2);
        }

        .table-actions {
            display: flex;
            gap: 6px;
            justify-content: center;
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

            th:nth-child(4),
            th:nth-child(5),
            th:nth-child(6) {
                display: none;
            }

            td:nth-child(4),
            td:nth-child(5),
            td:nth-child(6) {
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
                    <h1>📋 Patient Records</h1>
                    <p>Access and manage patient medical records</p>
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
                            <input type="text" name="search" placeholder="Search by patient name, allergies, or conditions..." 
                                   value="<?php echo htmlspecialchars($search_query); ?>" 
                                   onchange="document.getElementById('searchForm').submit()">
                        </form>
                    </div>
                </div>

                <!-- Records Table -->
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Patient Name</th>
                                <th>Blood Group</th>
                                <th>Allergies</th>
                                <th>Chronic Conditions</th>
                                <th>Consultations</th>
                                <th>Prescriptions</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($records)): ?>
                                <?php foreach ($records as $record): ?>
                                    <tr>
                                        <td>
                                            <div class="record-name-cell">
                                                <?php echo htmlspecialchars($record['first_name'] . ' ' . $record['last_name']); ?>
                                            </div>
                                            <div class="record-id-cell">
                                                @<?php echo htmlspecialchars($record['username']); ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if (!empty($record['blood_group'])): ?>
                                                <span class="badge blood"><?php echo htmlspecialchars($record['blood_group']); ?></span>
                                            <?php else: ?>
                                                <span style="color: var(--text-light);">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($record['allergies'])): ?>
                                                <span class="badge allergy">⚠️ Present</span>
                                            <?php else: ?>
                                                <span style="color: var(--text-light);">None</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($record['chronic_conditions'])): ?>
                                                <span class="badge condition">📋 Present</span>
                                            <?php else: ?>
                                                <span style="color: var(--text-light);">None</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge"><?php echo $record['total_consultations']; ?></span>
                                        </td>
                                        <td>
                                            <span class="badge"><?php echo $record['total_prescriptions']; ?></span>
                                        </td>
                                        <td>
                                            <div class="table-actions">
                                                <button type="button" class="btn btn-action btn-view" 
                                                        onclick="viewRecord(<?php echo $record['student_patient_id']; ?>)">
                                                    👁️ View
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7">
                                        <div class="empty-state">
                                            <div class="empty-state-icon">📋</div>
                                            <p>No records found</p>
                                            <p style="margin-top: 8px; font-size: 12px;">Patient records will appear here.</p>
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

    <script>
        function viewRecord(patientId) {
            alert('Record details for patient ' + patientId + ' will be displayed here.');
        }

        document.addEventListener('DOMContentLoaded', function() {
            const currentPath = window.location.pathname;
            const currentPage = currentPath.split('/').pop() || 'patient_records.php';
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

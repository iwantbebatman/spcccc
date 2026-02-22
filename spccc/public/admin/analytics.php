<?php
/**
 * Admin Analytics Dashboard Page
 * 
 * PURPOSE: Deep-dive historical analysis and reporting
 * This page focuses on trends, patterns, and detailed metrics over time
 * NOT for real-time dashboard metrics (see dashboard.php for those)
 * 
 * Features:
 * - Date range filtering for historical analysis
 * - Consultation trends visualization
 * - Most common diagnoses analysis
 * - Prescription usage analytics
 * - Doctor performance metrics
 * - Appointment status breakdown
 * - Export analytics data as CSV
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
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to = $_GET['date_to'] ?? date('Y-m-d');

// ========== GET KEY STATISTICS (Date-Range Based) ==========
$stats = [
    'consultations' => 0,
    'appointments' => 0,
    'prescriptions' => 0,
    'unique_patients' => 0,
    'doctors_active' => 0
];

try {
    // Get all stats in an optimized single-query approach where possible
    $query = "SELECT 
                (SELECT COUNT(*) FROM consultations WHERE DATE(consultation_date) BETWEEN :date_from AND :date_to) as consultations,
                (SELECT COUNT(*) FROM appointments WHERE DATE(appointment_date) BETWEEN :date_from AND :date_to) as appointments,
                (SELECT COUNT(*) FROM prescriptions WHERE DATE(issued_date) BETWEEN :date_from AND :date_to) as prescriptions,
                (SELECT COUNT(DISTINCT student_patient_id) FROM consultations WHERE DATE(consultation_date) BETWEEN :date_from AND :date_to) as unique_patients";
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':date_from', $date_from);
    $stmt->bindParam(':date_to', $date_to);
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $stats['consultations'] = (int)($result['consultations'] ?? 0);
    $stats['appointments'] = (int)($result['appointments'] ?? 0);
    $stats['prescriptions'] = (int)($result['prescriptions'] ?? 0);
    $stats['unique_patients'] = (int)($result['unique_patients'] ?? 0);
    
    // Active Doctors count
    $query = "SELECT COUNT(DISTINCT d.doctor_id) as count FROM doctors d 
              INNER JOIN users u ON d.user_id = u.user_id WHERE u.status = 'active'";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $stats['doctors_active'] = (int)($stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0);
    
} catch (Exception $e) {
    error_log('Get Stats Error: ' . $e->getMessage());
}

// ========== GET CONSULTATION TRENDS (DAILY) ==========
$consultation_trends = [];
try {
    $query = "SELECT DATE(consultation_date) as date, COUNT(*) as count
              FROM consultations
              WHERE DATE(consultation_date) BETWEEN :date_from AND :date_to
              GROUP BY DATE(consultation_date)
              ORDER BY DATE(consultation_date)";
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':date_from', $date_from);
    $stmt->bindParam(':date_to', $date_to);
    $stmt->execute();
    $consultation_trends = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Get Consultation Trends Error: ' . $e->getMessage());
}

// ========== GET MOST COMMON DIAGNOSES ==========
$common_diagnoses = [];
try {
    $query = "SELECT preliminary_diagnosis as diagnosis, COUNT(*) as count
              FROM consultations
              WHERE DATE(consultation_date) BETWEEN :date_from AND :date_to AND preliminary_diagnosis IS NOT NULL AND preliminary_diagnosis != ''
              GROUP BY preliminary_diagnosis
              ORDER BY count DESC
              LIMIT 10";
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':date_from', $date_from);
    $stmt->bindParam(':date_to', $date_to);
    $stmt->execute();
    $common_diagnoses = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Get Common Diagnoses Error: ' . $e->getMessage());
}

// ========== GET TOP PRESCRIBED MEDICINES ==========
$top_medicines = [];
try {
    $query = "SELECT pi.medication_name as medicine_name, COUNT(*) as count
              FROM prescription_items pi
              INNER JOIN prescriptions p ON pi.prescription_id = p.prescription_id
              WHERE DATE(p.issued_date) BETWEEN :date_from AND :date_to
              GROUP BY pi.medication_name
              ORDER BY count DESC
              LIMIT 10";
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':date_from', $date_from);
    $stmt->bindParam(':date_to', $date_to);
    $stmt->execute();
    $top_medicines = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Get Top Medicines Error: ' . $e->getMessage());
}

// ========== GET DOCTOR PERFORMANCE ==========
$doctor_performance = [];
try {
    $query = "SELECT d.doctor_id, u.first_name, u.last_name, d.specialization,
                     COUNT(DISTINCT c.consultation_id) as total_consultations,
                     COUNT(DISTINCT pr.prescription_id) as total_prescriptions
              FROM doctors d
              INNER JOIN users u ON d.user_id = u.user_id
              LEFT JOIN consultations c ON d.doctor_id = c.doctor_id AND DATE(c.consultation_date) BETWEEN :date_from AND :date_to
              LEFT JOIN prescriptions pr ON c.consultation_id = pr.consultation_id
              WHERE u.status = 'active'
              GROUP BY d.doctor_id
              ORDER BY total_consultations DESC
              LIMIT 10";
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':date_from', $date_from);
    $stmt->bindParam(':date_to', $date_to);
    $stmt->execute();
    $doctor_performance = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Get Doctor Performance Error: ' . $e->getMessage());
}

// ========== GET APPOINTMENT STATUS BREAKDOWN ==========
$appointment_status = [];
try {
    $query = "SELECT status, COUNT(*) as count
              FROM appointments
              WHERE DATE(appointment_date) BETWEEN :date_from AND :date_to
              GROUP BY status";
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':date_from', $date_from);
    $stmt->bindParam(':date_to', $date_to);
    $stmt->execute();
    $appointment_status = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Get Appointment Status Error: ' . $e->getMessage());
}

// ========== GET MONTHLY STATISTICS ==========
$monthly_stats = [];
try {
    $query = "SELECT DATE_FORMAT(consultation_date, '%Y-%m') as month,
                     COUNT(*) as consultations,
                     COUNT(DISTINCT student_patient_id) as unique_patients
              FROM consultations
              WHERE YEAR(consultation_date) = YEAR(NOW())
              GROUP BY DATE_FORMAT(consultation_date, '%Y-%m')
              ORDER BY month DESC
              LIMIT 12";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $monthly_stats = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    // Fallback for databases that don't support DATE_TRUNC
    $query = "SELECT DATE_FORMAT(consultation_date, '%Y-%m') as month,
                     COUNT(*) as consultations,
                     COUNT(DISTINCT patient_id) as unique_patients
              FROM consultations
              WHERE YEAR(consultation_date) = YEAR(NOW())
              GROUP BY DATE_FORMAT(consultation_date, '%Y-%m')
              ORDER BY month DESC
              LIMIT 12";
    try {
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $monthly_stats = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e2) {
        error_log('Get Monthly Stats Error: ' . $e2->getMessage());
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="<?php echo WEB_ROOT; ?>/public/assets/css/sidebar.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> | Analytics Dashboard</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
    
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
                transform: scale(1);
            }
            50% {
                transform: scale(1.05);
            }
        }

        .page-header p {
            color: var(--text-gray);
            font-size: 14px;
            font-weight: 400;
            position: relative;
            z-index: 1;
        }

        .page-header-left {
            flex: 1;
        }

        .container-dashboard {
            max-width: 1500px;
            margin: 0 auto;
            padding: 0 24px;
        }

        /* Toolbar */
        .toolbar {
            display: flex;
            gap: 14px;
            align-items: center;
            margin-bottom: 24px;
            flex-wrap: wrap;
            background: var(--white);
            padding: 14px 18px;
            border-radius: 12px;
            border: 1px solid var(--border-color);
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        .filter-group {
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .filter-input {
            padding: 10px 14px;
            background: var(--bg-primary);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            color: var(--text-dark);
            font-size: 13px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .filter-input:focus {
            outline: none;
            background: var(--white);
            border-color: var(--primary-teal);
            box-shadow: 0 0 0 3px rgba(0, 172, 177, 0.1);
        }

        .btn {
            padding: 10px 18px;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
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

        /* KPI Cards */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
            margin-bottom: 28px;
        }

        .kpi-card {
            background: var(--white);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 20px;
            transition: all 0.3s;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        .kpi-card:hover {
            border-color: var(--primary-teal);
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.05) 0%, rgba(31, 108, 117, 0.03) 100%);
            box-shadow: 0 4px 12px rgba(0, 172, 177, 0.15);
        }

        .kpi-label {
            font-size: 12px;
            font-weight: 600;
            color: var(--text-gray);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
        }

        .kpi-value {
            font-size: 32px;
            font-weight: 700;
            color: var(--primary-teal);
            margin-bottom: 8px;
        }

        .kpi-change {
            font-size: 12px;
            color: var(--text-light);
        }

        /* Charts Container */
        .charts-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(500px, 1fr));
            gap: 24px;
            margin-bottom: 28px;
        }

        .chart-container {
            background: var(--white);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        .chart-title {
            font-size: 14px;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 16px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .chart-wrapper {
            position: relative;
            height: 300px;
        }

        /* Table Styles */
        .table-container {
            background: var(--white);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            overflow: hidden;
            margin-bottom: 28px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.06) 0%, rgba(31, 108, 117, 0.03) 100%);
            border-bottom: 1px solid var(--border-color);
        }

        th {
            padding: 14px 18px;
            text-align: left;
            font-size: 12px;
            font-weight: 600;
            color: var(--text-gray);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        tbody tr {
            border-bottom: 1px solid var(--border-color);
            transition: background 0.2s;
        }

        tbody tr:hover {
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.04) 0%, rgba(31, 108, 117, 0.02) 100%);
        }

        tbody tr:last-child {
            border-bottom: none;
        }

        td {
            padding: 14px 18px;
            font-size: 13px;
            vertical-align: middle;
        }

        .stat-name {
            font-weight: 600;
            color: var(--text-dark);
        }

        .stat-count {
            font-weight: 700;
            color: var(--primary-teal);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 48px 24px;
            color: var(--text-light);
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
            .charts-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                gap: 16px;
            }

            .toolbar {
                flex-direction: column;
            }

            .filter-group {
                width: 100%;
                flex-direction: column;
            }

            .filter-input {
                width: 100%;
            }

            .kpi-grid {
                grid-template-columns: 1fr;
            }

            .main-content {
                margin-left: 0;
                padding-top: 20px;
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
                        <h1>Analytics Dashboard</h1>
                        <p>Monitor clinic performance, trends, and key metrics</p>
                    </div>
                </div>

                <!-- Date Range Filter -->
                <div class="toolbar">
                    <div class="filter-group">
                        <label style="font-size: 13px; font-weight: 600; color: var(--text-dark);">Date Range:</label>
                        <input type="date" class="filter-input" id="dateFrom" value="<?php echo $date_from; ?>">
                        <label style="font-size: 13px; color: var(--text-light);">to</label>
                        <input type="date" class="filter-input" id="dateTo" value="<?php echo $date_to; ?>">
                    </div>
                    <button class="btn btn-primary" onclick="applyDateFilter()">Apply Filter</button>
                    <button class="btn btn-secondary" onclick="exportData()">📊 Export Data</button>
                </div>

                <!-- KPI Cards -->
                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-label">Consultations</div>
                        <div class="kpi-value"><?php echo $stats['consultations']; ?></div>
                        <div class="kpi-change">📋 Period: <?php echo date('M d', strtotime($date_from)); ?> - <?php echo date('M d', strtotime($date_to)); ?></div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-label">Appointments</div>
                        <div class="kpi-value"><?php echo $stats['appointments']; ?></div>
                        <div class="kpi-change">🗓️ In Period</div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-label">Prescriptions</div>
                        <div class="kpi-value"><?php echo $stats['prescriptions']; ?></div>
                        <div class="kpi-change">💊 Issued</div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-label">Unique Patients</div>
                        <div class="kpi-value"><?php echo $stats['unique_patients']; ?></div>
                        <div class="kpi-change">👥 In Period</div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-label">Active Doctors</div>
                        <div class="kpi-value"><?php echo $stats['doctors_active']; ?></div>
                        <div class="kpi-change">👨‍⚕️ On Staff</div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-label">Avg. Daily Consultations</div>
                        <div class="kpi-value"><?php 
                            $days_diff = max(1, (strtotime($date_to) - strtotime($date_from)) / 86400 + 1);
                            echo number_format($stats['consultations'] / (int)$days_diff, 1);
                        ?></div>
                        <div class="kpi-change">📊 Daily Average</div>
                    </div>
                </div>

                <!-- Charts -->
                <div class="charts-grid">
                    <!-- Consultation Trends -->
                    <div class="chart-container">
                        <div class="chart-title">Consultation Trends</div>
                        <div class="chart-wrapper">
                            <canvas id="consultationChart"></canvas>
                        </div>
                    </div>

                    <!-- Appointment Status -->
                    <div class="chart-container">
                        <div class="chart-title">Appointment Status Breakdown</div>
                        <div class="chart-wrapper">
                            <canvas id="appointmentChart"></canvas>
                        </div>
                    </div>

                    <!-- Top Diagnoses -->
                    <div class="chart-container">
                        <div class="chart-title">Most Common Diagnoses</div>
                        <div class="chart-wrapper">
                            <canvas id="diagnosisChart"></canvas>
                        </div>
                    </div>

                    <!-- Top Medicines -->
                    <div class="chart-container">
                        <div class="chart-title">Top Prescribed Medicines</div>
                        <div class="chart-wrapper">
                            <canvas id="medicineChart"></canvas>
                        </div>
                    </div>
                </div>

                <!-- Doctor Performance Table -->
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Doctor Name</th>
                                <th>Specialization</th>
                                <th>Consultations</th>
                                <th>Prescriptions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($doctor_performance) > 0): ?>
                                <?php foreach ($doctor_performance as $doctor): ?>
                                    <tr>
                                        <td><span class="stat-name"><?php echo htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']); ?></span></td>
                                        <td><?php echo htmlspecialchars($doctor['specialization']); ?></td>
                                        <td><span class="stat-count"><?php echo $doctor['total_consultations']; ?></span></td>
                                        <td><span class="stat-count"><?php echo $doctor['total_prescriptions']; ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" style="text-align: center; color: var(--muted-text);">No doctor performance data available</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Common Diagnoses Table -->
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Diagnosis</th>
                                <th>Count</th>
                                <th>Percentage</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($common_diagnoses) > 0): ?>
                                <?php 
                                    $total_diagnoses = array_sum(array_column($common_diagnoses, 'count'));
                                    foreach ($common_diagnoses as $diagnosis): 
                                        $percentage = $total_diagnoses > 0 ? (($diagnosis['count'] / $total_diagnoses) * 100) : 0;
                                ?>
                                    <tr>
                                        <td><span class="stat-name"><?php echo htmlspecialchars($diagnosis['diagnosis']); ?></span></td>
                                        <td><span class="stat-count"><?php echo $diagnosis['count']; ?></span></td>
                                        <td><?php echo number_format($percentage, 1); ?>%</td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="3" style="text-align: center; color: var(--muted-text);">No diagnosis data available</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <script src="<?php echo ASSETS_URL; ?>/js/jquery-3.6.0.min.js"></script>
    
    <script>
        // Date Filter Function
        function applyDateFilter() {
            const dateFrom = document.getElementById('dateFrom').value;
            const dateTo = document.getElementById('dateTo').value;
            
            if (dateFrom && dateTo) {
                window.location.href = `?date_from=${dateFrom}&date_to=${dateTo}`;
            }
        }

        // Export Data Function
        function exportData() {
            const csv = generateCSV();
            downloadCSV(csv, 'analytics_report_<?php echo date('Y-m-d'); ?>.csv');
        }

        function generateCSV() {
            let csv = 'Clinic Analytics Report\n';
            csv += `Generated: <?php echo date('F d, Y H:i'); ?>\n`;
            csv += `Date Range: <?php echo date('M d, Y', strtotime($date_from)); ?> to <?php echo date('M d, Y', strtotime($date_to)); ?>\n\n`;
            
            csv += 'Key Statistics (Period)\n';
            csv += 'Metric,Value\n';
            csv += `Consultations,<?php echo $stats['consultations']; ?>\n`;
            csv += `Appointments,<?php echo $stats['appointments']; ?>\n`;
            csv += `Prescriptions,<?php echo $stats['prescriptions']; ?>\n`;
            csv += `Unique Patients,<?php echo $stats['unique_patients']; ?>\n`;
            csv += `Active Doctors,<?php echo $stats['doctors_active']; ?>\n`;
            csv += `Average Daily Consultations,<?php echo number_format($stats['consultations'] / max(1, (strtotime($date_to) - strtotime($date_from)) / 86400 + 1), 1); ?>\n`;
            
            return csv;
        }

        function downloadCSV(csv, filename) {
            const link = document.createElement('a');
            link.href = 'data:text/csv;charset=utf-8,' + encodeURIComponent(csv);
            link.download = filename;
            link.click();
        }

        // Chart Configuration
        const chartColors = {
            primary: '#00ACB1',
            secondary: '#1F6C75',
            success: '#10b981',
            danger: '#ef4444',
            warning: '#f59e0b',
            info: '#00ACB1'
        };

        // Consultation Trends Chart
        <?php if (count($consultation_trends) > 0): ?>
        const consultationCtx = document.getElementById('consultationChart').getContext('2d');
        const consultationLabels = <?php echo json_encode(array_column($consultation_trends, 'date')); ?>;
        const consultationData = <?php echo json_encode(array_column($consultation_trends, 'count')); ?>;
        
        new Chart(consultationCtx, {
            type: 'line',
            data: {
                labels: consultationLabels,
                datasets: [{
                    label: 'Consultations',
                    data: consultationData,
                    borderColor: chartColors.primary,
                    backgroundColor: 'rgba(0, 172, 177, 0.1)',
                    fill: true,
                    tension: 0.4,
                    pointBackgroundColor: chartColors.primary,
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        labels: { color: '#47878E', font: { size: 13, weight: '500' } }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { color: '#D5E4E6', drawBorder: false },
                        ticks: { color: '#70A2A7' }
                    },
                    x: {
                        grid: { display: false, drawBorder: false },
                        ticks: { color: '#70A2A7' }
                    }
                }
            }
        });
        <?php endif; ?>

        // Appointment Status Chart
        <?php if (count($appointment_status) > 0): ?>
        const appointmentCtx = document.getElementById('appointmentChart').getContext('2d');
        const appointmentLabels = <?php echo json_encode(array_column($appointment_status, 'status')); ?>;
        const appointmentData = <?php echo json_encode(array_column($appointment_status, 'count')); ?>;
        
        new Chart(appointmentCtx, {
            type: 'doughnut',
            data: {
                labels: appointmentLabels,
                datasets: [{
                    data: appointmentData,
                    backgroundColor: [
                        chartColors.warning,
                        chartColors.info,
                        chartColors.success,
                        chartColors.danger
                    ],
                    borderColor: '#ffffff',
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        labels: { color: '#47878E', font: { size: 13, weight: '500' } }
                    }
                }
            }
        });
        <?php endif; ?>

        // Most Common Diagnoses Chart
        <?php if (count($common_diagnoses) > 0): ?>
        const diagnosisCtx = document.getElementById('diagnosisChart').getContext('2d');
        const diagnosisLabels = <?php echo json_encode(array_slice(array_column($common_diagnoses, 'diagnosis'), 0, 8)); ?>;
        const diagnosisData = <?php echo json_encode(array_slice(array_column($common_diagnoses, 'count'), 0, 8)); ?>;
        
        new Chart(diagnosisCtx, {
            type: 'bar',
            data: {
                labels: diagnosisLabels,
                datasets: [{
                    label: 'Count',
                    data: diagnosisData,
                    backgroundColor: chartColors.primary,
                    borderColor: chartColors.secondary,
                    borderWidth: 1
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        labels: { color: '#47878E', font: { size: 13, weight: '500' } }
                    }
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        grid: { color: '#D5E4E6', drawBorder: false },
                        ticks: { color: '#70A2A7' }
                    },
                    y: {
                        grid: { display: false, drawBorder: false },
                        ticks: { color: '#70A2A7' }
                    }
                }
            }
        });
        <?php endif; ?>

        // Top Medicines Chart
        <?php if (count($top_medicines) > 0): ?>
        const medicineCtx = document.getElementById('medicineChart').getContext('2d');
        const medicineLabels = <?php echo json_encode(array_slice(array_column($top_medicines, 'medicine_name'), 0, 8)); ?>;
        const medicineData = <?php echo json_encode(array_slice(array_column($top_medicines, 'count'), 0, 8)); ?>;
        
        new Chart(medicineCtx, {
            type: 'bar',
            data: {
                labels: medicineLabels,
                datasets: [{
                    label: 'Prescriptions',
                    data: medicineData,
                    backgroundColor: chartColors.secondary,
                    borderColor: chartColors.primary,
                    borderWidth: 1
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        labels: { color: '#47878E', font: { size: 13, weight: '500' } }
                    }
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        grid: { color: '#D5E4E6', drawBorder: false },
                        ticks: { color: '#70A2A7' }
                    },
                    y: {
                        grid: { display: false, drawBorder: false },
                        ticks: { color: '#70A2A7' }
                    }
                }
            }
        });
        <?php endif; ?>

        // Canvas Background Animation - Disabled for light theme
    </script>
</body>
</html>

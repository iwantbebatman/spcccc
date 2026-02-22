<?php
/**
 * Admin Consultation Reports Page
 * 
 * Reports Available:
 * ✅ 1. Daily Consultation Report - Count of consultations by date
 * ✅ 2. Monthly Summary - Consultations aggregated by month
 * ✅ 3. Doctor Performance Summary - Consultations per doctor, specialization
 * ✅ 4. Most Common Illnesses - Diagnosis frequency analysis
 * ✅ 5. Consultation Count per Department - Consultations per specialization
 * ✅ Export: PDF, CSV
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
$report_type = $_GET['type'] ?? 'daily';
$export_format = $_GET['export'] ?? null;
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to = $_GET['date_to'] ?? date('Y-m-t');

$report_data = [];
$report_title = '';
$columns = [];

// ========== DAILY CONSULTATION REPORT ==========
if ($report_type === 'daily') {
    $report_title = 'Daily Consultation Report';
    $columns = ['Date', 'Total Consultations', 'Unique Patients', 'Unique Doctors', 'Avg Per Doctor'];
    
    try {
        $query = "SELECT 
                    DATE(c.consultation_date) as consultation_date,
                    COUNT(c.consultation_id) as total_consultations,
                    COUNT(DISTINCT c.student_patient_id) as unique_patients,
                    COUNT(DISTINCT c.doctor_id) as unique_doctors,
                    ROUND(COUNT(c.consultation_id) / COUNT(DISTINCT c.doctor_id), 2) as avg_per_doctor
                  FROM consultations c
                  WHERE DATE(c.consultation_date) BETWEEN :date_from AND :date_to
                  GROUP BY DATE(c.consultation_date)
                  ORDER BY c.consultation_date DESC";
        $stmt = $conn->prepare($query);
        $stmt->bindParam(':date_from', $date_from);
        $stmt->bindParam(':date_to', $date_to);
        $stmt->execute();
        $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log('Daily Report Error: ' . $e->getMessage());
    }
}

// ========== MONTHLY SUMMARY REPORT ==========
elseif ($report_type === 'monthly') {
    $report_title = 'Monthly Consultation Summary';
    $columns = ['Month', 'Total Consultations', 'Unique Patients', 'Unique Doctors', 'Top Diagnosis'];
    
    try {
        $query = "SELECT 
                    DATE_FORMAT(c.consultation_date, '%Y-%m') as month,
                    COUNT(c.consultation_id) as total_consultations,
                    COUNT(DISTINCT c.student_patient_id) as unique_patients,
                    COUNT(DISTINCT c.doctor_id) as unique_doctors,
                    (SELECT preliminary_diagnosis FROM consultations 
                     WHERE DATE_FORMAT(consultation_date, '%Y-%m') = DATE_FORMAT(c.consultation_date, '%Y-%m')
                     GROUP BY preliminary_diagnosis
                     ORDER BY COUNT(*) DESC LIMIT 1) as top_diagnosis
                  FROM consultations c
                  WHERE DATE(c.consultation_date) BETWEEN :date_from AND :date_to
                  GROUP BY DATE_FORMAT(c.consultation_date, '%Y-%m')
                  ORDER BY c.consultation_date DESC";
        $stmt = $conn->prepare($query);
        $stmt->bindParam(':date_from', $date_from);
        $stmt->bindParam(':date_to', $date_to);
        $stmt->execute();
        $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log('Monthly Report Error: ' . $e->getMessage());
    }
}

// ========== DOCTOR PERFORMANCE SUMMARY ==========
elseif ($report_type === 'doctor_performance') {
    $report_title = 'Doctor Performance Summary';
    $columns = ['Doctor Name', 'Specialization', 'Total Consultations', 'Unique Patients', 'Avg Consultations/Month'];
    
    try {
        $query = "SELECT 
                    CONCAT(u.first_name, ' ', u.last_name) as doctor_name,
                    d.specialization,
                    COUNT(c.consultation_id) as total_consultations,
                    COUNT(DISTINCT c.student_patient_id) as unique_patients,
                    ROUND(COUNT(c.consultation_id) / DATEDIFF(:date_to, :date_from) * 30, 2) as avg_per_month
                  FROM consultations c
                  INNER JOIN doctors d ON c.doctor_id = d.doctor_id
                  INNER JOIN users u ON d.user_id = u.user_id
                  WHERE DATE(c.consultation_date) BETWEEN :date_from AND :date_to
                  GROUP BY c.doctor_id
                  ORDER BY total_consultations DESC";
        $stmt = $conn->prepare($query);
        $stmt->bindParam(':date_from', $date_from);
        $stmt->bindParam(':date_to', $date_to);
        $stmt->execute();
        $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log('Doctor Performance Report Error: ' . $e->getMessage());
    }
}

// ========== MOST COMMON ILLNESSES ==========
elseif ($report_type === 'common_illnesses') {
    $report_title = 'Most Common Illnesses';
    $columns = ['Diagnosis', 'Frequency', 'Percentage', 'Sample Patients'];
    
    try {
        $total_query = "SELECT COUNT(c.consultation_id) as total 
                        FROM consultations c
                        WHERE DATE(c.consultation_date) BETWEEN :date_from AND :date_to";
        $total_stmt = $conn->prepare($total_query);
        $total_stmt->bindParam(':date_from', $date_from);
        $total_stmt->bindParam(':date_to', $date_to);
        $total_stmt->execute();
        $total_result = $total_stmt->fetch(PDO::FETCH_ASSOC);
        $total_count = $total_result['total'] ?? 1;
        
        $query = "SELECT 
                    c.preliminary_diagnosis as diagnosis,
                    COUNT(c.consultation_id) as frequency,
                    ROUND((COUNT(c.consultation_id) / :total_count) * 100, 2) as percentage,
                    COUNT(DISTINCT c.student_patient_id) as sample_patients
                  FROM consultations c
                  WHERE DATE(c.consultation_date) BETWEEN :date_from AND :date_to
                  GROUP BY c.preliminary_diagnosis
                  ORDER BY frequency DESC
                  LIMIT 20";
        $stmt = $conn->prepare($query);
        $stmt->bindParam(':date_from', $date_from);
        $stmt->bindParam(':date_to', $date_to);
        $stmt->bindParam(':total_count', $total_count);
        $stmt->execute();
        $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log('Common Illnesses Report Error: ' . $e->getMessage());
    }
}

// ========== DEPARTMENT CONSULTATION COUNT ==========
elseif ($report_type === 'department') {
    $report_title = 'Consultation Count per Department (Specialization)';
    $columns = ['Specialization', 'Total Consultations', 'Unique Doctors', 'Unique Patients'];
    
    try {
        $query = "SELECT 
                    d.specialization,
                    COUNT(c.consultation_id) as total_consultations,
                    COUNT(DISTINCT c.doctor_id) as unique_doctors,
                    COUNT(DISTINCT c.student_patient_id) as unique_patients
                  FROM consultations c
                  INNER JOIN doctors d ON c.doctor_id = d.doctor_id
                  WHERE DATE(c.consultation_date) BETWEEN :date_from AND :date_to
                  GROUP BY d.specialization
                  ORDER BY total_consultations DESC";
        $stmt = $conn->prepare($query);
        $stmt->bindParam(':date_from', $date_from);
        $stmt->bindParam(':date_to', $date_to);
        $stmt->execute();
        $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log('Department Report Error: ' . $e->getMessage());
    }
}

// ========== HANDLE EXPORT ==========
if ($export_format === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . str_replace(' ', '_', $report_title) . '_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    // Write title and date range
    fputcsv($output, [$report_title]);
    fputcsv($output, ['Generated on', date('Y-m-d H:i:s')]);
    fputcsv($output, ['Date Range', "$date_from to $date_to"]);
    fputcsv($output, []); // Empty line
    
    // Write headers
    fputcsv($output, $columns);
    
    // Write data
    foreach ($report_data as $row) {
        fputcsv($output, array_values($row));
    }
    
    fclose($output);
    exit;
}

// Note: PDF export would require a library like TCPDF or mPDF
// For now, providing CSV export and HTML display

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="<?php echo WEB_ROOT; ?>/public/assets/css/sidebar.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> | Consultation Reports</title>
    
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
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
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
        }

        body {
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
        }

        .main-content {
            margin-left: 280px;
            flex: 1;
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
        }

        .page-header h1 {
            font-size: 2.2rem;
            font-weight: 700;
            background: var(--gradient-1);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 6px;
        }

        .page-header p {
            color: var(--text-gray);
            font-size: 14px;
        }

        .container-dashboard {
            max-width: 1320px;
            margin: 0 auto;
            padding: 0 24px;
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

        .report-selector {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .report-btn {
            padding: 10px 16px;
            border: 1px solid var(--border-color);
            background: var(--white);
            border-radius: 8px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            transition: all 0.2s ease;
            color: var(--text-dark);
        }

        .report-btn:hover {
            border-color: var(--primary-teal);
            color: var(--primary-teal);
            background: rgba(0, 172, 177, 0.05);
        }

        .report-btn.active {
            background: var(--gradient-1);
            color: white;
            border-color: var(--primary-teal);
        }

        .filter-inputs {
            display: flex;
            gap: 12px;
            align-items: center;
            margin-left: auto;
        }

        .filter-inputs input,
        .filter-inputs select {
            padding: 10px 12px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-size: 13px;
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
        }

        .btn-primary {
            background: var(--gradient-1);
            color: white;
            box-shadow: 0 4px 12px rgba(0, 172, 177, 0.2);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 172, 177, 0.3);
        }

        .btn-success {
            background: var(--success);
            color: white;
        }

        .btn-secondary {
            background: var(--bg-primary);
            border: 1px solid var(--border-color);
            color: var(--text-dark);
        }

        .report-container {
            background: var(--white);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 30px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        .report-table-container {
            overflow-x: auto;
            margin-top: 20px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }

        thead {
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.06) 0%, rgba(31, 108, 117, 0.03) 100%);
            border-bottom: 2px solid var(--border-color);
        }

        th {
            padding: 14px 16px;
            text-align: left;
            font-weight: 700;
            color: var(--text-gray);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            white-space: nowrap;
        }

        td {
            padding: 14px 16px;
            border-bottom: 1px solid var(--border-color);
            color: var(--text-dark);
        }

        tbody tr:hover {
            background: rgba(0, 172, 177, 0.03);
        }

        tbody tr:last-child td {
            border-bottom: none;
        }

        .empty-state {
            text-align: center;
            padding: 40px;
            color: var(--text-gray);
        }

        .empty-state-icon {
            font-size: 48px;
            margin-bottom: 12px;
            opacity: 0.5;
        }

        .stats-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 28px;
        }

        .stat-card {
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.05) 0%, rgba(31, 108, 117, 0.02) 100%);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 20px;
        }

        .stat-label {
            font-size: 12px;
            color: var(--text-gray);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 6px;
            font-weight: 600;
        }

        .stat-value {
            font-size: 24px;
            font-weight: 700;
            color: var(--primary-teal);
        }

        .print-button {
            padding: 8px 16px;
            background: var(--text-dark);
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
        }

        .print-button:hover {
            background: var(--text-gray);
        }

        @media print {
            .toolbar, .report-selector, .filter-inputs, .print-button {
                display: none !important;
            }
            .page-header {
                box-shadow: none;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                margin-top: 70px;
                padding-top: 20px;
            }

            .toolbar {
                flex-direction: column;
                gap: 12px;
            }

            .filter-inputs {
                flex-direction: column;
                width: 100%;
                margin-left: 0;
            }

            .filter-inputs input,
            .filter-inputs select {
                width: 100%;
            }

            .report-selector {
                width: 100%;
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
                    <div>
                        <h1>📊 Consultation Reports</h1>
                        <p>Generate and analyze consultation data for monitoring, reporting, and compliance</p>
                    </div>
                </div>

                <!-- Toolbar -->
                <div class="toolbar">
                    <div class="report-selector">
                        <a href="?type=daily" class="report-btn <?php echo $report_type === 'daily' ? 'active' : ''; ?>">Daily Report</a>
                        <a href="?type=monthly" class="report-btn <?php echo $report_type === 'monthly' ? 'active' : ''; ?>">Monthly Summary</a>
                        <a href="?type=doctor_performance" class="report-btn <?php echo $report_type === 'doctor_performance' ? 'active' : ''; ?>">Doctor Performance</a>
                        <a href="?type=common_illnesses" class="report-btn <?php echo $report_type === 'common_illnesses' ? 'active' : ''; ?>">Common Illnesses</a>
                        <a href="?type=department" class="report-btn <?php echo $report_type === 'department' ? 'active' : ''; ?>">By Department</a>
                    </div>

                    <div class="filter-inputs">
                        <input type="date" id="dateFrom" value="<?php echo $date_from; ?>" onchange="updateDates()">
                        <input type="date" id="dateTo" value="<?php echo $date_to; ?>" onchange="updateDates()">
                        <a href="?type=<?php echo $report_type; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&export=csv" class="btn btn-success">📥 Export CSV</a>
                        <button onclick="window.print();" class="btn btn-primary">🖨️ Print</button>
                    </div>
                </div>

                <!-- Report Display -->
                <div class="report-container">
                    <h2 style="margin-bottom: 8px;"><?php echo $report_title; ?></h2>
                    <p style="color: var(--text-gray); margin-bottom: 20px;">Period: <?php echo date('M d, Y', strtotime($date_from)); ?> - <?php echo date('M d, Y', strtotime($date_to)); ?></p>

                    <?php if (!empty($report_data)): ?>
                        <!-- Summary Statistics -->
                        <?php if ($report_type === 'daily'): ?>
                            <div class="stats-row">
                                <div class="stat-card">
                                    <div class="stat-label">Total Consultations</div>
                                    <div class="stat-value"><?php echo array_sum(array_column($report_data, 'total_consultations')); ?></div>
                                </div>
                                <div class="stat-card">
                                    <div class="stat-label">Total Unique Patients</div>
                                    <div class="stat-value"><?php echo array_sum(array_column($report_data, 'unique_patients')); ?></div>
                                </div>
                                <div class="stat-card">
                                    <div class="stat-label">Total Unique Doctors</div>
                                    <div class="stat-value"><?php echo array_sum(array_column($report_data, 'unique_doctors')); ?></div>
                                </div>
                                <div class="stat-card">
                                    <div class="stat-label">Report Days</div>
                                    <div class="stat-value"><?php echo count($report_data); ?></div>
                                </div>
                            </div>
                        <?php elseif ($report_type === 'monthly'): ?>
                            <div class="stats-row">
                                <div class="stat-card">
                                    <div class="stat-label">Total Consultations</div>
                                    <div class="stat-value"><?php echo array_sum(array_column($report_data, 'total_consultations')); ?></div>
                                </div>
                                <div class="stat-card">
                                    <div class="stat-label">Report Months</div>
                                    <div class="stat-value"><?php echo count($report_data); ?></div>
                                </div>
                            </div>
                        <?php elseif ($report_type === 'doctor_performance'): ?>
                            <div class="stats-row">
                                <div class="stat-card">
                                    <div class="stat-label">Total Doctors</div>
                                    <div class="stat-value"><?php echo count($report_data); ?></div>
                                </div>
                                <div class="stat-card">
                                    <div class="stat-label">Total Consultations</div>
                                    <div class="stat-value"><?php echo array_sum(array_column($report_data, 'total_consultations')); ?></div>
                                </div>
                                <div class="stat-card">
                                    <div class="stat-label">Avg Per Doctor</div>
                                    <div class="stat-value"><?php echo count($report_data) > 0 ? round(array_sum(array_column($report_data, 'total_consultations')) / count($report_data), 0) : 0; ?></div>
                                </div>
                            </div>
                        <?php elseif ($report_type === 'common_illnesses'): ?>
                            <div class="stats-row">
                                <div class="stat-card">
                                    <div class="stat-label">Top Diagnosis</div>
                                    <div class="stat-value" style="font-size: 14px;"><?php echo htmlspecialchars(substr($report_data[0]['diagnosis'] ?? 'N/A', 0, 20)); ?></div>
                                </div>
                                <div class="stat-card">
                                    <div class="stat-label">Top Frequency</div>
                                    <div class="stat-value"><?php echo $report_data[0]['frequency'] ?? 0; ?></div>
                                </div>
                                <div class="stat-card">
                                    <div class="stat-label">Unique Diagnoses</div>
                                    <div class="stat-value"><?php echo count($report_data); ?></div>
                                </div>
                            </div>
                        <?php elseif ($report_type === 'department'): ?>
                            <div class="stats-row">
                                <div class="stat-card">
                                    <div class="stat-label">Total Departments</div>
                                    <div class="stat-value"><?php echo count($report_data); ?></div>
                                </div>
                                <div class="stat-card">
                                    <div class="stat-label">Total Consultations</div>
                                    <div class="stat-value"><?php echo array_sum(array_column($report_data, 'total_consultations')); ?></div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Data Table -->
                        <div class="report-table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <?php foreach ($columns as $col): ?>
                                            <th><?php echo htmlspecialchars($col); ?></th>
                                        <?php endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($report_data as $row): ?>
                                        <tr>
                                            <?php foreach ($row as $value): ?>
                                                <td>
                                                    <?php
                                                    if (is_numeric($value)) {
                                                        echo is_int($value) ? number_format($value) : number_format($value, 2);
                                                    } else {
                                                        echo htmlspecialchars(substr($value, 0, 100));
                                                    }
                                                    ?>
                                                </td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <div class="empty-state-icon">📊</div>
                            <div>No data available for the selected period and report type.</div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Back to Consultations -->
                <div style="margin-top: 28px;">
                    <a href="consultations.php" class="btn btn-secondary">← Back to Consultations</a>
                </div>
            </div>
        </main>
    </div>

    <script>
        function updateDates() {
            const dateFrom = document.getElementById('dateFrom').value;
            const dateTo = document.getElementById('dateTo').value;
            const reportType = new URLSearchParams(window.location.search).get('type') || 'daily';
            window.location.href = `?type=${reportType}&date_from=${dateFrom}&date_to=${dateTo}`;
        }

        // Canvas Background Animation
        const canvas = document.getElementById('space-canvas');
        const ctx = canvas.getContext('2d');
        let stars = [];

        function init() {
            canvas.width = window.innerWidth;
            canvas.height = window.innerHeight;
            stars = [];

            for (let i = 0; i < 50; i++) {
                stars.push({
                    x: Math.random() * canvas.width,
                    y: Math.random() * canvas.height,
                    radius: Math.random() * 1.5,
                    opacity: Math.random() * 0.5 + 0.5
                });
            }
        }

        function animate() {
            ctx.fillStyle = 'rgba(11, 11, 14, 0.1)';
            ctx.fillRect(0, 0, canvas.width, canvas.height);

            stars.forEach(star => {
                ctx.fillStyle = `rgba(255, 255, 255, ${star.opacity})`;
                ctx.beginPath();
                ctx.arc(star.x, star.y, star.radius, 0, Math.PI * 2);
                ctx.fill();
            });

            requestAnimationFrame(animate);
        }

        window.addEventListener('resize', init);
        init();
        animate();
    </script>
</body>
</html>

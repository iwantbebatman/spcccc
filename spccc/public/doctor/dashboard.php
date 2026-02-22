<?php
/**
 * Doctor Dashboard
 * 
 * Features:
 * - Total patients assigned to this doctor
 * - Total appointments for this doctor
 * - Total prescriptions issued by this doctor
 * - System activity overview (doctor-specific)
 * - Navigation to patient management, reports, analytics
 * 
 * Security:
 * - Role-based access control (ROLE_DOCTOR only)
 * - User role verification before page render
 * - All queries use PDO prepared statements to prevent SQL injection
 * - Output sanitization with htmlspecialchars() to prevent XSS
 * - Doctor is restricted to viewing only their own data/statistics
 */

// Load configuration files
require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');
require_once(__DIR__ . '/../../private/classes/User.php');

// ============================================================================
// SECURITY CHECK #1: ROLE-BASED ACCESS CONTROL
// ============================================================================
// Verify the user has DOCTOR role. If not, checkAuth() redirects to login
// This prevents non-doctors from accessing this page
checkAuth(ROLE_DOCTOR);

// Get current user ID from session
$user_id = $_SESSION['user_id'];

// Page configuration
$page_title = 'Doctor Dashboard';
$additional_css = ['doctor-dashboard.css'];
$additional_js = ['dashboard.js'];

// Initialize statistics array
$stats = [
    'total_patients' => 0,
    'total_appointments' => 0,
    'total_prescriptions' => 0,
    'appointments_today' => 0,
];

try {
    // Get database connection
    $conn = getDBConnection();
    
    // ========================================================================
    // GET DOCTOR ID FROM DOCTORS TABLE
    // ========================================================================
    $doctor_query = "SELECT doctor_id FROM doctors WHERE user_id = :user_id";
    $doctor_stmt = $conn->prepare($doctor_query);
    $doctor_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
    $doctor_stmt->execute();
    $doctor_result = $doctor_stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$doctor_result) {
        throw new Exception('Doctor profile not found');
    }
    
    $doctor_id = $doctor_result['doctor_id'];
    
    // ========================================================================
    // QUERY #1: COUNT TOTAL PATIENTS ASSIGNED TO THIS DOCTOR
    // ========================================================================
    $query = "SELECT COUNT(DISTINCT student_patient_id) as count 
              FROM consultations 
              WHERE doctor_id = :doctor_id";
    
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
    $stmt->execute();
    $stats['total_patients'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // ========================================================================
    // QUERY #2: COUNT TOTAL APPOINTMENTS FOR THIS DOCTOR
    // ========================================================================
    $query = "SELECT COUNT(*) as count 
              FROM appointments 
              WHERE doctor_id = :doctor_id 
              AND status IN ('scheduled', 'completed')";
    
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
    $stmt->execute();
    $stats['total_appointments'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // ========================================================================
    // QUERY #3: COUNT TOTAL PRESCRIPTIONS ISSUED BY THIS DOCTOR
    // ========================================================================
    $query = "SELECT COUNT(*) as count 
              FROM prescriptions 
              WHERE doctor_id = :doctor_id 
              AND status IN ('issued', 'filled')";
    
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
    $stmt->execute();
    $stats['total_prescriptions'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // ========================================================================
    // QUERY #4: COUNT APPOINTMENTS SCHEDULED FOR TODAY (scheduled + ongoing)
    // ========================================================================
    $query = "SELECT COUNT(*) as count 
              FROM appointments 
              WHERE doctor_id = :doctor_id 
              AND status IN ('scheduled', 'ongoing')
              AND DATE(appointment_date) = CURDATE()";
    
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
    $stmt->execute();
    $stats['appointments_today'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // ========================================================================
    // QUERY #4b: COUNT ONGOING CONSULTATIONS (appointments with status ongoing)
    // ========================================================================
    $query = "SELECT COUNT(*) as count 
              FROM appointments 
              WHERE doctor_id = :doctor_id AND status = 'ongoing'";
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
    $stmt->execute();
    $stats['ongoing_consultations'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
} catch (Exception $e) {
    // Security: Log error but don't expose details to user
    error_log('Doctor Dashboard Stats Error: ' . $e->getMessage());
}

// ============================================================================
// QUERY #5: GET RECENT APPOINTMENTS (NEXT 5 UPCOMING)
// ============================================================================
// SQL Explanation:
// - Selects appointment details with patient and appointment info
// - SELECT a.appointment_id, ... (get specific columns)
// - CONCAT(u.first_name, ' ', u.last_name) as patient_name (combines first + last name)
// - FROM appointments a (main table)
// - JOIN students_patients sp ON ... (link to patient record)
// - JOIN users u ON ... (link to patient's user profile for name)
// - WHERE a.doctor_id = :doctor_id (this doctor's appointments)
// - AND a.status = 'scheduled' (only upcoming/pending)
// - AND DATE(a.appointment_date) >= CURDATE() (today or later)
// - ORDER BY a.appointment_date ASC, a.appointment_time ASC (chronological order)
// - LIMIT 5 (only show next 5 upcoming)
// 
// Security Explanation:
// - Uses prepared statement with :doctor_id parameter
// - Prevents doctor from seeing other doctors' patient appointments
// - Dates are validated in database (safe comparison)
// - Output will be sanitized with htmlspecialchars() in template
// 
// Sample Output: Array of 5 upcoming appointments with patient names, times

$upcoming_appointments = [];
try {
    $query = "SELECT 
                a.appointment_id,
                CONCAT(u.first_name, ' ', u.last_name) as patient_name,
                a.appointment_date,
                a.appointment_time,
                a.status,
                a.reason_for_visit as chief_complaint
              FROM appointments a
              JOIN students_patients sp ON a.student_patient_id = sp.student_patient_id
              JOIN users u ON sp.user_id = u.user_id
              WHERE a.doctor_id = :doctor_id 
              AND a.status = 'scheduled'
              AND DATE(a.appointment_date) >= CURDATE()
              ORDER BY a.appointment_date ASC, a.appointment_time ASC
              LIMIT 5";
    
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
    $stmt->execute();
    $upcoming_appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Upcoming Appointments Error: ' . $e->getMessage());
}

// ============================================================================
// QUERY #6: GET RECENT SYSTEM ACTIVITY FOR THIS DOCTOR
// ============================================================================
// SQL Explanation:
// - Selects system_logs entries for this doctor's actions
// - SELECT sl.log_id, ... (get log entry details)
// - FROM system_logs sl (audit/activity log table)
// - WHERE user_id = :doctor_id (only logs for this doctor)
// - ORDER BY sl.timestamp DESC (newest first)
// - LIMIT 10 (show last 10 actions)
// 
// Security Explanation:
// - Uses prepared statement with :doctor_id parameter
// - Only shows logs for current user (doctor cannot view other doctors' logs)
// - System logs are audit trail of all actions
// - htmlspecialchars() will sanitize output
// 
// Sample Output: Array of 10 recent actions (created prescription, updated patient, etc.)

$recent_activity = [];
try {
    $query = "SELECT 
                sl.log_id,
                sl.action_type,
                sl.entity_type,
                sl.entity_id,
                sl.description,
                sl.timestamp
              FROM system_logs sl
              WHERE sl.user_id = :doctor_id
              ORDER BY sl.timestamp DESC
              LIMIT 10";
    
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':doctor_id', $user_id, PDO::PARAM_INT);
    $stmt->execute();
    $recent_activity = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Recent Activity Error: ' . $e->getMessage());
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title><?php echo isset($page_title) ? htmlspecialchars($page_title) . ' - ' . APP_NAME : APP_NAME; ?></title>
    
    <!-- Bootstrap CSS from CDN -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/style.css">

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
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #00ACB1;
            --gradient-1: linear-gradient(135deg, #00ACB1 0%, #1F6C75 100%);
            --gradient-2: linear-gradient(135deg, #47878E 0%, #00ACB1 100%);
            --gradient-3: linear-gradient(135deg, #1F6C75 0%, #00ACB1 100%);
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

        @keyframes slideInLeft {
            from {
                opacity: 0;
                transform: translateX(-20px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        @keyframes glow {
            0%, 100% {
                box-shadow: 0 0 5px rgba(0, 172, 177, 0.5);
            }
            50% {
                box-shadow: 0 0 20px rgba(0, 172, 177, 0.8);
            }
        }

        @keyframes shimmer {
            0% {
                background-position: -1000px 0;
            }
            100% {
                background-position: 1000px 0;
            }
        }

        @keyframes pulse {
            0%, 100% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.1);
            }
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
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

        .dashboard-wrapper {
            position: relative;
            z-index: 2;
            min-height: 100vh;
            display: flex;
            flex-direction: row;
            background-color: var(--bg-primary);
        }

        /* Main Content Area */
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

        /* Stat cards - simple summary style (label on top, number + outline icon) */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
            margin-bottom: 40px;
        }

        .stat-card {
            display: grid;
            grid-template-areas: "label label" "value icon";
            gap: 12px 16px;
            align-items: center;
            background: var(--white);
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 24px;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.06);
            transition: box-shadow 0.2s ease;
        }

        .stat-card:hover {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }

        .stat-card .stat-label {
            grid-area: label;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #374151;
            margin: 0;
        }

        .stat-card .stat-value {
            grid-area: value;
            font-size: 2rem;
            font-weight: 700;
            color: var(--text-dark);
            margin: 0;
        }

        .stat-card .stat-icon {
            grid-area: icon;
            justify-self: end;
            width: 44px;
            height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.35rem;
            color: #4b5563;
            background: #f3f4f6;
            border-radius: 10px;
        }

        .stat-card .stat-icon svg {
            width: 22px;
            height: 22px;
            stroke: currentColor;
            fill: none;
            stroke-width: 1.8;
        }

        .stat-card .stat-subtitle,
        .stat-card .stat-link {
            display: none;
        }

        .content-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(420px, 1fr));
            gap: 20px;
            margin-bottom: 40px;
        }

        .dashboard-card {
            background: var(--white);
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.06);
        }

        .dashboard-card:hover {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }

        .card-header-custom {
            padding: 20px;
            border-bottom: 1px solid var(--border-color);
        }

        .card-header-custom h5 {
            font-size: 15px;
            font-weight: 700;
            margin: 0;
            color: var(--text-dark);
        }

        .card-body-custom {
            padding: 20px;
            max-height: 400px;
            overflow-y: auto;
        }

        .card-body-custom::-webkit-scrollbar {
            width: 6px;
        }

        .card-body-custom::-webkit-scrollbar-track {
            background: transparent;
        }

        .card-body-custom::-webkit-scrollbar-thumb {
            background: rgba(0, 172, 177, 0.3);
            border-radius: 3px;
        }

        .card-body-custom::-webkit-scrollbar-thumb:hover {
            background: rgba(0, 172, 177, 0.5);
        }

        .item-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .list-item {
            padding: 14px;
            background: #f9fafb;
            border-left: 3px solid var(--primary-teal);
            border-radius: 8px;
        }

        .list-item-time {
            font-size: 12px;
            color: var(--text-light);
            margin-bottom: 5px;
            font-weight: 500;
        }

        .list-item-title {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 4px;
            font-size: 14px;
        }

        .list-item-subtitle {
            font-size: 12px;
            color: var(--text-light);
        }

        .badge-custom {
            display: inline-block;
            padding: 4px 10px;
            background: rgba(0, 172, 177, 0.15);
            border-radius: 6px;
            font-size: 10px;
            font-weight: 600;
            color: var(--primary-teal);
            margin-top: 6px;
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-light);
            font-size: 14px;
        }

        .card-footer-custom {
            padding: 14px 20px;
            border-top: 1px solid var(--border-color);
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.03) 0%, rgba(31, 108, 117, 0.01) 100%);
            text-align: center;
        }

        .footer-link {
            color: var(--primary-teal);
            text-decoration: none;
            font-size: 12px;
            font-weight: 600;
            transition: color 0.2s ease;
        }

        .footer-link:hover {
            color: var(--text-dark);
        }

        @media (max-width: 1024px) {
            .sidebar {
                width: 280px;
            }

            .main-content {
                margin-left: 280px;
            }

            .container-dashboard {
                padding: 0 20px;
            }
        }

        @media (max-width: 768px) {
            .sidebar {
                width: 280px;
            }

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

            .page-header p {
                font-size: 13px;
            }

            .stats-grid {
                grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
                gap: 15px;
            }

            .stat-card {
                padding: 16px;
            }

            .stat-card .stat-value {
                font-size: 1.6rem;
            }

            .stat-card .stat-label {
                font-size: 10px;
            }

            .stat-card .stat-icon {
                width: 38px;
                height: 38px;
                font-size: 1.15rem;
            }

            .content-grid {
                grid-template-columns: 1fr;
            }

            .container-dashboard {
                padding: 0 16px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper doctor-layout">
        <?php require_once INCLUDES_PATH . '/doctor_sidebar.php'; ?>

        <!-- Main Content -->
        <main class="main-content">
            <div class="container-dashboard">
                <!-- Page Header -->
                <div class="page-header">
                    <h1>👨‍⚕️ Doctor Dashboard</h1>
                    <p>Welcome back, Dr. <?php echo htmlspecialchars($_SESSION['user_name']); ?>!</p>
                </div>

                <!-- Statistics Grid -->
                <div class="stats-grid">
                    <!-- Total Patients Card -->
                    <div class="stat-card">
                        <div class="stat-icon"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
  <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z" />
</svg>
</div>
                        <div class="stat-label">Total Patients</div>
                        <div class="stat-value"><?php echo number_format($stats['total_patients']); ?></div>
                        <div class="stat-subtitle">Active patients assigned</div>
                        <a href="<?php echo WEB_ROOT; ?>/public/doctor/manage_appointments.php" class="stat-link">My Appointments →</a>
                    </div>

                    <!-- Total Appointments Card -->
                    <div class="stat-card">
                        <div class="stat-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" fill="none"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/></svg></div>
                        <div class="stat-label">Total Appointments</div>
                        <div class="stat-value"><?php echo number_format($stats['total_appointments']); ?></div>
                        <div class="stat-subtitle">Scheduled & completed</div>
                        <a href="<?php echo WEB_ROOT; ?>/public/doctor/manage_appointments.php" class="stat-link">My Appointments →</a>
                    </div>

                    <!-- Total Prescriptions Card -->
                    <div class="stat-card">
                        <div class="stat-icon"><svg width="48" height="48" viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg">
<path d="M23 23V28H18V30H23V35H25V30H30V28H25V23H23Z" fill="currentColor"/>
<path fill-rule="evenodd" clip-rule="evenodd" d="M9 7C9 5.34315 10.3431 4 12 4H36C37.6569 4 39 5.34315 39 7V15C39 16.6569 37.6569 18 36 18V41C36 42.6569 34.6569 44 33 44H15C13.3431 44 12 42.6569 12 41L12 18C10.3431 18 9 16.6569 9 15V7ZM14 18H34V41C34 41.5523 33.5523 42 33 42H15C14.4477 42 14 41.5523 14 41V18ZM36 16H32V6H36C36.5523 6 37 6.44772 37 7V15C37 15.5523 36.5523 16 36 16ZM30 6H25V16H30V6ZM12 6H16L16 16H12C11.4477 16 11 15.5523 11 15V7C11 6.44772 11.4477 6 12 6ZM18 16V6H23L23 16H18Z" fill="currentColor"/>
</svg>
</div>
                        <div class="stat-label">Total Prescriptions</div>
                        <div class="stat-value"><?php echo number_format($stats['total_prescriptions']); ?></div>
                        <div class="stat-subtitle">Issued prescriptions</div>
                        <a href="<?php echo WEB_ROOT; ?>/public/doctor/manage_prescriptions.php" class="stat-link">View →</a>
                    </div>

                    <!-- Today's Appointments Card -->
                    <div class="stat-card">
                        <div class="stat-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" fill="none"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></div>
                        <div class="stat-label">Today's Appointments</div>
                        <div class="stat-value"><?php echo number_format($stats['appointments_today']); ?></div>
                        <div class="stat-subtitle">Scheduled for today</div>
                        <a href="<?php echo WEB_ROOT; ?>/public/doctor/manage_appointments.php?filter=today" class="stat-link">My Appointments →</a>
                    </div>

                    <!-- Ongoing Consultations Card -->
                    <div class="stat-card">
                        <div class="stat-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" fill="none"><path d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg></div>
                        <div class="stat-label">Ongoing Consultations</div>
                        <div class="stat-value"><?php echo number_format($stats['ongoing_consultations'] ?? 0); ?></div>
                        <div class="stat-subtitle">In progress</div>
                        <a href="<?php echo WEB_ROOT; ?>/public/doctor/manage_appointments.php?filter=upcoming" class="stat-link">View →</a>
                    </div>
                </div>

                <!-- Notifications -->
                <?php if (($stats['appointments_today'] ?? 0) > 0 || ($stats['ongoing_consultations'] ?? 0) > 0): ?>
                <div class="dashboard-card mb-4" style="border-left: 4px solid var(--primary-teal);">
                    <div class="card-header-custom">
                        <h5>🔔 Notifications</h5>
                    </div>
                    <div class="card-body-custom">
                        <?php if (($stats['ongoing_consultations'] ?? 0) > 0): ?>
                            <p class="mb-1"><strong><?php echo $stats['ongoing_consultations']; ?> ongoing consultation(s)</strong> — Complete them from My Appointments.</p>
                        <?php endif; ?>
                        <?php if (($stats['appointments_today'] ?? 0) > 0): ?>
                            <p class="mb-0"><strong><?php echo $stats['appointments_today']; ?> appointment(s) today</strong> — <a href="<?php echo WEB_ROOT; ?>/public/doctor/manage_appointments.php?filter=today">View & start consultation</a></p>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Content Grid: Upcoming Appointments & Recent Activity -->
                <div class="content-grid">
                    <!-- Upcoming Appointments Section -->
                    <div class="dashboard-card">
                        <div class="card-header-custom" style="display: flex; justify-content: space-between; align-items: center;">
                            <h5>📆 Upcoming Appointments</h5>
                            <a href="<?php echo WEB_ROOT; ?>/public/doctor/manage_appointments.php" class="btn btn-sm btn-teal" style="background: var(--primary-teal); color: #fff; text-decoration: none;">My Appointments</a>
                        </div>
                        <div class="card-body-custom">
                            <?php if (!empty($upcoming_appointments)): ?>
                                <div class="item-list">
                                    <?php foreach ($upcoming_appointments as $apt): ?>
                                        <div class="list-item">
                                            <div class="list-item-time">
                                                <?php echo date('M d, h:i A', strtotime($apt['appointment_date'] . ' ' . $apt['appointment_time'])); ?>
                                            </div>
                                            <div class="list-item-title">
                                                <?php echo htmlspecialchars($apt['patient_name']); ?>
                                            </div>
                                            <div class="list-item-subtitle">
                                                Complaint: <?php echo htmlspecialchars($apt['chief_complaint'] ?? 'Not specified'); ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="empty-state">No upcoming appointments scheduled</div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Recent Activity Section -->
                    <div class="dashboard-card">
                        <div class="card-header-custom">
                            <h5>📝 Recent Activity</h5>
                        </div>
                        <div class="card-body-custom">
                            <?php if (!empty($recent_activity)): ?>
                                <div class="item-list">
                                    <?php foreach ($recent_activity as $activity): ?>
                                        <div class="list-item">
                                            <div class="list-item-time">
                                                <?php echo date('M d, h:i A', strtotime($activity['timestamp'])); ?>
                                            </div>
                                            <div class="list-item-title">
                                                <?php echo htmlspecialchars($activity['action_type']); ?>
                                            </div>
                                            <div class="list-item-subtitle">
                                                <?php echo htmlspecialchars($activity['entity_type']); ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="empty-state">No recent activity</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Bootstrap JS from CDN -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Custom JS -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const currentPath = window.location.pathname;
            const currentPage = currentPath.split('/').pop() || 'dashboard.php';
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

            const logoutLinks = document.querySelectorAll('.logout-item');
            logoutLinks.forEach(function(link) {
                link.addEventListener('click', function(e) {
                    e.preventDefault();
                    if (confirm('Are you sure you want to logout?')) {
                        window.location.href = link.getAttribute('href');
                    }
                });
            });
        });
    </script>
</body>
</html>

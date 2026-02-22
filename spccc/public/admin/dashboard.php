<?php
/**
 * Admin Dashboard
 * 
 * Features:
 * - Total students/patients
 * - Total appointments
 * - Total prescriptions
 * - System activity overview
 * - Navigation to admin functions
 */

// Load configuration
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

// Get statistics - Enhanced with breakdown by types
$stats = [
    'total_users' => 0,
    'users_by_role' => [
        'admin' => 0,
        'doctor' => 0,
        'staff' => 0,
        'student' => 0,
    ],
    'appointments' => [
        'today' => 0,
        'this_week' => 0,
        'this_month' => 0,
        'total' => 0,
    ],
    'consultations' => 0,
    'prescriptions' => 0,
];

try {
    // Total Users by Role
    $query = "SELECT 
                LOWER(r.role_name) as role_type,
                COUNT(DISTINCT u.user_id) as count
              FROM users u
              LEFT JOIN user_roles ur ON u.user_id = ur.user_id
              LEFT JOIN roles r ON ur.role_id = r.role_id
              WHERE u.status = 'active'
              GROUP BY r.role_name";
    
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $users_by_role = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($users_by_role as $role) {
        $role_type = $role['role_type'];
        if (isset($stats['users_by_role'][$role_type])) {
            $stats['users_by_role'][$role_type] = (int)$role['count'];
            $stats['total_users'] += (int)$role['count'];
        }
    }
    
    // Total Appointments - Today
    $query = "SELECT COUNT(*) as count FROM appointments 
              WHERE DATE(appointment_date) = CURDATE() AND status IN ('scheduled', 'completed')";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $stats['appointments']['today'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // Total Appointments - This Week
    $query = "SELECT COUNT(*) as count FROM appointments 
              WHERE YEARWEEK(appointment_date) = YEARWEEK(CURDATE()) AND status IN ('scheduled', 'completed')";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $stats['appointments']['this_week'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // Total Appointments - This Month
    $query = "SELECT COUNT(*) as count FROM appointments 
              WHERE YEAR(appointment_date) = YEAR(CURDATE()) AND MONTH(appointment_date) = MONTH(CURDATE()) AND status IN ('scheduled', 'completed')";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $stats['appointments']['this_month'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // Total Appointments (all time)
    $query = "SELECT COUNT(*) as count FROM appointments WHERE status IN ('scheduled', 'completed')";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $stats['appointments']['total'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // Total Consultations
    $query = "SELECT COUNT(*) as count FROM consultations WHERE status IN ('completed', 'pending')";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $stats['consultations'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // Total Prescriptions
    $query = "SELECT COUNT(*) as count FROM prescriptions WHERE status IN ('issued', 'filled')";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $stats['prescriptions'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
} catch (Exception $e) {
    error_log('Dashboard Stats Error: ' . $e->getMessage());
}

// Get recent system activity (last 10 entries)
$recent_activity = [];
try {
    $query = "SELECT 
                sl.log_id,
                u.first_name,
                u.last_name,
                sl.action_type,
                sl.entity_type,
                sl.timestamp
              FROM system_logs sl
              LEFT JOIN users u ON sl.user_id = u.user_id
              ORDER BY sl.timestamp DESC
              LIMIT 10";
    
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $recent_activity = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Recent Activity Error: ' . $e->getMessage());
}

// Get appointments for today
$today_appointments = [];
try {
    $query = "SELECT 
                a.appointment_id,
                CONCAT(sp_user.first_name, ' ', sp_user.last_name) as patient_name,
                CONCAT(d_user.first_name, ' ', d_user.last_name) as doctor_name,
                a.appointment_time,
                a.status
              FROM appointments a
              JOIN students_patients sp ON a.student_patient_id = sp.student_patient_id
              JOIN users sp_user ON sp.user_id = sp_user.user_id
              JOIN doctors d ON a.doctor_id = d.doctor_id
              JOIN users d_user ON d.user_id = d_user.user_id
              WHERE DATE(a.appointment_date) = CURDATE()
              ORDER BY a.appointment_time ASC
              LIMIT 5";
    
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $today_appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Today Appointments Error: ' . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="<?php echo WEB_ROOT; ?>/public/assets/css/sidebar.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> | Admin Dashboard</title>
    <link href="<?php echo ASSETS_URL; ?>/css/bootstrap.min.css" rel="stylesheet">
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
                transform: scale(1.1);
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
            border: 1px solid var(--border-color);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.06);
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

        .item-list { display: flex; flex-direction: column; gap: 12px; }
        .list-item {
            padding: 14px;
            background: #f9fafb;
            border-left: 3px solid var(--primary-teal);
            border-radius: 8px;
        }
        .list-item-time { font-size: 12px; color: var(--text-light); margin-bottom: 5px; }
        .list-item-title { font-weight: 600; color: var(--text-dark); font-size: 14px; }
        .list-item-subtitle { font-size: 12px; color: var(--text-light); }
        .empty-state { text-align: center; padding: 40px 20px; color: var(--text-light); }
        .card-footer-custom {
            padding: 14px 20px;
            border-top: 1px solid var(--border-color);
            text-align: center;
        }
        .footer-link { color: var(--primary-teal); text-decoration: none; font-size: 12px; font-weight: 600; }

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
    <canvas id="space-canvas"></canvas>

    <div class="dashboard-wrapper">
        <!-- Sidebar -->
        <?php require_once __DIR__ . '/../../private/includes/sidebar.php'; ?>

        <!-- Main Content -->
        <main class="main-content">
            <div class="container-dashboard">
                <!-- Page Header -->
                <div class="page-header">
                    <h1>Dashboard</h1>
                    <p>Welcome back, <?php echo htmlspecialchars($_SESSION['user_name']); ?>!</p>
                </div>

                <!-- Statistics Grid -->
                <div class="stats-grid">
                    <!-- TOTAL USERS SECTION -->
                    <div class="stat-card">
                        <div class="stat-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" fill="none"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z"/><path d="M5 20v-1a7 7 0 0 1 14 0v1"/></svg></div>
                        <div class="stat-label">Admin Users</div>
                        <div class="stat-value"><?php echo number_format($stats['users_by_role']['admin']); ?></div>
                        <div class="stat-subtitle">System administrators</div>
                        <a href="<?php echo WEB_ROOT; ?>/admin/manage_users.php?type=admin" class="stat-link">Manage →</a>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" fill="none"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></div>
                        <div class="stat-label">Doctors</div>
                        <div class="stat-value"><?php echo number_format($stats['users_by_role']['doctor']); ?></div>
                        <div class="stat-subtitle">Medical practitioners</div>
                        <a href="<?php echo WEB_ROOT; ?>/admin/manage_users.php?type=doctor" class="stat-link">Manage →</a>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" fill="none"><path d="M16 20V4a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/><rect x="2" y="8" width="20" height="12" rx="2"/><path d="M6 12h.01M10 12h.01M14 12h.01M18 12h.01"/></svg></div>
                        <div class="stat-label">Staff</div>
                        <div class="stat-value"><?php echo number_format($stats['users_by_role']['staff']); ?></div>
                        <div class="stat-subtitle">Support staff</div>
                        <a href="<?php echo WEB_ROOT; ?>/admin/manage_users.php?type=staff" class="stat-link">Manage →</a>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
  <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
</svg>
</div>
                        <div class="stat-label">Students</div>
                        <div class="stat-value"><?php echo number_format($stats['users_by_role']['student']); ?></div>
                        <div class="stat-subtitle">Registered students</div>
                        <a href="<?php echo WEB_ROOT; ?>/admin/manage_students.php" class="stat-link">View →</a>
                    </div>

                    <!-- APPOINTMENTS SECTION -->
                    <div class="stat-card">
                        <div class="stat-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" fill="none"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/></svg></div>
                        <div class="stat-label">Appointments Today</div>
                        <div class="stat-value"><?php echo number_format($stats['appointments']['today']); ?></div>
                        <div class="stat-subtitle">Scheduled & completed</div>
                        <a href="<?php echo WEB_ROOT; ?>/admin/manage_appointments.php" class="stat-link">View →</a>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
  <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5m-9-6h.008v.008H12v-.008ZM12 15h.008v.008H12V15Zm0 2.25h.008v.008H12v-.008ZM9.75 15h.008v.008H9.75V15Zm0 2.25h.008v.008H9.75v-.008ZM7.5 15h.008v.008H7.5V15Zm0 2.25h.008v.008H7.5v-.008Zm6.75-4.5h.008v.008h-.008v-.008Zm0 2.25h.008v.008h-.008V15Zm0 2.25h.008v.008h-.008v-.008Zm2.25-4.5h.008v.008H16.5v-.008Zm0 2.25h.008v.008H16.5V15Z" />
</svg>
</div>
                        <div class="stat-label">This Week</div>
                        <div class="stat-value"><?php echo number_format($stats['appointments']['this_week']); ?></div>
                        <div class="stat-subtitle">Weekly appointments</div>
                        <a href="<?php echo WEB_ROOT; ?>/admin/manage_appointments.php" class="stat-link">View →</a>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" fill="none"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/></svg></div>
                        <div class="stat-label">This Month</div>
                        <div class="stat-value"><?php echo number_format($stats['appointments']['this_month']); ?></div>
                        <div class="stat-subtitle">Monthly appointments</div>
                        <a href="<?php echo WEB_ROOT; ?>/admin/manage_appointments.php" class="stat-link">View →</a>
                    </div>

                    <!-- CONSULTATIONS & PRESCRIPTIONS -->
                    <div class="stat-card">
                        <div class="stat-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" fill="none"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/><path d="M10 9H8"/></svg></div>
                        <div class="stat-label">Total Consultations</div>
                        <div class="stat-value"><?php echo number_format($stats['consultations']); ?></div>
                        <div class="stat-subtitle">Consultation records</div>
                        <a href="<?php echo WEB_ROOT; ?>/admin/consultations.php" class="stat-link">View →</a>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" fill="none"><path d="M10.5 20H18a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-6v5"/><path d="M14 2v4a2 2 0 0 1-2 2h-4a2 2 0 0 1-2-2V4Z"/><path d="M10 14v6"/><path d="M13 17h-6"/></svg></div>
                        <div class="stat-label">Total Prescriptions</div>
                        <div class="stat-value"><?php echo number_format($stats['prescriptions']); ?></div>
                        <div class="stat-subtitle">Active & filled</div>
                        <a href="<?php echo WEB_ROOT; ?>/admin/manage_prescriptions.php" class="stat-link">View →</a>
                    </div>
                </div>

                <!-- Recent Activities Section -->
                <div style="margin-top: 40px;">
                    <div class="dashboard-card">
                        <div class="card-header-custom">
                            <h5>🔔 Recent Activities (Last 10)</h5>
                        </div>
                        <div class="card-body-custom">
                            <?php if (!empty($recent_activity)): ?>
                                <div class="item-list">
                                    <?php foreach ($recent_activity as $activity): ?>
                                        <div class="list-item">
                                            <div class="list-item-time"><?php echo date('M d, H:i', strtotime($activity['timestamp'])); ?></div>
                                            <div class="list-item-title">
                                                <?php 
                                                $user_name = $activity['first_name'] && $activity['last_name'] 
                                                    ? htmlspecialchars($activity['first_name'] . ' ' . $activity['last_name']) 
                                                    : 'System';
                                                echo $user_name;
                                                ?>
                                            </div>
                                            <div class="list-item-subtitle">
                                                <?php echo htmlspecialchars($activity['action_type']); ?> 
                                                — <?php echo htmlspecialchars($activity['entity_type']); ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="empty-state">No recent activities</div>
                            <?php endif; ?>
                        </div>
                        <div class="card-footer-custom">
                            <a href="<?php echo WEB_ROOT; ?>/admin/audit_logs.php" class="footer-link">View full activity log →</a>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="<?php echo ASSETS_URL; ?>/js/jquery-3.6.0.min.js"></script>
    <script src="<?php echo ASSETS_URL; ?>/js/dashboard.js"></script>
    <script>
        // Set active menu item based on current page
        document.addEventListener('DOMContentLoaded', function() {
            const currentPath = window.location.pathname;
            const currentPage = currentPath.split('/').pop() || 'dashboard.php';
            const currentUrl = window.location.href;
            // Remove all active classes first
            document.querySelectorAll('.menu-item').forEach(item => {
                item.classList.remove('active');
            });
            // Check each menu item
            document.querySelectorAll('.menu-item').forEach(item => {
                const href = item.getAttribute('href');
                if (href) {
                    // Check if current URL matches the menu item href
                    if (currentUrl.includes(href.split('?')[0])) {
                        // For pages with query params, do exact match
                        if (href.includes('?')) {
                            if (currentUrl.includes(href)) {
                                item.classList.add('active');
                            }
                        } else {
                            // For pages without query params
                            const itemPage = href.split('/').pop().split('?')[0];
                            if (itemPage === currentPage || (currentPage === '' && itemPage === 'dashboard.php')) {
                                item.classList.add('active');
                            }
                        }
                    }
                }
            });

            // Logout confirmation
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

        // Canvas Background Animation
        const canvas = document.getElementById('space-canvas');
        const ctx = canvas.getContext('2d');
        let stars = [];
        let shootingStars = [];

        function init() {
            canvas.width = window.innerWidth;
            canvas.height = window.innerHeight;
            stars = [];
            for (let i = 0; i < 300; i++) {
                stars.push({
                    x: Math.random() * canvas.width,
                    y: Math.random() * canvas.height,
                    size: Math.random() * 1.5,
                    opacity: Math.random(),
                    speed: Math.random() * 0.05,
                    twinkle: Math.random() * 0.02
                });
            }
        }

        class ShootingStar {
            constructor() {
                this.reset();
            }
            reset() {
                this.x = Math.random() * canvas.width;
                this.y = 0;
                this.len = (Math.random() * 80) + 10;
                this.speed = (Math.random() * 10) + 5;
                this.active = true;
            }
            draw() {
                ctx.strokeStyle = "rgba(255, 255, 255, 0.3)";
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.moveTo(this.x, this.y);
                ctx.lineTo(this.x - this.len, this.y + this.len);
                ctx.stroke();
            }
            update() {
                this.x -= this.speed;
                this.y += this.speed;
                if (this.y > canvas.height || this.x < 0) {
                    this.active = false;
                }
            }
        }

        function animate() {
            ctx.fillStyle = "rgb(11, 11, 14)";
            ctx.fillRect(0, 0, canvas.width, canvas.height);

            const gradient = ctx.createRadialGradient(
                canvas.width / 2, canvas.height / 2, 0,
                canvas.width / 2, canvas.height / 2, canvas.width
            );
            gradient.addColorStop(0, '#0B0B0E');
            gradient.addColorStop(1, '#0B0B0E');
            ctx.fillStyle = gradient;
            ctx.fillRect(0, 0, canvas.width, canvas.height);

            stars.forEach(star => {
                star.opacity += star.twinkle;
                if (star.opacity > 0.8 || star.opacity < 0.3) star.twinkle *= -1;

                star.x -= star.speed;
                if (star.x < 0) star.x = canvas.width;

                ctx.fillStyle = `rgba(255, 255, 255, ${star.opacity * 0.4})`;
                ctx.beginPath();
                ctx.arc(star.x, star.y, star.size, 0, Math.PI * 2);
                ctx.fill();
            });

            if (Math.random() < 0.002 && shootingStars.length < 1) {
                shootingStars.push(new ShootingStar());
            }

            shootingStars.forEach((s, index) => {
                s.update();
                s.draw();
                if (!s.active) shootingStars.splice(index, 1);
            });

            requestAnimationFrame(animate);
        }

        window.addEventListener('resize', init);
        init();
        animate();
    </script>
</body>
</html>

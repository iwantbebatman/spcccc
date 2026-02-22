<?php
/**
 * Doctor - Manage Appointments Page
 * 
 * Purpose: View and manage appointments for this doctor
 * Features: Schedule appointments (via modal), update status, reschedule
 * 
 * Security: Doctor can only manage their own appointments
 */

require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_DOCTOR);

$page_title = 'Manage Appointments';
$user_id = $_SESSION['user_id'];
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all'; // Default to 'all'
$today = date('Y-m-d');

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

// Get appointments for this doctor
$appointments = [];
try {
    $query = "SELECT 
                a.appointment_id,
                CONCAT(u.first_name, ' ', u.last_name) as patient_name,
                a.appointment_date,
                a.appointment_time,
                a.status,
                a.reason_for_visit,
                a.notes
              FROM appointments a
              JOIN students_patients sp ON a.student_patient_id = sp.student_patient_id
              JOIN users u ON sp.user_id = u.user_id
              WHERE a.doctor_id = :doctor_id";
    
    // Sub-tabs: Today, Upcoming, Completed, Cancelled
    if ($filter === 'today') {
        $query .= " AND DATE(a.appointment_date) = :date";
    } elseif ($filter === 'upcoming') {
        $query .= " AND DATE(a.appointment_date) >= :date AND a.status IN ('scheduled', 'ongoing')";
    } elseif ($filter === 'completed') {
        $query .= " AND a.status = 'completed'";
    } elseif ($filter === 'cancelled') {
        $query .= " AND a.status = 'cancelled'";
    }
    
    $query .= " ORDER BY a.appointment_date DESC, a.appointment_time DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
    if ($filter === 'today' || $filter === 'upcoming') {
        $stmt->bindParam(':date', $today, PDO::PARAM_STR);
    }
    
    $stmt->execute();
    $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Appointments Query Error: ' . $e->getMessage());
}

// Get doctor's patients for the modal form
$patients = [];
try {
    if ($doctor_id) {
        $query = "SELECT DISTINCT sp.student_patient_id, u.first_name, u.last_name
                  FROM consultations c
                  INNER JOIN students_patients sp ON c.student_patient_id = sp.student_patient_id
                  INNER JOIN users u ON sp.user_id = u.user_id
                  WHERE c.doctor_id = :doctor_id
                  ORDER BY u.first_name, u.last_name";
        
        $stmt = $conn->prepare($query);
        $stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
        $stmt->execute();
        $patients = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log('Patients Query Error: ' . $e->getMessage());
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
    <link rel="stylesheet" href="<?php echo WEB_ROOT; ?>/public/assets/css/sidebar.css">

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

        @keyframes pulse {
            0%, 100% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.1);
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
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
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

        .page-header-content {
            position: relative;
            z-index: 1;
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
        }

        .page-header p {
            color: var(--text-gray);
            font-size: 14px;
            font-weight: 400;
        }

        .container-dashboard {
            max-width: 1320px;
            margin: 0 auto;
            padding: 0 24px;
        }

        .btn-back {
            position: relative;
            z-index: 1;
            background: var(--white);
            border: 1px solid var(--border-color);
            color: var(--text-dark);
            padding: 10px 20px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            font-size: 13px;
            transition: all 0.3s ease;
        }

        .btn-back:hover {
            background: var(--primary-teal);
            color: var(--white);
            border-color: var(--primary-teal);
            transform: translateX(4px);
        }

        .dashboard-card {
            background: linear-gradient(135deg, #ffffff 0%, rgba(0, 172, 177, 0.03) 100%);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(0, 172, 177, 0.15);
            border-radius: 12px;
            overflow: hidden;
            transition: all 0.3s ease;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.08);
            margin-bottom: 24px;
            animation: fadeInUp 0.6s ease-out;
        }

        .dashboard-card:hover {
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.08) 0%, rgba(31, 108, 117, 0.04) 100%);
            border-color: rgba(0, 172, 177, 0.4);
            transform: translateY(-8px);
            box-shadow: 0 20px 40px rgba(0, 172, 177, 0.2), inset 0 0 30px rgba(0, 172, 177, 0.05);
        }

        .card-header-custom {
            padding: 20px;
            border-bottom: 1px solid var(--border-color);
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.06) 0%, rgba(31, 108, 117, 0.03) 100%);
        }

        .card-header-custom h5 {
            font-size: 15px;
            font-weight: 700;
            margin: 0;
            color: var(--text-dark);
        }

        .card-body-custom {
            padding: 20px;
        }

        .item-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .list-item {
            padding: 14px;
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.04) 0%, rgba(31, 108, 117, 0.02) 100%);
            border-left: 3px solid var(--primary-teal);
            border-radius: 8px;
            transition: all 0.2s ease;
        }

        .list-item:hover {
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.08) 0%, rgba(31, 108, 117, 0.04) 100%);
            border-left-color: var(--text-dark);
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
            margin-bottom: 6px;
        }

        .status-badge {
            display: inline-block;
            padding: 4px 10px;
            background: rgba(0, 172, 177, 0.15);
            border-radius: 6px;
            font-size: 10px;
            font-weight: 600;
            color: var(--primary-teal);
        }

        .status-badge.scheduled {
            background: rgba(244, 63, 94, 0.15);
            color: #ef4444;
        }

        .status-badge.completed {
            background: rgba(16, 185, 129, 0.15);
            color: #10b981;
        }

        .status-badge.cancelled {
            background: rgba(153, 102, 51, 0.15);
            color: #996633;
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

        .btn-book-appointment {
            background: var(--primary-teal);
            color: var(--white);
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 13px;
            cursor: pointer;
            transition: all 0.3s ease;
            white-space: nowrap;
        }

        .btn-book-appointment:hover {
            background: var(--teal-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 172, 177, 0.3);
        }

        /* Modal Styles */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            animation: fadeIn 0.3s ease;
        }

        .modal-overlay.show {
            display: flex;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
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

        .modal-content {
            background: var(--white);
            border-radius: 16px;
            max-width: 600px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: slideUp 0.3s ease;
        }

        .modal-header {
            padding: 24px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.06) 0%, rgba(31, 108, 117, 0.03) 100%);
        }

        .modal-header h2 {
            font-size: 18px;
            font-weight: 700;
            color: var(--text-dark);
            margin: 0;
        }

        .modal-close-btn {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: var(--text-light);
            transition: color 0.2s ease;
        }

        .modal-close-btn:hover {
            color: var(--text-dark);
        }

        .modal-body {
            padding: 24px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group:last-child {
            margin-bottom: 0;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 8px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px 14px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-size: 13px;
            color: var(--text-dark);
            background: var(--white);
            font-family: 'Inter', sans-serif;
            transition: all 0.2s ease;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--primary-teal);
            box-shadow: 0 0 0 3px rgba(0, 172, 177, 0.1);
        }

        .form-group textarea {
            resize: vertical;
            min-height: 80px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        .modal-footer {
            padding: 20px 24px;
            border-top: 1px solid var(--border-color);
            display: flex;
            gap: 12px;
            justify-content: flex-end;
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.03) 0%, rgba(31, 108, 117, 0.01) 100%);
        }

        .modal-btn {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .modal-btn-primary {
            background: var(--primary-teal);
            color: var(--white);
        }

        .modal-btn-primary:hover {
            background: var(--teal-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 172, 177, 0.2);
        }

        .modal-btn-secondary {
            background: var(--white);
            color: var(--text-dark);
            border: 1px solid var(--border-color);
        }

        .modal-btn-secondary:hover {
            background: var(--bg-primary);
            border-color: var(--primary-teal);
            color: var(--primary-teal);
        }

        .alert {
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 13px;
            font-weight: 500;
            animation: slideUp 0.3s ease;
        }

        .alert-success {
            background: rgba(16, 185, 129, 0.08);
            border: 1px solid rgba(16, 185, 129, 0.2);
            color: #10b981;
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.08);
            border: 1px solid rgba(239, 68, 68, 0.2);
            color: #dc2626;
        }

        .empty-patients-message {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-light);
        }

        .empty-patients-message p {
            margin: 8px 0;
            font-size: 13px;
        }

        /* Filter Tabs Styles */
        .filter-tabs {
            display: flex;
            gap: 8px;
            margin-bottom: 24px;
            border-bottom: 2px solid var(--border-color);
            overflow-x: auto;
            padding-bottom: 0;
        }

        .filter-tab {
            padding: 12px 20px;
            background: none;
            border: none;
            border-bottom: 3px solid transparent;
            color: var(--text-light);
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            white-space: nowrap;
            font-family: 'Inter', sans-serif;
        }

        .filter-tab:hover {
            color: var(--text-dark);
        }

        .filter-tab.active {
            color: var(--primary-teal);
            border-bottom-color: var(--primary-teal);
        }

        @media (max-width: 768px) {
            .filter-tabs {
                gap: 4px;
            }

            .filter-tab {
                padding: 10px 14px;
                font-size: 12px;
            }
        }
            .main-content {
                margin-left: 280px;
            }

            .container-dashboard {
                padding: 0 20px;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding-top: 20px;
            }

            .page-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 16px;
                padding: 30px 20px;
                margin-bottom: 30px;
            }

            .page-header h1 {
                font-size: 1.8rem;
            }

            .page-header p {
                font-size: 13px;
            }

            .btn-book-appointment {
                width: 100%;
            }

            .container-dashboard {
                padding: 0 16px;
            }

            .form-row {
                grid-template-columns: 1fr;
            }

            .modal-content {
                width: 95%;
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
                    <div class="page-header-content">
                        <h1>📅 Manage Appointments</h1>
                        <p>View and manage all your appointments</p>
                    </div>
                    <button class="btn-book-appointment" id="bookAppointmentBtn">
                        ➕ Book Appointment
                    </button>
                </div>

                <!-- Appointments List Card -->
                <div class="dashboard-card">
                    <div class="card-header-custom">
                        <h5>Your Appointments</h5>
                    </div>
                    
                    <!-- Filter Tabs -->
                    <div style="padding: 20px 20px 0 20px;">
                        <div class="filter-tabs">
                            <button class="filter-tab <?php echo $filter === 'all' ? 'active' : ''; ?>" onclick="filterAppointments('all')">
                                📅 All
                            </button>
                            <button class="filter-tab <?php echo $filter === 'today' ? 'active' : ''; ?>" onclick="filterAppointments('today')">
                                🕐 Today
                            </button>
                            <button class="filter-tab <?php echo $filter === 'upcoming' ? 'active' : ''; ?>" onclick="filterAppointments('upcoming')">
                                ⏳ Upcoming
                            </button>
                            <button class="filter-tab <?php echo $filter === 'completed' ? 'active' : ''; ?>" onclick="filterAppointments('completed')">
                                ✓ Completed
                            </button>
                            <button class="filter-tab <?php echo $filter === 'cancelled' ? 'active' : ''; ?>" onclick="filterAppointments('cancelled')">
                                ✕ Cancelled
                            </button>
                        </div>
                    </div>
                    
                    <div class="card-body-custom">
                        <?php if (!empty($appointments)): ?>
                            <div class="item-list">
                                <?php foreach ($appointments as $apt): ?>
                                    <div class="list-item">
                                        <div class="list-item-time">
                                            <?php echo date('M d, Y • h:i A', strtotime($apt['appointment_date'] . ' ' . $apt['appointment_time'])); ?>
                                        </div>
                                        <div class="list-item-title">
                                            <?php echo htmlspecialchars($apt['patient_name']); ?>
                                        </div>
                                        <div class="list-item-subtitle">
                                            Reason: <?php echo htmlspecialchars($apt['reason_for_visit'] ?? 'Not specified'); ?>
                                        </div>
                                        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 8px; flex-wrap: wrap; gap: 8px;">
                                            <span class="status-badge <?php echo strtolower($apt['status']); ?>">
                                                <?php echo htmlspecialchars(ucfirst($apt['status'])); ?>
                                            </span>
                                            <?php if (in_array($apt['status'], ['scheduled', 'ongoing'], true) && (strtotime($apt['appointment_date'] . ' ' . $apt['appointment_time']) >= strtotime('today'))): ?>
                                                <a href="<?php echo htmlspecialchars(WEB_ROOT . '/public/doctor/consultation.php?appointment_id=' . (int)$apt['appointment_id']); ?>" class="btn btn-sm btn-primary" style="background: var(--primary-teal); border: none; padding: 6px 14px; border-radius: 8px; color: #fff; text-decoration: none; font-size: 12px; font-weight: 600;"><?php echo $apt['status'] === 'ongoing' ? 'Continue' : 'Start Consultation'; ?></a>
                                            <?php elseif ($apt['status'] === 'completed'): ?>
                                                <span style="font-size: 11px; color: var(--text-light);">Completed</span>
                                            <?php endif; ?>
                                            <?php if (!empty($apt['notes'])): ?>
                                                <span style="font-size: 11px; color: var(--text-light);">
                                                    Notes: <?php echo htmlspecialchars(substr($apt['notes'], 0, 40)); ?>...
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <div class="empty-state-icon">📅</div>
                                <p>No appointments found</p>
                                <p style="margin-top: 8px; font-size: 12px;">You don't have any appointments scheduled yet.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Book Appointment Modal -->
    <div class="modal-overlay" id="appointmentModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>📅 Book New Appointment</h2>
                <button class="modal-close-btn" id="closeModalBtn">&times;</button>
            </div>
            <div class="modal-body">
                <div id="modalAlert"></div>
                
                <?php if (!empty($patients)): ?>
                    <form id="appointmentForm" method="POST">
                        <!-- Patient Selection -->
                        <div class="form-group">
                            <label for="patient">👤 Select Patient *</label>
                            <select id="patient" name="patient_id" required>
                                <option value="">Choose a patient...</option>
                                <?php foreach ($patients as $patient): ?>
                                    <option value="<?php echo $patient['student_patient_id']; ?>">
                                        <?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Date and Time Row -->
                        <div class="form-row">
                            <div class="form-group">
                                <label for="appointment_date">📆 Appointment Date *</label>
                                <input type="date" id="appointment_date" name="appointment_date" required>
                            </div>
                            <div class="form-group">
                                <label for="appointment_time">⏰ Appointment Time *</label>
                                <input type="time" id="appointment_time" name="appointment_time" required>
                            </div>
                        </div>

                        <!-- Appointment Type -->
                        <div class="form-group">
                            <label for="appointment_type">🏥 Appointment Type *</label>
                            <select id="appointment_type" name="appointment_type" required>
                                <option value="">Select type...</option>
                                <option value="Consultation">Consultation</option>
                                <option value="Follow-up">Follow-up</option>
                                <option value="Check-up">Check-up</option>
                                <option value="Treatment">Treatment</option>
                            </select>
                        </div>

                        <!-- Notes -->
                        <div class="form-group">
                            <label for="notes">📋 Notes &amp; Remarks</label>
                            <textarea id="notes" name="notes" placeholder="Add any additional notes or remarks about this appointment..."></textarea>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="empty-patients-message">
                        <p style="font-size: 16px; font-weight: 600; color: var(--text-dark);">📋 No Patients Available</p>
                        <p>You don't have any patients yet. Patients will appear here after their first consultation.</p>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (!empty($patients)): ?>
                <div class="modal-footer">
                    <button type="button" class="modal-btn modal-btn-secondary" id="cancelBtn">Cancel</button>
                    <button type="button" class="modal-btn modal-btn-primary" id="submitBtn">✓ Schedule Appointment</button>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Bootstrap JS from CDN -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function filterAppointments(filter) {
            // Redirect with filter parameter
            window.location.href = '?filter=' + filter;
        }

        document.addEventListener('DOMContentLoaded', function() {
            const modal = document.getElementById('appointmentModal');
            const bookBtn = document.getElementById('bookAppointmentBtn');
            const closeBtn = document.getElementById('closeModalBtn');
            const cancelBtn = document.getElementById('cancelBtn');
            const submitBtn = document.getElementById('submitBtn');
            const appointmentForm = document.getElementById('appointmentForm');
            const modalAlert = document.getElementById('modalAlert');

            // Open modal
            bookBtn.addEventListener('click', function() {
                modal.classList.add('show');
                document.body.style.overflow = 'hidden';
            });

            // Close modal
            function closeModal() {
                modal.classList.remove('show');
                document.body.style.overflow = 'auto';
                appointmentForm?.reset();
                modalAlert.innerHTML = '';
            }

            closeBtn.addEventListener('click', closeModal);
            cancelBtn?.addEventListener('click', closeModal);

            // Close modal on overlay click
            modal.addEventListener('click', function(e) {
                if (e.target === modal) {
                    closeModal();
                }
            });

            // Handle form submission
            if (submitBtn) {
                submitBtn.addEventListener('click', function() {
                    if (appointmentForm.checkValidity() === false) {
                        e.preventDefault();
                        e.stopPropagation();
                        appointmentForm.classList.add('was-validated');
                        return;
                    }

                    // Collect form data
                    const formData = new FormData(appointmentForm);
                    const data = {
                        patient_id: formData.get('patient_id'),
                        appointment_date: formData.get('appointment_date'),
                        appointment_time: formData.get('appointment_time'),
                        appointment_type: formData.get('appointment_type'),
                        notes: formData.get('notes')
                    };

                    // Submit via AJAX or form - using form submission for now
                    // You can replace this with AJAX if you have a dedicated API endpoint
                    submitBtn.disabled = true;
                    submitBtn.textContent = '⏳ Scheduling...';

                    // For now, we'll create a hidden form to submit
                    const tempForm = document.createElement('form');
                    tempForm.method = 'POST';
                    tempForm.style.display = 'none';
                    
                    for (const [key, value] of Object.entries(data)) {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = key;
                        input.value = value;
                        tempForm.appendChild(input);
                    }

                    document.body.appendChild(tempForm);
                    tempForm.submit();
                });
            }

            // Sidebar active menu item highlighting
            const currentPath = window.location.pathname;
            const currentPage = currentPath.split('/').pop() || 'manage_appointments.php';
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

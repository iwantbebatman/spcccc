<?php
/**
 * Staff Dashboard
 *
 * Staff is the link between students and doctors, responsible for:
 * - Record maintenance, scheduling, and basic support
 *
 * Features:
 * - Pending appointment requests
 * - Upcoming scheduled appointments
 * - Quick stats: total students, appointments today, pending prescriptions
 * - Notifications (new registration, student updates)
 *
 * Security:
 * - Role-based access control (ROLE_STAFF only)
 * - All queries use PDO prepared statements
 * - Output sanitization with htmlspecialchars()
 */

require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_STAFF);

$user_id = $_SESSION['user_id'];
$page_title = 'Staff Dashboard';

$stats = [
    'total_students' => 0,
    'appointments_today' => 0,
    'pending_prescriptions' => 0,
    'pending_requests' => 0,
];

$pending_appointments = [];
$upcoming_appointments = [];
$notifications = [];

try {
    $conn = getDBConnection();

    // Total students registered
    $stmt = $conn->query("SELECT COUNT(*) as c FROM students_patients WHERE status = 'active'");
    $stats['total_students'] = (int) $stmt->fetch(PDO::FETCH_ASSOC)['c'];

    // Appointments today (scheduled + ongoing)
    $stmt = $conn->query("SELECT COUNT(*) as c FROM appointments WHERE DATE(appointment_date) = CURDATE() AND status IN ('scheduled', 'ongoing')");
    $stats['appointments_today'] = (int) $stmt->fetch(PDO::FETCH_ASSOC)['c'];

    // Pending prescriptions (issued, not yet filled)
    $stmt = $conn->query("SELECT COUNT(*) as c FROM prescriptions WHERE status = 'issued'");
    $stats['pending_prescriptions'] = (int) $stmt->fetch(PDO::FETCH_ASSOC)['c'];

    // Pending appointment requests (awaiting staff approval)
    $stmt = $conn->query("SELECT COUNT(*) as c FROM appointments WHERE status = 'pending'");
    $stats['pending_requests'] = (int) $stmt->fetch(PDO::FETCH_ASSOC)['c'];

    // Upcoming scheduled (for display)
    $stmt = $conn->query("SELECT COUNT(*) as c FROM appointments WHERE status IN ('scheduled', 'ongoing') AND DATE(appointment_date) >= CURDATE()");
    $stats['upcoming_scheduled'] = (int) $stmt->fetch(PDO::FETCH_ASSOC)['c'];

    // Pending appointment requests list (awaiting approval - show first)
    $query = "SELECT a.appointment_id, CONCAT(u.first_name, ' ', u.last_name) as patient_name,
              a.appointment_date, a.appointment_time, a.status, a.reason_for_visit,
              CONCAT(du.first_name, ' ', du.last_name) as doctor_name
              FROM appointments a
              JOIN students_patients sp ON a.student_patient_id = sp.student_patient_id
              JOIN users u ON sp.user_id = u.user_id
              LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
              LEFT JOIN users du ON d.user_id = du.user_id
              WHERE a.status IN ('pending', 'scheduled', 'ongoing') AND (a.status = 'pending' OR DATE(a.appointment_date) >= CURDATE())
              ORDER BY a.status = 'pending' DESC, a.appointment_date ASC, a.appointment_time ASC
              LIMIT 5";
    $stmt = $conn->query($query);
    $pending_appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Upcoming scheduled appointments (next 5)
    $query = "SELECT a.appointment_id, CONCAT(u.first_name, ' ', u.last_name) as patient_name,
              a.appointment_date, a.appointment_time, a.status, a.reason_for_visit,
              CONCAT(du.first_name, ' ', du.last_name) as doctor_name
              FROM appointments a
              JOIN students_patients sp ON a.student_patient_id = sp.student_patient_id
              JOIN users u ON sp.user_id = u.user_id
              LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
              LEFT JOIN users du ON d.user_id = du.user_id
              WHERE a.status = 'scheduled' AND DATE(a.appointment_date) >= CURDATE()
              ORDER BY a.appointment_date ASC, a.appointment_time ASC
              LIMIT 5";
    $stmt = $conn->query($query);
    $upcoming_appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Notifications: new registrations (students created in last 7 days)
    $stmt = $conn->query("SELECT COUNT(*) as c FROM students_patients WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
    $new_registrations = (int) $stmt->fetch(PDO::FETCH_ASSOC)['c'];

    // Student updates (updated in last 7 days)
    $stmt = $conn->query("SELECT COUNT(*) as c FROM students_patients WHERE updated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) AND updated_at != created_at");
    $student_updates = (int) $stmt->fetch(PDO::FETCH_ASSOC)['c'];

    if ($new_registrations > 0) {
        $notifications[] = ['type' => 'registration', 'msg' => $new_registrations . ' new student(s) registered this week', 'icon' => '📋', 'link' => WEB_ROOT . '/public/staff/students.php'];
    }
    if ($student_updates > 0) {
        $notifications[] = ['type' => 'update', 'msg' => $student_updates . ' student record(s) updated this week', 'icon' => '✏️', 'link' => WEB_ROOT . '/public/staff/students.php'];
    }
    if ($stats['pending_requests'] > 0) {
        $notifications[] = ['type' => 'appointment', 'msg' => $stats['pending_requests'] . ' appointment request(s) awaiting approval', 'icon' => '📅', 'link' => WEB_ROOT . '/public/staff/appointments.php?status=pending'];
    }
    if ($stats['pending_prescriptions'] > 0) {
        $notifications[] = ['type' => 'prescription', 'msg' => $stats['pending_prescriptions'] . ' prescription(s) pending fill', 'icon' => '💊'];
    }

} catch (Exception $e) {
    error_log('Staff Dashboard: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title><?php echo isset($page_title) ? htmlspecialchars($page_title) . ' - ' . APP_NAME : APP_NAME; ?></title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/style.css">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');

        :root {
            --primary-teal: #00ACB1;
            --teal-dark: #013047;
            --text-dark: #013047;
            --text-gray: #47878E;
            --text-light: #70A2A7;
            --border-color: #D5E4E6;
            --white: #ffffff;
            --bg-primary: #f0f5f7;
            --gradient-1: linear-gradient(135deg, #00ACB1 0%, #1F6C75 100%);
        }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.1); }
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', 'Segoe UI', sans-serif; }
        html, body { height: 100%; background-color: var(--bg-primary); color: var(--text-dark); overflow-x: hidden; }
        body { background: linear-gradient(135deg, #f0f5f7 0%, #e8ecf1 100%); }

        .dashboard-wrapper { min-height: 100vh; display: flex; flex-direction: row; background-color: var(--bg-primary); }
        .main-content { margin-left: 280px; flex: 1; transition: margin-left 0.3s ease; padding-top: 40px; padding-bottom: 40px; background: linear-gradient(180deg, #f0f5f7 0%, #e8ecf1 100%); }

        .page-header {
            text-align: left; margin-bottom: 40px; padding: 40px;
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.08) 0%, rgba(31, 108, 117, 0.04) 100%);
            border-radius: 16px; border: 1px solid var(--border-color);
            box-shadow: 0 4px 20px rgba(0, 172, 177, 0.1);
            animation: fadeInUp 0.6s ease-out;
            position: relative; overflow: hidden;
        }
        .page-header::before {
            content: ''; position: absolute; top: -50%; right: -10%;
            width: 300px; height: 300px;
            background: radial-gradient(circle, rgba(0, 172, 177, 0.15) 0%, transparent 70%);
            border-radius: 50%; pointer-events: none; animation: pulse 3s ease-in-out infinite;
        }
        .page-header h1 {
            font-size: 2.2rem; font-weight: 700; background: var(--gradient-1);
            -webkit-background-clip: text; -webkit-text-fill-color: transparent;
            background-clip: text; margin-bottom: 6px; position: relative; z-index: 1;
        }
        .page-header p { color: var(--text-gray); font-size: 14px; position: relative; z-index: 1; }

        .container-dashboard { max-width: 1320px; margin: 0 auto; padding: 0 24px; }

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
        .stat-card:hover { box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08); }
        .stat-card .stat-label {
            grid-area: label;
            font-size: 11px; font-weight: 600; text-transform: uppercase;
            letter-spacing: 0.5px; color: #374151; margin: 0;
        }
        .stat-card .stat-value {
            grid-area: value;
            font-size: 2rem; font-weight: 700; color: var(--text-dark); margin: 0;
        }
        .stat-card .stat-icon {
            grid-area: icon; justify-self: end;
            width: 44px; height: 44px;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.35rem; color: #4b5563; background: #f3f4f6; border-radius: 10px;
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
        .dashboard-card:hover { box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08); }
        .card-header-custom {
            padding: 20px;
            border-bottom: 1px solid var(--border-color);
        }
        .card-header-custom h5 { font-size: 15px; font-weight: 700; margin: 0; color: var(--text-dark); }
        .card-body-custom { padding: 20px; max-height: 400px; overflow-y: auto; }
        .card-body-custom::-webkit-scrollbar { width: 6px; }
        .card-body-custom::-webkit-scrollbar-thumb { background: rgba(0, 172, 177, 0.3); border-radius: 3px; }

        .item-list { display: flex; flex-direction: column; gap: 12px; }
        .list-item {
            padding: 14px;
            background: #f9fafb;
            border-left: 3px solid var(--primary-teal);
            border-radius: 8px;
        }
        .list-item-time { font-size: 12px; color: var(--text-light); margin-bottom: 5px; font-weight: 500; }
        .list-item-title { font-weight: 600; color: var(--text-dark); margin-bottom: 4px; font-size: 14px; }
        .list-item-subtitle { font-size: 12px; color: var(--text-light); }

        .empty-state { text-align: center; padding: 40px 20px; color: var(--text-light); font-size: 14px; }

        .card-footer-custom {
            padding: 14px 20px;
            border-top: 1px solid var(--border-color);
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.03) 0%, rgba(31, 108, 117, 0.01) 100%);
            text-align: center;
        }
        .footer-link { color: var(--primary-teal); text-decoration: none; font-size: 12px; font-weight: 600; }
        .footer-link:hover { color: var(--text-dark); }

        .notification-item { padding: 12px 16px; background: #f9fafb; border-left: 3px solid var(--primary-teal); border-radius: 8px; margin-bottom: 8px; font-size: 14px; }
        .notification-item .notif-icon { margin-right: 8px; }

        @media (max-width: 768px) {
            .main-content { margin-left: 0; padding-top: 20px; }
            .page-header { padding: 30px 20px; }
            .page-header h1 { font-size: 1.8rem; }
            .content-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper staff-layout">
        <?php require_once INCLUDES_PATH . '/staff_sidebar.php'; ?>

        <main class="main-content">
            <div class="container-dashboard">
                <div class="page-header">
                    <h1>👥 Staff Dashboard</h1>
                    <p>Welcome back, <?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Staff'); ?>! You are the link between students and doctors.</p>
                </div>

                <!-- Quick Stats -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg></div>
                        <div class="stat-label">Total Students</div>
                        <div class="stat-value"><?php echo number_format($stats['total_students']); ?></div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" fill="none"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/></svg></div>
                        <div class="stat-label">Appointments Today</div>
                        <div class="stat-value"><?php echo number_format($stats['appointments_today']); ?></div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" fill="none"><path d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg></div>
                        <div class="stat-label">Pending Prescriptions</div>
                        <div class="stat-value"><?php echo number_format($stats['pending_prescriptions']); ?></div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" fill="none"><path d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg></div>
                        <div class="stat-label">Pending Approval</div>
                        <div class="stat-value"><?php echo number_format($stats['pending_requests']); ?></div>
                    </div>
                </div>

                <!-- Notifications -->
                <?php if (!empty($notifications)): ?>
                <div class="dashboard-card mb-4" style="border-left: 4px solid var(--primary-teal);">
                    <div class="card-header-custom">
                        <h5>🔔 Notifications</h5>
                    </div>
                    <div class="card-body-custom">
                        <?php foreach ($notifications as $n): ?>
                            <div class="notification-item">
                                <span class="notif-icon"><?php echo $n['icon']; ?></span>
                                <?php if (!empty($n['link'])): ?>
                                    <a href="<?php echo htmlspecialchars($n['link']); ?>" style="color: inherit; text-decoration: none;"><?php echo htmlspecialchars($n['msg']); ?></a>
                                <?php else: ?>
                                    <?php echo htmlspecialchars($n['msg']); ?>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Content Grid -->
                <div class="content-grid">
                    <!-- Pending Appointment Requests -->
                    <div class="dashboard-card">
                        <div class="card-header-custom" style="display: flex; justify-content: space-between; align-items: center;">
                            <h5>📋 Pending Appointment Requests</h5>
                            <a href="<?php echo WEB_ROOT; ?>/public/staff/appointments.php?status=scheduled" class="btn btn-sm" style="background: var(--primary-teal); color: #fff; text-decoration: none; padding: 6px 14px; border-radius: 8px; font-size: 12px; font-weight: 600;">View All</a>
                        </div>
                        <div class="card-body-custom">
                            <?php if (!empty($pending_appointments)): ?>
                                <div class="item-list">
                                    <?php foreach ($pending_appointments as $apt): ?>
                                        <div class="list-item">
                                            <div class="list-item-time">
                                                <?php echo date('M d, h:i A', strtotime($apt['appointment_date'] . ' ' . $apt['appointment_time'])); ?>
                                            </div>
                                            <div class="list-item-title">
                                                <?php echo htmlspecialchars($apt['patient_name']); ?>
                                                <?php if (!empty($apt['doctor_name'])): ?>
                                                    <span class="text-muted" style="font-size: 12px;"> → Dr. <?php echo htmlspecialchars($apt['doctor_name']); ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="list-item-subtitle">
                                                <?php echo htmlspecialchars($apt['reason_for_visit'] ?? 'Not specified'); ?>
                                            </div>
                                            <span class="badge" style="background: rgba(0, 172, 177, 0.15); color: var(--primary-teal); font-size: 10px;"><?php echo htmlspecialchars($apt['status']); ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="empty-state">No pending appointment requests</div>
                            <?php endif; ?>
                        </div>
                        <div class="card-footer-custom">
                            <a href="<?php echo WEB_ROOT; ?>/public/staff/appointments.php" class="footer-link">View all appointments →</a>
                        </div>
                    </div>

                    <!-- Upcoming Scheduled Appointments -->
                    <div class="dashboard-card">
                        <div class="card-header-custom" style="display: flex; justify-content: space-between; align-items: center;">
                            <h5>📆 Upcoming Scheduled Appointments</h5>
                            <a href="<?php echo WEB_ROOT; ?>/public/staff/appointments.php?status=scheduled" class="btn btn-sm" style="background: var(--primary-teal); color: #fff; text-decoration: none; padding: 6px 14px; border-radius: 8px; font-size: 12px; font-weight: 600;">View All</a>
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
                                                <?php if (!empty($apt['doctor_name'])): ?>
                                                    <span class="text-muted" style="font-size: 12px;"> → Dr. <?php echo htmlspecialchars($apt['doctor_name']); ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="list-item-subtitle">
                                                <?php echo htmlspecialchars($apt['reason_for_visit'] ?? 'Not specified'); ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="empty-state">No upcoming appointments scheduled</div>
                            <?php endif; ?>
                        </div>
                        <div class="card-footer-custom">
                            <a href="<?php echo WEB_ROOT; ?>/public/staff/appointments.php" class="footer-link">View all appointments →</a>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const currentPath = window.location.pathname;
            const currentPage = currentPath.split('/').pop() || 'dashboard.php';
            const currentUrl = window.location.href;

            document.querySelectorAll('.menu-item').forEach(item => item.classList.remove('active'));
            document.querySelectorAll('.menu-item').forEach(item => {
                const href = item.getAttribute('href');
                if (href) {
                    const itemPage = (href.split('/').pop() || '').split('?')[0];
                    if (itemPage === currentPage || (currentPage === '' && itemPage === 'dashboard.php')) {
                        item.classList.add('active');
                    }
                }
            });

            document.querySelectorAll('.logout-item').forEach(link => {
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

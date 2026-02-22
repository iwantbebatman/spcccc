<?php
/**
 * Doctor - New Appointment Page
 * 
 * Purpose: Schedule new appointments for patients
 * Features: Date/time picker, patient selection, notes, confirmation
 * 
 * Security: Doctor can only schedule appointments for their own patients
 */

require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_DOCTOR);

$page_title = 'Schedule Appointment';
$user_id = $_SESSION['user_id'];

// Get doctor's patients
$patients = [];
try {
    $conn = getDBConnection();
    $doctor_query = "SELECT doctor_id FROM doctors WHERE user_id = :user_id";
    $doctor_stmt = $conn->prepare($doctor_query);
    $doctor_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
    $doctor_stmt->execute();
    $doctor_result = $doctor_stmt->fetch(PDO::FETCH_ASSOC);
    $doctor_id = $doctor_result['doctor_id'] ?? null;
    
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

$success_message = '';
$error_message = '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="<?php echo WEB_ROOT; ?>/public/assets/css/sidebar.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> | Schedule Appointment</title>
    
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

        .form-card {
            background: var(--white);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            overflow: hidden;
            margin-bottom: 30px;
            box-shadow: 0 4px 12px rgba(0, 172, 177, 0.08);
            animation: fadeInUp 0.6s ease-out;
        }

        .form-header {
            padding: 20px 24px;
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.06) 0%, rgba(31, 108, 117, 0.03) 100%);
            border-bottom: 1px solid var(--border-color);
        }

        .form-header h2 {
            font-size: 16px;
            font-weight: 700;
            color: var(--text-dark);
            margin: 0;
        }

        .form-body {
            padding: 24px;
        }

        .form-group {
            margin-bottom: 24px;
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
            min-height: 100px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }
        }

        .button-group {
            display: flex;
            gap: 12px;
            margin-top: 24px;
            padding-top: 24px;
            border-top: 1px solid var(--border-color);
        }

        .btn {
            padding: 10px 20px;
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

        .btn-primary {
            background: var(--primary-teal);
            color: var(--white);
            border: 1px solid var(--primary-teal);
        }

        .btn-primary:hover {
            background: var(--teal-dark);
            border-color: var(--teal-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 172, 177, 0.2);
        }

        .btn-secondary {
            background: var(--white);
            color: var(--text-dark);
            border: 1px solid var(--border-color);
        }

        .btn-secondary:hover {
            background: var(--bg-primary);
            border-color: var(--primary-teal);
            color: var(--primary-teal);
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-light);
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

            .form-body {
                padding: 16px;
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
                    <h1>📅 Schedule Appointment</h1>
                    <p>Create a new appointment for your patients</p>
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

                <!-- Appointment Form Card -->
                <div class="form-card">
                    <div class="form-header">
                        <h2>📝 New Appointment Form</h2>
                    </div>
                    <div class="form-body">
                        <?php if (!empty($patients)): ?>
                            <form method="POST">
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

                                <!-- Action Buttons -->
                                <div class="button-group">
                                    <button type="submit" class="btn btn-primary">✓ Schedule Appointment</button>
                                    <button type="reset" class="btn btn-secondary">↻ Clear Form</button>
                                </div>
                            </form>
                        <?php else: ?>
                            <div class="empty-state">
                                <div class="empty-state-icon">📋</div>
                                <p style="font-size: 16px; font-weight: 600; color: var(--text-dark); margin-bottom: 8px;">No Patients Available</p>
                                <p>You don't have any patients yet. Patients will appear here after their first consultation.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const currentPath = window.location.pathname;
            const currentPage = currentPath.split('/').pop() || 'new_appointment.php';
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

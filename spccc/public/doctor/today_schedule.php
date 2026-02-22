<?php
/**
 * Doctor - Today's Schedule Page
 * 
 * Purpose: View and manage today's appointment schedule
 * Features: Time-based schedule view, quick notes, quick status updates
 * 
 * Security: Doctor can only view their own schedule
 */

require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_DOCTOR);

$page_title = 'Today\'s Schedule';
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

// Handle appointment status update
$action_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_appointment'])) {
    $appointment_id = (int)($_POST['appointment_id'] ?? 0);
    $new_status = $_POST['new_status'] ?? '';
    $appointment_notes = trim($_POST['appointment_notes'] ?? '');
    
    if ($appointment_id > 0 && !empty($new_status)) {
        try {
            $update_query = "UPDATE appointments SET status = :status, notes = :notes, updated_at = NOW() 
                            WHERE appointment_id = :appointment_id AND doctor_id = :doctor_id";
            $update_stmt = $conn->prepare($update_query);
            $update_stmt->bindParam(':status', $new_status);
            $update_stmt->bindParam(':notes', $appointment_notes);
            $update_stmt->bindParam(':appointment_id', $appointment_id);
            $update_stmt->bindParam(':doctor_id', $doctor_id);
            $update_stmt->execute();
            
            $action_message = '✓ Appointment updated successfully!';
        } catch (Exception $e) {
            error_log('Appointment Update Error: ' . $e->getMessage());
            $action_message = '✕ Failed to update appointment.';
        }
    }
}

// Get today's schedule
$today_appointments = [];
try {
    $today = date('Y-m-d');
    $query = "SELECT 
                a.appointment_id,
                a.student_patient_id,
                CONCAT(u.first_name, ' ', u.last_name) as patient_name,
                u.email as patient_email,
                u.phone_number as patient_phone,
                sp.gender,
                sp.blood_group,
                a.appointment_date,
                a.appointment_time,
                a.status,
                a.reason_for_visit,
                a.notes
              FROM appointments a
              JOIN students_patients sp ON a.student_patient_id = sp.student_patient_id
              JOIN users u ON sp.user_id = u.user_id
              WHERE a.doctor_id = :doctor_id AND DATE(a.appointment_date) = :today
              ORDER BY a.appointment_time ASC";
    
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
    $stmt->bindParam(':today', $today, PDO::PARAM_STR);
    $stmt->execute();
    $today_appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Schedule Query Error: ' . $e->getMessage());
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
            --primary-teal: #00ACB1;
            --teal-dark: #013047;
            --bg-primary: #f0f5f7;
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
        }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.1); }
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        html, body { height: 100%; width: 100%; background-color: var(--bg-primary); color: var(--text-dark); }
        body { background: linear-gradient(135deg, #f0f5f7 0%, #e8ecf1 100%); }

        .dashboard-wrapper { position: relative; z-index: 2; min-height: 100vh; display: flex; flex-direction: row; }
        .main-content { margin-left: 280px; flex: 1; padding-top: 40px; padding-bottom: 40px; background: linear-gradient(180deg, #f0f5f7 0%, #e8ecf1 100%); }
        .page-header { margin-bottom: 40px; padding: 40px; background: linear-gradient(135deg, rgba(0, 172, 177, 0.08) 0%, rgba(31, 108, 117, 0.04) 100%); border-radius: 16px; border: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; }
        .page-header h1 { font-size: 2.2rem; font-weight: 700; background: var(--gradient-1); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; }
        .btn-back { background: var(--white); border: 1px solid var(--border-color); color: var(--text-dark); padding: 10px 20px; border-radius: 8px; text-decoration: none; font-weight: 600; font-size: 13px; transition: all 0.3s ease; }
        .btn-back:hover { background: var(--primary-teal); color: var(--white); border-color: var(--primary-teal); }
        .container-dashboard { max-width: 1320px; margin: 0 auto; padding: 0 24px; }
        .dashboard-card { background: linear-gradient(135deg, #ffffff 0%, rgba(0, 172, 177, 0.03) 100%); border: 1px solid rgba(0, 172, 177, 0.15); border-radius: 12px; overflow: hidden; box-shadow: 0 8px 32px rgba(0, 0, 0, 0.08); margin-bottom: 24px; animation: fadeInUp 0.6s ease-out; }
        .dashboard-card:hover { background: linear-gradient(135deg, rgba(0, 172, 177, 0.08) 0%, rgba(31, 108, 117, 0.04) 100%); border-color: rgba(0, 172, 177, 0.4); transform: translateY(-8px); }
        .card-header-custom { padding: 20px; border-bottom: 1px solid var(--border-color); background: linear-gradient(135deg, rgba(0, 172, 177, 0.06) 0%, rgba(31, 108, 117, 0.03) 100%); }
        .card-header-custom h5 { font-size: 15px; font-weight: 700; margin: 0; color: var(--text-dark); }
        .card-body-custom { padding: 20px; }
        .item-list { display: flex; flex-direction: column; gap: 12px; }
        .list-item { padding: 16px; background: linear-gradient(135deg, rgba(0, 172, 177, 0.04) 0%, rgba(31, 108, 117, 0.02) 100%); border-left: 3px solid var(--primary-teal); border-radius: 8px; transition: all 0.2s ease; }
        .list-item:hover { background: linear-gradient(135deg, rgba(0, 172, 177, 0.08) 0%, rgba(31, 108, 117, 0.04) 100%); border-left-color: var(--text-dark); transform: translateX(4px); }
        .list-item-time { font-size: 13px; color: var(--primary-teal); font-weight: 600; margin-bottom: 6px; }
        .list-item-title { font-weight: 600; color: var(--text-dark); margin-bottom: 4px; font-size: 14px; }
        .list-item-subtitle { font-size: 12px; color: var(--text-light); margin-bottom: 6px; }
        .status-badge { display: inline-block; padding: 4px 10px; border-radius: 6px; font-size: 10px; font-weight: 600; }
        .status-badge.scheduled { background: rgba(244, 63, 94, 0.15); color: #ef4444; }
        .status-badge.completed { background: rgba(16, 185, 129, 0.15); color: #10b981; }
        .status-badge.cancelled { background: rgba(153, 102, 51, 0.15); color: #996633; }
        .empty-state { text-align: center; padding: 60px 20px; color: var(--text-light); font-size: 14px; }
        .empty-state-icon { font-size: 3rem; margin-bottom: 16px; opacity: 0.5; }

        /* Alert */
        .alert-action { padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; font-size: 13px; font-weight: 500; }
        .alert-success { background: rgba(16, 185, 129, 0.1); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.3); }
        .alert-error { background: rgba(239, 68, 68, 0.1); color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.3); }

        /* Modal Styles */
        .modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.4); backdrop-filter: blur(4px); display: none; align-items: center; justify-content: center; z-index: 1000; }
        .modal-overlay.show { display: flex; }
        .modal-content { background: var(--white); border-radius: 12px; padding: 30px; max-width: 500px; width: 90%; max-height: 85vh; overflow-y: auto; box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15); animation: slideUp 0.3s ease; }
        @keyframes slideUp { from { transform: translateY(20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        .modal-header { margin-bottom: 20px; padding-bottom: 16px; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; }
        .modal-header h4 { margin: 0; font-size: 16px; font-weight: 700; color: var(--text-dark); }
        .modal-close { background: none; border: none; font-size: 24px; color: var(--text-light); cursor: pointer; padding: 0; }
        .modal-close:hover { color: var(--text-dark); }
        .form-group-modal { margin-bottom: 16px; }
        .form-group-modal label { display: block; font-size: 12px; font-weight: 700; color: var(--text-dark); margin-bottom: 6px; text-transform: uppercase; }
        .form-group-modal select, .form-group-modal textarea { width: 100%; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 8px; font-family: 'Inter', sans-serif; font-size: 13px; color: var(--text-dark); }
        .form-group-modal select:focus, .form-group-modal textarea:focus { outline: none; border-color: var(--primary-teal); box-shadow: 0 0 0 3px rgba(0, 172, 177, 0.1); }
        .form-group-modal textarea { resize: vertical; min-height: 80px; }
        .modal-actions { display: flex; gap: 12px; margin-top: 20px; padding-top: 16px; border-top: 1px solid var(--border-color); }
        .modal-actions button { flex: 1; padding: 10px; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; font-size: 13px; transition: all 0.2s ease; }
        .btn-save { background: var(--primary-teal); color: white; }
        .btn-save:hover { background: #008B8E; transform: translateY(-2px); }
        .btn-cancel { background: var(--border-color); color: var(--text-dark); }
        .btn-cancel:hover { background: #C0D3D5; }

        .action-buttons-group { display: flex; gap: 8px; flex-wrap: wrap; }
        .action-btn { padding: 6px 12px; border: 1px solid var(--primary-teal); background: transparent; color: var(--primary-teal); border-radius: 6px; font-size: 11px; font-weight: 600; cursor: pointer; transition: all 0.2s ease; }
        .action-btn:hover { background: var(--primary-teal); color: white; }

        @media (max-width: 768px) {
            .main-content { margin-left: 0; }
            .page-header { flex-direction: column; align-items: flex-start; padding: 30px 20px; }
            .page-header h1 { font-size: 1.8rem; }
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper doctor-layout">
        <?php require_once INCLUDES_PATH . '/doctor_sidebar.php'; ?>
        <main class="main-content">
            <div class="container-dashboard">
                <div class="page-header">
                    <div>
                        <h1>🕐 Today's Schedule</h1>
                        <p style="color: var(--text-gray); font-size: 14px; margin-bottom: 0;"><?php echo date('l, F d, Y'); ?></p>
                    </div>
                </div>

                <?php if ($action_message): ?>
                    <div class="alert-action <?php echo strpos($action_message, '✓') !== false ? 'alert-success' : 'alert-error'; ?>">
                        <?php echo $action_message; ?>
                    </div>
                <?php endif; ?>

                <div class="dashboard-card">
                    <div class="card-header-custom">
                        <h5>Appointments for Today - <?php echo count($today_appointments); ?> Total</h5>
                    </div>
                    <div class="card-body-custom">
                        <?php if (!empty($today_appointments)): ?>
                            <div class="item-list">
                                <?php foreach ($today_appointments as $apt): ?>
                                    <div class="list-item">
                                        <div class="list-item-time">
                                            ⏰ <?php echo date('h:i A', strtotime($apt['appointment_time'])); ?>
                                        </div>
                                        <div class="list-item-title">
                                            <?php echo htmlspecialchars($apt['patient_name']); ?>
                                        </div>
                                        <div class="list-item-subtitle">
                                            Reason: <?php echo htmlspecialchars($apt['reason_for_visit'] ?? 'Not specified'); ?>
                                        </div>
                                        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 10px; flex-wrap: wrap; gap: 10px;">
                                            <span class="status-badge <?php echo strtolower($apt['status']); ?>">
                                                <?php echo htmlspecialchars(ucfirst($apt['status'])); ?>
                                            </span>
                                            <div class="action-buttons-group">
                                                <button class="action-btn" onclick="openActionModal('<?php echo $apt['appointment_id']; ?>', '<?php echo htmlspecialchars($apt['patient_name']); ?>', '<?php echo htmlspecialchars($apt['appointment_notes'] ?? ''); ?>')">
                                                    ⚡ Actions
                                                </button>
                                                <button class="action-btn" onclick="viewPatientDetails('<?php echo htmlspecialchars($apt['patient_name']); ?>', '<?php echo htmlspecialchars($apt['patient_email']); ?>', '<?php echo htmlspecialchars($apt['patient_phone']); ?>', '<?php echo htmlspecialchars(ucfirst($apt['gender'])); ?>', '<?php echo htmlspecialchars($apt['blood_group']); ?>')">
                                                    👤 Details
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <div class="empty-state-icon">📅</div>
                                <p>No appointments scheduled for today</p>
                                <p style="margin-top: 8px; font-size: 12px;">You have a free day! Enjoy your break.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Action Modal -->
    <div id="actionModal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h4>Appointment Actions</h4>
                <button class="modal-close" onclick="closeActionModal()">✕</button>
            </div>
            
            <form method="POST" id="actionForm">
                <input type="hidden" name="appointment_id" id="appointmentIdInput" value="">
                
                <div class="form-group-modal">
                    <label>Update Status</label>
                    <select name="new_status" required>
                        <option value="">Select New Status</option>
                        <option value="scheduled">Scheduled</option>
                        <option value="completed">Completed</option>
                        <option value="no_show">No Show</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>

                <div class="form-group-modal">
                    <label>Quick Notes</label>
                    <textarea name="appointment_notes" id="appointmentNotes" placeholder="Add or update appointment notes..."></textarea>
                </div>

                <div class="modal-actions">
                    <button type="button" class="btn-cancel" onclick="closeActionModal()">Cancel</button>
                    <button type="submit" name="update_appointment" class="btn-save">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Patient Details Modal -->
    <div id="detailsModal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h4>Patient Information</h4>
                <button class="modal-close" onclick="closeDetailsModal()">✕</button>
            </div>
            
            <div id="patientDetailsContent"></div>

            <div class="modal-actions" style="margin-top: 20px;">
                <button type="button" class="btn-cancel" onclick="closeDetailsModal()">Close</button>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function openActionModal(appointmentId, patientName, notes) {
            document.getElementById('appointmentIdInput').value = appointmentId;
            document.getElementById('appointmentNotes').value = notes;
            document.getElementById('actionModal').classList.add('show');
        }

        function closeActionModal() {
            document.getElementById('actionModal').classList.remove('show');
        }

        function viewPatientDetails(name, email, phone, gender, bloodGroup) {
            const content = `
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div>
                        <label style="font-size: 11px; font-weight: 700; color: var(--text-gray); text-transform: uppercase;">Full Name</label>
                        <p style="margin: 0; color: var(--text-dark); font-weight: 600;">${name}</p>
                    </div>
                    <div>
                        <label style="font-size: 11px; font-weight: 700; color: var(--text-gray); text-transform: uppercase;">Gender</label>
                        <p style="margin: 0; color: var(--text-dark); font-weight: 600;">${gender}</p>
                    </div>
                    <div>
                        <label style="font-size: 11px; font-weight: 700; color: var(--text-gray); text-transform: uppercase;">Email</label>
                        <p style="margin: 0; color: var(--text-dark); font-weight: 600;">${email}</p>
                    </div>
                    <div>
                        <label style="font-size: 11px; font-weight: 700; color: var(--text-gray); text-transform: uppercase;">Blood Group</label>
                        <p style="margin: 0; color: var(--text-dark); font-weight: 600;">${bloodGroup}</p>
                    </div>
                    <div style="grid-column: 1 / -1;">
                        <label style="font-size: 11px; font-weight: 700; color: var(--text-gray); text-transform: uppercase;">Phone</label>
                        <p style="margin: 0; color: var(--text-dark); font-weight: 600;">${phone}</p>
                    </div>
                </div>
            `;
            document.getElementById('patientDetailsContent').innerHTML = content;
            document.getElementById('detailsModal').classList.add('show');
        }

        function closeDetailsModal() {
            document.getElementById('detailsModal').classList.remove('show');
        }

        // Close modal when clicking outside
        document.getElementById('actionModal').addEventListener('click', function(e) {
            if (e.target === this) closeActionModal();
        });

        document.getElementById('detailsModal').addEventListener('click', function(e) {
            if (e.target === this) closeDetailsModal();
        });
    </script>
</body>
</html>

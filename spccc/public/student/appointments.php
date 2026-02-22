<?php
/**
 * Student - My Appointments
 */
require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_STUDENT);

$user_id = $_SESSION['user_id'];
$page_title = 'My Appointments';
$success_message = '';
$error_message = '';

$appointments = [];
$student_patient_id = null;

try {
    $conn = getDBConnection();
    $stmt = $conn->prepare("SELECT student_patient_id FROM students_patients WHERE user_id = :uid AND status = 'active'");
    $stmt->execute([':uid' => $user_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $student_patient_id = $row['student_patient_id'] ?? null;

    if ($student_patient_id) {
        $stmt = $conn->prepare("SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) as doctor_name, d.specialization, dept.department_name
                               FROM appointments a
                               LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
                               LEFT JOIN users u ON d.user_id = u.user_id
                               LEFT JOIN departments dept ON d.department_id = dept.department_id
                               WHERE a.student_patient_id = :spid ORDER BY a.appointment_date DESC, a.appointment_time DESC");
        $stmt->execute([':spid' => $student_patient_id]);
        $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log('Student Appointments: ' . $e->getMessage());
}

// Handle appointment request submission (from modal)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_appointment']) && $student_patient_id) {
    $appointment_date = trim($_POST['appointment_date'] ?? '');
    $appointment_time = trim($_POST['appointment_time'] ?? '');
    $reason = trim($_POST['reason_for_visit'] ?? '');

    $errors = [];
    if (empty($appointment_date)) $errors[] = 'Date is required';
    if (empty($appointment_time)) $errors[] = 'Time is required';
    if (empty($reason)) $errors[] = 'Reason for visit is required';

    if ($appointment_date && $appointment_time) {
        $appt_datetime = new DateTime($appointment_date . ' ' . $appointment_time);
        if ($appt_datetime < new DateTime()) {
            $errors[] = 'Cannot request appointment in the past';
        }
    }

    if (empty($errors)) {
        try {
            $conn = getDBConnection();
            $sql = "INSERT INTO appointments (student_patient_id, doctor_id, appointment_date, appointment_time, reason_for_visit, status, created_by)
                    VALUES (:spid, NULL, :adate, :atime, :reason, 'pending', :uid)";
            $stmt = $conn->prepare($sql);
            $stmt->execute([
                ':spid' => $student_patient_id,
                ':adate' => $appointment_date,
                ':atime' => $appointment_time,
                ':reason' => $reason,
                ':uid' => $user_id
            ]);
            $success_message = 'Your request has been submitted. Status: Pending. You will receive a confirmation once staff approves it.';
            // Reload appointments
            $stmt = $conn->prepare("SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) as doctor_name, d.specialization, dept.department_name
                                   FROM appointments a
                                   LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
                                   LEFT JOIN users u ON d.user_id = u.user_id
                                   LEFT JOIN departments dept ON d.department_id = dept.department_id
                                   WHERE a.student_patient_id = :spid ORDER BY a.appointment_date DESC, a.appointment_time DESC");
            $stmt->execute([':spid' => $student_patient_id]);
            $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            $msg = $e->getMessage();
            error_log('Student Request Appt Insert: ' . $msg);
            if (stripos($msg, 'doctor_id') !== false || stripos($msg, 'pending') !== false || stripos($msg, 'status') !== false || stripos($msg, 'cannot be null') !== false || stripos($msg, 'Data truncated') !== false) {
                $error_message = 'Request failed: database may need updating. Please ask the administrator to run the script <strong>add_appointment_management.sql</strong>.';
            } else {
                $error_message = 'Failed to submit request. Please try again.';
            }
        }
    } else {
        $error_message = implode('<br>', $errors);
    }
}

$min_date = date('Y-m-d');
$web_root = WEB_ROOT;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');
        
        :root {
            --primary-purple: #7c3aed;
            --purple-light: #a78bfa;
            --purple-dark: #5b21b6;
            --text-dark: #1f2937;
            --text-light: #9ca3af;
            --bg-light: #f9fafb;
            --border-color: #e5e7eb;
        }

        * {
            font-family: 'Inter', sans-serif;
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: var(--bg-light);
            color: var(--text-dark);
        }

        .student-layout .student-main {
            margin-left: 280px;
            transition: margin-left 0.3s ease;
        }

        .top-nav {
            background: white;
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            border-bottom: 1px solid var(--border-color);
        }

        .top-nav i {
            color: var(--text-dark);
            cursor: pointer;
        }

        .content-area {
            padding: 30px;
        }

        .breadcrumb-nav {
            margin-bottom: 16px;
            font-size: 14px;
        }

        .breadcrumb-nav a {
            color: var(--purple-light);
            text-decoration: none;
        }

        .breadcrumb-nav span {
            color: var(--purple-dark);
            font-weight: 500;
        }

        .page-header-section {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }

        .page-title {
            font-size: 28px;
            font-weight: 700;
            color: var(--text-dark);
            margin: 0;
        }

        .btn-add-appointment {
            background: var(--primary-purple);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            font-size: 14px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            transition: background 0.2s;
            cursor: pointer;
        }

        .btn-add-appointment:hover {
            background: var(--purple-dark);
            color: white;
        }

        .appointments-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            padding: 24px;
            margin-bottom: 40px;
        }

        .card-title {
            font-size: 18px;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 20px;
        }

        .appointments-table {
            width: 100%;
            border-collapse: collapse;
        }

        .appointments-table thead {
            border-bottom: 1px solid var(--border-color);
        }

        .appointments-table th {
            padding: 12px 16px;
            text-align: left;
            font-weight: 500;
            font-size: 14px;
            color: var(--text-dark);
            background: transparent;
        }

        .appointments-table td {
            padding: 16px;
            font-size: 14px;
            color: var(--text-dark);
            border-bottom: 1px solid #f3f4f6;
        }

        .appointments-table tbody tr:hover {
            background: #f9fafb;
        }

        .status-badge {
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
            display: inline-block;
        }

        .status-pending {
            background: #fef3c7;
            color: #92400e;
        }

        .status-scheduled {
            background: #d1fae5;
            color: #065f46;
        }

        .status-rejected {
            background: #fee2e2;
            color: #991b1b;
        }

        .status-completed {
            background: #dbeafe;
            color: #1e40af;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-light);
            font-size: 14px;
        }

        .pagination-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 20px;
            margin-top: 20px;
            border-top: 1px solid var(--border-color);
            font-size: 14px;
            color: var(--text-light);
        }

        .pagination-left {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .pagination-left select {
            border: 1px solid var(--border-color);
            border-radius: 4px;
            padding: 4px 8px;
            font-size: 14px;
            color: var(--text-dark);
        }

        .pagination-center {
            color: var(--text-light);
        }

        .pagination-right {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .pagination-right i {
            color: var(--text-light);
            cursor: pointer;
            font-size: 16px;
        }

        .pagination-right i:hover {
            color: var(--text-dark);
        }

        .pagination-right i.disabled {
            opacity: 0.3;
            cursor: not-allowed;
        }

        .page-footer {
            padding: 20px 30px;
            color: var(--text-light);
            font-size: 12px;
        }

        /* Modal Styles */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal-overlay.active {
            display: flex;
        }

        .modal-content {
            background: white;
            border-radius: 12px;
            width: 90%;
            max-width: 600px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
        }

        .modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-title {
            font-size: 20px;
            font-weight: 700;
            color: var(--text-dark);
            margin: 0;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 24px;
            color: var(--text-light);
            cursor: pointer;
            padding: 0;
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 4px;
        }

        .modal-close:hover {
            background: #f3f4f6;
            color: var(--text-dark);
        }

        .modal-body {
            padding: 24px;
        }

        .step-indicator {
            display: flex;
            gap: 8px;
            margin-bottom: 24px;
            justify-content: center;
        }

        .step-dot {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: #e5e7eb;
            color: var(--text-light);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 14px;
        }

        .step-dot.done {
            background: var(--primary-purple);
            color: white;
        }

        .step-dot.active {
            background: var(--primary-purple);
            color: white;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 6px;
            font-size: 13px;
            color: var(--text-dark);
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 10px 14px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-size: 14px;
            font-family: 'Inter', sans-serif;
        }

        .form-group input:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--primary-purple);
            box-shadow: 0 0 0 3px rgba(124, 58, 237, 0.1);
        }

        .step-title {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 8px;
            font-size: 16px;
        }

        .step-desc {
            font-size: 13px;
            color: var(--text-light);
            margin-bottom: 20px;
        }

        .slot-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(100px, 1fr));
            gap: 8px;
        }

        .slot-btn {
            padding: 10px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            background: white;
            font-size: 13px;
            cursor: pointer;
            transition: all 0.15s;
            color: var(--text-dark);
        }

        .slot-btn:hover {
            border-color: var(--primary-purple);
            background: rgba(124, 58, 237, 0.05);
        }

        .slot-btn.selected {
            border-color: var(--primary-purple);
            background: rgba(124, 58, 237, 0.1);
            color: var(--primary-purple);
            font-weight: 600;
        }

        .slot-loading {
            color: var(--text-light);
            font-size: 13px;
        }

        .summary-line {
            padding: 10px 0;
            border-bottom: 1px solid #f3f4f6;
            display: flex;
            justify-content: space-between;
            font-size: 14px;
        }

        .summary-line:last-child {
            border-bottom: none;
        }

        .summary-line strong {
            color: var(--text-dark);
            font-weight: 600;
        }

        .btn-modal {
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            font-size: 14px;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
        }

        .btn-modal-primary {
            background: var(--primary-purple);
            color: white;
        }

        .btn-modal-primary:hover {
            background: var(--purple-dark);
        }

        .btn-modal-secondary {
            background: white;
            color: var(--text-dark);
            border: 1px solid var(--border-color);
        }

        .btn-modal-secondary:hover {
            background: #f9fafb;
        }

        .modal-actions {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }

        .alert {
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .alert-success {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }

        .alert-danger {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        @media (max-width: 768px) {
            .student-layout .student-main {
                margin-left: 0;
            }
            .page-header-section {
                flex-direction: column;
                align-items: flex-start;
                gap: 16px;
            }
            .content-area {
                padding: 20px 16px;
            }
            .modal-content {
                width: 95%;
                max-height: 95vh;
            }
        }
    </style>
</head>
<body class="student-layout">
<?php require_once __DIR__ . '/../../private/includes/student_sidebar.php'; ?>
<div class="student-main">
    <header class="top-nav">
        <div class="d-flex align-items-center gap-4" style="margin-left: auto;">
            <span id="appointments-time" class="fw-bold" style="font-size: 14px; color: var(--text-dark);"></span>
            <i data-lucide="maximize" size="18"></i>
            <i data-lucide="search" size="18"></i>
        </div>
    </header>

    <main class="content-area">
        <?php if ($success_message): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success_message); ?></div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="alert alert-danger"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <nav class="breadcrumb-nav">
            <a href="#">Appointment</a> <span style="margin: 0 4px;">></span> <span>View Appointments</span>
        </nav>

        <div class="page-header-section">
            <h1 class="page-title">Appointments List</h1>
            <button type="button" class="btn-add-appointment" id="openModalBtn">
                <i data-lucide="plus" size="16"></i>
                Add New Appointment
            </button>
        </div>

        <div class="appointments-card">
            <div class="card-title">List of Appointments</div>
            
            <?php if (empty($appointments)): ?>
                <div class="empty-state">No Appointment Records Yet</div>
            <?php else: ?>
                <table class="appointments-table">
                    <thead>
                        <tr>
                            <th>Department</th>
                            <th>Reference Number</th>
                            <th>Appointment Date</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($appointments as $a): ?>
                        <tr>
                            <td><?php echo !empty($a['department_name']) ? htmlspecialchars($a['department_name']) : (!empty($a['specialization']) ? htmlspecialchars($a['specialization']) : 'General'); ?></td>
                            <td><?php echo 'APT-' . str_pad($a['appointment_id'], 6, '0', STR_PAD_LEFT); ?></td>
                            <td><?php echo date('M d, Y', strtotime($a['appointment_date'])) . ' ' . date('h:i A', strtotime($a['appointment_time'])); ?></td>
                            <td>
                                <?php
                                $status = strtolower($a['status'] ?? 'pending');
                                $statusClass = 'status-' . $status;
                                $statusLabel = ucfirst($status);
                                ?>
                                <span class="status-badge <?php echo $statusClass; ?>"><?php echo htmlspecialchars($statusLabel); ?></span>
                            </td>
                            <td>
                                <?php if ($status === 'pending'): ?>
                                    <span style="color: var(--text-light); font-size: 12px;">Awaiting approval</span>
                                <?php elseif ($status === 'scheduled'): ?>
                                    <a href="#" style="color: var(--primary-purple); text-decoration: none; font-size: 12px;">View</a>
                                <?php else: ?>
                                    <span style="color: var(--text-light); font-size: 12px;">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <div class="pagination-footer">
                <div class="pagination-left">
                    <span>Items per page:</span>
                    <select>
                        <option value="5" selected>5</option>
                        <option value="10">10</option>
                        <option value="25">25</option>
                        <option value="50">50</option>
                    </select>
                </div>
                <div class="pagination-center">
                    <?php 
                    $total = count($appointments);
                    $current = min($total, 5);
                    echo "0 of " . $total;
                    ?>
                </div>
                <div class="pagination-right">
                    <i data-lucide="chevrons-left" class="<?php echo $total === 0 ? 'disabled' : ''; ?>"></i>
                    <i data-lucide="chevron-left" class="<?php echo $total === 0 ? 'disabled' : ''; ?>"></i>
                    <i data-lucide="chevron-right" class="<?php echo $total === 0 ? 'disabled' : ''; ?>"></i>
                    <i data-lucide="chevrons-right" class="<?php echo $total === 0 ? 'disabled' : ''; ?>"></i>
                </div>
            </div>
        </div>
    </main>

    <footer class="page-footer">
        eLearning Commons © 2026
    </footer>
</div>

<!-- Request Appointment Modal -->
<div class="modal-overlay" id="appointmentModal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 class="modal-title">Request Appointment</h2>
            <button type="button" class="modal-close" id="closeModalBtn">&times;</button>
        </div>
        <div class="modal-body">
            <?php if (!$student_patient_id): ?>
                <div class="alert alert-danger">Your student profile is not complete. Please contact clinic staff to register.</div>
            <?php else: ?>
            <form method="POST" id="requestForm">
                <input type="hidden" name="request_appointment" value="1">
                <input type="hidden" name="appointment_date" id="formDate" value="">
                <input type="hidden" name="appointment_time" id="formTime" value="">

                <div class="step-indicator">
                    <div class="step-dot active" id="dot1">1</div>
                    <div class="step-dot" id="dot2">2</div>
                    <div class="step-dot" id="dot3">3</div>
                    <div class="step-dot" id="dot4">4</div>
                </div>

                <!-- Step 1: Date -->
                <div id="step1">
                    <div class="step-title">Step 1: Select date</div>
                    <div class="step-desc">Pick a date. Past dates and weekends are disabled.</div>
                    <div class="form-group">
                        <label for="appointment_date">Preferred date *</label>
                        <input type="date" id="appointment_date" required min="<?php echo $min_date; ?>">
                    </div>
                    <div class="modal-actions">
                        <button type="button" class="btn-modal btn-modal-primary" id="btnNext1">Next: Choose time</button>
                    </div>
                </div>

                <!-- Step 2: Time -->
                <div id="step2" style="display: none;">
                    <div class="step-title">Step 2: Select preferred time</div>
                    <div class="step-desc">Available slots (at least one doctor free).</div>
                    <div class="form-group">
                        <label>Time slot *</label>
                        <div id="slotContainer" class="slot-loading">Select a date first.</div>
                    </div>
                    <div class="modal-actions">
                        <button type="button" class="btn-modal btn-modal-secondary" id="btnBack2">Back</button>
                        <button type="button" class="btn-modal btn-modal-primary" id="btnNext2" disabled>Next: Reason</button>
                    </div>
                </div>

                <!-- Step 3: Reason -->
                <div id="step3" style="display: none;">
                    <div class="step-title">Step 3: Reason / chief complaint</div>
                    <div class="step-desc">Brief reason for your visit.</div>
                    <div class="form-group">
                        <label for="reason_for_visit">Reason for visit *</label>
                        <input type="text" name="reason_for_visit" id="reason_for_visit" maxlength="255" required placeholder="e.g. General checkup, fever, headache">
                    </div>
                    <div class="modal-actions">
                        <button type="button" class="btn-modal btn-modal-secondary" id="btnBack3">Back</button>
                        <button type="button" class="btn-modal btn-modal-primary" id="btnNext3">Next: Review & submit</button>
                    </div>
                </div>

                <!-- Step 4: Review & Submit -->
                <div id="step4" style="display: none;">
                    <div class="step-title">Step 4: Review & submit</div>
                    <div class="step-desc">Confirm and submit. Status will be Pending until staff approves.</div>
                    <div class="form-group">
                        <div class="summary-line"><span>Date</span><strong id="summaryDate">—</strong></div>
                        <div class="summary-line"><span>Time</span><strong id="summaryTime">—</strong></div>
                        <div class="summary-line"><span>Reason</span><strong id="summaryReason">—</strong></div>
                    </div>
                    <div class="modal-actions">
                        <button type="button" class="btn-modal btn-modal-secondary" id="btnBack4">Back</button>
                        <button type="submit" class="btn-modal btn-modal-primary">Submit request (Pending)</button>
                    </div>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
    // Initialize Lucide icons
    lucide.createIcons();

    // Live clock
    function updateAppointmentsTime() {
        var el = document.getElementById('appointments-time');
        if (!el) return;
        var now = new Date();
        var h = now.getHours();
        var m = now.getMinutes();
        var s = now.getSeconds();
        var ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12 || 12;
        el.textContent = (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s + ' ' + ampm;
    }
    updateAppointmentsTime();
    setInterval(updateAppointmentsTime, 1000);

    // Modal functionality
    var modal = document.getElementById('appointmentModal');
    var openBtn = document.getElementById('openModalBtn');
    var closeBtn = document.getElementById('closeModalBtn');

    if (openBtn) {
        openBtn.addEventListener('click', function() {
            modal.classList.add('active');
            lucide.createIcons();
        });
    }

    if (closeBtn) {
        closeBtn.addEventListener('click', function() {
            modal.classList.remove('active');
            if (window.resetAppointmentForm) window.resetAppointmentForm();
        });
    }

    modal.addEventListener('click', function(e) {
        if (e.target === modal) {
            modal.classList.remove('active');
            if (window.resetAppointmentForm) window.resetAppointmentForm();
        }
    });

    // Request Appointment Form Logic
    (function() {
        var webRoot = <?php echo json_encode($web_root); ?>;
        var minDate = <?php echo json_encode($min_date); ?>;
        var currentStep = 1;
        var selectedDate = '';
        var selectedTime = '';

        function showStep(n) {
            [1,2,3,4].forEach(function(i) {
                var el = document.getElementById('step' + i);
                var dot = document.getElementById('dot' + i);
                if (el) el.style.display = (i === n) ? 'block' : 'none';
                if (dot) {
                    dot.classList.remove('active', 'done');
                    if (i < n) dot.classList.add('done');
                    if (i === n) dot.classList.add('active');
                }
            });
            currentStep = n;
        }

        function resetForm() {
            currentStep = 1;
            selectedDate = '';
            selectedTime = '';
            showStep(1);
            document.getElementById('requestForm').reset();
            document.getElementById('formDate').value = '';
            document.getElementById('formTime').value = '';
            document.getElementById('slotContainer').innerHTML = '<span class="slot-loading">Select a date first.</span>';
            document.getElementById('btnNext2').disabled = true;
        }

        var dateInput = document.getElementById('appointment_date');
        if (dateInput) {
            dateInput.addEventListener('change', function() {
                var d = new Date(this.value);
                var day = d.getDay();
                if (day === 0 || day === 6) {
                    this.value = '';
                    alert('Please select a weekday. Clinic is closed on weekends.');
                }
            });
        }

        var btnNext1 = document.getElementById('btnNext1');
        if (btnNext1) {
            btnNext1.addEventListener('click', function() {
                var val = document.getElementById('appointment_date').value;
                if (!val) { alert('Please select a date.'); return; }
                var d = new Date(val);
                if (d.getDay() === 0 || d.getDay() === 6) { alert('Please select a weekday.'); return; }
                selectedDate = val;
                document.getElementById('formDate').value = val;
                showStep(2);
                loadSlots(val);
            });
        }

        function loadSlots(date) {
            var container = document.getElementById('slotContainer');
            container.innerHTML = '<span class="slot-loading">Loading available slots…</span>';
            var btnNext2 = document.getElementById('btnNext2');
            if (btnNext2) btnNext2.disabled = true;
            selectedTime = '';
            document.getElementById('formTime').value = '';

            var xhr = new XMLHttpRequest();
            xhr.open('GET', webRoot + '/public/student/get_available_slots.php?date=' + encodeURIComponent(date));
            xhr.onload = function() {
                try {
                    var data = JSON.parse(xhr.responseText);
                    if (!data.ok || !data.slots || !data.slots.length) {
                        container.innerHTML = '<span class="slot-loading">No available slots for this date. Try another date.</span>';
                        return;
                    }
                    var html = '<div class="slot-grid">';
                    data.slots.forEach(function(slot) {
                        var label = slot;
                        if (slot.length === 5) {
                            var [h, m] = slot.split(':');
                            var h12 = parseInt(h, 10);
                            var ampm = h12 >= 12 ? 'PM' : 'AM';
                            if (h12 > 12) h12 -= 12;
                            if (h12 === 0) h12 = 12;
                            label = h12 + ':' + m + ' ' + ampm;
                        }
                        html += '<button type="button" class="slot-btn" data-time="' + slot + '">' + label + '</button>';
                    });
                    html += '</div>';
                    container.innerHTML = html;
                    container.querySelectorAll('.slot-btn').forEach(function(btn) {
                        btn.addEventListener('click', function() {
                            container.querySelectorAll('.slot-btn').forEach(function(b) { b.classList.remove('selected'); });
                            this.classList.add('selected');
                            selectedTime = this.getAttribute('data-time');
                            document.getElementById('formTime').value = selectedTime;
                            if (btnNext2) btnNext2.disabled = false;
                        });
                    });
                    lucide.createIcons();
                } catch (e) {
                    container.innerHTML = '<span class="slot-loading">Could not load slots. Try again.</span>';
                }
            };
            xhr.onerror = function() {
                container.innerHTML = '<span class="slot-loading">Network error. Try again.</span>';
            };
            xhr.send();
        }

        var btnBack2 = document.getElementById('btnBack2');
        if (btnBack2) btnBack2.addEventListener('click', function() { showStep(1); });
        
        var btnNext2 = document.getElementById('btnNext2');
        if (btnNext2) {
            btnNext2.addEventListener('click', function() {
                if (!selectedTime) { alert('Please select a time slot.'); return; }
                showStep(3);
            });
        }

        var btnBack3 = document.getElementById('btnBack3');
        if (btnBack3) btnBack3.addEventListener('click', function() { showStep(2); });
        
        var btnNext3 = document.getElementById('btnNext3');
        if (btnNext3) {
            btnNext3.addEventListener('click', function() {
                var reason = document.getElementById('reason_for_visit').value.trim();
                if (!reason) { alert('Please enter reason for visit.'); return; }
                document.getElementById('summaryDate').textContent = selectedDate ? new Date(selectedDate + 'T12:00:00').toLocaleDateString('en-US', { weekday: 'short', year: 'numeric', month: 'short', day: 'numeric' }) : '—';
                var timeLabel = selectedTime || '—';
                if (selectedTime && selectedTime.length === 5) {
                    var [h, m] = selectedTime.split(':');
                    var h12 = parseInt(h, 10);
                    var ampm = h12 >= 12 ? 'PM' : 'AM';
                    if (h12 > 12) h12 -= 12;
                    if (h12 === 0) h12 = 12;
                    timeLabel = h12 + ':' + m + ' ' + ampm;
                }
                document.getElementById('summaryTime').textContent = timeLabel;
                document.getElementById('summaryReason').textContent = reason || '—';
                showStep(4);
            });
        }

        var btnBack4 = document.getElementById('btnBack4');
        if (btnBack4) btnBack4.addEventListener('click', function() { showStep(3); });

        // Expose resetForm globally for modal close
        window.resetAppointmentForm = resetForm;
    })();
</script>
</body>
</html>

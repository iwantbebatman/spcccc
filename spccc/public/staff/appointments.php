<?php
/**
 * Staff - Appointment Management
 *
 * Step 1: Receive - See pending requests in dashboard
 * Step 2: Review & Approve - Approve / Reject / Reschedule
 * Step 3: Assign Doctor - Select doctor, confirm date & time
 * Step 4: Notify Student - Automatic notification on approval/rejection
 */
require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_STAFF);

$page_title = 'Appointment Management';
$success_message = '';
$error_message = '';
$status_filter = $_GET['status'] ?? 'all';

// Helper: Create notification for student
function notifyStudent($conn, $appointment_id, $student_patient_id, $type, $message) {
    try {
        $stmt = $conn->prepare("INSERT INTO appointment_notifications (appointment_id, student_patient_id, notification_type, message) VALUES (:aid, :spid, :type, :msg)");
        $stmt->execute([':aid' => $appointment_id, ':spid' => $student_patient_id, ':type' => $type, ':msg' => $message]);
    } catch (Exception $e) {
        error_log('Notify Student: ' . $e->getMessage());
    }
}

// ========== APPROVE (Assign Doctor & Confirm) ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['approve_appointment'])) {
    $appointment_id = (int)($_POST['appointment_id'] ?? 0);
    $doctor_id = (int)($_POST['doctor_id'] ?? 0);
    $appointment_date = $_POST['appointment_date'] ?? '';
    $appointment_time = $_POST['appointment_time'] ?? '';

    $errors = [];
    if ($appointment_id <= 0) $errors[] = 'Invalid appointment';
    if ($doctor_id <= 0) $errors[] = 'Please select a doctor';
    if (empty($appointment_date) || empty($appointment_time)) $errors[] = 'Date and time required';

    if (empty($errors)) {
        try {
            $conn = getDBConnection();
            $conn->beginTransaction();

            $row = $conn->prepare("SELECT student_patient_id FROM appointments WHERE appointment_id = :id AND status = 'pending'");
            $row->execute([':id' => $appointment_id]);
            $apt = $row->fetch(PDO::FETCH_ASSOC);
            if (!$apt) {
                $error_message = 'Appointment not found or already processed.';
            } else {
                $upd = $conn->prepare("UPDATE appointments SET doctor_id = :did, appointment_date = :adate, appointment_time = :atime, status = 'scheduled', updated_at = NOW() WHERE appointment_id = :aid");
                $upd->execute([':did' => $doctor_id, ':adate' => $appointment_date, ':atime' => $appointment_time, ':aid' => $appointment_id]);

                $doctor_name = $conn->prepare("SELECT CONCAT(u.first_name, ' ', u.last_name) as nm FROM doctors d JOIN users u ON d.user_id = u.user_id WHERE d.doctor_id = :did");
                $doctor_name->execute([':did' => $doctor_id]);
                $dn = $doctor_name->fetch(PDO::FETCH_ASSOC);
                $msg = 'Your appointment has been approved. Date: ' . date('M d, Y', strtotime($appointment_date)) . ' at ' . date('h:i A', strtotime($appointment_time)) . '. Doctor: Dr. ' . ($dn['nm'] ?? 'TBA') . '.';
                notifyStudent($conn, $appointment_id, $apt['student_patient_id'], 'approved', $msg);

                $conn->commit();
                $success_message = 'Appointment approved and student notified.';
            }
        } catch (Exception $e) {
            $conn->rollBack();
            error_log('Staff Approve: ' . $e->getMessage());
            $error_message = 'Failed to approve. Please try again.';
        }
    } else {
        $error_message = implode('<br>', $errors);
    }
}

// ========== REJECT ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reject_appointment'])) {
    $appointment_id = (int)($_POST['appointment_id'] ?? 0);
    $reject_reason = trim($_POST['reject_reason'] ?? 'Your appointment request has been declined.');

    if ($appointment_id > 0) {
        try {
            $conn = getDBConnection();
            $conn->beginTransaction();

            $row = $conn->prepare("SELECT student_patient_id FROM appointments WHERE appointment_id = :id AND status = 'pending'");
            $row->execute([':id' => $appointment_id]);
            $apt = $row->fetch(PDO::FETCH_ASSOC);
            if ($apt) {
                $conn->prepare("UPDATE appointments SET status = 'rejected', updated_at = NOW() WHERE appointment_id = :aid")->execute([':aid' => $appointment_id]);
                notifyStudent($conn, $appointment_id, $apt['student_patient_id'], 'rejected', $reject_reason);
                $conn->commit();
                $success_message = 'Appointment rejected and student notified.';
            } else {
                $conn->rollBack();
                $error_message = 'Appointment not found or already processed.';
            }
        } catch (Exception $e) {
            $conn->rollBack();
            error_log('Staff Reject: ' . $e->getMessage());
            $error_message = 'Failed to reject. Please try again.';
        }
    }
}

// ========== RESCHEDULE ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reschedule_appointment'])) {
    $appointment_id = (int)($_POST['appointment_id'] ?? 0);
    $doctor_id = (int)($_POST['doctor_id'] ?? 0);
    $appointment_date = $_POST['appointment_date'] ?? '';
    $appointment_time = $_POST['appointment_time'] ?? '';

    $errors = [];
    if ($appointment_id <= 0) $errors[] = 'Invalid appointment';
    if ($doctor_id <= 0) $errors[] = 'Please select a doctor';
    if (empty($appointment_date) || empty($appointment_time)) $errors[] = 'Date and time required';

    if (empty($errors)) {
        try {
            $conn = getDBConnection();
            $conn->beginTransaction();

            $row = $conn->prepare("SELECT student_patient_id FROM appointments WHERE appointment_id = :id");
            $row->execute([':id' => $appointment_id]);
            $apt = $row->fetch(PDO::FETCH_ASSOC);
            if (!$apt) {
                $error_message = 'Appointment not found.';
            } else {
                $conn->prepare("UPDATE appointments SET doctor_id = :did, appointment_date = :adate, appointment_time = :atime, status = 'scheduled', updated_at = NOW() WHERE appointment_id = :aid")
                    ->execute([':did' => $doctor_id, ':adate' => $appointment_date, ':atime' => $appointment_time, ':aid' => $appointment_id]);

                $doctor_name = $conn->prepare("SELECT CONCAT(u.first_name, ' ', u.last_name) as nm FROM doctors d JOIN users u ON d.user_id = u.user_id WHERE d.doctor_id = :did");
                $doctor_name->execute([':did' => $doctor_id]);
                $dn = $doctor_name->fetch(PDO::FETCH_ASSOC);
                $msg = 'Your appointment has been rescheduled to ' . date('M d, Y', strtotime($appointment_date)) . ' at ' . date('h:i A', strtotime($appointment_time)) . '. Doctor: Dr. ' . ($dn['nm'] ?? 'TBA') . '.';
                notifyStudent($conn, $appointment_id, $apt['student_patient_id'], 'rescheduled', $msg);

                $conn->commit();
                $success_message = 'Appointment rescheduled and student notified.';
            }
        } catch (Exception $e) {
            $conn->rollBack();
            error_log('Staff Reschedule: ' . $e->getMessage());
            $error_message = 'Failed to reschedule. Please try again.';
        }
    } else {
        $error_message = implode('<br>', $errors);
    }
}

// ========== GET APPOINTMENTS ==========
$appointments = [];
$doctors = [];
try {
    $conn = getDBConnection();
    $query = "SELECT a.appointment_id, a.student_patient_id, a.doctor_id, a.appointment_date, a.appointment_time, a.status, a.reason_for_visit, a.created_at,
                     CONCAT(u.first_name, ' ', u.last_name) as patient_name, u.email as patient_email, u.phone_number as patient_phone,
                     CONCAT(du.first_name, ' ', du.last_name) as doctor_name, d.specialization, d.availability_status
              FROM appointments a
              LEFT JOIN students_patients sp ON a.student_patient_id = sp.student_patient_id
              LEFT JOIN users u ON sp.user_id = u.user_id
              LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
              LEFT JOIN users du ON d.user_id = du.user_id
              WHERE 1=1";
    if ($status_filter !== 'all') {
        $query .= " AND a.status = :status";
    }
    $query .= " ORDER BY a.status = 'pending' DESC, a.appointment_date ASC, a.appointment_time ASC LIMIT 200";
    $stmt = $conn->prepare($query);
    if ($status_filter !== 'all') $stmt->bindValue(':status', $status_filter);
    $stmt->execute();
    $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $doctor_stmt = $conn->query("SELECT d.doctor_id, u.first_name, u.last_name, d.specialization, d.availability_status FROM doctors d JOIN users u ON d.user_id = u.user_id ORDER BY d.availability_status = 'available' DESC, u.first_name");
    $doctors = $doctor_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Staff Appointments: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');
        :root { --primary-teal: #00ACB1; --text-dark: #013047; --border-color: #D5E4E6; }
        * { font-family: 'Inter', sans-serif; }
        body { background: #f0f5f7; }
        .staff-layout .main-content { padding: 40px 24px; }
        .table-card { background: #fff; border-radius: 12px; border: 1px solid var(--border-color); overflow: hidden; }
        .badge-pending { background: #f59e0b; }
        .badge-scheduled { background: #00ACB1; }
        .badge-rejected { background: #ef4444; }
        .btn-teal { background: var(--primary-teal); color: #fff; border: none; }
        .btn-teal:hover { background: #00999e; color: #fff; }
    </style>
</head>
<body>
<div class="dashboard-wrapper staff-layout">
    <?php require_once INCLUDES_PATH . '/staff_sidebar.php'; ?>
    <main class="main-content">
        <div class="container-fluid">
            <h1 class="mb-2">📅 Appointment Management</h1>
            <p class="text-muted mb-4">Review pending requests, approve with doctor assignment, reject, or reschedule. Students are notified automatically.</p>

            <?php if ($success_message): ?><div class="alert alert-success"><?php echo $success_message; ?></div><?php endif; ?>
            <?php if ($error_message): ?><div class="alert alert-danger"><?php echo $error_message; ?></div><?php endif; ?>

            <div class="mb-3">
                <a href="?status=all" class="btn btn-sm btn-outline-secondary <?php echo $status_filter === 'all' ? 'active' : ''; ?>">All</a>
                <a href="?status=pending" class="btn btn-sm btn-outline-warning <?php echo $status_filter === 'pending' ? 'active' : ''; ?>">Pending</a>
                <a href="?status=scheduled" class="btn btn-sm btn-outline-secondary <?php echo $status_filter === 'scheduled' ? 'active' : ''; ?>">Scheduled</a>
                <a href="?status=completed" class="btn btn-sm btn-outline-secondary <?php echo $status_filter === 'completed' ? 'active' : ''; ?>">Completed</a>
                <a href="?status=rejected" class="btn btn-sm btn-outline-danger <?php echo $status_filter === 'rejected' ? 'active' : ''; ?>">Rejected</a>
                <a href="?status=cancelled" class="btn btn-sm btn-outline-secondary <?php echo $status_filter === 'cancelled' ? 'active' : ''; ?>">Cancelled</a>
            </div>

            <div class="table-card">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Patient</th>
                                <th>Doctor</th>
                                <th>Reason</th>
                                <th>Status</th>
                                <?php if ($status_filter === 'pending' || $status_filter === 'all'): ?><th>Actions</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($appointments as $a): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($a['appointment_date'])); ?></td>
                                <td><?php echo date('h:i A', strtotime($a['appointment_time'])); ?></td>
                                <td><?php echo htmlspecialchars($a['patient_name'] ?? '—'); ?></td>
                                <td><?php echo !empty($a['doctor_name']) ? 'Dr. ' . htmlspecialchars($a['doctor_name']) : '<em>Not assigned</em>'; ?></td>
                                <td><?php echo htmlspecialchars(substr($a['reason_for_visit'] ?? '—', 0, 40)); ?><?php echo strlen($a['reason_for_visit'] ?? '') > 40 ? '...' : ''; ?></td>
                                <td><span class="badge bg-<?php echo $a['status'] === 'pending' ? 'warning' : ($a['status'] === 'rejected' ? 'danger' : 'success'); ?>"><?php echo htmlspecialchars($a['status']); ?></span></td>
                                <?php if (($status_filter === 'pending' || $status_filter === 'all') && $a['status'] === 'pending'): ?>
                                <td>
                                    <button type="button" class="btn btn-sm btn-teal" data-bs-toggle="modal" data-bs-target="#approveModal<?php echo $a['appointment_id']; ?>">Approve</button>
                                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#rejectModal<?php echo $a['appointment_id']; ?>">Reject</button>
                                </td>
                                <?php elseif (($status_filter === 'pending' || $status_filter === 'all') && in_array($a['status'], ['scheduled', 'ongoing'])): ?>
                                <td>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#rescheduleModal<?php echo $a['appointment_id']; ?>">Reschedule</button>
                                </td>
                                <?php elseif (($status_filter === 'pending' || $status_filter === 'all')): ?>
                                <td>—</td>
                                <?php endif; ?>
                            </tr>

                            <?php if ($a['status'] === 'pending'): ?>
                            <!-- Approve Modal -->
                            <div class="modal fade" id="approveModal<?php echo $a['appointment_id']; ?>" tabindex="-1">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <form method="POST">
                                            <input type="hidden" name="approve_appointment" value="1">
                                            <input type="hidden" name="appointment_id" value="<?php echo $a['appointment_id']; ?>">
                                            <div class="modal-header">
                                                <h5 class="modal-title">Approve & Assign Doctor</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body">
                                                <p><strong>Patient:</strong> <?php echo htmlspecialchars($a['patient_name']); ?></p>
                                                <p><strong>Reason:</strong> <?php echo htmlspecialchars($a['reason_for_visit'] ?? '—'); ?></p>
                                                <div class="mb-3">
                                                    <label class="form-label">Select Doctor *</label>
                                                    <select name="doctor_id" class="form-select" required>
                                                        <option value="">Choose doctor</option>
                                                        <?php foreach ($doctors as $d): ?>
                                                        <option value="<?php echo $d['doctor_id']; ?>">Dr. <?php echo htmlspecialchars($d['first_name'] . ' ' . $d['last_name']); ?> - <?php echo htmlspecialchars($d['specialization'] ?? 'GP'); ?> (<?php echo $d['availability_status']; ?>)</option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="row">
                                                    <div class="col-6 mb-3">
                                                        <label class="form-label">Date *</label>
                                                        <input type="date" name="appointment_date" class="form-control" value="<?php echo htmlspecialchars($a['appointment_date']); ?>" required>
                                                    </div>
                                                    <div class="col-6 mb-3">
                                                        <label class="form-label">Time *</label>
                                                        <input type="time" name="appointment_time" class="form-control" value="<?php echo date('H:i', strtotime($a['appointment_time'])); ?>" required>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                <button type="submit" class="btn btn-teal">Approve & Notify Student</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <!-- Reject Modal -->
                            <div class="modal fade" id="rejectModal<?php echo $a['appointment_id']; ?>" tabindex="-1">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <form method="POST">
                                            <input type="hidden" name="reject_appointment" value="1">
                                            <input type="hidden" name="appointment_id" value="<?php echo $a['appointment_id']; ?>">
                                            <div class="modal-header">
                                                <h5 class="modal-title">Reject Request</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body">
                                                <div class="mb-3">
                                                    <label class="form-label">Reason (sent to student)</label>
                                                    <textarea name="reject_reason" class="form-control" rows="2" placeholder="Optional message to student">Your appointment request has been declined. Please contact the clinic for more information.</textarea>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                <button type="submit" class="btn btn-danger">Reject & Notify</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>

                            <?php if (in_array($a['status'], ['scheduled', 'ongoing'])): ?>
                            <!-- Reschedule Modal -->
                            <div class="modal fade" id="rescheduleModal<?php echo $a['appointment_id']; ?>" tabindex="-1">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <form method="POST">
                                            <input type="hidden" name="reschedule_appointment" value="1">
                                            <input type="hidden" name="appointment_id" value="<?php echo $a['appointment_id']; ?>">
                                            <div class="modal-header">
                                                <h5 class="modal-title">Reschedule Appointment</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body">
                                                <div class="mb-3">
                                                    <label class="form-label">Doctor *</label>
                                                    <select name="doctor_id" class="form-select" required>
                                                        <?php foreach ($doctors as $d): ?>
                                                        <option value="<?php echo $d['doctor_id']; ?>" <?php echo ($a['doctor_id'] ?? 0) == $d['doctor_id'] ? 'selected' : ''; ?>>Dr. <?php echo htmlspecialchars($d['first_name'] . ' ' . $d['last_name']); ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="row">
                                                    <div class="col-6 mb-3">
                                                        <label class="form-label">New Date *</label>
                                                        <input type="date" name="appointment_date" class="form-control" value="<?php echo htmlspecialchars($a['appointment_date']); ?>" required>
                                                    </div>
                                                    <div class="col-6 mb-3">
                                                        <label class="form-label">New Time *</label>
                                                        <input type="time" name="appointment_time" class="form-control" value="<?php echo date('H:i', strtotime($a['appointment_time'])); ?>" required>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                <button type="submit" class="btn btn-teal">Reschedule & Notify</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>

                            <?php endforeach; ?>
                            <?php if (empty($appointments)): ?>
                            <tr><td colspan="7" class="text-center py-4 text-muted">No appointments found.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

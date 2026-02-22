<?php
/**
 * Staff - Consultation Support
 *
 * Purpose: Assist doctor during consultation
 * - View ongoing consultations
 * - Access patient records (read-only)
 * - View previous prescriptions and consultations
 * - Print summary for doctor/patient as needed
 */

require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_STAFF);

$page_title = 'Consultation Support';
$success_message = '';
$error_message = '';

$selected_patient_id = isset($_GET['student_patient_id']) ? (int)$_GET['student_patient_id'] : 0;

$ongoing = [];
$patient_summary = null;
$patient_consultations = [];
$patient_prescriptions = [];

try {
    $conn = getDBConnection();

    // Ongoing consultations = appointments with status 'ongoing'
    $stmt = $conn->prepare("
        SELECT 
            a.appointment_id,
            a.student_patient_id,
            a.appointment_date,
            a.appointment_time,
            a.status,
            a.reason_for_visit,
            CONCAT(pu.first_name, ' ', pu.last_name) AS patient_name,
            CONCAT(du.first_name, ' ', du.last_name) AS doctor_name,
            d.specialization
        FROM appointments a
        JOIN students_patients sp ON a.student_patient_id = sp.student_patient_id
        JOIN users pu ON sp.user_id = pu.user_id
        LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
        LEFT JOIN users du ON d.user_id = du.user_id
        WHERE a.status = 'ongoing'
        ORDER BY a.appointment_date ASC, a.appointment_time ASC
        LIMIT 50
    ");
    $stmt->execute();
    $ongoing = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // If a patient is selected, load read-only summary
    if ($selected_patient_id > 0) {
        // Basic patient info
        $stmt = $conn->prepare("
            SELECT 
                sp.student_patient_id,
                u.first_name,
                u.last_name,
                u.username,
                u.email,
                u.phone_number,
                sp.date_of_birth,
                sp.gender,
                sp.blood_group,
                sp.allergies,
                sp.chronic_conditions,
                sp.status
            FROM students_patients sp
            JOIN users u ON sp.user_id = u.user_id
            WHERE sp.student_patient_id = :spid
        ");
        $stmt->execute([':spid' => $selected_patient_id]);
        $patient_summary = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($patient_summary) {
            // Last consultations
            $stmt = $conn->prepare("
                SELECT 
                    c.consultation_id,
                    c.consultation_date,
                    c.chief_complaint,
                    c.preliminary_diagnosis,
                    c.treatment_plan,
                    CONCAT(u.first_name, ' ', u.last_name) AS doctor_name
                FROM consultations c
                JOIN doctors d ON c.doctor_id = d.doctor_id
                JOIN users u ON d.user_id = u.user_id
                WHERE c.student_patient_id = :spid
                ORDER BY c.consultation_date DESC
                LIMIT 5
            ");
            $stmt->execute([':spid' => $selected_patient_id]);
            $patient_consultations = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Last prescriptions
            $stmt = $conn->prepare("
                SELECT 
                    p.prescription_id,
                    p.issued_date,
                    p.status,
                    CONCAT(u.first_name, ' ', u.last_name) AS doctor_name
                FROM prescriptions p
                JOIN doctors d ON p.doctor_id = d.doctor_id
                JOIN users u ON d.user_id = u.user_id
                WHERE p.student_patient_id = :spid
                ORDER BY p.issued_date DESC
                LIMIT 5
            ");
            $stmt->execute([':spid' => $selected_patient_id]);
            $patient_prescriptions = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (Exception $e) {
    error_log('Staff Consultation Support: ' . $e->getMessage());
    $error_message = 'Failed to load consultation data.';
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
        .page-header { background: linear-gradient(135deg, rgba(0,172,177,0.08) 0%, rgba(31,108,117,0.04) 100%); border-radius: 16px; padding: 28px; margin-bottom: 24px; border: 1px solid var(--border-color); }
        .card-custom { background: #fff; border-radius: 12px; border: 1px solid var(--border-color); overflow: hidden; margin-bottom: 24px; }
        .card-header-custom { padding: 16px 20px; border-bottom: 1px solid var(--border-color); font-weight: 600; }
        .card-body-custom { padding: 20px; }
        .list-item { padding: 12px; border-left: 3px solid var(--primary-teal); background: #f9fafb; border-radius: 8px; margin-bottom: 8px; }
        .btn-teal { background: var(--primary-teal); color: #fff; border: none; }
        .btn-teal:hover { background: #00999e; color: #fff; }
        @media print {
            .sidebar, .sidebar-toggle, nav, .btn, a { display: none !important; }
            .main-content { margin: 0 !important; padding: 0 !important; }
            body { background: #fff; }
        }
    </style>
</head>
<body>
<div class="dashboard-wrapper staff-layout">
    <?php require_once INCLUDES_PATH . '/staff_sidebar.php'; ?>
    <main class="main-content">
        <div class="container-fluid">
            <div class="page-header">
                <h1>🩺 Consultation Support</h1>
                <p class="text-muted mb-0">Assist doctors by viewing ongoing consultations and patient history (read-only).</p>
            </div>

            <?php if ($error_message): ?>
                <div class="alert alert-danger"><?php echo $error_message; ?></div>
            <?php endif; ?>

            <div class="row">
                <div class="col-lg-5">
                    <div class="card-custom">
                        <div class="card-header-custom">Ongoing Consultations</div>
                        <div class="card-body-custom">
                            <?php if (empty($ongoing)): ?>
                                <p class="text-muted mb-0">No ongoing consultations at the moment.</p>
                            <?php else: ?>
                                <?php foreach ($ongoing as $o): ?>
                                    <div class="list-item d-flex justify-content-between align-items-start">
                                        <div>
                                            <div><strong><?php echo date('M d, Y h:i A', strtotime($o['appointment_date'].' '.$o['appointment_time'])); ?></strong></div>
                                            <div>Patient: <?php echo htmlspecialchars($o['patient_name']); ?></div>
                                            <div>Doctor: <?php echo htmlspecialchars($o['doctor_name'] ?? '—'); ?><?php if (!empty($o['specialization'])): ?> (<?php echo htmlspecialchars($o['specialization']); ?>)<?php endif; ?></div>
                                            <div class="text-muted" style="font-size: 12px;">Reason: <?php echo htmlspecialchars(substr($o['reason_for_visit'] ?? '—', 0, 60)); ?><?php echo strlen($o['reason_for_visit'] ?? '') > 60 ? '…' : ''; ?></div>
                                        </div>
                                        <div>
                                            <a href="?student_patient_id=<?php echo (int)$o['student_patient_id']; ?>" class="btn btn-sm btn-outline-secondary">View Patient</a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="card-custom">
                        <div class="card-header-custom d-flex justify-content-between align-items-center">
                            <span>Patient Record (Read-only)</span>
                            <?php if ($patient_summary): ?>
                                <button type="button" class="btn btn-sm btn-teal" onclick="window.print()">Print Summary</button>
                            <?php endif; ?>
                        </div>
                        <div class="card-body-custom">
                            <?php if (!$patient_summary): ?>
                                <p class="text-muted mb-0">Select a patient from the left to view their record.</p>
                            <?php else: ?>
                                <h5><?php echo htmlspecialchars($patient_summary['first_name'].' '.$patient_summary['last_name']); ?></h5>
                                <p class="mb-2 text-muted">Student ID: <?php echo htmlspecialchars($patient_summary['username']); ?> · Email: <?php echo htmlspecialchars($patient_summary['email']); ?></p>
                                <div class="row mb-3">
                                    <div class="col-md-4"><strong>DOB:</strong> <?php echo htmlspecialchars($patient_summary['date_of_birth']); ?></div>
                                    <div class="col-md-4"><strong>Gender:</strong> <?php echo htmlspecialchars($patient_summary['gender'] ?? '—'); ?></div>
                                    <div class="col-md-4"><strong>Blood:</strong> <?php echo htmlspecialchars($patient_summary['blood_group'] ?? '—'); ?></div>
                                </div>
                                <div class="mb-3">
                                    <strong>Allergies:</strong>
                                    <div><?php echo htmlspecialchars($patient_summary['allergies'] ?? '—'); ?></div>
                                </div>
                                <div class="mb-3">
                                    <strong>Chronic Conditions:</strong>
                                    <div><?php echo htmlspecialchars($patient_summary['chronic_conditions'] ?? '—'); ?></div>
                                </div>

                                <hr>
                                <h6>Recent Consultations</h6>
                                <?php if (empty($patient_consultations)): ?>
                                    <p class="text-muted">No consultation history.</p>
                                <?php else: ?>
                                    <?php foreach ($patient_consultations as $c): ?>
                                        <div class="list-item">
                                            <div><strong><?php echo date('M d, Y h:i A', strtotime($c['consultation_date'])); ?></strong> — Dr. <?php echo htmlspecialchars($c['doctor_name']); ?></div>
                                            <div class="text-muted" style="font-size: 13px;">Chief complaint: <?php echo htmlspecialchars($c['chief_complaint'] ?? '—'); ?></div>
                                            <div class="text-muted" style="font-size: 13px;">Diagnosis: <?php echo htmlspecialchars(substr($c['preliminary_diagnosis'] ?? '—', 0, 80)); ?><?php echo strlen($c['preliminary_diagnosis'] ?? '') > 80 ? '…' : ''; ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>

                                <hr>
                                <h6>Recent Prescriptions</h6>
                                <?php if (empty($patient_prescriptions)): ?>
                                    <p class="text-muted">No prescriptions on record.</p>
                                <?php else: ?>
                                    <?php foreach ($patient_prescriptions as $p): ?>
                                        <div class="list-item">
                                            <div><strong><?php echo date('M d, Y', strtotime($p['issued_date'])); ?></strong> — Dr. <?php echo htmlspecialchars($p['doctor_name']); ?></div>
                                            <div class="text-muted" style="font-size: 13px;">Status: <?php echo htmlspecialchars($p['status']); ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>


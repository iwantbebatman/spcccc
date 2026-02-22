<?php
/**
 * Doctor - Consultation Page (Doctor Workflow Steps 4–8)
 * 
 * Opens when doctor clicks "Start Consultation" from My Appointments.
 * - Locks appointment (status → ongoing)
 * - Loads patient medical history
 * - Form: chief complaint, symptoms, vitals, diagnosis, notes
 * - Prescription module: add medications
 * - Complete & Generate Prescription → saves consultation + prescription, marks appointment completed
 */

require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_DOCTOR);

$page_title = 'Consultation';
$user_id = $_SESSION['user_id'];
$appointment_id = isset($_GET['appointment_id']) ? (int)$_GET['appointment_id'] : 0;

if ($appointment_id <= 0) {
    header('Location: ' . WEB_ROOT . '/public/doctor/manage_appointments.php?error=invalid');
    exit;
}

$conn = getDBConnection();

// Get doctor_id
$doctor_id = null;
$doctor_stmt = $conn->prepare("SELECT doctor_id FROM doctors WHERE user_id = :user_id");
$doctor_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
$doctor_stmt->execute();
$doctor_row = $doctor_stmt->fetch(PDO::FETCH_ASSOC);
$doctor_id = $doctor_row['doctor_id'] ?? null;

if (!$doctor_id) {
    header('Location: ' . WEB_ROOT . '/public/doctor/dashboard.php?error=doctor');
    exit;
}

// Fetch appointment and verify it belongs to this doctor
$apt_stmt = $conn->prepare("
    SELECT a.appointment_id, a.student_patient_id, a.doctor_id, a.appointment_date, a.appointment_time, a.status, a.reason_for_visit
    FROM appointments a
    WHERE a.appointment_id = :aid AND a.doctor_id = :did
");
$apt_stmt->bindParam(':aid', $appointment_id, PDO::PARAM_INT);
$apt_stmt->bindParam(':did', $doctor_id, PDO::PARAM_INT);
$apt_stmt->execute();
$appointment = $apt_stmt->fetch(PDO::FETCH_ASSOC);

if (!$appointment) {
    header('Location: ' . WEB_ROOT . '/public/doctor/manage_appointments.php?error=notfound');
    exit;
}

$student_patient_id = (int)$appointment['student_patient_id'];

// If already completed, redirect back
if ($appointment['status'] === 'completed') {
    header('Location: ' . WEB_ROOT . '/public/doctor/manage_appointments.php?done=1');
    exit;
}

// ========== POST: Complete consultation and save prescription ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['complete_consultation'])) {
    $chief_complaint = trim($_POST['chief_complaint'] ?? '');
    $history_of_present_illness = trim($_POST['history_of_present_illness'] ?? '');
    $vital_bp = trim($_POST['vital_bp'] ?? '');
    $vital_hr = (int)($_POST['vital_hr'] ?? 0);
    $vital_temp = $_POST['vital_temp'] !== '' ? (float)$_POST['vital_temp'] : null;
    $vital_rr = (int)($_POST['vital_rr'] ?? 0);
    $physical_exam = trim($_POST['physical_examination'] ?? '');
    $preliminary_diagnosis = trim($_POST['preliminary_diagnosis'] ?? '');
    $treatment_plan = trim($_POST['treatment_plan'] ?? '');
    $consultation_notes = trim($_POST['consultation_notes'] ?? '');

    $consultation_date = $appointment['appointment_date'] . ' ' . $appointment['appointment_time'];
    if (date('H:i:s', strtotime($appointment['appointment_time'])) === '00:00:00') {
        $consultation_date = date('Y-m-d H:i:s');
    }

    try {
        $conn->beginTransaction();

        // Insert consultation
        $ins_cons = $conn->prepare("
            INSERT INTO consultations (
                appointment_id, doctor_id, student_patient_id, consultation_date,
                chief_complaint, history_of_present_illness,
                vital_signs_bp, vital_signs_heart_rate, vital_signs_temperature, vital_signs_respiratory_rate,
                physical_examination, preliminary_diagnosis, treatment_plan, consultation_notes,
                consultation_status
            ) VALUES (
                :aid, :did, :spid, :cdate, :chief, :history,
                :bp, :hr, :temp, :rr, :pexam, :diag, :tplan, :notes, 'completed'
            )
        ");
        $ins_cons->execute([
            ':aid' => $appointment_id,
            ':did' => $doctor_id,
            ':spid' => $student_patient_id,
            ':cdate' => $consultation_date,
            ':chief' => $chief_complaint,
            ':history' => $history_of_present_illness,
            ':bp' => $vital_bp ?: null,
            ':hr' => $vital_hr ?: null,
            ':temp' => $vital_temp,
            ':rr' => $vital_rr ?: null,
            ':pexam' => $physical_exam ?: null,
            ':diag' => $preliminary_diagnosis,
            ':tplan' => $treatment_plan,
            ':notes' => $consultation_notes
        ]);
        $consultation_id = (int)$conn->lastInsertId();

        // Prescription: only if at least one medication was sent
        $med_names = $_POST['med_name'] ?? [];
        $med_doses = $_POST['med_dose'] ?? [];
        $med_units = $_POST['med_unit'] ?? [];
        $med_freq = $_POST['med_frequency'] ?? [];
        $med_duration = $_POST['med_duration'] ?? [];
        $med_qty = $_POST['med_quantity'] ?? [];

        if (!empty($med_names) && is_array($med_names)) {
            $prescription_date = date('Y-m-d');
            $issued_date = date('Y-m-d H:i:s');
            $validity_end = date('Y-m-d', strtotime('+30 days'));

            $ins_pres = $conn->prepare("
                INSERT INTO prescriptions (consultation_id, doctor_id, student_patient_id, prescription_date, issued_date, validity_end_date, status)
                VALUES (:cid, :did, :spid, :pdate, :issued, :validity, 'issued')
            ");
            $ins_pres->execute([
                ':cid' => $consultation_id,
                ':did' => $doctor_id,
                ':spid' => $student_patient_id,
                ':pdate' => $prescription_date,
                ':issued' => $issued_date,
                ':validity' => $validity_end
            ]);
            $prescription_id = (int)$conn->lastInsertId();

            $ins_item = $conn->prepare("
                INSERT INTO prescription_items (prescription_id, medication_name, dose, unit, frequency, duration, quantity_dispensed, route)
                VALUES (:pid, :mname, :dose, :unit, :freq, :dur, :qty, 'oral')
            ");

            foreach ($med_names as $i => $name) {
                $name = trim($name);
                if ($name === '') continue;
                $dose = isset($med_doses[$i]) ? trim($med_doses[$i]) : '';
                $unit = isset($med_units[$i]) && in_array($med_units[$i], ['mg', 'ml', 'mcg', 'g', 'iu', 'units', 'tablets', 'capsules', 'drops']) ? $med_units[$i] : 'mg';
                $freq = isset($med_freq[$i]) ? trim($med_freq[$i]) : '';
                $dur = isset($med_duration[$i]) ? trim($med_duration[$i]) : '';
                $qty = isset($med_qty[$i]) ? (int)$med_qty[$i] : 0;
                $ins_item->execute([
                    ':pid' => $prescription_id,
                    ':mname' => $name,
                    ':dose' => $dose,
                    ':unit' => $unit,
                    ':freq' => $freq,
                    ':dur' => $dur,
                    ':qty' => $qty
                ]);
            }
        }

        // Mark appointment as completed
        $upd_apt = $conn->prepare("UPDATE appointments SET status = 'completed' WHERE appointment_id = :aid");
        $upd_apt->execute([':aid' => $appointment_id]);

        $conn->commit();
        header('Location: ' . WEB_ROOT . '/public/doctor/manage_appointments.php?completed=1');
        exit;
    } catch (Exception $e) {
        $conn->rollBack();
        error_log('Consultation Save Error: ' . $e->getMessage());
        $save_error = 'Failed to save. Please try again.';
    }
}

// Set appointment to ongoing when page loads (lock)
if (in_array($appointment['status'], ['scheduled'], true)) {
    try {
        $upd = $conn->prepare("UPDATE appointments SET status = 'ongoing' WHERE appointment_id = :aid");
        $upd->execute([':aid' => $appointment_id]);
        $appointment['status'] = 'ongoing';
    } catch (Exception $e) {
        // If 'ongoing' not in ENUM, leave as scheduled
    }
}

// Load patient info
$patient = null;
$pat_stmt = $conn->prepare("
    SELECT sp.student_patient_id, sp.date_of_birth, sp.gender, sp.blood_group, sp.allergies, sp.chronic_conditions,
           u.first_name, u.last_name, u.email, u.phone_number
    FROM students_patients sp
    JOIN users u ON sp.user_id = u.user_id
    WHERE sp.student_patient_id = :spid
");
$pat_stmt->bindParam(':spid', $student_patient_id, PDO::PARAM_INT);
$pat_stmt->execute();
$patient = $pat_stmt->fetch(PDO::FETCH_ASSOC);

if (!$patient) {
    header('Location: ' . WEB_ROOT . '/public/doctor/manage_appointments.php?error=patient');
    exit;
}

$age = (new DateTime($patient['date_of_birth']))->diff(new DateTime())->y;

// Past consultations (past visits)
$past_consultations = [];
$past_stmt = $conn->prepare("
    SELECT c.consultation_date, c.chief_complaint, c.preliminary_diagnosis
    FROM consultations c
    WHERE c.student_patient_id = :spid AND c.consultation_id IN (
        SELECT consultation_id FROM consultations WHERE appointment_id != :aid
    )
    ORDER BY c.consultation_date DESC LIMIT 10
");
$past_stmt->bindParam(':spid', $student_patient_id, PDO::PARAM_INT);
$past_stmt->bindParam(':aid', $appointment_id, PDO::PARAM_INT);
$past_stmt->execute();
$past_consultations = $past_stmt->fetchAll(PDO::FETCH_ASSOC);

// Simpler: all past consultations for this patient (any appointment)
$past_stmt2 = $conn->prepare("
    SELECT c.consultation_date, c.chief_complaint, c.preliminary_diagnosis
    FROM consultations c
    WHERE c.student_patient_id = :spid AND c.appointment_id != :aid
    ORDER BY c.consultation_date DESC LIMIT 10
");
$past_stmt2->bindParam(':spid', $student_patient_id, PDO::PARAM_INT);
$past_stmt2->bindParam(':aid', $appointment_id, PDO::PARAM_INT);
$past_stmt2->execute();
$past_consultations = $past_stmt2->fetchAll(PDO::FETCH_ASSOC);

// Medical history (conditions)
$medical_history = [];
$mh_stmt = $conn->prepare("SELECT condition_name, diagnosis_date, status, notes FROM medical_history WHERE student_patient_id = :spid ORDER BY diagnosis_date DESC LIMIT 10");
$mh_stmt->bindParam(':spid', $student_patient_id, PDO::PARAM_INT);
$mh_stmt->execute();
$medical_history = $mh_stmt->fetchAll(PDO::FETCH_ASSOC);

$patient_name = htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - <?php echo htmlspecialchars(APP_NAME); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo WEB_ROOT; ?>/public/assets/css/sidebar.css">
    <style>
        :root { --primary-teal: #00ACB1; --teal-dark: #013047; --text-dark: #013047; --text-gray: #47878E; --border-color: #D5E4E6; --bg-primary: #f0f5f7; }
        body { font-family: 'Inter', sans-serif; background: var(--bg-primary); }
        .consult-section { background: #fff; border-radius: 12px; border: 1px solid var(--border-color); padding: 20px; margin-bottom: 20px; }
        .consult-section h5 { color: var(--teal-dark); margin-bottom: 16px; font-size: 1rem; }
        .form-label { font-weight: 600; color: var(--text-gray); font-size: 13px; }
        .btn-teal { background: var(--primary-teal); color: #fff; border: none; }
        .btn-teal:hover { background: #00989c; color: #fff; }
        .history-list { list-style: none; padding: 0; margin: 0; }
        .history-list li { padding: 8px 0; border-bottom: 1px solid #eee; font-size: 13px; }
        .med-row { display: grid; grid-template-columns: 2fr 1fr 80px 1.5fr 1fr 60px 32px; gap: 8px; align-items: end; margin-bottom: 10px; }
        @media (max-width: 768px) { .med-row { grid-template-columns: 1fr 1fr 1fr auto; } }
    </style>
</head>
<body>
<div class="dashboard-wrapper doctor-layout">
    <?php require_once INCLUDES_PATH . '/doctor_sidebar.php'; ?>
    <main class="main-content">
        <div class="container-dashboard" style="max-width: 900px; margin: 0 auto; padding: 24px;">
            <div class="page-header" style="margin-bottom: 24px;">
                <a href="<?php echo WEB_ROOT; ?>/public/doctor/manage_appointments.php" class="btn btn-outline-secondary btn-sm mb-2">← Back to Appointments</a>
                <h1>Consultation: <?php echo $patient_name; ?></h1>
                <p><?php echo date('M d, Y \a\t g:i A', strtotime($appointment['appointment_date'] . ' ' . $appointment['appointment_time'])); ?> · Reason: <?php echo htmlspecialchars($appointment['reason_for_visit'] ?? '—'); ?></p>
            </div>

            <?php if (!empty($save_error)): ?>
                <div class="alert alert-danger"><?php echo htmlspecialchars($save_error); ?></div>
            <?php endif; ?>

            <!-- Step 5: Patient history -->
            <div class="consult-section">
                <h5>Patient history</h5>
                <ul class="history-list">
                    <li><strong>Age:</strong> <?php echo $age; ?></li>
                    <li><strong>Allergies:</strong> <?php echo $patient['allergies'] ? htmlspecialchars($patient['allergies']) : 'None'; ?></li>
                    <li><strong>Chronic conditions:</strong> <?php echo $patient['chronic_conditions'] ? htmlspecialchars($patient['chronic_conditions']) : 'None'; ?></li>
                </ul>
                <?php if (!empty($past_consultations)): ?>
                    <p class="mb-1 mt-2"><strong>Past visits</strong></p>
                    <ul class="history-list">
                        <?php foreach ($past_consultations as $pc): ?>
                            <li><?php echo date('M j', strtotime($pc['consultation_date'])); ?> – <?php echo htmlspecialchars($pc['chief_complaint'] ?? $pc['preliminary_diagnosis'] ?? 'Visit'); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <form method="post" action="">
                <input type="hidden" name="complete_consultation" value="1">

                <!-- Step 6: Clinical data -->
                <div class="consult-section">
                    <h5>Clinical data</h5>
                    <div class="mb-3">
                        <label class="form-label">Chief complaint</label>
                        <input type="text" name="chief_complaint" class="form-control" placeholder="e.g. Fever for 2 days" value="<?php echo htmlspecialchars($_POST['chief_complaint'] ?? $appointment['reason_for_visit'] ?? ''); ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Symptoms / History of present illness</label>
                        <textarea name="history_of_present_illness" class="form-control" rows="2" placeholder="e.g. Headache, body pain, mild cough"><?php echo htmlspecialchars($_POST['history_of_present_illness'] ?? ''); ?></textarea>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Temp (°C)</label>
                            <input type="number" step="0.1" name="vital_temp" class="form-control" placeholder="38.5" value="<?php echo htmlspecialchars($_POST['vital_temp'] ?? ''); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">BP</label>
                            <input type="text" name="vital_bp" class="form-control" placeholder="110/70" value="<?php echo htmlspecialchars($_POST['vital_bp'] ?? ''); ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">HR (bpm)</label>
                            <input type="number" name="vital_hr" class="form-control" placeholder="85" value="<?php echo htmlspecialchars($_POST['vital_hr'] ?? ''); ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">RR</label>
                            <input type="number" name="vital_rr" class="form-control" placeholder="—" value="<?php echo htmlspecialchars($_POST['vital_rr'] ?? ''); ?>">
                        </div>
                    </div>
                    <div class="mb-3 mt-3">
                        <label class="form-label">Physical examination</label>
                        <textarea name="physical_examination" class="form-control" rows="1" placeholder="Optional"><?php echo htmlspecialchars($_POST['physical_examination'] ?? ''); ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Diagnosis</label>
                        <input type="text" name="preliminary_diagnosis" class="form-control" placeholder="e.g. Acute Viral Infection" value="<?php echo htmlspecialchars($_POST['preliminary_diagnosis'] ?? ''); ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Treatment plan</label>
                        <textarea name="treatment_plan" class="form-control" rows="1" placeholder="e.g. Rest and hydration"><?php echo htmlspecialchars($_POST['treatment_plan'] ?? ''); ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Clinical notes</label>
                        <textarea name="consultation_notes" class="form-control" rows="2" placeholder="Patient advised..."><?php echo htmlspecialchars($_POST['consultation_notes'] ?? ''); ?></textarea>
                    </div>
                </div>

                <!-- Step 7: Prescription -->
                <div class="consult-section">
                    <h5>Prescription</h5>
                    <div id="meds-container">
                        <div class="med-row">
                            <div><label class="form-label">Medicine</label><input type="text" name="med_name[]" class="form-control form-control-sm" placeholder="e.g. Paracetamol 500mg"></div>
                            <div><label class="form-label">Dose</label><input type="text" name="med_dose[]" class="form-control form-control-sm" placeholder="500"></div>
                            <div><label class="form-label">Unit</label><select name="med_unit[]" class="form-select form-select-sm"><option value="mg">mg</option><option value="tablets">tablets</option><option value="ml">ml</option><option value="capsules">capsules</option></select></div>
                            <div><label class="form-label">Frequency</label><input type="text" name="med_frequency[]" class="form-control form-control-sm" placeholder="Every 6 hours"></div>
                            <div><label class="form-label">Duration</label><input type="text" name="med_duration[]" class="form-control form-control-sm" placeholder="3 days"></div>
                            <div><label class="form-label">Qty</label><input type="number" name="med_quantity[]" class="form-control form-control-sm" min="0" value="0"></div>
                            <div><button type="button" class="btn btn-outline-danger btn-sm remove-med" title="Remove">×</button></div>
                        </div>
                    </div>
                    <button type="button" class="btn btn-outline-teal btn-sm mt-2" id="add-med">+ Add medication</button>
                </div>

                <div class="consult-section">
                    <button type="submit" class="btn btn-teal btn-lg">Complete &amp; Generate Prescription</button>
                </div>
            </form>
        </div>
    </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function() {
    var template = document.querySelector('.med-row').cloneNode(true);
    template.querySelectorAll('input').forEach(function(i) { i.value = ''; });
    template.querySelector('input[name="med_quantity[]"]').value = '0';

    document.getElementById('add-med').addEventListener('click', function() {
        var clone = template.cloneNode(true);
        document.getElementById('meds-container').appendChild(clone);
    });

    document.getElementById('meds-container').addEventListener('click', function(e) {
        if (e.target.classList.contains('remove-med')) {
            var row = e.target.closest('.med-row');
            if (document.querySelectorAll('.med-row').length > 1) row.remove();
        }
    });
})();
</script>
</body>
</html>

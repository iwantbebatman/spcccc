<?php
/**
 * Doctor - Consultations Page (Sidebar Menu)
 * Purpose: View past consultation records (read-only)
 * Features: List completed consultations, filter by patient/date/diagnosis, view details
 */

require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_DOCTOR);

$page_title = 'Consultations';
$user_id = $_SESSION['user_id'];

$doctor_id = null;
try {
    $conn = getDBConnection();
    $stmt = $conn->prepare("SELECT doctor_id FROM doctors WHERE user_id = :user_id");
    $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
    $stmt->execute();
    $doctor_id = $stmt->fetch(PDO::FETCH_ASSOC)['doctor_id'] ?? null;
} catch (Exception $e) {
    error_log('Doctor ID Error: ' . $e->getMessage());
}

$filter_patient = isset($_GET['patient']) ? trim($_GET['patient']) : '';
$filter_date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$filter_date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$filter_diagnosis = isset($_GET['diagnosis']) ? trim($_GET['diagnosis']) : '';
$view_id = isset($_GET['view']) ? (int)$_GET['view'] : 0;

$consultations = [];
$consultation_detail = null;

try {
    if ($doctor_id) {
        $query = "SELECT 
                    c.consultation_id, c.consultation_date, c.chief_complaint, c.preliminary_diagnosis,
                    c.vital_signs_temperature, c.vital_signs_bp, c.vital_signs_heart_rate,
                    CONCAT(u.first_name, ' ', u.last_name) as patient_name,
                    sp.student_patient_id
                  FROM consultations c
                  JOIN students_patients sp ON c.student_patient_id = sp.student_patient_id
                  JOIN users u ON sp.user_id = u.user_id
                  WHERE c.doctor_id = :doctor_id AND c.consultation_status = 'completed'";
        $params = [':doctor_id' => $doctor_id];

        if ($filter_patient !== '') {
            $query .= " AND (u.first_name LIKE :patient OR u.last_name LIKE :patient OR CONCAT(u.first_name, ' ', u.last_name) LIKE :patient)";
            $params[':patient'] = "%{$filter_patient}%";
        }
        if ($filter_date_from !== '') {
            $query .= " AND DATE(c.consultation_date) >= :date_from";
            $params[':date_from'] = $filter_date_from;
        }
        if ($filter_date_to !== '') {
            $query .= " AND DATE(c.consultation_date) <= :date_to";
            $params[':date_to'] = $filter_date_to;
        }
        if ($filter_diagnosis !== '') {
            $query .= " AND (c.preliminary_diagnosis LIKE :diag OR c.chief_complaint LIKE :diag)";
            $params[':diag'] = "%{$filter_diagnosis}%";
        }

        $query .= " ORDER BY c.consultation_date DESC LIMIT 100";
        $stmt = $conn->prepare($query);
        foreach ($params as $k => $v) $stmt->bindValue($k, $v);
        $stmt->execute();
        $consultations = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($view_id > 0) {
            $det = $conn->prepare("
                SELECT c.*, CONCAT(u.first_name, ' ', u.last_name) as patient_name, sp.allergies, sp.chronic_conditions
                FROM consultations c
                JOIN students_patients sp ON c.student_patient_id = sp.student_patient_id
                JOIN users u ON sp.user_id = u.user_id
                WHERE c.consultation_id = :cid AND c.doctor_id = :did
            ");
            $det->execute([':cid' => $view_id, ':did' => $doctor_id]);
            $consultation_detail = $det->fetch(PDO::FETCH_ASSOC);
        }
    }
} catch (Exception $e) {
    error_log('Consultations List Error: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo WEB_ROOT; ?>/public/assets/css/sidebar.css">
    <style>
        :root { --primary-teal: #00ACB1; --teal-dark: #013047; --text-dark: #013047; --text-gray: #47878E; --border-color: #D5E4E6; --bg-primary: #f0f5f7; }
        body { font-family: 'Inter', sans-serif; background: var(--bg-primary); }
        .dashboard-wrapper { min-height: 100vh; display: flex; }
        .main-content { margin-left: 280px; flex: 1; padding: 24px; }
        .page-header { margin-bottom: 24px; padding: 24px; background: linear-gradient(135deg, rgba(0,172,177,0.08) 0%, rgba(31,108,117,0.04) 100%); border-radius: 12px; border: 1px solid var(--border-color); }
        .page-header h1 { font-size: 1.75rem; font-weight: 700; color: var(--teal-dark); }
        .filter-bar { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 20px; }
        .filter-bar input, .filter-bar select { padding: 8px 12px; border-radius: 8px; border: 1px solid var(--border-color); }
        .filter-bar .btn { background: var(--primary-teal); color: #fff; border: none; padding: 8px 16px; border-radius: 8px; }
        .consult-card { background: #fff; border: 1px solid var(--border-color); border-radius: 10px; padding: 16px; margin-bottom: 12px; transition: all 0.2s; }
        .consult-card:hover { border-color: var(--primary-teal); box-shadow: 0 4px 12px rgba(0,172,177,0.1); }
        .consult-card .patient { font-weight: 600; color: var(--text-dark); }
        .consult-card .meta { font-size: 12px; color: var(--text-gray); margin-top: 4px; }
        .detail-panel { background: #fff; border: 1px solid var(--border-color); border-radius: 12px; padding: 24px; }
        .detail-panel .label { font-weight: 600; color: var(--text-gray); font-size: 12px; }
        .detail-panel .value { margin-bottom: 12px; }
    </style>
</head>
<body>
<div class="dashboard-wrapper doctor-layout">
    <?php require_once INCLUDES_PATH . '/doctor_sidebar.php'; ?>
    <main class="main-content">
        <div class="container-fluid">
            <div class="page-header">
                <h1>Consultations</h1>
                <p class="mb-0 text-muted">View past consultation records (read-only)</p>
            </div>

            <form method="get" class="filter-bar">
                <input type="text" name="patient" placeholder="Patient name" value="<?php echo htmlspecialchars($filter_patient); ?>" class="form-control" style="max-width: 180px;">
                <input type="date" name="date_from" value="<?php echo htmlspecialchars($filter_date_from); ?>" placeholder="From" class="form-control" style="max-width: 150px;">
                <input type="date" name="date_to" value="<?php echo htmlspecialchars($filter_date_to); ?>" placeholder="To" class="form-control" style="max-width: 150px;">
                <input type="text" name="diagnosis" placeholder="Diagnosis" value="<?php echo htmlspecialchars($filter_diagnosis); ?>" class="form-control" style="max-width: 180px;">
                <button type="submit" class="btn">Filter</button>
                <a href="<?php echo WEB_ROOT; ?>/public/doctor/consultations_list.php" class="btn btn-outline-secondary">Clear</a>
            </form>

            <?php if ($consultation_detail): ?>
                <div class="detail-panel mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5>Consultation Details</h5>
                        <a href="<?php echo WEB_ROOT; ?>/public/doctor/consultations_list.php?<?php echo http_build_query(array_filter(['patient' => $filter_patient, 'date_from' => $filter_date_from, 'date_to' => $filter_date_to, 'diagnosis' => $filter_diagnosis])); ?>" class="btn btn-sm btn-outline-secondary">← Back to list</a>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="value"><span class="label">Patient</span><br><?php echo htmlspecialchars($consultation_detail['patient_name']); ?></div>
                            <div class="value"><span class="label">Date</span><br><?php echo date('M d, Y H:i', strtotime($consultation_detail['consultation_date'])); ?></div>
                            <div class="value"><span class="label">Chief Complaint</span><br><?php echo nl2br(htmlspecialchars($consultation_detail['chief_complaint'] ?? '—')); ?></div>
                            <div class="value"><span class="label">Diagnosis</span><br><?php echo nl2br(htmlspecialchars($consultation_detail['preliminary_diagnosis'] ?? '—')); ?></div>
                        </div>
                        <div class="col-md-6">
                            <div class="value"><span class="label">Vitals</span><br>Temp: <?php echo htmlspecialchars($consultation_detail['vital_signs_temperature'] ?? '—'); ?>°C | BP: <?php echo htmlspecialchars($consultation_detail['vital_signs_bp'] ?? '—'); ?> | HR: <?php echo htmlspecialchars($consultation_detail['vital_signs_heart_rate'] ?? '—'); ?> bpm</div>
                            <div class="value"><span class="label">History of Present Illness</span><br><?php echo nl2br(htmlspecialchars($consultation_detail['history_of_present_illness'] ?? '—')); ?></div>
                            <div class="value"><span class="label">Treatment Plan</span><br><?php echo nl2br(htmlspecialchars($consultation_detail['treatment_plan'] ?? '—')); ?></div>
                            <div class="value"><span class="label">Notes</span><br><?php echo nl2br(htmlspecialchars($consultation_detail['consultation_notes'] ?? '—')); ?></div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="consult-list">
                <?php if (empty($consultations)): ?>
                    <div class="text-center py-5 text-muted">No consultations found.</div>
                <?php else: ?>
                    <?php foreach ($consultations as $c): ?>
                        <div class="consult-card">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <div class="patient"><?php echo htmlspecialchars($c['patient_name']); ?></div>
                                    <div class="meta"><?php echo date('M d, Y H:i', strtotime($c['consultation_date'])); ?> · <?php echo htmlspecialchars($c['chief_complaint'] ?? '—'); ?></div>
                                    <?php if (!empty($c['preliminary_diagnosis'])): ?>
                                        <div class="meta">Diagnosis: <?php echo htmlspecialchars($c['preliminary_diagnosis']); ?></div>
                                    <?php endif; ?>
                                </div>
                                <a href="?view=<?php echo (int)$c['consultation_id']; ?>&<?php echo http_build_query(array_filter(['patient' => $filter_patient, 'date_from' => $filter_date_from, 'date_to' => $filter_date_to, 'diagnosis' => $filter_diagnosis])); ?>" class="btn btn-sm btn-outline-primary">View</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

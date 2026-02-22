<?php
/**
 * Doctor - Prescriptions Page
 * Purpose: List all prescriptions issued by this doctor (read-only)
 * Features: View, Download PDF (print), Reprint, Search by patient
 * No editing after submission.
 */

require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_DOCTOR);

$page_title = 'Prescriptions';
$user_id = $_SESSION['user_id'];

$doctor_id = null;
$prescriptions = [];
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$view_id = isset($_GET['view']) ? (int)$_GET['view'] : 0;
$prescription_detail = null;

try {
    $conn = getDBConnection();
    $stmt = $conn->prepare("SELECT doctor_id FROM doctors WHERE user_id = :user_id");
    $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
    $stmt->execute();
    $doctor_id = $stmt->fetch(PDO::FETCH_ASSOC)['doctor_id'] ?? null;

    if ($doctor_id) {
        $query = "SELECT p.prescription_id, p.prescription_date, p.issued_date, p.status,
                         CONCAT(u.first_name, ' ', u.last_name) as patient_name,
                         c.chief_complaint, c.preliminary_diagnosis
                  FROM prescriptions p
                  JOIN students_patients sp ON p.student_patient_id = sp.student_patient_id
                  JOIN users u ON sp.user_id = u.user_id
                  LEFT JOIN consultations c ON p.consultation_id = c.consultation_id
                  WHERE p.doctor_id = :doctor_id";
        $params = [':doctor_id' => $doctor_id];
        if ($search !== '') {
            $query .= " AND (u.first_name LIKE :search OR u.last_name LIKE :search OR CONCAT(u.first_name, ' ', u.last_name) LIKE :search)";
            $params[':search'] = "%{$search}%";
        }
        $query .= " ORDER BY p.issued_date DESC LIMIT 100";
        $stmt = $conn->prepare($query);
        foreach ($params as $k => $v) $stmt->bindValue($k, $v);
        $stmt->execute();
        $prescriptions = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($view_id > 0) {
            $det = $conn->prepare("
                SELECT p.*, CONCAT(u.first_name, ' ', u.last_name) as patient_name, u.phone_number,
                       c.chief_complaint, c.preliminary_diagnosis, c.consultation_date
                FROM prescriptions p
                JOIN students_patients sp ON p.student_patient_id = sp.student_patient_id
                JOIN users u ON sp.user_id = u.user_id
                JOIN consultations c ON p.consultation_id = c.consultation_id
                WHERE p.prescription_id = :pid AND p.doctor_id = :did
            ");
            $det->execute([':pid' => $view_id, ':did' => $doctor_id]);
            $prescription_detail = $det->fetch(PDO::FETCH_ASSOC);
            if ($prescription_detail) {
                $items = $conn->prepare("SELECT medication_name, dose, unit, frequency, duration, quantity_dispensed FROM prescription_items WHERE prescription_id = :pid");
                $items->execute([':pid' => $view_id]);
                $prescription_detail['items'] = $items->fetchAll(PDO::FETCH_ASSOC);
            }
        }
    }
} catch (Exception $e) {
    error_log('Prescriptions Error: ' . $e->getMessage());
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
        .presc-card { background: #fff; border: 1px solid var(--border-color); border-radius: 10px; padding: 16px; margin-bottom: 12px; }
        .presc-card:hover { border-color: var(--primary-teal); }
        .print-prescription { max-width: 800px; margin: 0 auto; padding: 40px; font-family: serif; }
        .print-prescription .rx-header { border-bottom: 2px solid #000; padding-bottom: 12px; margin-bottom: 20px; }
        .print-prescription table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        .print-prescription th, .print-prescription td { border: 1px solid #333; padding: 8px; text-align: left; }
        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body>
<div class="dashboard-wrapper doctor-layout">
    <?php require_once INCLUDES_PATH . '/doctor_sidebar.php'; ?>
    <main class="main-content">
        <div class="container-fluid">
            <div class="page-header">
                <h1>Prescriptions</h1>
                <p class="mb-0 text-muted">View past prescriptions. No editing after submission.</p>
            </div>

            <form method="get" class="d-flex gap-2 mb-4 no-print">
                <input type="text" name="search" class="form-control" placeholder="Search by patient name" value="<?php echo htmlspecialchars($search); ?>" style="max-width: 280px;">
                <button type="submit" class="btn">Search</button>
                <?php if ($search): ?><a href="<?php echo WEB_ROOT; ?>/public/doctor/manage_prescriptions.php" class="btn btn-outline-secondary">Clear</a><?php endif; ?>
            </form>

            <?php if ($prescription_detail): ?>
            <div class="no-print mb-4">
                <a href="<?php echo WEB_ROOT; ?>/public/doctor/manage_prescriptions.php?<?php echo $search ? 'search=' . urlencode($search) : ''; ?>" class="btn btn-outline-secondary mb-2">← Back to list</a>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-primary" onclick="window.print()">Download PDF / Print</button>
                    <a href="?view=<?php echo $view_id; ?>" target="_blank" class="btn btn-outline-primary">Reprint (new tab)</a>
                </div>
            </div>
            <div id="prescription-print" class="print-prescription">
                <div class="rx-header">
                    <h4><?php echo htmlspecialchars(APP_NAME); ?></h4>
                    <p class="mb-0">PRESCRIPTION</p>
                </div>
                <p><strong>Patient:</strong> <?php echo htmlspecialchars($prescription_detail['patient_name']); ?></p>
                <p><strong>Date:</strong> <?php echo date('F d, Y', strtotime($prescription_detail['prescription_date'])); ?></p>
                <p><strong>Diagnosis:</strong> <?php echo htmlspecialchars($prescription_detail['preliminary_diagnosis'] ?? '—'); ?></p>
                <table>
                    <thead><tr><th>Medication</th><th>Dose</th><th>Frequency</th><th>Duration</th><th>Qty</th></tr></thead>
                    <tbody>
                        <?php foreach ($prescription_detail['items'] ?? [] as $item): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($item['medication_name']); ?></td>
                            <td><?php echo htmlspecialchars(($item['dose'] ?? '') . ' ' . ($item['unit'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars($item['frequency'] ?? '—'); ?></td>
                            <td><?php echo htmlspecialchars($item['duration'] ?? '—'); ?></td>
                            <td><?php echo (int)($item['quantity_dispensed'] ?? 0); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if (!empty($prescription_detail['special_instructions'])): ?>
                    <p class="mt-3"><strong>Special Instructions:</strong> <?php echo nl2br(htmlspecialchars($prescription_detail['special_instructions'])); ?></p>
                <?php endif; ?>
            </div>
            <?php else: ?>
            <div class="presc-list">
                <?php if (empty($prescriptions)): ?>
                    <div class="text-center py-5 text-muted">No prescriptions found.</div>
                <?php else: ?>
                    <?php foreach ($prescriptions as $p): ?>
                    <div class="presc-card">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="fw-bold"><?php echo htmlspecialchars($p['patient_name']); ?></div>
                                <div class="text-muted small"><?php echo date('M d, Y', strtotime($p['prescription_date'])); ?> · <?php echo htmlspecialchars($p['preliminary_diagnosis'] ?? $p['chief_complaint'] ?? '—'); ?></div>
                                <span class="badge bg-secondary mt-1"><?php echo htmlspecialchars($p['status']); ?></span>
                            </div>
                            <a href="?view=<?php echo (int)$p['prescription_id']; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>" class="btn btn-sm btn-outline-primary">View</a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($prescription_detail): ?>
<script>
function doPrint() {
    window.print();
}
</script>
<?php endif; ?>
</body>
</html>

<?php
/**
 * Student - Prescription Details
 * Full page: for open in new tab, Print, PDF.
 * Embed mode (?embed=1): content only for modal iframe.
 */
require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_STUDENT);

$user_id = $_SESSION['user_id'];
$prescription_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$print_mode = isset($_GET['print']);
$embed_mode = isset($_GET['embed']) && $_GET['embed'] === '1';

$prescription = null;
$items = [];
$student_patient_id = null;

try {
    $conn = getDBConnection();
    $stmt = $conn->prepare("SELECT student_patient_id FROM students_patients WHERE user_id = :uid AND status = 'active'");
    $stmt->execute([':uid' => $user_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $student_patient_id = $row['student_patient_id'] ?? null;

    if ($student_patient_id && $prescription_id > 0) {
        $stmt = $conn->prepare("
            SELECT p.*, CONCAT(u.first_name, ' ', u.last_name) AS doctor_name
            FROM prescriptions p
            LEFT JOIN doctors d ON p.doctor_id = d.doctor_id
            LEFT JOIN users u ON d.user_id = u.user_id
            WHERE p.prescription_id = :pid AND p.student_patient_id = :spid
        ");
        $stmt->execute([':pid' => $prescription_id, ':spid' => $student_patient_id]);
        $prescription = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($prescription) {
            $stmt = $conn->prepare("SELECT medication_name, dose, unit, frequency, duration, notes FROM prescription_items WHERE prescription_id = :pid ORDER BY item_id");
            $stmt->execute([':pid' => $prescription_id]);
            $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (Exception $e) {
    error_log('Student Prescription Details: ' . $e->getMessage());
}

if (!$prescription) {
    if ($embed_mode) {
        echo '<p style="padding:20px;color:#6b7280;">Prescription not found.</p>';
        exit;
    }
    header('Location: ' . WEB_ROOT . '/public/student/prescriptions.php?error=invalid');
    exit;
}

$today = date('Y-m-d');
$is_expired = in_array($prescription['status'], ['expired', 'cancelled']) || ($prescription['validity_end_date'] && $prescription['validity_end_date'] < $today);
$page_title = 'Prescription #' . $prescription_id;
$app_name = APP_NAME;
$web_root = WEB_ROOT;

// ----- Embed mode: content only for modal iframe -----
if ($embed_mode) {
    header('Content-Type: text/html; charset=utf-8');
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <style>
            @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');
            :root { --primary-purple: #7c3aed; --text-dark: #1f2937; --text-light: #6b7280; --border-color: #e5e7eb; }
            * { font-family: 'Inter', sans-serif; box-sizing: border-box; margin: 0; padding: 0; }
            body { background: #fff; padding: 20px 24px; font-size: 14px; color: var(--text-dark); }
            .detail-card { background: #f9fafb; border-radius: 8px; border: 1px solid var(--border-color); padding: 16px 20px; margin-bottom: 16px; }
            .detail-card h5 { color: var(--text-dark); margin-bottom: 12px; padding-bottom: 8px; border-bottom: 1px solid var(--border-color); font-size: 15px; }
            .med-row { padding: 10px 0; border-bottom: 1px solid #f3f4f6; }
            .med-row:last-child { border-bottom: none; }
            .med-name { font-weight: 600; color: var(--text-dark); }
            .med-meta { font-size: 13px; color: var(--text-light); margin-top: 4px; }
            .special-instr { background: #f5f3ff; padding: 12px; border-radius: 8px; border-left: 4px solid var(--primary-purple); font-size: 13px; }
            .badge { padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: 500; }
            .badge-active { background: #d1fae5; color: #065f46; }
            .badge-expired { background: #e5e7eb; color: #6b7280; }
        </style>
    </head>
    <body>
        <div class="detail-card">
            <div style="display:flex;flex-wrap:wrap;gap:16px 24px;margin-bottom:12px;">
                <div><strong>Date issued:</strong> <?php echo date('F d, Y \a\t g:i A', strtotime($prescription['issued_date'])); ?></div>
                <div><strong>Doctor:</strong> <?php echo !empty($prescription['doctor_name']) ? 'Dr. ' . htmlspecialchars($prescription['doctor_name']) : '—'; ?></div>
            </div>
            <?php if (!empty($prescription['validity_end_date'])): ?>
            <div style="margin-bottom:8px;"><strong>Valid until:</strong> <?php echo date('F d, Y', strtotime($prescription['validity_end_date'])); ?></div>
            <?php endif; ?>
            <div><strong>Status:</strong> <span class="badge <?php echo $is_expired ? 'badge-expired' : 'badge-active'; ?>"><?php echo $is_expired ? 'Expired' : 'Active'; ?></span></div>
        </div>

        <div class="detail-card">
            <h5>Medications</h5>
            <?php foreach ($items as $item): ?>
            <div class="med-row">
                <div class="med-name"><?php echo htmlspecialchars($item['medication_name']); ?></div>
                <div class="med-meta">
                    <?php
                    $parts = [];
                    if (!empty($item['dose'])) $parts[] = 'Dosage: ' . htmlspecialchars($item['dose']) . (isset($item['unit']) && $item['unit'] ? ' ' . $item['unit'] : '');
                    if (!empty($item['frequency'])) $parts[] = 'Frequency: ' . htmlspecialchars($item['frequency']);
                    if (!empty($item['duration'])) $parts[] = 'Duration: ' . htmlspecialchars($item['duration']);
                    echo implode(' &nbsp;|&nbsp; ', $parts);
                    ?>
                </div>
                <?php if (!empty($item['notes'])): ?>
                <div class="med-meta mt-1">Notes: <?php echo htmlspecialchars($item['notes']); ?></div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
            <?php if (empty($items)): ?>
            <p style="color:var(--text-light);margin:0;">No medication items.</p>
            <?php endif; ?>
        </div>

        <?php if (!empty(trim($prescription['special_instructions'] ?? ''))): ?>
        <div class="detail-card">
            <h5>Special instructions</h5>
            <div class="special-instr"><?php echo nl2br(htmlspecialchars(trim($prescription['special_instructions']))); ?></div>
        </div>
        <?php endif; ?>
    </body>
    </html>
    <?php
    exit;
}

// ----- Full page (open in new tab, print, PDF) -----
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - <?php echo htmlspecialchars($app_name); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');
        :root { --primary-purple: #7c3aed; --text-dark: #1f2937; --border-color: #e5e7eb; }
        * { font-family: 'Inter', sans-serif; box-sizing: border-box; }
        body { background: #f9fafb; }
        .student-layout .main-content { margin-left: 280px; padding: 24px 20px; min-height: 100vh; }
        @media (max-width: 991.98px) { .student-layout .main-content { margin-left: 0; padding: 16px 12px; padding-top: 80px; } }
        .detail-card { background: #fff; border-radius: 12px; border: 1px solid var(--border-color); padding: 24px; margin-bottom: 20px; }
        .detail-card h5 { color: var(--text-dark); margin-bottom: 16px; padding-bottom: 8px; border-bottom: 1px solid var(--border-color); }
        .med-row { padding: 12px 0; border-bottom: 1px solid #f3f4f6; }
        .med-row:last-child { border-bottom: none; }
        .med-name { font-weight: 600; color: var(--text-dark); }
        .med-meta { font-size: 0.9rem; color: #6b7280; margin-top: 4px; }
        .special-instr { background: #f5f3ff; padding: 12px; border-radius: 8px; border-left: 4px solid var(--primary-purple); }
        .btn-teal { background: var(--primary-purple); color: #fff; border: none; padding: 10px 20px; border-radius: 8px; font-weight: 600; }
        .btn-teal:hover { background: #5b21b6; color: #fff; }
        .btn-outline-teal { background: transparent; color: var(--primary-purple); border: 2px solid var(--primary-purple); padding: 8px 18px; border-radius: 8px; font-weight: 600; }
        .btn-outline-teal:hover { background: rgba(124,58,237,0.08); color: var(--primary-purple); }
        .print-view .main-content { margin-left: 0 !important; padding: 20px !important; }
        @media print {
            body { background: #fff; }
            .no-print { display: none !important; }
            .main-content { margin-left: 0 !important; padding: 0 !important; }
            .detail-card { border: 1px solid #333; box-shadow: none; }
        }
    </style>
</head>
<body class="<?php echo $print_mode ? 'print-view' : ''; ?>">
<div class="dashboard-wrapper student-layout">
    <?php if (!$print_mode): require_once INCLUDES_PATH . '/student_sidebar.php'; endif; ?>
    <main class="main-content">
        <div class="container-fluid">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 no-print">
                <div>
                    <a href="<?php echo $web_root; ?>/public/student/prescriptions.php" class="text-decoration-none text-secondary me-2">← Prescriptions</a>
                    <h1 class="mb-0 d-inline">Prescription #<?php echo $prescription_id; ?></h1>
                </div>
                <div class="mt-2 mt-md-0">
                    <button type="button" class="btn btn-outline-teal me-2" id="btnPrint">Print</button>
                    <a href="<?php echo $web_root; ?>/public/student/prescription_details.php?id=<?php echo $prescription_id; ?>&print=1" target="_blank" class="btn btn-teal" id="btnPdf">Download PDF</a>
                </div>
            </div>
            <p class="text-muted small no-print mb-0">Download PDF: opens print view in a new window — choose &quot;Save as PDF&quot; in the print dialog.</p>

            <div id="prescription-content">
                <div class="detail-card">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <strong>Date issued:</strong> <?php echo date('F d, Y \a\t g:i A', strtotime($prescription['issued_date'])); ?>
                        </div>
                        <div class="col-md-6">
                            <strong>Doctor:</strong> <?php echo !empty($prescription['doctor_name']) ? 'Dr. ' . htmlspecialchars($prescription['doctor_name']) : '—'; ?>
                        </div>
                    </div>
                    <?php if (!empty($prescription['validity_end_date'])): ?>
                    <div class="mb-3"><strong>Valid until:</strong> <?php echo date('F d, Y', strtotime($prescription['validity_end_date'])); ?></div>
                    <?php endif; ?>
                    <div><strong>Status:</strong> <span class="badge <?php echo $is_expired ? 'bg-secondary' : 'bg-success'; ?>"><?php echo $is_expired ? 'Expired' : 'Active'; ?></span></div>
                </div>

                <div class="detail-card">
                    <h5>Medications</h5>
                    <?php foreach ($items as $item): ?>
                    <div class="med-row">
                        <div class="med-name"><?php echo htmlspecialchars($item['medication_name']); ?></div>
                        <div class="med-meta">
                            <?php
                            $parts = [];
                            if (!empty($item['dose'])) $parts[] = 'Dosage: ' . htmlspecialchars($item['dose']) . (isset($item['unit']) && $item['unit'] ? ' ' . $item['unit'] : '');
                            if (!empty($item['frequency'])) $parts[] = 'Frequency: ' . htmlspecialchars($item['frequency']);
                            if (!empty($item['duration'])) $parts[] = 'Duration: ' . htmlspecialchars($item['duration']);
                            echo implode(' &nbsp;|&nbsp; ', $parts);
                            ?>
                        </div>
                        <?php if (!empty($item['notes'])): ?>
                        <div class="med-meta mt-1">Notes: <?php echo htmlspecialchars($item['notes']); ?></div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                    <?php if (empty($items)): ?>
                    <p class="text-muted mb-0">No medication items.</p>
                    <?php endif; ?>
                </div>

                <?php if (!empty(trim($prescription['special_instructions'] ?? ''))): ?>
                <div class="detail-card">
                    <h5>Special instructions</h5>
                    <div class="special-instr"><?php echo nl2br(htmlspecialchars(trim($prescription['special_instructions']))); ?></div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<script>
(function() {
    var btnPrint = document.getElementById('btnPrint');
    var btnPdf = document.getElementById('btnPdf');
    if (btnPrint) btnPrint.addEventListener('click', function() { window.print(); });
    if (btnPdf) btnPdf.addEventListener('click', function(e) {
        e.preventDefault();
        var w = window.open(this.href, 'PrescriptionPrint', 'width=800,height=900');
        if (w) w.onload = function() { w.print(); };
    });
})();
</script>
</body>
</html>

<?php
/**
 * Student - My Prescriptions
 * UI matches appointments page. Prescription details open in modal.
 */
require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_STUDENT);

$user_id = $_SESSION['user_id'];
$page_title = 'My Prescriptions';

$prescriptions = [];
$student_patient_id = null;

try {
    $conn = getDBConnection();
    $stmt = $conn->prepare("SELECT student_patient_id FROM students_patients WHERE user_id = :uid AND status = 'active'");
    $stmt->execute([':uid' => $user_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $student_patient_id = $row['student_patient_id'] ?? null;

    if ($student_patient_id) {
        $stmt = $conn->prepare("
            SELECT p.prescription_id, p.prescription_date, p.issued_date, p.validity_end_date, p.status, p.special_instructions,
                   CONCAT(u.first_name, ' ', u.last_name) AS doctor_name
            FROM prescriptions p
            LEFT JOIN doctors d ON p.doctor_id = d.doctor_id
            LEFT JOIN users u ON d.user_id = u.user_id
            WHERE p.student_patient_id = :spid
            ORDER BY p.issued_date DESC
        ");
        $stmt->execute([':spid' => $student_patient_id]);
        $prescriptions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log('Student Prescriptions: ' . $e->getMessage());
}

$today = date('Y-m-d');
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

        .prescriptions-card {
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

        .prescriptions-table {
            width: 100%;
            border-collapse: collapse;
        }

        .prescriptions-table thead {
            border-bottom: 1px solid var(--border-color);
        }

        .prescriptions-table th {
            padding: 12px 16px;
            text-align: left;
            font-weight: 500;
            font-size: 14px;
            color: var(--text-dark);
            background: transparent;
        }

        .prescriptions-table td {
            padding: 16px;
            font-size: 14px;
            color: var(--text-dark);
            border-bottom: 1px solid #f3f4f6;
        }

        .prescriptions-table tbody tr:hover {
            background: #f9fafb;
        }

        .status-badge {
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
            display: inline-block;
        }

        .status-active {
            background: #d1fae5;
            color: #065f46;
        }

        .status-expired {
            background: #e5e7eb;
            color: #6b7280;
        }

        .btn-view {
            background: transparent;
            color: var(--primary-purple);
            border: 1px solid var(--primary-purple);
            padding: 6px 14px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            transition: all 0.2s;
        }

        .btn-view:hover {
            background: rgba(124, 58, 237, 0.08);
            color: var(--purple-dark);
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

        .pagination-center { color: var(--text-light); }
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

        .pagination-right i.disabled { opacity: 0.3; cursor: not-allowed; }

        .page-footer {
            padding: 20px 30px;
            color: var(--text-light);
            font-size: 12px;
        }

        /* Prescription Details Modal */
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
            max-width: 700px;
            max-height: 90vh;
            display: flex;
            flex-direction: column;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
        }

        .modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-shrink: 0;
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
            padding: 0;
            overflow: hidden;
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .modal-body iframe {
            width: 100%;
            height: 100%;
            min-height: 450px;
            border: none;
            border-radius: 0 0 12px 12px;
        }

        .modal-actions-bar {
            padding: 12px 24px;
            border-top: 1px solid var(--border-color);
            display: flex;
            gap: 10px;
            flex-shrink: 0;
        }

        .btn-modal {
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 500;
            font-size: 13px;
            cursor: pointer;
            border: none;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
        }

        .btn-modal-primary {
            background: var(--primary-purple);
            color: white;
        }

        .btn-modal-primary:hover {
            background: var(--purple-dark);
            color: white;
        }

        .btn-modal-secondary {
            background: white;
            color: var(--text-dark);
            border: 1px solid var(--border-color);
        }

        .btn-modal-secondary:hover {
            background: #f9fafb;
        }

        @media (max-width: 768px) {
            .student-layout .student-main { margin-left: 0; }
            .page-header-section { flex-direction: column; align-items: flex-start; gap: 16px; }
            .content-area { padding: 20px 16px; }
            .modal-content { width: 95%; max-height: 95vh; }
        }
    </style>
</head>
<body class="student-layout">
<?php require_once __DIR__ . '/../../private/includes/student_sidebar.php'; ?>
<div class="student-main">
    <header class="top-nav">
        <div class="d-flex align-items-center gap-4" style="margin-left: auto;">
            <span id="prescriptions-time" class="fw-bold" style="font-size: 14px; color: var(--text-dark);"></span>
            <i data-lucide="maximize" size="18"></i>
            <i data-lucide="search" size="18"></i>
        </div>
    </header>

    <main class="content-area">
        <nav class="breadcrumb-nav">
            <a href="#">Prescriptions</a> <span style="margin: 0 4px;">></span> <span>View Prescriptions</span>
        </nav>

        <div class="page-header-section">
            <h1 class="page-title">Prescriptions List</h1>
        </div>

        <div class="prescriptions-card">
            <div class="card-title">List of Prescriptions</div>
            
            <?php if (!$student_patient_id): ?>
                <div class="empty-state">Your profile is not complete. Please contact clinic staff.</div>
            <?php elseif (empty($prescriptions)): ?>
                <div class="empty-state">No Prescription Records Yet</div>
            <?php else: ?>
                <table class="prescriptions-table">
                    <thead>
                        <tr>
                            <th>Reference Number</th>
                            <th>Date Issued</th>
                            <th>Doctor</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($prescriptions as $p):
                            $is_expired = in_array($p['status'] ?? '', ['expired', 'cancelled']) || ($p['validity_end_date'] && $p['validity_end_date'] < $today);
                            $status_label = $is_expired ? 'Expired' : 'Active';
                            $status_class = $is_expired ? 'status-expired' : 'status-active';
                            $pid = (int)$p['prescription_id'];
                        ?>
                        <tr>
                            <td>RX-<?php echo str_pad($pid, 6, '0', STR_PAD_LEFT); ?></td>
                            <td><?php echo date('M d, Y', strtotime($p['issued_date'])); ?></td>
                            <td><?php echo !empty($p['doctor_name']) ? 'Dr. ' . htmlspecialchars($p['doctor_name']) : '—'; ?></td>
                            <td><span class="status-badge <?php echo $status_class; ?>"><?php echo $status_label; ?></span></td>
                            <td>
                                <button type="button" class="btn-view view-prescription-btn" data-id="<?php echo $pid; ?>">View</button>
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
                    <?php $total = count($prescriptions); echo "0 of " . $total; ?>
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

<!-- Prescription Details Modal -->
<div class="modal-overlay" id="prescriptionModal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 class="modal-title" id="prescriptionModalTitle">Prescription Details</h2>
            <button type="button" class="modal-close" id="closePrescriptionModal">&times;</button>
        </div>
        <div class="modal-body">
            <iframe id="prescriptionFrame" title="Prescription details"></iframe>
        </div>
        <div class="modal-actions-bar">
            <a href="#" id="prescriptionOpenNew" target="_blank" class="btn-modal btn-modal-secondary">Open in new tab</a>
            <a href="#" id="prescriptionPrint" target="_blank" class="btn-modal btn-modal-primary">Print / PDF</a>
        </div>
    </div>
</div>

<script>
    lucide.createIcons();

    function updatePrescriptionsTime() {
        var el = document.getElementById('prescriptions-time');
        if (!el) return;
        var now = new Date();
        var h = now.getHours();
        var m = now.getMinutes();
        var s = now.getSeconds();
        var ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12 || 12;
        el.textContent = (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s + ' ' + ampm;
    }
    updatePrescriptionsTime();
    setInterval(updatePrescriptionsTime, 1000);

    var webRoot = <?php echo json_encode($web_root); ?>;
    var modal = document.getElementById('prescriptionModal');
    var frame = document.getElementById('prescriptionFrame');
    var modalTitle = document.getElementById('prescriptionModalTitle');
    var openNewBtn = document.getElementById('prescriptionOpenNew');
    var printBtn = document.getElementById('prescriptionPrint');

    document.querySelectorAll('.view-prescription-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var id = this.getAttribute('data-id');
            if (!id) return;
            var embedUrl = webRoot + '/public/student/prescription_details.php?id=' + id + '&embed=1';
            var fullUrl = webRoot + '/public/student/prescription_details.php?id=' + id;
            modalTitle.textContent = 'Prescription #' + id;
            frame.src = embedUrl;
            openNewBtn.href = fullUrl;
            printBtn.href = fullUrl + '&print=1';
            modal.classList.add('active');
            lucide.createIcons();
        });
    });

    document.getElementById('closePrescriptionModal').addEventListener('click', function() {
        modal.classList.remove('active');
        frame.src = 'about:blank';
    });

    modal.addEventListener('click', function(e) {
        if (e.target === modal) {
            modal.classList.remove('active');
            frame.src = 'about:blank';
        }
    });

    printBtn.addEventListener('click', function(e) {
        e.preventDefault();
        var w = window.open(this.href, 'PrescriptionPrint', 'width=800,height=900');
        if (w) w.onload = function() { w.print(); };
    });
</script>
</body>
</html>

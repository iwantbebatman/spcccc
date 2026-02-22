<?php
/**
 * Student - Consultation History
 * UI matches appointments/prescriptions. Minimal filter.
 */
require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_STUDENT);

$user_id = $_SESSION['user_id'];
$page_title = 'Consultation History';

$consultations = [];
$doctors_filter = [];
$student_patient_id = null;

$date_range = trim($_GET['date_range'] ?? '');
$date_from  = trim($_GET['date_from'] ?? '');
$date_to    = trim($_GET['date_to'] ?? '');
$doctor_id  = isset($_GET['doctor_id']) ? (int)$_GET['doctor_id'] : 0;

// If date_from/date_to sent without preset, treat as custom
if (($date_from || $date_to) && !in_array($date_range, ['today','7d','30d','month'], true)) {
    $date_range = 'custom';
}

// Compute date_from/date_to from date_range preset
if ($date_range && $date_range !== 'custom') {
    $today = date('Y-m-d');
    switch ($date_range) {
        case 'today':
            $date_from = $date_to = $today;
            break;
        case '7d':
            $date_from = date('Y-m-d', strtotime('-7 days'));
            $date_to   = $today;
            break;
        case '30d':
            $date_from = date('Y-m-d', strtotime('-30 days'));
            $date_to   = $today;
            break;
        case 'month':
            $date_from = date('Y-m-01');
            $date_to   = $today;
            break;
        default:
            break;
    }
}

try {
    $conn = getDBConnection();
    $stmt = $conn->prepare("SELECT student_patient_id FROM students_patients WHERE user_id = :uid AND status = 'active'");
    $stmt->execute([':uid' => $user_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $student_patient_id = $row['student_patient_id'] ?? null;

    if ($student_patient_id) {
        $stmt = $conn->prepare("
            SELECT DISTINCT d.doctor_id, u.first_name, u.last_name
            FROM consultations c
            JOIN doctors d ON c.doctor_id = d.doctor_id
            JOIN users u ON d.user_id = u.user_id
            WHERE c.student_patient_id = :spid
            ORDER BY u.last_name, u.first_name
        ");
        $stmt->execute([':spid' => $student_patient_id]);
        $doctors_filter = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $sql = "
            SELECT c.consultation_id, c.consultation_date, c.chief_complaint, c.preliminary_diagnosis, c.consultation_notes,
                   CONCAT(u.first_name, ' ', u.last_name) AS doctor_name, c.doctor_id
            FROM consultations c
            LEFT JOIN doctors d ON c.doctor_id = d.doctor_id
            LEFT JOIN users u ON d.user_id = u.user_id
            WHERE c.student_patient_id = :spid
        ";
        $params = [':spid' => $student_patient_id];
        if ($date_from !== '') {
            $sql .= " AND DATE(c.consultation_date) >= :date_from";
            $params[':date_from'] = $date_from;
        }
        if ($date_to !== '') {
            $sql .= " AND DATE(c.consultation_date) <= :date_to";
            $params[':date_to'] = $date_to;
        }
        if ($doctor_id > 0) {
            $sql .= " AND c.doctor_id = :doctor_id";
            $params[':doctor_id'] = $doctor_id;
        }
        $sql .= " ORDER BY c.consultation_date DESC";
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        $consultations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log('Student Consultation History: ' . $e->getMessage());
}

$base_url = WEB_ROOT . '/public/student/consultation_history.php';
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
        * { font-family: 'Inter', sans-serif; margin: 0; padding: 0; box-sizing: border-box; }
        body { background: var(--bg-light); color: var(--text-dark); }

        .student-layout .student-main { margin-left: 280px; transition: margin-left 0.3s ease; }
        .top-nav {
            background: white;
            padding: 15px 30px;
            display: flex;
            justify-content: flex-end;
            align-items: center;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            border-bottom: 1px solid var(--border-color);
        }
        .top-nav i { color: var(--text-dark); cursor: pointer; }
        .content-area { padding: 30px; }

        .breadcrumb-nav { margin-bottom: 16px; font-size: 14px; }
        .breadcrumb-nav a { color: var(--purple-light); text-decoration: none; }
        .breadcrumb-nav span { color: var(--purple-dark); font-weight: 500; }

        .page-header-section { margin-bottom: 24px; }
        .page-title { font-size: 28px; font-weight: 700; color: var(--text-dark); margin: 0; }

        /* Filter row - right aligned, sidebar color */
        :root {
            --sidebar-blue: #1e3a8a;
            --sidebar-blue-hover: #2b4cad;
        }
        .page-header-with-filter {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: flex-end;
            gap: 16px;
            margin-bottom: 20px;
        }
        .filter-row {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 10px;
        }
        .filter-row label {
            display: block;
            font-size: 12px;
            font-weight: 500;
            color: var(--text-light);
            margin-bottom: 4px;
        }
        .filter-row input,
        .filter-row select {
            padding: 8px 12px;
            border: 1px solid var(--border-color);
            border-radius: 6px;
            font-size: 14px;
            color: var(--text-dark);
            min-width: 120px;
        }
        .filter-row input:focus,
        .filter-row select:focus {
            outline: none;
            border-color: var(--sidebar-blue);
            box-shadow: 0 0 0 2px rgba(30, 58, 138, 0.15);
        }
        .filter-row .custom-date-wrap {
            display: none;
            align-items: flex-end;
            gap: 8px;
        }
        .filter-row .custom-date-wrap.visible { display: flex; }
        .filter-row .custom-date-wrap input { min-width: 130px; }
        .filter-row .btn-filter {
            background: var(--sidebar-blue);
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .filter-row .btn-filter:hover { background: var(--sidebar-blue-hover); color: white; }
        .filter-row .btn-clear {
            background: transparent;
            color: var(--text-light);
            border: 1px solid var(--border-color);
            padding: 8px 14px;
            border-radius: 6px;
            font-size: 13px;
            cursor: pointer;
            text-decoration: none;
        }
        .filter-row .btn-clear:hover { background: #f9fafb; color: var(--text-dark); }

        .history-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            padding: 24px;
            margin-bottom: 40px;
        }
        .card-title { font-size: 18px; font-weight: 700; color: var(--text-dark); margin-bottom: 20px; }

        .history-table {
            width: 100%;
            border-collapse: collapse;
        }
        .history-table thead { border-bottom: 1px solid var(--border-color); }
        .history-table th {
            padding: 12px 16px;
            text-align: left;
            font-weight: 500;
            font-size: 14px;
            color: var(--text-dark);
        }
        .history-table td {
            padding: 16px;
            font-size: 14px;
            color: var(--text-dark);
            border-bottom: 1px solid #f3f4f6;
        }
        .history-table tbody tr:hover { background: #f9fafb; }
        .history-table .notes-cell { max-width: 220px; color: var(--text-light); font-size: 13px; }
        .history-table .diagnosis-cell { max-width: 200px; font-size: 13px; }

        .btn-view {
            background: transparent;
            color: var(--primary-purple);
            border: 1px solid var(--primary-purple);
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
        }
        .btn-view:hover { background: rgba(124, 58, 237, 0.08); }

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
        .pagination-left { display: flex; align-items: center; gap: 8px; }
        .pagination-left select {
            border: 1px solid var(--border-color);
            border-radius: 4px;
            padding: 4px 8px;
            font-size: 14px;
            color: var(--text-dark);
        }
        .pagination-right { display: flex; align-items: center; gap: 8px; }
        .pagination-right i { color: var(--text-light); cursor: pointer; font-size: 16px; }
        .pagination-right i.disabled { opacity: 0.3; cursor: not-allowed; }

        .page-footer { padding: 20px 30px; color: var(--text-light); font-size: 12px; }

        /* Detail modal - match system */
        .detail-modal-overlay {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        .detail-modal-overlay.active { display: flex; }
        .detail-modal-content {
            background: white;
            border-radius: 12px;
            width: 90%;
            max-width: 560px;
            max-height: 85vh;
            overflow: hidden;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
        }
        .detail-modal-header {
            padding: 18px 24px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .detail-modal-title { font-size: 18px; font-weight: 700; color: var(--text-dark); margin: 0; }
        .detail-modal-close {
            background: none;
            border: none;
            font-size: 22px;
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
        .detail-modal-close:hover { background: #f3f4f6; color: var(--text-dark); }
        .detail-modal-body { padding: 24px; overflow-y: auto; max-height: 60vh; }
        .detail-modal-body p { margin-bottom: 16px; font-size: 14px; }
        .detail-modal-body .notes-full {
            background: #f5f3ff;
            padding: 12px;
            border-radius: 8px;
            border-left: 4px solid var(--primary-purple);
            white-space: pre-wrap;
            font-size: 13px;
            color: var(--text-dark);
        }

        @media (max-width: 768px) {
            .student-layout .student-main { margin-left: 0; }
            .content-area { padding: 20px 16px; }
            .page-header-with-filter { flex-direction: column; align-items: stretch; }
            .filter-row { flex-direction: column; align-items: stretch; }
            .filter-row input, .filter-row select { min-width: 0; }
            .filter-row .custom-date-wrap { flex-direction: column; }
        }
    </style>
</head>
<body class="student-layout">
<?php require_once __DIR__ . '/../../private/includes/student_sidebar.php'; ?>
<div class="student-main">
    <header class="top-nav">
        <div class="d-flex align-items-center gap-4">
            <span id="consultation-time" class="fw-bold" style="font-size: 14px; color: var(--text-dark);"></span>
            <i data-lucide="maximize" size="18"></i>
            <i data-lucide="search" size="18"></i>
        </div>
    </header>

    <main class="content-area">
        <nav class="breadcrumb-nav">
            <a href="#">Consultation</a> <span style="margin: 0 4px;">></span> <span>History</span>
        </nav>

        <div class="page-header-section">
            <h1 class="page-title">Consultation History</h1>
        </div>

        <?php if (!$student_patient_id): ?>
            <div class="history-card">
                <div class="empty-state">Your profile is not complete. Please contact clinic staff.</div>
            </div>
        <?php else: ?>

            <!-- Filter - right aligned -->
            <div class="page-header-with-filter">
                <div></div>
                <form method="get" action="<?php echo htmlspecialchars($base_url); ?>" class="filter-row">
                    <div>
                        <label for="date_range">Date range</label>
                        <select id="date_range" name="date_range">
                            <option value="" <?php echo $date_range === '' ? 'selected' : ''; ?>>All time</option>
                            <option value="today" <?php echo $date_range === 'today' ? 'selected' : ''; ?>>Today</option>
                            <option value="7d" <?php echo $date_range === '7d' ? 'selected' : ''; ?>>Last 7 days</option>
                            <option value="30d" <?php echo $date_range === '30d' ? 'selected' : ''; ?>>Last 30 days</option>
                            <option value="month" <?php echo $date_range === 'month' ? 'selected' : ''; ?>>This month</option>
                            <option value="custom" <?php echo $date_range === 'custom' ? 'selected' : ''; ?>>Custom</option>
                        </select>
                    </div>
                    <div class="custom-date-wrap <?php echo $date_range === 'custom' ? 'visible' : ''; ?>" id="customDateWrap">
                        <div>
                            <label for="date_from">From</label>
                            <input type="date" id="date_from" name="date_from" value="<?php echo htmlspecialchars($date_from); ?>">
                        </div>
                        <div>
                            <label for="date_to">To</label>
                            <input type="date" id="date_to" name="date_to" value="<?php echo htmlspecialchars($date_to); ?>">
                        </div>
                    </div>
                    <div>
                        <label for="doctor_id">Doctor</label>
                        <select id="doctor_id" name="doctor_id">
                            <option value="">All</option>
                            <?php foreach ($doctors_filter as $dr): ?>
                            <option value="<?php echo (int)$dr['doctor_id']; ?>" <?php echo $doctor_id === (int)$dr['doctor_id'] ? 'selected' : ''; ?>>
                                Dr. <?php echo htmlspecialchars($dr['first_name'] . ' ' . $dr['last_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="btn-filter">
                            <i data-lucide="filter" size="14"></i>
                            Filter
                        </button>
                    </div>
                    <?php if ($date_range || $date_from || $date_to || $doctor_id): ?>
                    <div>
                        <a href="<?php echo htmlspecialchars($base_url); ?>" class="btn-clear">Clear</a>
                    </div>
                    <?php endif; ?>
                </form>
            </div>

            <div class="history-card">
                <div class="card-title">List of Consultations</div>

                <?php if (empty($consultations)): ?>
                    <div class="empty-state">
                        No consultations found.<?php if ($date_from || $date_to || $doctor_id): ?> Try changing the filters.<?php endif; ?>
                    </div>
                <?php else: ?>
                    <table class="history-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Doctor</th>
                                <th>Diagnosis</th>
                                <th>Notes</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($consultations as $c):
                                $notes_short = $c['consultation_notes'] ? (strlen($c['consultation_notes']) > 100 ? substr($c['consultation_notes'], 0, 100) . '…' : $c['consultation_notes']) : '—';
                                $diag_short = $c['preliminary_diagnosis'] ? (strlen($c['preliminary_diagnosis']) > 80 ? substr($c['preliminary_diagnosis'], 0, 80) . '…' : $c['preliminary_diagnosis']) : '—';
                                $has_more = ($c['consultation_notes'] && strlen($c['consultation_notes']) > 100) || ($c['preliminary_diagnosis'] && strlen($c['preliminary_diagnosis']) > 80) || !empty($c['chief_complaint']);
                            ?>
                            <tr>
                                <td>
                                    <?php echo date('M d, Y', strtotime($c['consultation_date'])); ?>
                                    <br><small style="color:var(--text-light);font-size:12px;"><?php echo date('g:i A', strtotime($c['consultation_date'])); ?></small>
                                </td>
                                <td><?php echo !empty($c['doctor_name']) ? 'Dr. ' . htmlspecialchars($c['doctor_name']) : '—'; ?></td>
                                <td class="diagnosis-cell"><?php echo nl2br(htmlspecialchars($diag_short)); ?></td>
                                <td class="notes-cell"><?php echo nl2br(htmlspecialchars($notes_short)); ?></td>
                                <td>
                                    <button type="button" class="btn-view view-detail-btn" data-id="<?php echo (int)$c['consultation_id']; ?>"
                                            data-date="<?php echo htmlspecialchars(date('M d, Y g:i A', strtotime($c['consultation_date']))); ?>"
                                            data-doctor="<?php echo htmlspecialchars(!empty($c['doctor_name']) ? 'Dr. ' . $c['doctor_name'] : '—'); ?>"
                                            data-complaint="<?php echo htmlspecialchars($c['chief_complaint'] ?? ''); ?>"
                                            data-diagnosis="<?php echo htmlspecialchars($c['preliminary_diagnosis'] ?? ''); ?>"
                                            data-notes="<?php echo htmlspecialchars($c['consultation_notes'] ?? ''); ?>">View</button>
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
                    <div class="pagination-center"><?php $total = count($consultations); echo "0 of " . $total; ?></div>
                    <div class="pagination-right">
                        <i data-lucide="chevrons-left" class="<?php echo $total === 0 ? 'disabled' : ''; ?>"></i>
                        <i data-lucide="chevron-left" class="<?php echo $total === 0 ? 'disabled' : ''; ?>"></i>
                        <i data-lucide="chevron-right" class="<?php echo $total === 0 ? 'disabled' : ''; ?>"></i>
                        <i data-lucide="chevrons-right" class="<?php echo $total === 0 ? 'disabled' : ''; ?>"></i>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <footer class="page-footer">
        eLearning Commons © 2026
    </footer>
</div>

<!-- Consultation detail modal -->
<div class="detail-modal-overlay" id="detailModal">
    <div class="detail-modal-content">
        <div class="detail-modal-header">
            <h2 class="detail-modal-title" id="detailModalTitle">Consultation</h2>
            <button type="button" class="detail-modal-close" id="closeDetailModal">&times;</button>
        </div>
        <div class="detail-modal-body" id="detailModalBody"></div>
    </div>
</div>

<script>
    lucide.createIcons();

    function updateTime() {
        var el = document.getElementById('consultation-time');
        if (!el) return;
        var now = new Date();
        var h = now.getHours();
        var m = now.getMinutes();
        var s = now.getSeconds();
        var ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12 || 12;
        el.textContent = (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s + ' ' + ampm;
    }
    updateTime();
    setInterval(updateTime, 1000);

    var modal = document.getElementById('detailModal');
    var modalTitle = document.getElementById('detailModalTitle');
    var modalBody = document.getElementById('detailModalBody');

    function esc(s) {
        if (!s) return '';
        var div = document.createElement('div');
        div.textContent = s;
        return div.innerHTML;
    }
    document.querySelectorAll('.view-detail-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var date = this.getAttribute('data-date');
            var doctor = this.getAttribute('data-doctor');
            var complaint = this.getAttribute('data-complaint');
            var diagnosis = this.getAttribute('data-diagnosis');
            var notes = this.getAttribute('data-notes');

            modalTitle.textContent = 'Consultation — ' + date;
            var html = '<p><strong>Doctor:</strong> ' + esc(doctor || '—') + '</p>';
            if (complaint) html += '<p><strong>Chief complaint:</strong></p><div class="notes-full">' + esc(complaint).replace(/\n/g, '<br>') + '</div>';
            html += '<p><strong>Diagnosis:</strong></p><div class="notes-full">' + (diagnosis ? esc(diagnosis).replace(/\n/g, '<br>') : '—') + '</div>';
            html += '<p><strong>Notes:</strong></p><div class="notes-full">' + (notes ? esc(notes).replace(/\n/g, '<br>') : '—') + '</div>';
            modalBody.innerHTML = html;
            modal.classList.add('active');
            lucide.createIcons();
        });
    });

    document.getElementById('closeDetailModal').addEventListener('click', function() {
        modal.classList.remove('active');
    });

    modal.addEventListener('click', function(e) {
        if (e.target === modal) modal.classList.remove('active');
    });

    // Toggle custom date range visibility
    var dateRangeSelect = document.getElementById('date_range');
    var customDateWrap = document.getElementById('customDateWrap');
    var dateFromInput = document.getElementById('date_from');
    var dateToInput = document.getElementById('date_to');
    if (dateRangeSelect && customDateWrap) {
        function toggleCustomDates() {
            var isCustom = dateRangeSelect.value === 'custom';
            customDateWrap.classList.toggle('visible', isCustom);
            if (dateFromInput) dateFromInput.disabled = !isCustom;
            if (dateToInput) dateToInput.disabled = !isCustom;
        }
        toggleCustomDates();
        dateRangeSelect.addEventListener('change', toggleCustomDates);
    }
</script>
</body>
</html>

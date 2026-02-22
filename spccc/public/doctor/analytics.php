<?php
/**
 * Doctor - Analytics Page
 * Purpose: Doctor-level stats (read-only)
 * Features: Total consultations, Common diagnoses, Weekly/monthly chart, Prescription trends
 * Style: Futuristic and professional, fits system UI
 */

require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_DOCTOR);

$page_title = 'Analytics';
$user_id = $_SESSION['user_id'];

$stats = ['total_consultations' => 0, 'total_prescriptions' => 0, 'this_month' => 0, 'last_month' => 0];
$common_diagnoses = [];
$weekly_data = [];
$monthly_data = [];
$prescription_trends = [];

try {
    $conn = getDBConnection();
    $stmt = $conn->prepare("SELECT doctor_id FROM doctors WHERE user_id = :user_id");
    $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
    $stmt->execute();
    $doctor_id = $stmt->fetch(PDO::FETCH_ASSOC)['doctor_id'] ?? null;

    if ($doctor_id) {
        $stmt = $conn->prepare("SELECT COUNT(*) as c FROM consultations WHERE doctor_id = :did");
        $stmt->execute([':did' => $doctor_id]);
        $stats['total_consultations'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['c'];

        $stmt = $conn->prepare("SELECT COUNT(*) as c FROM prescriptions WHERE doctor_id = :did");
        $stmt->execute([':did' => $doctor_id]);
        $stats['total_prescriptions'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['c'];

        $stmt = $conn->prepare("SELECT COUNT(*) as c FROM consultations WHERE doctor_id = :did AND consultation_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')");
        $stmt->execute([':did' => $doctor_id]);
        $stats['this_month'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['c'];

        $stmt = $conn->prepare("SELECT COUNT(*) as c FROM consultations WHERE doctor_id = :did AND consultation_date >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m-01') AND consultation_date < DATE_FORMAT(CURDATE(), '%Y-%m-01')");
        $stmt->execute([':did' => $doctor_id]);
        $stats['last_month'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['c'];

        $stmt = $conn->prepare("SELECT preliminary_diagnosis, COUNT(*) as cnt FROM consultations WHERE doctor_id = :did AND preliminary_diagnosis IS NOT NULL AND preliminary_diagnosis != '' GROUP BY preliminary_diagnosis ORDER BY cnt DESC LIMIT 8");
        $stmt->execute([':did' => $doctor_id]);
        $common_diagnoses = $stmt->fetchAll(PDO::FETCH_ASSOC);

        for ($i = 6; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i days"));
            $stmt = $conn->prepare("SELECT COUNT(*) as c FROM consultations WHERE doctor_id = :did AND DATE(consultation_date) = :d");
            $stmt->execute([':did' => $doctor_id, ':d' => $d]);
            $weekly_data[] = ['label' => date('D', strtotime($d)), 'value' => (int)$stmt->fetch(PDO::FETCH_ASSOC)['c']];
        }

        for ($i = 5; $i >= 0; $i--) {
            $m = date('Y-m', strtotime("-$i months"));
            $stmt = $conn->prepare("SELECT COUNT(*) as c FROM consultations WHERE doctor_id = :did AND DATE_FORMAT(consultation_date, '%Y-%m') = :m");
            $stmt->execute([':did' => $doctor_id, ':m' => $m]);
            $monthly_data[] = ['label' => date('M Y', strtotime($m . '-01')), 'value' => (int)$stmt->fetch(PDO::FETCH_ASSOC)['c']];
        }

        $stmt = $conn->prepare("SELECT medication_name, COUNT(*) as cnt FROM prescription_items pi JOIN prescriptions p ON pi.prescription_id = p.prescription_id WHERE p.doctor_id = :did GROUP BY medication_name ORDER BY cnt DESC LIMIT 6");
        $stmt->execute([':did' => $doctor_id]);
        $prescription_trends = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log('Analytics Error: ' . $e->getMessage());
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
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600&family=Inter:wght@300;400;500;600;700&display=swap');
        :root { --primary-teal: #00ACB1; --teal-dark: #013047; --text-dark: #013047; --text-gray: #47878E; --border-color: #D5E4E6; --bg-primary: #f0f5f7; --card-bg: #ffffff; --card-border: rgba(0, 172, 177, 0.2); --accent: #1F6C75; --glow: rgba(0, 172, 177, 0.12); }
        body { font-family: 'Inter', sans-serif; background: var(--bg-primary); color: var(--text-dark); }
        .dashboard-wrapper { min-height: 100vh; display: flex; }
        .main-content { margin-left: 280px; flex: 1; padding: 24px; }
        .page-header { margin-bottom: 28px; }
        .page-header h1 { font-size: 1.75rem; font-weight: 700; color: var(--teal-dark); letter-spacing: -0.02em; }
        .page-header p { color: var(--text-gray); font-size: 14px; }
        .analytics-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; margin-bottom: 28px; }
        .stat-card-modern { background: var(--card-bg); border: 1px solid var(--card-border); border-radius: 16px; padding: 24px; position: relative; overflow: hidden; transition: all 0.3s; }
        .stat-card-modern:hover { border-color: var(--primary-teal); box-shadow: 0 0 30px var(--glow); transform: translateY(-2px); }
        .stat-card-modern::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 2px; background: linear-gradient(90deg, var(--primary-teal), var(--accent)); opacity: 0.8; }
        .stat-card-modern .label { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.1em; color: #64748b; }
        .stat-card-modern .value { font-size: 2rem; font-weight: 700; font-family: 'JetBrains Mono', monospace; color: #f8fafc; margin: 8px 0 4px; }
        .stat-card-modern .sub { font-size: 12px; color: #94a3b8; }
        .chart-card { background: var(--card-bg); border: 1px solid var(--card-border); border-radius: 16px; padding: 24px; margin-bottom: 24px; }
        .chart-card h6 { font-size: 13px; font-weight: 600; color: var(--text-gray); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 20px; }
        .chart-container { position: relative; height: 260px; }
        .diagnosis-list { list-style: none; padding: 0; margin: 0; }
        .diagnosis-list li { display: flex; justify-content: space-between; align-items: center; padding: 12px 0; border-bottom: 1px solid var(--card-border); font-size: 13px; }
        .diagnosis-list li:last-child { border-bottom: none; }
        .diagnosis-list .bar { height: 6px; background: var(--card-border); border-radius: 3px; flex: 1; max-width: 120px; margin: 0 12px; overflow: hidden; }
        .diagnosis-list .bar-fill { height: 100%; background: linear-gradient(90deg, var(--primary-teal), var(--accent)); border-radius: 3px; }
    </style>
</head>
<body>
<div class="dashboard-wrapper doctor-layout">
    <?php require_once INCLUDES_PATH . '/doctor_sidebar.php'; ?>
    <main class="main-content">
        <div class="container-fluid">
            <div class="page-header">
                <h1>Analytics</h1>
                <p>Doctor-level statistics · Read-only</p>
            </div>

            <div class="analytics-grid">
                <div class="stat-card-modern">
                    <div class="label">Total Consultations</div>
                    <div class="value"><?php echo number_format($stats['total_consultations']); ?></div>
                    <div class="sub">All time</div>
                </div>
                <div class="stat-card-modern">
                    <div class="label">Total Prescriptions</div>
                    <div class="value"><?php echo number_format($stats['total_prescriptions']); ?></div>
                    <div class="sub">Issued</div>
                </div>
                <div class="stat-card-modern">
                    <div class="label">This Month</div>
                    <div class="value"><?php echo number_format($stats['this_month']); ?></div>
                    <div class="sub">Consultations</div>
                </div>
                <div class="stat-card-modern">
                    <div class="label">vs Last Month</div>
                    <div class="value"><?php $diff = $stats['this_month'] - $stats['last_month']; echo ($diff >= 0 ? '+' : '') . $diff; ?></div>
                    <div class="sub"><?php echo $stats['last_month']; ?> last month</div>
                </div>
            </div>

            <div class="row">
                <div class="col-lg-8">
                    <div class="chart-card">
                        <h6>Weekly Consultations</h6>
                        <div class="chart-container">
                            <canvas id="weeklyChart"></canvas>
                        </div>
                    </div>
                    <div class="chart-card">
                        <h6>Monthly Trend</h6>
                        <div class="chart-container">
                            <canvas id="monthlyChart"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="chart-card">
                        <h6>Common Diagnoses</h6>
                        <ul class="diagnosis-list">
                            <?php 
                            $maxDiag = !empty($common_diagnoses) ? max(array_column($common_diagnoses, 'cnt')) : 1;
                            foreach ($common_diagnoses as $d): 
                                $pct = $maxDiag > 0 ? ($d['cnt'] / $maxDiag) * 100 : 0;
                            ?>
                            <li>
                                <span><?php echo htmlspecialchars(substr($d['preliminary_diagnosis'], 0, 28)); ?><?php echo strlen($d['preliminary_diagnosis']) > 28 ? '…' : ''; ?></span>
                                <div class="bar"><div class="bar-fill" style="width:<?php echo $pct; ?>%"></div></div>
                                <span style="font-family: 'JetBrains Mono', monospace; color: var(--primary-teal);"><?php echo $d['cnt']; ?></span>
                            </li>
                            <?php endforeach; ?>
                            <?php if (empty($common_diagnoses)): ?><li class="text-muted">No data yet</li><?php endif; ?>
                        </ul>
                    </div>
                    <div class="chart-card">
                        <h6>Prescription Trends (Top meds)</h6>
                        <ul class="diagnosis-list">
                            <?php foreach ($prescription_trends as $t): ?>
                            <li>
                                <span><?php echo htmlspecialchars(substr($t['medication_name'], 0, 22)); ?><?php echo strlen($t['medication_name']) > 22 ? '…' : ''; ?></span>
                                <span style="font-family: 'JetBrains Mono', monospace; color: var(--accent);"><?php echo $t['cnt']; ?></span>
                            </li>
                            <?php endforeach; ?>
                            <?php if (empty($prescription_trends)): ?><li class="text-muted">No data yet</li><?php endif; ?>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
Chart.defaults.color = '#94a3b8';
Chart.defaults.borderColor = '#1e2936';
Chart.defaults.font.family = "'Inter', sans-serif";

const weeklyData = <?php echo json_encode($weekly_data); ?>;
new Chart(document.getElementById('weeklyChart'), {
    type: 'bar',
    data: {
        labels: weeklyData.map(d => d.label),
        datasets: [{
            label: 'Consultations',
            data: weeklyData.map(d => d.value),
            backgroundColor: 'rgba(0, 172, 177, 0.5)',
            borderColor: '#00ACB1',
            borderWidth: 1
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            y: { beginAtZero: true, grid: { color: 'rgba(0, 172, 177, 0.1)' } },
            x: { grid: { display: false } }
        }
    }
});

const monthlyData = <?php echo json_encode($monthly_data); ?>;
new Chart(document.getElementById('monthlyChart'), {
    type: 'line',
    data: {
        labels: monthlyData.map(d => d.label),
        datasets: [{
            label: 'Consultations',
            data: monthlyData.map(d => d.value),
            borderColor: '#00d4aa',
            backgroundColor: 'rgba(0, 212, 170, 0.1)',
            fill: true,
            tension: 0.4
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            y: { beginAtZero: true, grid: { color: 'rgba(0, 172, 177, 0.1)' } },
            x: { grid: { display: false } }
        }
    }
});
</script>
</body>
</html>

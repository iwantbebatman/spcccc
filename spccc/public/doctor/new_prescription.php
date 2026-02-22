<?php
/**
 * Doctor - New Prescription Page
 * 
 * Purpose: Issue new prescriptions for patients
 * Features: Patient selection, medication list, dosage, instructions
 * 
 * Security: Doctor can only issue prescriptions for their own patients
 */

require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_DOCTOR);

$page_title = 'Issue Prescription';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title><?php echo isset($page_title) ? htmlspecialchars($page_title) . ' - ' . APP_NAME : APP_NAME; ?></title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/style.css">
    <link rel="stylesheet" href="<?php echo WEB_ROOT; ?>/public/assets/css/sidebar.css">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');

        :root {
            --primary-teal: #00ACB1;
            --teal-dark: #013047;
            --bg-primary: #f0f5f7;
            --white: #ffffff;
            --text-dark: #013047;
            --text-gray: #47878E;
            --text-light: #70A2A7;
            --border-color: #D5E4E6;
            --gradient-1: linear-gradient(135deg, #00ACB1 0%, #1F6C75 100%);
        }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        html, body { height: 100%; width: 100%; background-color: var(--bg-primary); color: var(--text-dark); }
        body { background: linear-gradient(135deg, #f0f5f7 0%, #e8ecf1 100%); }

        .dashboard-wrapper { position: relative; z-index: 2; min-height: 100vh; display: flex; flex-direction: row; }
        .main-content { margin-left: 280px; flex: 1; padding-top: 40px; padding-bottom: 40px; background: linear-gradient(180deg, #f0f5f7 0%, #e8ecf1 100%); }
        .page-header { margin-bottom: 40px; padding: 40px; background: linear-gradient(135deg, rgba(0, 172, 177, 0.08) 0%, rgba(31, 108, 117, 0.04) 100%); border-radius: 16px; border: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; }
        .page-header h1 { font-size: 2.2rem; font-weight: 700; background: var(--gradient-1); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; }
        .btn-back { background: var(--white); border: 1px solid var(--border-color); color: var(--text-dark); padding: 10px 20px; border-radius: 8px; text-decoration: none; font-weight: 600; font-size: 13px; transition: all 0.3s ease; }
        .btn-back:hover { background: var(--primary-teal); color: var(--white); border-color: var(--primary-teal); }
        .container-dashboard { max-width: 1320px; margin: 0 auto; padding: 0 24px; }
        .dashboard-card { background: linear-gradient(135deg, #ffffff 0%, rgba(0, 172, 177, 0.03) 100%); border: 1px solid rgba(0, 172, 177, 0.15); border-radius: 12px; overflow: hidden; box-shadow: 0 8px 32px rgba(0, 0, 0, 0.08); margin-bottom: 24px; animation: fadeInUp 0.6s ease-out; }
        .dashboard-card:hover { background: linear-gradient(135deg, rgba(0, 172, 177, 0.08) 0%, rgba(31, 108, 117, 0.04) 100%); border-color: rgba(0, 172, 177, 0.4); transform: translateY(-8px); }
        .card-header-custom { padding: 20px; border-bottom: 1px solid var(--border-color); background: linear-gradient(135deg, rgba(0, 172, 177, 0.06) 0%, rgba(31, 108, 117, 0.03) 100%); }
        .card-header-custom h5 { font-size: 15px; font-weight: 700; margin: 0; color: var(--text-dark); }
        .card-body-custom { padding: 20px; }
        .empty-state { text-align: center; padding: 40px 20px; color: var(--text-light); }
        .empty-state p { font-size: 14px; margin-bottom: 10px; }

        @media (max-width: 768px) {
            .main-content { margin-left: 0; }
            .page-header { flex-direction: column; align-items: flex-start; padding: 30px 20px; }
            .page-header h1 { font-size: 1.8rem; }
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper doctor-layout">
        <?php require_once INCLUDES_PATH . '/doctor_sidebar.php'; ?>
        <main class="main-content">
            <div class="container-dashboard">
                <div class="page-header">
                    <h1>💊 Issue Prescription</h1>
                </div>

                <div class="dashboard-card">
                    <div class="card-header-custom">
                        <h5>New Prescription</h5>
                    </div>
                    <div class="card-body-custom">
                        <div class="empty-state">
                            <p style="font-size: 16px; font-weight: 600; color: var(--text-dark);">💉 Prescription Generator</p>
                            <p>Prescription form will be implemented here.</p>
                            <p style="margin-bottom: 0;">Features: Patient selection, medication list, dosage, instructions, notes</p>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php
/**
 * Doctor Profile / Settings Page
 * Features: Change password, Update profile, Set availability, Upload digital signature
 */

require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_DOCTOR);

$page_title = 'Profile / Settings';

$user_id = $_SESSION['user_id'];
$doctor_info = null;
$user_info = null;
$success_msg = '';
$error_msg = '';

// Handle availability update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_availability'])) {
    $avail = $_POST['availability_status'] ?? '';
    if (in_array($avail, ['available', 'on_leave', 'retired'], true)) {
        try {
            $conn = getDBConnection();
            $stmt = $conn->prepare("UPDATE doctors SET availability_status = :s WHERE user_id = :uid");
            $stmt->execute([':s' => $avail, ':uid' => $user_id]);
            $success_msg = 'Availability updated.';
        } catch (Exception $e) {
            $error_msg = 'Failed to update.';
        }
    }
}

try {
    $conn = getDBConnection();
    
    // Get user info
    $user_query = "SELECT user_id, first_name, last_name, email, phone_number, username 
                   FROM users 
                   WHERE user_id = :user_id";
    $user_stmt = $conn->prepare($user_query);
    $user_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
    $user_stmt->execute();
    $user_info = $user_stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get doctor info
    $doctor_query = "SELECT d.doctor_id, d.license_number, d.specialization, d.department_id, 
                            d.qualification, d.years_experience, d.availability_status, d.consultation_fee,
                            dept.department_name
                    FROM doctors d
                    LEFT JOIN departments dept ON d.department_id = dept.department_id
                    WHERE d.user_id = :user_id";
    $doctor_stmt = $conn->prepare($doctor_query);
    $doctor_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
    $doctor_stmt->execute();
    $doctor_info = $doctor_stmt->fetch(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    error_log('Profile Error: ' . $e->getMessage());
    $error_message = 'Error loading profile information';
}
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
            --success: #10b981;
            --warning: #f59e0b;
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
        .page-header { margin-bottom: 40px; padding: 40px; background: linear-gradient(135deg, rgba(0, 172, 177, 0.08) 0%, rgba(31, 108, 117, 0.04) 100%); border-radius: 16px; border: 1px solid var(--border-color); }
        .page-header h1 { font-size: 2.2rem; font-weight: 700; background: var(--gradient-1); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; margin-bottom: 0; }
        .container-dashboard { max-width: 1320px; margin: 0 auto; padding: 0 24px; }
        .dashboard-card { background: linear-gradient(135deg, #ffffff 0%, rgba(0, 172, 177, 0.03) 100%); border: 1px solid rgba(0, 172, 177, 0.15); border-radius: 12px; overflow: hidden; box-shadow: 0 8px 32px rgba(0, 0, 0, 0.08); margin-bottom: 24px; animation: fadeInUp 0.6s ease-out; }
        .dashboard-card:hover { background: linear-gradient(135deg, rgba(0, 172, 177, 0.08) 0%, rgba(31, 108, 117, 0.04) 100%); border-color: rgba(0, 172, 177, 0.4); transform: translateY(-8px); }
        .card-header-custom { padding: 20px; border-bottom: 1px solid var(--border-color); background: linear-gradient(135deg, rgba(0, 172, 177, 0.06) 0%, rgba(31, 108, 117, 0.03) 100%); }
        .card-header-custom h5 { font-size: 15px; font-weight: 700; margin: 0; color: var(--text-dark); }
        .card-body-custom { padding: 20px; }
        .profile-item { margin-bottom: 16px; padding-bottom: 16px; border-bottom: 1px solid var(--border-color); }
        .profile-item:last-child { border-bottom: none; margin-bottom: 0; padding-bottom: 0; }
        .profile-label { font-weight: 600; color: var(--text-dark); font-size: 13px; margin-bottom: 4px; display: block; }
        .profile-value { color: var(--text-light); font-size: 13px; }
        .btn-primary { background: var(--primary-teal); border-color: var(--primary-teal); border-radius: 6px; padding: 10px 20px; font-size: 13px; font-weight: 600; transition: all 0.3s ease; }
        .btn-primary:hover { background: var(--teal-dark); border-color: var(--teal-dark); }
        .btn-warning { background: var(--warning); border-color: var(--warning); border-radius: 6px; padding: 10px 20px; font-size: 13px; font-weight: 600; transition: all 0.3s ease; color: var(--white); text-decoration: none; }
        .btn-warning:hover { background: #d97706; border-color: #d97706; }
        .badge { padding: 6px 12px; border-radius: 6px; font-size: 11px; font-weight: 600; }
        .badge-success { background: rgba(16, 185, 129, 0.15); color: var(--success); }
        .badge-warning { background: rgba(245, 158, 11, 0.15); color: var(--warning); }

        @media (max-width: 768px) {
            .main-content { margin-left: 0; }
            .page-header { padding: 30px 20px; }
            .page-header h1 { font-size: 1.8rem; }
            .container-dashboard { padding: 0 16px; }
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper doctor-layout">
        <?php require_once INCLUDES_PATH . '/doctor_sidebar.php'; ?>
        <main class="main-content">
            <div class="container-dashboard">
                <div class="page-header">
                    <h1>🔒 My Profile</h1>
                </div>

                <?php if (isset($error_message)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert" style="margin-bottom: 24px;">
                        <?php echo htmlspecialchars($error_msg ?? $error_message ?? ''); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <div class="row">
                    <!-- Personal Information Card -->
                    <div class="col-lg-6 mb-4">
                        <div class="dashboard-card">
                            <div class="card-header-custom">
                                <h5>👤 Personal Information</h5>
                            </div>
                            <div class="card-body-custom">
                                <?php if ($user_info): ?>
                                    <div class="profile-item">
                                        <label class="profile-label">Name</label>
                                        <div class="profile-value"><?php echo htmlspecialchars($user_info['first_name'] . ' ' . $user_info['last_name']); ?></div>
                                    </div>
                                    <div class="profile-item">
                                        <label class="profile-label">Username</label>
                                        <div class="profile-value"><?php echo htmlspecialchars($user_info['username']); ?></div>
                                    </div>
                                    <div class="profile-item">
                                        <label class="profile-label">Email</label>
                                        <div class="profile-value"><?php echo htmlspecialchars($user_info['email']); ?></div>
                                    </div>
                                    <div class="profile-item">
                                        <label class="profile-label">Phone</label>
                                        <div class="profile-value"><?php echo htmlspecialchars($user_info['phone_number'] ?? 'Not provided'); ?></div>
                                    </div>
                                    <a href="<?php echo WEB_ROOT; ?>/doctor/edit_profile.php" class="btn btn-primary mt-3">✏️ Edit Personal Info</a>
                                <?php else: ?>
                                    <p class="text-muted">User information not found</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Doctor Information Card -->
                    <div class="col-lg-6 mb-4">
                        <div class="dashboard-card">
                            <div class="card-header-custom">
                                <h5>🏥 Doctor Information</h5>
                            </div>
                            <div class="card-body-custom">
                                <?php if ($doctor_info): ?>
                                    <div class="profile-item">
                                        <label class="profile-label">License Number</label>
                                        <div class="profile-value"><?php echo htmlspecialchars($doctor_info['license_number']); ?></div>
                                    </div>
                                    <div class="profile-item">
                                        <label class="profile-label">Specialization</label>
                                        <div class="profile-value"><?php echo htmlspecialchars($doctor_info['specialization'] ?? 'General Practitioner'); ?></div>
                                    </div>
                                    <div class="profile-item">
                                        <label class="profile-label">Department</label>
                                        <div class="profile-value"><?php echo htmlspecialchars($doctor_info['department_name'] ?? 'N/A'); ?></div>
                                    </div>
                                    <div class="profile-item">
                                        <label class="profile-label">Qualification</label>
                                        <div class="profile-value"><?php echo htmlspecialchars($doctor_info['qualification'] ?? 'Not specified'); ?></div>
                                    </div>
                                    <div class="profile-item">
                                        <label class="profile-label">Experience</label>
                                        <div class="profile-value"><?php echo htmlspecialchars($doctor_info['years_experience'] ?? 'N/A'); ?> years</div>
                                    </div>
                                    <div class="profile-item">
                                        <label class="profile-label">Availability</label>
                                        <small class="d-block text-muted mb-1">You control your own availability for patient safety and workflow.</small>
                                        <form method="post" class="d-flex align-items-center gap-2">
                                            <input type="hidden" name="update_availability" value="1">
                                            <select name="availability_status" class="form-select form-select-sm" style="max-width: 160px;">
                                                <option value="available" <?php echo ($doctor_info['availability_status'] ?? '') === 'available' ? 'selected' : ''; ?>>Available</option>
                                                <option value="on_leave" <?php echo ($doctor_info['availability_status'] ?? '') === 'on_leave' ? 'selected' : ''; ?>>On Leave</option>
                                                <option value="retired" <?php echo ($doctor_info['availability_status'] ?? '') === 'retired' ? 'selected' : ''; ?>>Retired</option>
                                            </select>
                                            <button type="submit" class="btn btn-sm btn-primary">Save</button>
                                        </form>
                                    </div>
                                    <div class="profile-item">
                                        <label class="profile-label">Consultation Fee</label>
                                        <div class="profile-value">₱<?php echo number_format($doctor_info['consultation_fee'] ?? 0, 2); ?></div>
                                    </div>
                                    <a href="<?php echo WEB_ROOT; ?>/doctor/edit_profile.php" class="btn btn-primary mt-3">✏️ Edit Doctor Info</a>
                                <?php else: ?>
                                    <p class="text-muted">Doctor information not found</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Security & Digital Signature -->
                <div class="row">
                    <div class="col-lg-6 mb-4">
                        <div class="dashboard-card">
                            <div class="card-header-custom">
                                <h5>🔐 Change Password</h5>
                            </div>
                            <div class="card-body-custom">
                                <p class="text-muted" style="font-size: 13px; margin-bottom: 16px;">Update your login password</p>
                                <a href="<?php echo WEB_ROOT; ?>/public/change_password.php" class="btn btn-primary">🔑 Change Password</a>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6 mb-4">
                        <div class="dashboard-card">
                            <div class="card-header-custom">
                                <h5>✍️ Digital Signature</h5>
                            </div>
                            <div class="card-body-custom">
                                <p class="text-muted" style="font-size: 13px; margin-bottom: 16px;">Upload your digital signature for prescriptions (PNG/JPG, max 2MB)</p>
                                <form action="<?php echo WEB_ROOT; ?>/public/doctor/upload_signature.php" method="post" enctype="multipart/form-data">
                                    <input type="file" name="signature" accept="image/png,image/jpeg,image/jpg" class="form-control form-control-sm mb-2">
                                    <button type="submit" class="btn btn-outline-primary">Upload</button>
                                </form>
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

<?php
/**
 * Change Password - Works for Doctor and other roles
 */
require_once(__DIR__ . '/../private/config/constants.php');
require_once(__DIR__ . '/../private/config/database.php');
require_once(__DIR__ . '/../private/includes/auth_check.php');

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . WEB_ROOT . '/public/login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    
    if (empty($current) || empty($new) || empty($confirm)) {
        $error = 'All fields are required.';
    } elseif ($new !== $confirm) {
        $error = 'New passwords do not match.';
    } elseif (strlen($new) < 6) {
        $error = 'New password must be at least 6 characters.';
    } else {
        try {
            $conn = getDBConnection();
            $stmt = $conn->prepare("SELECT password_hash FROM users WHERE user_id = :uid");
            $stmt->execute([':uid' => $user_id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row || !password_verify($current, $row['password_hash'])) {
                $error = 'Current password is incorrect.';
            } else {
                $hash = password_hash($new, PASSWORD_BCRYPT);
                $upd = $conn->prepare("UPDATE users SET password_hash = :h WHERE user_id = :uid");
                $upd->execute([':h' => $hash, ':uid' => $user_id]);
                $success = 'Password changed successfully.';
            }
        } catch (Exception $e) {
            $error = 'Failed to change password.';
        }
    }
}

$role = $_SESSION['user_role'] ?? $_SESSION['role'] ?? '';
$back_url = WEB_ROOT . '/public/doctor/profile.php';
if ($role === 'Admin') $back_url = WEB_ROOT . '/public/admin/profile.php';
if ($role === 'Staff') $back_url = WEB_ROOT . '/public/staff/profile.php';
if ($role === 'Student') $back_url = WEB_ROOT . '/public/student/profile.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f0f5f7; padding: 40px; font-family: 'Inter', sans-serif; }
        .card { max-width: 420px; margin: 0 auto; }
        .btn-teal { background: #00ACB1; color: #fff; border: none; }
        .btn-teal:hover { background: #013047; color: #fff; }
    </style>
</head>
<body>
    <div class="card shadow">
        <div class="card-body p-4">
            <h5 class="card-title mb-3">Change Password</h5>
            <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
            <form method="post">
                <input type="hidden" name="change_password" value="1">
                <div class="mb-3">
                    <label class="form-label">Current Password</label>
                    <input type="password" name="current_password" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">New Password</label>
                    <input type="password" name="new_password" class="form-control" required minlength="6">
                </div>
                <div class="mb-3">
                    <label class="form-label">Confirm New Password</label>
                    <input type="password" name="confirm_password" class="form-control" required>
                </div>
                <button type="submit" class="btn btn-teal w-100">Change Password</button>
            </form>
            <a href="<?php echo htmlspecialchars($back_url); ?>" class="btn btn-link mt-2 d-block text-center">← Back to Profile</a>
        </div>
    </div>
</body>
</html>

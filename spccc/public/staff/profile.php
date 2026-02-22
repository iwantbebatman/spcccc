<?php
require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_STAFF);

$page_title = 'Profile';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f0f5f7; padding: 24px; }
        .staff-layout { display: flex; min-height: 100vh; }
        .main-content { flex: 1; }
    </style>
</head>
<body>
<div class="staff-layout">
    <?php require_once INCLUDES_PATH . '/staff_sidebar.php'; ?>
    <main class="main-content">
        <h1>Profile</h1>
        <p class="text-muted"><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Staff'); ?></p>
        <a href="<?php echo WEB_ROOT; ?>/public/change_password.php" class="btn btn-primary">Change Password</a>
    </main>
</div>
</body>
</html>

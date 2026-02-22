<?php
/**
 * Admin: Manage Announcements (image-based, shown on student dashboard)
 */
require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_ADMIN);

$user_id = $_SESSION['user_id'];
$page_title = 'Manage Announcements';
$message = '';
$error = '';

// Ensure announcements table exists
try {
    $conn->exec("
        CREATE TABLE IF NOT EXISTS announcements (
            announcement_id INT PRIMARY KEY AUTO_INCREMENT,
            title VARCHAR(255) NOT NULL,
            image_path VARCHAR(500) NOT NULL,
            media_type VARCHAR(10) DEFAULT 'image',
            created_by INT NULL,
            is_active TINYINT(1) DEFAULT 1,
            display_order INT DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE SET NULL,
            INDEX idx_active_order (is_active, display_order, created_at DESC)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    // Add media_type if table existed without it
    try {
        $conn->exec("ALTER TABLE announcements ADD COLUMN media_type VARCHAR(10) DEFAULT 'image' AFTER image_path");
    } catch (Exception $e) {
        // Column may already exist
    }
} catch (Exception $e) {
    // Table may already exist with different structure
}

// Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete' && !empty($_POST['id'])) {
    $id = (int)$_POST['id'];
    try {
        $stmt = $conn->prepare("SELECT image_path FROM announcements WHERE announcement_id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $conn->prepare("DELETE FROM announcements WHERE announcement_id = ?")->execute([$id]);
            $file_path = BASE_PATH . '/public/' . ltrim($row['image_path'], '/');
            if (file_exists($file_path)) @unlink($file_path);
            $message = 'Announcement deleted.';
        }
    } catch (Exception $e) {
        $error = 'Failed to delete.';
    }
    header('Location: ' . WEB_ROOT . '/public/admin/manage_announcements.php?msg=' . urlencode($message));
    exit;
}

// Toggle active
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle' && !empty($_POST['id'])) {
    $id = (int)$_POST['id'];
    try {
        $stmt = $conn->prepare("UPDATE announcements SET is_active = NOT is_active WHERE announcement_id = ?");
        $stmt->execute([$id]);
        $message = 'Status updated.';
    } catch (Exception $e) {
        $error = 'Failed to update.';
    }
    header('Location: ' . WEB_ROOT . '/public/admin/manage_announcements.php?msg=' . urlencode($message));
    exit;
}

// Add new announcement (image or video upload)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $title = trim($_POST['title'] ?? '');
    if (empty($_FILES['media']['name'])) {
        $error = 'Please select an image or video.';
    } elseif ($_FILES['media']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Upload error. Try again.';
    } else {
        $allowed_images = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
        $allowed_videos = ['video/mp4', 'video/webm', 'video/ogg', 'video/quicktime'];
        $allowed = array_merge($allowed_images, $allowed_videos);
        $type = $_FILES['media']['type'];
        $is_video = in_array($type, $allowed_videos);
        $max_size = $is_video ? (50 * 1024 * 1024) : (MAX_FILE_SIZE ?? 5242880); // 50MB for video, 5MB for image

        if (!in_array($type, $allowed)) {
            $error = 'Only images (JPG, PNG, GIF, WebP) or videos (MP4, WebM, OGG) allowed.';
        } elseif ($_FILES['media']['size'] > $max_size) {
            $error = $is_video ? 'Video too large. Max 50MB.' : 'Image too large. Max 5MB.';
        } else {
            $dir = UPLOADS_PATH . '/announcements';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $ext = pathinfo($_FILES['media']['name'], PATHINFO_EXTENSION) ?: ($is_video ? 'mp4' : 'jpg');
            $filename = 'ann_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . strtolower($ext);
            $path = $dir . '/' . $filename;
            if (move_uploaded_file($_FILES['media']['tmp_name'], $path)) {
                $rel_path = 'uploads/announcements/' . $filename;
                $display_order = (int)($_POST['display_order'] ?? 0);
                $media_type = $is_video ? 'video' : 'image';
                try {
                    $stmt = $conn->prepare("INSERT INTO announcements (title, image_path, media_type, created_by, is_active, display_order) VALUES (?, ?, ?, ?, 1, ?)");
                    $stmt->execute([$title ?: 'Announcement', $rel_path, $media_type, $user_id, $display_order]);
                    $message = 'Announcement added. It will appear on the student dashboard.';
                } catch (Exception $e) {
                    $error = 'Saved file but database error: ' . $e->getMessage();
                    @unlink($path);
                }
            } else {
                $error = 'Failed to save file.';
            }
        }
    }
    if ($error) {
        header('Location: ' . WEB_ROOT . '/public/admin/manage_announcements.php?err=' . urlencode($error));
        exit;
    }
    if ($message) {
        header('Location: ' . WEB_ROOT . '/public/admin/manage_announcements.php?msg=' . urlencode($message));
        exit;
    }
}

$msg = $_GET['msg'] ?? '';
$err = $_GET['err'] ?? '';

function getVideoMimeType($path) {
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $map = ['webm' => 'video/webm', 'ogg' => 'video/ogg', 'ogv' => 'video/ogg'];
    return $map[$ext] ?? 'video/mp4';
}

// List announcements
$list = [];
try {
    $stmt = $conn->prepare("SELECT a.*, u.first_name, u.last_name FROM announcements a LEFT JOIN users u ON a.created_by = u.user_id ORDER BY a.display_order ASC, a.created_at DESC");
    $stmt->execute();
    $list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $list = [];
}

// Current user for sidebar
$current_user = null;
try {
    $stmt = $conn->prepare("SELECT u.user_id, u.first_name, u.last_name, u.username, r.role_name FROM users u LEFT JOIN user_roles ur ON u.user_id = ur.user_id LEFT JOIN roles r ON ur.role_id = r.role_id WHERE u.user_id = ?");
    $stmt->execute([$user_id]);
    $current_user = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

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
        .dashboard-wrapper { position: relative; min-height: 100vh; display: flex; flex-direction: row; }
        .main-content { margin-left: 280px; flex: 1; transition: margin-left 0.3s ease; padding-top: 24px; padding-bottom: 40px; }
        .announcement-thumb { max-width: 200px; max-height: 120px; object-fit: contain; border-radius: 8px; border: 1px solid #ddd; }
        .card-custom { border-radius: 12px; border: 1px solid #D5E4E6; }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php require_once __DIR__ . '/../../private/includes/sidebar.php'; ?>
        <main class="main-content">
        <div class="container-fluid py-4">
            <h1 class="mb-4">📢 Manage Announcements</h1>
            <p class="text-muted">Announcements appear on the student portal dashboard as images. Recommended size: 1200×630px for best display.</p>

            <?php if ($msg): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($msg); ?></div>
            <?php endif; ?>
            <?php if ($err): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($err); ?></div>
            <?php endif; ?>

            <div class="card card-custom mb-4">
                <div class="card-header bg-light">
                    <strong>Add new announcement</strong>
                </div>
                <div class="card-body">
                    <form method="post" enctype="multipart/form-data" class="row g-3">
                        <input type="hidden" name="action" value="add">
                        <div class="col-12">
                            <label class="form-label">Title (optional)</label>
                            <input type="text" name="title" class="form-control" placeholder="e.g. Clinic hours this week">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Image or Video <span class="text-danger">*</span></label>
                            <input type="file" name="media" class="form-control" accept="image/*,video/mp4,video/webm,video/ogg,video/quicktime" required>
                        </div>
                        <div class="col-12 col-md-3">
                            <label class="form-label">Display order</label>
                            <input type="number" name="display_order" class="form-control" value="0" min="0">
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary">Upload & Publish</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card card-custom">
                <div class="card-header bg-light">
                    <strong>Current announcements</strong>
                </div>
                <div class="card-body">
                    <?php if (empty($list)): ?>
                    <p class="text-muted mb-0">No announcements yet. Add one above.</p>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Media</th>
                                    <th>Title</th>
                                    <th>Order</th>
                                    <th>Status</th>
                                    <th>Created</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($list as $row):
                                $path = ltrim($row['image_path'], '/');
                                $media_url = (strpos($row['image_path'], 'http') === 0 || strpos($row['image_path'], '//') === 0)
                                    ? $row['image_path']
                                    : (WEB_ROOT . '/public/' . $path);
                                $is_video = ($row['media_type'] ?? 'image') === 'video';
                            ?>
                                <tr>
                                    <td>
                                        <?php if ($is_video): ?>
                                        <video class="announcement-thumb" controls preload="metadata" style="max-width:200px;max-height:120px;">
                                            <source src="<?php echo htmlspecialchars($media_url); ?>" type="<?php echo htmlspecialchars(getVideoMimeType($row['image_path'])); ?>">
                                        </video>
                                        <?php else: ?>
                                        <img src="<?php echo htmlspecialchars($media_url); ?>" alt="" class="announcement-thumb">
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($row['title']); ?></td>
                                    <td><?php echo (int)$row['display_order']; ?></td>
                                    <td>
                                        <?php if ($row['is_active']): ?>
                                        <span class="badge bg-success">Active</span>
                                        <?php else: ?>
                                        <span class="badge bg-secondary">Inactive</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                                    <td>
                                        <form method="post" class="d-inline" onsubmit="return confirm('Toggle visibility?');">
                                            <input type="hidden" name="action" value="toggle">
                                            <input type="hidden" name="id" value="<?php echo (int)$row['announcement_id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary"><?php echo $row['is_active'] ? 'Hide' : 'Show'; ?></button>
                                        </form>
                                        <form method="post" class="d-inline" onsubmit="return confirm('Delete this announcement?');">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo (int)$row['announcement_id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        </main>
    </div><!-- .dashboard-wrapper -->
</body>
</html>

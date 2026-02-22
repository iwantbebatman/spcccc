<?php
/**
 * Upload Digital Signature for Doctor
 * Saves to uploads/signatures/ and stores path in doctors.digital_signature_path (if column exists)
 */
require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_DOCTOR);

$user_id = $_SESSION['user_id'];
$msg = '';
$is_error = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['signature'])) {
    $file = $_FILES['signature'];
    $allowed = ['image/png', 'image/jpeg', 'image/jpg'];
    $max_size = 2 * 1024 * 1024; // 2MB
    
    if ($file['error'] === UPLOAD_ERR_OK && in_array($file['type'], $allowed) && $file['size'] <= $max_size) {
        $dir = UPLOADS_PATH . '/signatures';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $ext = pathinfo($file['name'], PATHINFO_EXTENSION) ?: 'png';
        $filename = 'sig_' . $user_id . '_' . time() . '.' . $ext;
        $path = $dir . '/' . $filename;
        if (move_uploaded_file($file['tmp_name'], $path)) {
            $rel_path = 'uploads/signatures/' . $filename;
            try {
                $conn = getDBConnection();
                $stmt = $conn->prepare("SELECT doctor_id FROM doctors WHERE user_id = :uid");
                $stmt->execute([':uid' => $user_id]);
                $did = $stmt->fetch(PDO::FETCH_ASSOC)['doctor_id'] ?? null;
                if ($did) {
                    try {
                        $upd = $conn->prepare("UPDATE doctors SET digital_signature_path = :p WHERE doctor_id = :did");
                        $upd->execute([':p' => $rel_path, ':did' => $did]);
                    } catch (Exception $e) {
                        // Column may not exist - create migration: ALTER TABLE doctors ADD digital_signature_path VARCHAR(255);
                    }
                }
                $msg = 'Signature uploaded successfully.';
            } catch (Exception $e) {
                $msg = 'File saved. Database update may require migration.';
            }
        } else {
            $msg = 'Failed to save file.';
            $is_error = true;
        }
    } else {
        $msg = 'Invalid file. Use PNG/JPG, max 2MB.';
        $is_error = true;
    }
}

header('Location: ' . WEB_ROOT . '/public/doctor/profile.php?' . ($is_error ? 'error=' : 'success=') . urlencode($msg));
exit;

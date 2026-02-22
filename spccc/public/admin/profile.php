<?php
/**
 * Admin Profile Management Page
 * 
 * Features:
 * - View own profile information
 * - Edit profile information (name, email, phone)
 * - Change password
 * - Upload and change profile picture
 * - View role-specific information (Doctor: specialization, Staff: job title)
 * - Profile security and validation
 * 
 * DATABASE MIGRATION (if needed):
 * If the profile_picture column doesn't exist in the users table, add it:
 * ALTER TABLE users ADD COLUMN profile_picture VARCHAR(255) NULL DEFAULT NULL;
 */

// Load configuration and security
require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');
require_once(__DIR__ . '/../../private/classes/User.php');

// Get current user information
$current_user = null;
$doctor_info = null;
$staff_info = null;
$departments = [];
$success_message = '';
$error_message = '';

try {
    $user_id = $_SESSION['user_id'] ?? null;
    
    if ($user_id) {
        // Get user details
        $query = "SELECT u.user_id, u.first_name, u.last_name, u.username, u.email, 
                         u.phone_number, u.status, u.created_at, u.profile_picture, r.role_name
                  FROM users u
                  LEFT JOIN user_roles ur ON u.user_id = ur.user_id
                  LEFT JOIN roles r ON ur.role_id = r.role_id
                  WHERE u.user_id = :user_id";
        $stmt = $conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
        $stmt->execute();
        $current_user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Fallback in case profile_picture column doesn't exist
        if ($current_user && !isset($current_user['profile_picture'])) {
            $current_user['profile_picture'] = null;
        }
        
        // Get role-specific information
        if ($current_user && $current_user['role_name'] === ROLE_DOCTOR) {
            $doctor_query = "SELECT d.*, dp.department_name 
                            FROM doctors d
                            LEFT JOIN departments dp ON d.department_id = dp.department_id
                            WHERE d.user_id = :user_id";
            $doctor_stmt = $conn->prepare($doctor_query);
            $doctor_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
            $doctor_stmt->execute();
            $doctor_info = $doctor_stmt->fetch(PDO::FETCH_ASSOC);
        } elseif ($current_user && $current_user['role_name'] === ROLE_STAFF) {
            $staff_query = "SELECT s.*, dp.department_name 
                           FROM staff s
                           LEFT JOIN departments dp ON s.department_id = dp.department_id
                           WHERE s.user_id = :user_id";
            $staff_stmt = $conn->prepare($staff_query);
            $staff_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
            $staff_stmt->execute();
            $staff_info = $staff_stmt->fetch(PDO::FETCH_ASSOC);
        }
        
        // Get departments for selects
        $dept_query = "SELECT * FROM departments ORDER BY department_name";
        $dept_stmt = $conn->prepare($dept_query);
        $dept_stmt->execute();
        $departments = $dept_stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log('Get Profile Error: ' . $e->getMessage());
    $error_message = 'Failed to load profile information';
}

// ========== UPDATE PROFILE INFORMATION ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone_number'] ?? '');
    
    $errors = [];
    
    if (empty($first_name)) $errors[] = 'First name is required';
    if (empty($last_name)) $errors[] = 'Last name is required';
    if (empty($email)) $errors[] = 'Email is required';
    
    // Check if email is already used by another user
    if (!empty($email)) {
        try {
            $check_query = "SELECT user_id FROM users WHERE email = :email AND user_id != :user_id";
            $check_stmt = $conn->prepare($check_query);
            $check_stmt->bindParam(':email', $email);
            $check_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
            $check_stmt->execute();
            
            if ($check_stmt->rowCount() > 0) {
                $errors[] = 'Email is already in use by another user';
            }
        } catch (Exception $e) {
            $errors[] = 'Database error checking email';
        }
    }
    
    if (empty($errors)) {
        try {
            $update_query = "UPDATE users SET first_name = :first_name, last_name = :last_name, 
                            email = :email, phone_number = :phone 
                            WHERE user_id = :user_id";
            $update_stmt = $conn->prepare($update_query);
            $update_stmt->bindParam(':first_name', $first_name);
            $update_stmt->bindParam(':last_name', $last_name);
            $update_stmt->bindParam(':email', $email);
            $update_stmt->bindParam(':phone', $phone);
            $update_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
            $update_stmt->execute();
            
            // Update role-specific information
            if ($current_user['role_name'] === ROLE_DOCTOR) {
                $specialization = trim($_POST['specialization'] ?? '');
                $license = trim($_POST['license_number'] ?? '');
                $dept_id = $_POST['department_id'] ?? null;
                
                $doctor_update = "UPDATE doctors SET specialization = :specialization, 
                                 license_number = :license, department_id = :dept_id 
                                 WHERE user_id = :user_id";
                $doctor_update_stmt = $conn->prepare($doctor_update);
                $doctor_update_stmt->bindParam(':specialization', $specialization);
                $doctor_update_stmt->bindParam(':license', $license);
                $doctor_update_stmt->bindParam(':dept_id', $dept_id);
                $doctor_update_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
                $doctor_update_stmt->execute();
            } elseif ($current_user['role_name'] === ROLE_STAFF) {
                $job_title = trim($_POST['job_title'] ?? '');
                $dept_id = $_POST['department_id'] ?? null;
                
                $staff_update = "UPDATE staff SET job_title = :job_title, department_id = :dept_id 
                                WHERE user_id = :user_id";
                $staff_update_stmt = $conn->prepare($staff_update);
                $staff_update_stmt->bindParam(':job_title', $job_title);
                $staff_update_stmt->bindParam(':dept_id', $dept_id);
                $staff_update_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
                $staff_update_stmt->execute();
            }
            
            $success_message = 'Profile updated successfully!';
            
            // Refresh user data
            $refresh_query = "SELECT u.user_id, u.first_name, u.last_name, u.username, u.email, 
                             u.phone_number, u.status, u.created_at, u.profile_picture, r.role_name
                      FROM users u
                      LEFT JOIN user_roles ur ON u.user_id = ur.user_id
                      LEFT JOIN roles r ON ur.role_id = r.role_id
                      WHERE u.user_id = :user_id";
            $refresh_stmt = $conn->prepare($refresh_query);
            $refresh_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
            $refresh_stmt->execute();
            $current_user = $refresh_stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log('Update Profile Error: ' . $e->getMessage());
            $error_message = 'Failed to update profile. Please try again.';
        }
    } else {
        $error_message = implode('<br>', $errors);
    }
}

// ========== UPLOAD PROFILE PICTURE ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['profile_picture'])) {
    $errors = [];
    $file = $_FILES['profile_picture'] ?? null;
    
    if ($file && $file['error'] === UPLOAD_ERR_OK) {
        $file_name = $file['name'];
        $file_size = $file['size'];
        $file_tmp = $file['tmp_name'];
        $file_type = $file['type'];
        
        // Validate file type
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!in_array($file_type, $allowed_types)) {
            $errors[] = 'Invalid file type. Only JPEG, PNG, GIF, and WebP images are allowed.';
        }
        
        // Validate file size (max 5MB)
        if ($file_size > 5242880) {
            $errors[] = 'File size exceeds 5MB limit.';
        }
        
        if (empty($errors)) {
            try {
                // Create uploads directory if it doesn't exist
                $upload_dir = UPLOADS_PATH . '/profiles/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                // Generate unique filename
                $file_extension = pathinfo($file_name, PATHINFO_EXTENSION);
                $new_file_name = 'profile_' . $user_id . '_' . time() . '.' . $file_extension;
                $upload_path = $upload_dir . $new_file_name;
                
                // Move uploaded file
                if (move_uploaded_file($file_tmp, $upload_path)) {
                    // Delete old profile picture if exists
                    try {
                        $old_pic_query = "SELECT profile_picture FROM users WHERE user_id = :user_id";
                        $old_pic_stmt = $conn->prepare($old_pic_query);
                        $old_pic_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
                        $old_pic_stmt->execute();
                        $old_pic_result = $old_pic_stmt->fetch(PDO::FETCH_ASSOC);
                        
                        if ($old_pic_result && !empty($old_pic_result['profile_picture'])) {
                            $old_file = UPLOADS_PATH . '/profiles/' . $old_pic_result['profile_picture'];
                            if (file_exists($old_file)) {
                                unlink($old_file);
                            }
                        }
                    } catch (Exception $e) {
                        error_log('Delete Old Profile Picture Error: ' . $e->getMessage());
                    }
                    
                    // Update database with new profile picture
                    $update_pic_query = "UPDATE users SET profile_picture = :profile_picture WHERE user_id = :user_id";
                    $update_pic_stmt = $conn->prepare($update_pic_query);
                    $update_pic_stmt->bindParam(':profile_picture', $new_file_name);
                    $update_pic_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
                    $update_pic_stmt->execute();
                    
                    $success_message = 'Profile picture updated successfully!';
                    
                    // Refresh user data
                    $refresh_query = "SELECT u.user_id, u.first_name, u.last_name, u.username, u.email, 
                                     u.phone_number, u.status, u.created_at, u.profile_picture, r.role_name
                              FROM users u
                              LEFT JOIN user_roles ur ON u.user_id = ur.user_id
                              LEFT JOIN roles r ON ur.role_id = r.role_id
                              WHERE u.user_id = :user_id";
                    $refresh_stmt = $conn->prepare($refresh_query);
                    $refresh_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
                    $refresh_stmt->execute();
                    $current_user = $refresh_stmt->fetch(PDO::FETCH_ASSOC);
                } else {
                    $errors[] = 'Failed to upload file. Please try again.';
                }
            } catch (Exception $e) {
                error_log('Upload Profile Picture Error: ' . $e->getMessage());
                $errors[] = 'Failed to upload profile picture. Please try again.';
            }
        }
        
        if (!empty($errors)) {
            $error_message = implode('<br>', $errors);
        }
    } elseif ($file && $file['error'] !== UPLOAD_ERR_NO_FILE) {
        $error_message = 'Error uploading file. Please try again.';
    }
}

// ========== CHANGE PASSWORD ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    $errors = [];
    
    if (empty($current_password)) $errors[] = 'Current password is required';
    if (empty($new_password)) $errors[] = 'New password is required';
    if (empty($confirm_password)) $errors[] = 'Confirm password is required';
    
    if ($new_password !== $confirm_password) {
        $errors[] = 'New passwords do not match';
    }
    
    if (strlen($new_password) < 6) {
        $errors[] = 'New password must be at least 6 characters';
    }
    
    // Verify current password
    if (empty($errors)) {
        try {
            $password_query = "SELECT password_hash FROM users WHERE user_id = :user_id";
            $password_stmt = $conn->prepare($password_query);
            $password_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
            $password_stmt->execute();
            $password_result = $password_stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$password_result || !password_verify($current_password, $password_result['password_hash'])) {
                $errors[] = 'Current password is incorrect';
            }
        } catch (Exception $e) {
            $errors[] = 'Database error verifying password';
        }
    }
    
    if (empty($errors)) {
        try {
            $new_hash = password_hash($new_password, PASSWORD_BCRYPT);
            $update_password_query = "UPDATE users SET password_hash = :password_hash WHERE user_id = :user_id";
            $update_password_stmt = $conn->prepare($update_password_query);
            $update_password_stmt->bindParam(':password_hash', $new_hash);
            $update_password_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
            $update_password_stmt->execute();
            
            $success_message = 'Password changed successfully!';
        } catch (Exception $e) {
            error_log('Change Password Error: ' . $e->getMessage());
            $error_message = 'Failed to change password. Please try again.';
        }
    } else {
        $error_message = implode('<br>', $errors);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo WEB_ROOT; ?>/public/assets/css/sidebar.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');

        :root {
            /* Professional Clinic Color Palette */
            --primary-teal: #00ACB1;
            --teal-dark: #013047;
            --forest-green: #013047;
            --kelly-green: #00ACB1;
            --mint: #6F640B;
            --pistachio: #CAFC1;
            
            /* Gray Scale - G Series */
            --g88: #1F6C75;
            --g72: #47878E;
            --g56: #70A2A7;
            --g40: #99BDC1;
            --g32: #ADD9CD;
            --g24: #C2D70A;
            --g16: #D5E4E6;
            --g10: #E8EEEF;
            --g8: #EBF2F3;
            --g6: #F0F5F6;
            --g4: #F5F9F9;
            --g2: #FAFCFC;
            
            /* Theme Colors */
            --bg-primary: #f0f5f7;
            --bg-secondary: #e8ecf1;
            --bg-card: #ffffff;
            --white: #ffffff;
            --text-dark: #013047;
            --text-gray: #47878E;
            --text-light: #70A2A7;
            --border-color: #D5E4E6;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #00ACB1;
            --gradient-1: linear-gradient(135deg, #00ACB1 0%, #1F6C75 100%);
            --gradient-2: linear-gradient(135deg, #47878E 0%, #00ACB1 100%);
            --gradient-3: linear-gradient(135deg, #1F6C75 0%, #00ACB1 100%);
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes slideInLeft {
            from {
                opacity: 0;
                transform: translateX(-20px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        @keyframes glow {
            0%, 100% {
                box-shadow: 0 0 20px rgba(0, 172, 177, 0.2),
                            0 0 40px rgba(0, 172, 177, 0.1),
                            inset 0 0 20px rgba(0, 172, 177, 0.05);
            }
            50% {
                box-shadow: 0 0 30px rgba(0, 172, 177, 0.35),
                            0 0 60px rgba(0, 172, 177, 0.15),
                            inset 0 0 30px rgba(0, 172, 177, 0.1);
            }
        }

        @keyframes shimmer {
            0% {
                background-position: -1000px 0;
            }
            100% {
                background-position: 1000px 0;
            }
        }

        @keyframes pulse {
            0%, 100% {
                opacity: 1;
            }
            50% {
                opacity: 0.8;
            }
        }

        @keyframes slideIn {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', 'Segoe UI', 'Helvetica Neue', -apple-system, BlinkMacSystemFont, sans-serif;
        }

        html, body {
            height: 100%;
            width: 100%;
            background-color: var(--bg-primary);
            color: var(--text-dark);
            overflow-x: hidden;
        }

        body {
            background-image: none;
            letter-spacing: 0.2px;
            background: linear-gradient(135deg, #f0f5f7 0%, #e8ecf1 100%);
        }

        canvas {
            display: none;
        }

        .dashboard-wrapper {
            position: relative;
            z-index: 2;
            min-height: 100vh;
            display: flex;
            flex-direction: row;
            background-color: var(--bg-primary);
        }

        /* Main Content Area */
        .main-content {
            margin-left: 280px;
            flex: 1;
            transition: margin-left 0.3s ease;
            padding-top: 40px;
            padding-bottom: 40px;
            background: linear-gradient(180deg, #f0f5f7 0%, #e8ecf1 100%);
        }

        .dashboard-wrapper.sidebar-expanded .main-content {
            margin-left: 280px;
        }

        .page-header {
            text-align: left;
            margin-bottom: 40px;
            padding: 40px 40px;
            margin-right: 0;
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.08) 0%, rgba(31, 108, 117, 0.04) 100%);
            border-radius: 16px;
            border: 1px solid var(--border-color);
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0, 172, 177, 0.1);
            animation: fadeInUp 0.6s ease-out;
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -10%;
            width: 300px;
            height: 300px;
            background: radial-gradient(circle, rgba(0, 172, 177, 0.15) 0%, transparent 70%);
            border-radius: 50%;
            pointer-events: none;
            animation: pulse 3s ease-in-out infinite;
        }

        .page-header h1 {
            font-size: 2.2rem;
            font-weight: 700;
            background: var(--gradient-1);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 6px;
            letter-spacing: -0.5px;
            position: relative;
            z-index: 1;
        }

        .page-header p {
            color: var(--text-gray);
            font-size: 14px;
            font-weight: 400;
            position: relative;
            z-index: 1;
        }

        .container-dashboard {
            max-width: 1320px;
            margin: 0 auto;
            padding: 0 24px;
        }

        /* Alert Messages */
        .alert {
            padding: 16px 20px;
            border-radius: 12px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideIn 0.3s ease;
            font-size: 14px;
            font-weight: 500;
        }

        .alert-success {
            background: rgba(16, 185, 129, 0.08);
            border: 1px solid rgba(16, 185, 129, 0.2);
            color: #059669;
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.08);
            border: 1px solid rgba(239, 68, 68, 0.2);
            color: #dc2626;
        }

        /* Profile Card */
        .profile-card {
            background: linear-gradient(135deg, #ffffff 0%, rgba(0, 172, 177, 0.03) 100%);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(0, 172, 177, 0.15);
            border-radius: 16px;
            padding: 28px;
            transition: all 0.4s cubic-bezier(0.34, 1.56, 0.64, 1);
            position: relative;
            overflow: hidden;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.08);
            animation: fadeInUp 0.6s ease-out backwards;
            margin-bottom: 24px;
        }

        .profile-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -20%;
            width: 200px;
            height: 200px;
            background: radial-gradient(circle, rgba(0, 172, 177, 0.2) 0%, transparent 70%);
            border-radius: 50%;
            pointer-events: none;
            transition: all 0.4s ease;
        }

        .profile-card:hover {
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.08) 0%, rgba(31, 108, 117, 0.04) 100%);
            border-color: rgba(0, 172, 177, 0.4);
            transform: translateY(-8px);
            box-shadow: 0 20px 40px rgba(0, 172, 177, 0.2), inset 0 0 30px rgba(0, 172, 177, 0.05);
        }

        .profile-card:hover::before {
            transform: scale(1.2);
            opacity: 0.8;
        }

        .profile-card .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 12px;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.15) 0%, rgba(31, 108, 117, 0.08) 100%);
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary-teal);
        }

        .profile-card .profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .avatar-upload-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.6);
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            transition: opacity 0.2s ease;
            cursor: pointer;
        }

        .avatar-container:hover .avatar-upload-overlay {
            opacity: 1;
        }

        .avatar-upload-overlay span {
            font-size: 24px;
        }

        .avatar-input {
            display: none;
        }

        .profile-info-item {
            padding: 0;
            border-bottom: none;
        }

        .info-label {
            font-size: 11px;
            font-weight: 700;
            color: var(--text-gray);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }

        .info-value {
            font-size: 13px;
            color: var(--text-dark);
            word-break: break-word;
            font-weight: 500;
        }

        /* Form Container */
        .form-card {
            background: linear-gradient(135deg, #ffffff 0%, rgba(0, 172, 177, 0.02) 100%);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(0, 172, 177, 0.15);
            border-radius: 16px;
            overflow: hidden;
            transition: all 0.4s cubic-bezier(0.34, 1.56, 0.64, 1);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.08);
            animation: fadeInUp 0.7s ease-out 0.3s backwards;
            padding: 28px;
            margin-bottom: 24px;
        }

        .form-card:hover {
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.05) 0%, rgba(31, 108, 117, 0.02) 100%);
            border-color: rgba(0, 172, 177, 0.4);
            box-shadow: 0 16px 48px rgba(0, 172, 177, 0.15), inset 0 0 30px rgba(0, 172, 177, 0.05);
            transform: translateY(-4px);
        }

        .form-header {
            margin-bottom: 24px;
            padding-bottom: 16px;
            border-bottom: 1px solid rgba(0, 172, 177, 0.15);
        }

        .form-header h2 {
            font-size: 16px;
            font-weight: 700;
            margin: 0;
            color: var(--text-dark);
            background: var(--gradient-1);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .form-header p {
            color: var(--text-gray);
            font-size: 12px;
        }

        .form-group {
            margin-bottom: 16px;
        }

        .form-group label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px 14px;
            background: linear-gradient(135deg, var(--white) 0%, rgba(0, 172, 177, 0.02) 100%);
            border: 1px solid rgba(0, 172, 177, 0.2);
            border-radius: 8px;
            color: var(--text-dark);
            font-size: 13px;
            transition: all 0.2s ease;
            font-family: inherit;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            background: var(--white);
            border-color: var(--primary-teal);
            box-shadow: 0 0 0 3px rgba(0, 172, 177, 0.1), 0 2px 8px rgba(0, 172, 177, 0.15);
        }

        .form-group input::placeholder,
        .form-group textarea::placeholder {
            color: var(--text-light);
        }

        .form-group small {
            display: block;
            color: var(--text-gray);
            font-size: 11px;
            margin-top: 4px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        .form-actions {
            display: flex;
            gap: 12px;
            margin-top: 24px;
            padding-top: 16px;
            border-top: 1px solid rgba(0, 172, 177, 0.15);
        }

        .btn {
            padding: 10px 18px;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }

        .btn-primary {
            background: var(--gradient-1);
            color: white;
            box-shadow: 0 4px 15px rgba(0, 172, 177, 0.3);
            flex: 1;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 172, 177, 0.4);
        }

        .btn-secondary {
            background: rgba(0, 172, 177, 0.08);
            color: var(--text-dark);
            border: 1px solid rgba(0, 172, 177, 0.2);
            flex: 1;
        }

        .btn-secondary:hover {
            background: var(--white);
            border-color: var(--primary-teal);
            color: var(--primary-teal);
            box-shadow: 0 2px 8px rgba(0, 172, 177, 0.15);
            transform: translateY(-2px);
        }

        /* Status Styles */
        .status-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            text-transform: capitalize;
        }

        .status-badge.active {
            background: rgba(16, 185, 129, 0.1);
            color: #059669;
        }

        .status-badge.inactive {
            background: rgba(239, 68, 68, 0.1);
            color: #dc2626;
        }

        /* Tabs */
        .tabs {
            display: flex;
            gap: 12px;
            margin-bottom: 24px;
            border-bottom: 1px solid rgba(0, 172, 177, 0.15);
        }

        .tab {
            padding: 12px 16px;
            background: none;
            border: none;
            color: var(--text-gray);
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
            position: relative;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        .tab:hover {
            color: var(--text-dark);
        }

        .tab.active {
            color: var(--primary-teal);
        }

        .tab.active::after {
            content: '';
            position: absolute;
            bottom: -1px;
            left: 0;
            right: 0;
            height: 2px;
            background: var(--primary-teal);
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        @media (max-width: 1024px) {
            .profile-card {
                padding: 24px;
            }

            .form-row {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                margin-top: 70px;
                padding-top: 20px;
                padding-bottom: 30px;
            }

            .page-header {
                margin: 0 0 30px 0;
                padding: 32px 20px;
            }

            .page-header h1 {
                font-size: 1.8rem;
            }

            .container-dashboard {
                padding: 0 16px;
            }

            .form-card {
                padding: 20px;
            }

            .profile-card {
                padding: 20px;
            }

            .tabs {
                overflow-x: auto;
            }
        }

        @media (max-width: 480px) {
            .page-header h1 {
                font-size: 1.5rem;
            }

            .form-row {
                grid-template-columns: 1fr;
            }

            .form-actions {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <canvas id="space-canvas"></canvas>

    <div class="dashboard-wrapper">
        <!-- Sidebar -->
        <?php require_once __DIR__ . '/../../private/includes/sidebar.php'; ?>

        <!-- Main Content -->
        <main class="main-content">
            <div class="container-dashboard">
                <!-- Page Header -->
                <div class="page-header">
                    <h1>👤 My Profile</h1>
                    <p>Manage your account information and security settings</p>
                </div>

                <!-- Alert Messages -->
                <?php if (!empty($success_message)): ?>
                    <div class="alert alert-success">
                        <span>✓</span>
                        <span><?php echo htmlspecialchars($success_message); ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-error">
                        <span>✕</span>
                        <span><?php echo $error_message; ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($current_user): ?>
                    <!-- Profile Information Card -->
                    <div class="profile-card" style="margin-bottom: 24px;">
                        <div style="display: grid; grid-template-columns: auto 1fr; gap: 24px; align-items: start;">
                            <!-- Avatar Section -->
                            <div style="position: relative;">
                                <form id="avatarForm" enctype="multipart/form-data" style="display: inline;">
                                    <div class="avatar-container" onclick="document.getElementById('profilePicInput').click()" style="position: relative; cursor: pointer;">
                                        <div class="profile-avatar" style="position: relative;">
                                            <?php if (!empty($current_user['profile_picture'])): ?>
                                                <img src="<?php echo UPLOADS_URL; ?>/profiles/<?php echo htmlspecialchars($current_user['profile_picture']); ?>" alt="Profile Picture">
                                            <?php else: ?>
                                                <span><?php echo strtoupper(substr($current_user['first_name'], 0, 1) . substr($current_user['last_name'], 0, 1)); ?></span>
                                            <?php endif; ?>
                                            <div class="avatar-upload-overlay">
                                                <span>📷</span>
                                            </div>
                                        </div>
                                    </div>
                                    <input type="file" id="profilePicInput" class="avatar-input" name="profile_picture" accept="image/*" onchange="uploadProfilePicture()">
                                </form>
                                <p style="font-size: 10px; color: var(--muted-text); text-align: center; margin-top: 6px;">Click to change</p>
                            </div>

                            <!-- Info Section -->
                            <div>
                                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 16px;">
                                    <div>
                                        <h2 class="profile-name" style="margin: 0;"><?php echo htmlspecialchars($current_user['first_name'] . ' ' . $current_user['last_name']); ?></h2>
                                        <p style="color: var(--muted-text); margin: 4px 0; font-size: 13px;"><?php echo htmlspecialchars($current_user['username']); ?></p>
                                    </div>
                                    <div style="margin-left: auto; text-align: right;">
                                        <span class="profile-role" style="display: block; margin-bottom: 6px;"><?php echo htmlspecialchars($current_user['role_name']); ?></span>
                                        <span class="status-badge <?php echo $current_user['status']; ?>">
                                            <?php echo ucfirst($current_user['status']); ?>
                                        </span>
                                    </div>
                                </div>

                                <!-- Quick Info Grid -->
                                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
                                    <div class="profile-info-item" style="border: none; padding: 0;">
                                        <div class="info-label">Email</div>
                                        <div class="info-value" style="word-break: break-word;"><?php echo htmlspecialchars($current_user['email']); ?></div>
                                    </div>

                                    <div class="profile-info-item" style="border: none; padding: 0;">
                                        <div class="info-label">Phone</div>
                                        <div class="info-value">
                                            <?php echo !empty($current_user['phone_number']) ? htmlspecialchars($current_user['phone_number']) : '—'; ?>
                                        </div>
                                    </div>

                                    <div class="profile-info-item" style="border: none; padding: 0;">
                                        <div class="info-label">Member Since</div>
                                        <div class="info-value">
                                            <?php echo date('M d, Y', strtotime($current_user['created_at'])); ?>
                                        </div>
                                    </div>

                                    <?php if ($current_user['role_name'] === ROLE_DOCTOR && $doctor_info): ?>
                                        <div class="profile-info-item" style="border: none; padding: 0;">
                                            <div class="info-label">License Number</div>
                                            <div class="info-value"><?php echo htmlspecialchars($doctor_info['license_number'] ?? '—'); ?></div>
                                        </div>

                                        <div class="profile-info-item" style="border: none; padding: 0;">
                                            <div class="info-label">Specialization</div>
                                            <div class="info-value"><?php echo htmlspecialchars($doctor_info['specialization'] ?? '—'); ?></div>
                                        </div>

                                        <div class="profile-info-item" style="border: none; padding: 0;">
                                            <div class="info-label">Department</div>
                                            <div class="info-value"><?php echo htmlspecialchars($doctor_info['department_name'] ?? '—'); ?></div>
                                        </div>

                                        <div class="profile-info-item" style="border: none; padding: 0;">
                                            <div class="info-label">Availability</div>
                                            <div class="info-value"><?php echo ucfirst($doctor_info['availability_status'] ?? 'N/A'); ?></div>
                                        </div>
                                    <?php elseif ($current_user['role_name'] === ROLE_STAFF && $staff_info): ?>
                                        <div class="profile-info-item" style="border: none; padding: 0;">
                                            <div class="info-label">Job Title</div>
                                            <div class="info-value"><?php echo htmlspecialchars($staff_info['job_title'] ?? '—'); ?></div>
                                        </div>

                                        <div class="profile-info-item" style="border: none; padding: 0;">
                                            <div class="info-label">Department</div>
                                            <div class="info-value"><?php echo htmlspecialchars($staff_info['department_name'] ?? '—'); ?></div>
                                        </div>

                                        <div class="profile-info-item" style="border: none; padding: 0;">
                                            <div class="info-label">Hire Date</div>
                                            <div class="info-value">
                                                <?php echo !empty($staff_info['hire_date']) ? date('M d, Y', strtotime($staff_info['hire_date'])) : '—'; ?>
                                            </div>
                                        </div>

                                        <div class="profile-info-item" style="border: none; padding: 0;">
                                            <div class="info-label">Employment Status</div>
                                            <div class="info-value"><?php echo ucfirst($staff_info['employment_status'] ?? 'N/A'); ?></div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Forms Card with Tabs -->
                    <div class="form-card">
                        <!-- Tabs Navigation -->
                        <div class="tabs" style="margin-bottom: 24px;">
                            <button class="tab active" onclick="switchTab('edit-profile')">✏️ Edit Profile</button>
                            <button class="tab" onclick="switchTab('change-password')">🔒 Change Password</button>
                        </div>

                        <!-- Edit Profile Tab -->
                        <div id="edit-profile" class="tab-content active">
                            <form method="POST" action="">
                                <input type="hidden" name="update_profile" value="1">

                                <div class="form-row">
                                    <div class="form-group">
                                        <label>First Name *</label>
                                        <input type="text" name="first_name" value="<?php echo htmlspecialchars($current_user['first_name']); ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label>Last Name *</label>
                                        <input type="text" name="last_name" value="<?php echo htmlspecialchars($current_user['last_name']); ?>" required>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <div class="form-group">
                                        <label>Email *</label>
                                        <input type="email" name="email" value="<?php echo htmlspecialchars($current_user['email']); ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label>Phone Number</label>
                                        <input type="tel" name="phone_number" value="<?php echo htmlspecialchars($current_user['phone_number'] ?? ''); ?>">
                                    </div>
                                </div>

                                <?php if ($current_user['role_name'] === ROLE_DOCTOR && $doctor_info): ?>
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label>License Number</label>
                                            <input type="text" name="license_number" value="<?php echo htmlspecialchars($doctor_info['license_number'] ?? ''); ?>">
                                        </div>
                                        <div class="form-group">
                                            <label>Specialization</label>
                                            <input type="text" name="specialization" value="<?php echo htmlspecialchars($doctor_info['specialization'] ?? ''); ?>">
                                        </div>
                                    </div>

                                    <div class="form-group">
                                        <label>Department</label>
                                        <select name="department_id">
                                            <option value="">-- Select Department --</option>
                                            <?php foreach ($departments as $dept): ?>
                                                <option value="<?php echo $dept['department_id']; ?>" 
                                                    <?php echo ($doctor_info['department_id'] ?? null) == $dept['department_id'] ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($dept['department_name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                <?php elseif ($current_user['role_name'] === ROLE_STAFF && $staff_info): ?>
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label>Job Title</label>
                                            <input type="text" name="job_title" value="<?php echo htmlspecialchars($staff_info['job_title'] ?? ''); ?>">
                                        </div>
                                        <div class="form-group">
                                            <label>Department</label>
                                            <select name="department_id">
                                                <option value="">-- Select Department --</option>
                                                <?php foreach ($departments as $dept): ?>
                                                    <option value="<?php echo $dept['department_id']; ?>" 
                                                        <?php echo ($staff_info['department_id'] ?? null) == $dept['department_id'] ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($dept['department_name']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <div class="form-actions">
                                    <button type="submit" class="btn btn-primary">💾 Save Changes</button>
                                    <button type="reset" class="btn btn-secondary">↻ Reset</button>
                                </div>
                            </form>
                        </div>

                        <!-- Change Password Tab -->
                        <div id="change-password" class="tab-content">
                            <form method="POST" action="">
                                <input type="hidden" name="change_password" value="1">

                                <div class="form-group">
                                    <label>Current Password *</label>
                                    <input type="password" name="current_password" required>
                                </div>

                                <div class="form-row">
                                    <div class="form-group">
                                        <label>New Password *</label>
                                        <input type="password" name="new_password" required>
                                        <small>Minimum 6 characters</small>
                                    </div>
                                    <div class="form-group">
                                        <label>Confirm New Password *</label>
                                        <input type="password" name="confirm_password" required>
                                    </div>
                                </div>

                                <div class="form-actions">
                                    <button type="submit" class="btn btn-primary">🔒 Change Password</button>
                                    <button type="reset" class="btn btn-secondary">↻ Clear</button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="form-card" style="text-align: center; padding: 60px 40px;">
                        <div style="font-size: 2.5rem; margin-bottom: 12px;">⚠️</div>
                        <p style="color: var(--text-gray); font-size: 15px; font-weight: 500;">Failed to load profile information</p>
                        <p style="color: var(--text-light); margin-top: 8px; font-size: 13px;">Please try refreshing the page or contact support.</p>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script src="<?php echo ASSETS_URL; ?>/js/jquery-3.6.0.min.js"></script>
    
    <script>
        // Profile picture upload
        function uploadProfilePicture() {
            const fileInput = document.getElementById('profilePicInput');
            const file = fileInput.files[0];
            
            if (!file) return;
            
            // Validate file size (5MB)
            if (file.size > 5242880) {
                alert('File size exceeds 5MB limit.');
                fileInput.value = '';
                return;
            }
            
            // Validate file type
            const allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            if (!allowedTypes.includes(file.type)) {
                alert('Invalid file type. Only JPEG, PNG, GIF, and WebP images are allowed.');
                fileInput.value = '';
                return;
            }
            
            // Submit form
            const formData = new FormData();
            formData.append('profile_picture', file);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            }).then(response => {
                if (response.ok) {
                    window.location.reload();
                } else {
                    alert('Failed to upload profile picture.');
                }
            }).catch(error => {
                console.error('Error:', error);
                alert('Error uploading profile picture.');
            });
        }

        // Tab switching
        function switchTab(tabName) {
            // Hide all tab contents
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Remove active from all tabs
            document.querySelectorAll('.tab').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Show selected tab content
            document.getElementById(tabName).classList.add('active');
            
            // Add active to clicked tab
            event.target.classList.add('active');
        }

        // Canvas Background Animation
        const canvas = document.getElementById('space-canvas');
        const ctx = canvas.getContext('2d');
        let stars = [];
        let shootingStars = [];

        function init() {
            canvas.width = window.innerWidth;
            canvas.height = window.innerHeight;
            stars = [];
            for (let i = 0; i < 300; i++) {
                stars.push({
                    x: Math.random() * canvas.width,
                    y: Math.random() * canvas.height,
                    size: Math.random() * 0.5,
                    opacity: Math.random() * 0.5 + 0.5
                });
            }
        }

        class ShootingStar {
            constructor() {
                this.reset();
            }
            reset() {
                this.x = Math.random() * canvas.width;
                this.y = Math.random() * canvas.height * 0.5;
                this.vx = Math.random() * 2 + 2;
                this.vy = Math.random() * 1 + 1;
                this.active = true;
                this.length = Math.random() * 80 + 20;
                this.opacity = 1;
            }
            draw() {
                const gradient = ctx.createLinearGradient(
                    this.x - this.vx * 10,
                    this.y - this.vy * 10,
                    this.x,
                    this.y
                );
                gradient.addColorStop(0, `rgba(208, 54, 255, 0)`);
                gradient.addColorStop(1, `rgba(208, 54, 255, ${this.opacity})`);
                ctx.strokeStyle = gradient;
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(this.x - this.vx * 10, this.y - this.vy * 10);
                ctx.lineTo(this.x, this.y);
                ctx.stroke();
            }
            update() {
                this.x += this.vx;
                this.y += this.vy;
                this.opacity -= 0.02;
                if (this.opacity <= 0 || this.x > canvas.width || this.y > canvas.height) {
                    this.active = false;
                }
            }
        }

        function animate() {
            ctx.fillStyle = '#0B0B0E';
            ctx.fillRect(0, 0, canvas.width, canvas.height);

            stars.forEach(star => {
                ctx.fillStyle = `rgba(255, 255, 255, ${star.opacity})`;
                ctx.beginPath();
                ctx.arc(star.x, star.y, star.size, 0, Math.PI * 2);
                ctx.fill();
            });

            if (Math.random() < 0.002 && shootingStars.length < 1) {
                shootingStars.push(new ShootingStar());
            }

            shootingStars.forEach((s, index) => {
                s.draw();
                s.update();
                if (!s.active) shootingStars.splice(index, 1);
            });

            requestAnimationFrame(animate);
        }

        window.addEventListener('resize', init);
        init();
        animate();

        // Set active menu item on page load
        document.addEventListener('DOMContentLoaded', function() {
            const currentPath = window.location.pathname;
            const currentUrl = window.location.href;
            
            // Remove all active classes first
            document.querySelectorAll('.menu-item').forEach(item => {
                item.classList.remove('active');
            });
            
            // Check each menu item
            document.querySelectorAll('.menu-item').forEach(item => {
                const href = item.getAttribute('href');
                if (href) {
                    // Check if current URL matches the menu item href
                    if (currentUrl.includes(href.split('?')[0])) {
                        // For pages with query params, do exact match
                        if (href.includes('?')) {
                            if (currentUrl.includes(href)) {
                                item.classList.add('active');
                            }
                        } else {
                            // For pages without query params
                            const itemPage = href.split('/').pop().split('?')[0];
                            const currentPage = currentPath.split('/').pop() || 'dashboard.php';
                            if (itemPage === currentPage || (currentPage === '' && itemPage === 'dashboard.php')) {
                                item.classList.add('active');
                            }
                        }
                    }
                }
            });

            // Logout confirmation
            const logoutLinks = document.querySelectorAll('.logout-item');
            logoutLinks.forEach(function(link) {
                link.addEventListener('click', function(e) {
                    e.preventDefault();
                    if (confirm('Are you sure you want to logout?')) {
                        window.location.href = link.getAttribute('href');
                    }
                });
            });
        });
    </script>
</body>
</html>

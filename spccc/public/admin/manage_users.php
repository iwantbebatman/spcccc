<?php
/**
 * Admin User Management Page
 * 
 * Features:
 * - View all users (Doctor, Staff, Students)
 * - Create new Doctor and Staff accounts
 * - Edit user information
 * - Deactivate/Delete users
 * - Role-based access control
 */

// Load configuration and security
require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');
require_once(__DIR__ . '/../../private/classes/User.php');

// Security: Check if user is admin
checkAuth(ROLE_ADMIN);

// Get current user information
$current_user = null;
try {
    $user_id = $_SESSION['user_id'] ?? null;
    if ($user_id) {
        $query = "SELECT u.user_id, u.first_name, u.last_name, u.username, u.email, r.role_name
                  FROM users u
                  LEFT JOIN user_roles ur ON u.user_id = ur.user_id
                  LEFT JOIN roles r ON ur.role_id = r.role_id
                  WHERE u.user_id = :user_id";
        $stmt = $conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
        $stmt->execute();
        $current_user = $stmt->fetch(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log('Get Current User Error: ' . $e->getMessage());
}

// Initialize variables
$action = $_GET['action'] ?? 'list';
$user_type = $_GET['type'] ?? 'all';
$user_status = $_GET['status'] ?? '';
$success_message = '';
$error_message = '';
$edit_user = null;

// ========== CREATE USER FUNCTION ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['form_action']) && $_POST['form_action'] === 'create_user') {
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone_number'] ?? '');
    $user_role = $_POST['user_role'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Validate inputs
    $errors = [];
    
    if (empty($first_name)) $errors[] = 'First name is required';
    if (empty($last_name)) $errors[] = 'Last name is required';
    if (empty($username)) $errors[] = 'Username is required';
    if (empty($email)) $errors[] = 'Email is required';
    if (empty($password)) $errors[] = 'Password is required';
    if ($password !== $confirm_password) $errors[] = 'Passwords do not match';
    if (!in_array($user_role, [ROLE_DOCTOR, ROLE_STAFF])) $errors[] = 'Invalid role selected';
    if (strlen($password) < 6) $errors[] = 'Password must be at least 6 characters';
    
    // Role-specific validation
    if ($user_role === ROLE_DOCTOR) {
        $license = trim($_POST['license_number'] ?? '');
        if (empty($license)) $errors[] = 'License number is required for doctors';
    } elseif ($user_role === ROLE_STAFF) {
        $job_title = trim($_POST['job_title'] ?? '');
        if (empty($job_title)) $errors[] = 'Job title is required for staff';
    }
    
    // Check if username/email exists
    try {
        $check_query = "SELECT user_id FROM users WHERE username = :username OR email = :email";
        $check_stmt = $conn->prepare($check_query);
        $check_stmt->bindParam(':username', $username);
        $check_stmt->bindParam(':email', $email);
        $check_stmt->execute();
        
        if ($check_stmt->rowCount() > 0) {
            $errors[] = 'Username or email already exists';
        }
    } catch (Exception $e) {
        $errors[] = 'Database error checking username/email';
    }
    
    if (empty($errors)) {
        try {
            $conn->beginTransaction();
            
            $password_hash = password_hash($password, PASSWORD_BCRYPT);
            
            // Insert into users table
            $user_query = "INSERT INTO users (username, email, password_hash, first_name, last_name, phone_number, status)
                          VALUES (:username, :email, :password_hash, :first_name, :last_name, :phone, 'active')";
            $user_stmt = $conn->prepare($user_query);
            $user_stmt->bindParam(':username', $username);
            $user_stmt->bindParam(':email', $email);
            $user_stmt->bindParam(':password_hash', $password_hash);
            $user_stmt->bindParam(':first_name', $first_name);
            $user_stmt->bindParam(':last_name', $last_name);
            $user_stmt->bindParam(':phone', $phone);
            $user_stmt->execute();
            
            $new_user_id = $conn->lastInsertId();
            
            if (!$new_user_id) {
                throw new Exception('Failed to create user record');
            }
            
            // Get role ID
            $role_query = "SELECT role_id FROM roles WHERE role_name = :role_name";
            $role_stmt = $conn->prepare($role_query);
            $role_stmt->bindParam(':role_name', $user_role);
            $role_stmt->execute();
            $role_result = $role_stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$role_result) {
                throw new Exception('Role "' . htmlspecialchars($user_role) . '" not found in database. Available roles: Doctor, Staff');
            }
            
            $role_id = $role_result['role_id'];
            
            // Insert into user_roles table
            $user_role_query = "INSERT INTO user_roles (user_id, role_id) VALUES (:user_id, :role_id)";
            $user_role_stmt = $conn->prepare($user_role_query);
            $user_role_stmt->bindParam(':user_id', $new_user_id);
            $user_role_stmt->bindParam(':role_id', $role_id);
            $user_role_stmt->execute();
            
            // If doctor, insert into doctors table
            if ($user_role === ROLE_DOCTOR) {
                $license = trim($_POST['license_number'] ?? '');
                $specialization = trim($_POST['specialization'] ?? '');
                $department_id = !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null;
                
                $doctor_query = "INSERT INTO doctors (user_id, license_number, specialization, department_id, availability_status)
                                VALUES (:user_id, :license, :specialization, :department_id, 'available')";
                $doctor_stmt = $conn->prepare($doctor_query);
                $doctor_stmt->bindParam(':user_id', $new_user_id);
                $doctor_stmt->bindParam(':license', $license);
                $doctor_stmt->bindParam(':specialization', $specialization);
                $doctor_stmt->bindParam(':department_id', $department_id, $department_id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
                $doctor_stmt->execute();
            }
            
            // If staff, insert into staff table
            if ($user_role === ROLE_STAFF) {
                $job_title = trim($_POST['job_title'] ?? '');
                $department_id = !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null;
                $hire_date = $_POST['hire_date'] ?? date('Y-m-d');
                
                $staff_query = "INSERT INTO staff (user_id, job_title, department_id, hire_date, employment_status)
                               VALUES (:user_id, :job_title, :department_id, :hire_date, 'active')";
                $staff_stmt = $conn->prepare($staff_query);
                $staff_stmt->bindParam(':user_id', $new_user_id);
                $staff_stmt->bindParam(':job_title', $job_title);
                $staff_stmt->bindParam(':department_id', $department_id, $department_id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
                $staff_stmt->bindParam(':hire_date', $hire_date);
                $staff_stmt->execute();
            }
            
            if (empty($errors)) {
                $conn->commit();
                $success_message = ucfirst($user_role) . ' account created successfully!';
                $_POST = [];
            } else {
                $conn->rollBack();
                $error_message = implode('<br>', $errors);
            }
        } catch (Exception $e) {
            $conn->rollBack();
            $error_details = $e->getMessage() . ' [Line ' . $e->getLine() . ' in ' . basename($e->getFile()) . ']';
            error_log('Create User Error: ' . $error_details);
            // Ensure logs directory exists
            if (!is_dir(LOGS_PATH)) {
                mkdir(LOGS_PATH, 0755, true);
            }
            // Log to file for debugging
            file_put_contents(LOGS_PATH . '/create_user_error.log', date('Y-m-d H:i:s') . ' - ' . $error_details . "\n", FILE_APPEND);
            $error_message = 'Failed to create user account.<br><strong>Error:</strong> ' . htmlspecialchars($e->getMessage());
        }
    } else {
        $error_message = implode('<br>', $errors);
    }
}

// ========== UPDATE USER FUNCTION ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['form_action']) && $_POST['form_action'] === 'update_user') {
    $user_id = (int)($_POST['user_id'] ?? 0);
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone_number'] ?? '');
    $status = $_POST['status'] ?? 'active';
    
    $errors = [];
    
    if ($user_id <= 0) $errors[] = 'Invalid user';
    if (empty($first_name)) $errors[] = 'First name is required';
    if (empty($last_name)) $errors[] = 'Last name is required';
    if (empty($email)) $errors[] = 'Email is required';
    
    if (empty($errors)) {
        try {
            $conn->beginTransaction();
            
            $update_query = "UPDATE users SET first_name = :first_name, last_name = :last_name, 
                            email = :email, phone_number = :phone, status = :status 
                            WHERE user_id = :user_id";
            $update_stmt = $conn->prepare($update_query);
            $update_stmt->bindParam(':first_name', $first_name);
            $update_stmt->bindParam(':last_name', $last_name);
            $update_stmt->bindParam(':email', $email);
            $update_stmt->bindParam(':phone', $phone);
            $update_stmt->bindParam(':status', $status);
            $update_stmt->bindParam(':user_id', $user_id);
            $update_stmt->execute();
            
            // Update role-specific data if needed
            $role_query = "SELECT r.role_name FROM user_roles ur
                          JOIN roles r ON ur.role_id = r.role_id
                          WHERE ur.user_id = :user_id";
            $role_stmt = $conn->prepare($role_query);
            $role_stmt->bindParam(':user_id', $user_id);
            $role_stmt->execute();
            $role_result = $role_stmt->fetch(PDO::FETCH_ASSOC);
            $user_role = $role_result['role_name'] ?? '';
            
            if ($user_role === ROLE_DOCTOR && isset($_POST['specialization'])) {
                $specialization = trim($_POST['specialization'] ?? '');
                $department_id = !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null;
                
                $doctor_update = "UPDATE doctors SET specialization = :specialization, 
                                 department_id = :department_id WHERE user_id = :user_id";
                $doctor_stmt = $conn->prepare($doctor_update);
                $doctor_stmt->bindParam(':specialization', $specialization);
                $doctor_stmt->bindParam(':department_id', $department_id, $department_id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
                $doctor_stmt->bindParam(':user_id', $user_id);
                $doctor_stmt->execute();
            }
            
            if ($user_role === ROLE_STAFF && isset($_POST['job_title'])) {
                $job_title = trim($_POST['job_title'] ?? '');
                $department_id = !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null;
                
                $staff_update = "UPDATE staff SET job_title = :job_title, 
                               department_id = :department_id WHERE user_id = :user_id";
                $staff_stmt = $conn->prepare($staff_update);
                $staff_stmt->bindParam(':job_title', $job_title);
                $staff_stmt->bindParam(':department_id', $department_id, $department_id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
                $staff_stmt->bindParam(':user_id', $user_id);
                $staff_stmt->execute();
            }
            
            $conn->commit();
            $success_message = 'User information updated successfully!';
            $action = 'list';
        } catch (Exception $e) {
            $conn->rollBack();
            error_log('Update User Error: ' . $e->getMessage());
            $error_message = 'Failed to update user. Please try again.';
        }
    } else {
        $error_message = implode('<br>', $errors);
    }
}

// ========== DELETE/DEACTIVATE USER FUNCTION ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['form_action']) && $_POST['form_action'] === 'delete_user') {
    $user_id = (int)($_POST['user_id'] ?? 0);
    
    if ($user_id > 0) {
        try {
            // Soft delete - just deactivate
            $delete_query = "UPDATE users SET status = 'inactive' WHERE user_id = :user_id";
            $delete_stmt = $conn->prepare($delete_query);
            $delete_stmt->bindParam(':user_id', $user_id);
            $delete_stmt->execute();
            
            $success_message = 'User has been deactivated successfully!';
            $action = 'list';
        } catch (Exception $e) {
            error_log('Delete User Error: ' . $e->getMessage());
            $error_message = 'Failed to deactivate user. Please try again.';
        }
    }
}

// ========== GET ALL USERS BY TYPE ==========
$users = [];
try {
    $query = "SELECT u.user_id, u.username, u.email, u.first_name, u.last_name, 
                     u.phone_number, u.status, u.created_at,
                     r.role_name, 
                     d.specialization, d.license_number,
                     s.job_title
              FROM users u
              LEFT JOIN user_roles ur ON u.user_id = ur.user_id
              LEFT JOIN roles r ON ur.role_id = r.role_id
              LEFT JOIN doctors d ON u.user_id = d.user_id
              LEFT JOIN staff s ON u.user_id = s.user_id
              WHERE 1=1";
    
    // Filter by type
    if ($user_type === 'doctor') {
        $query .= " AND r.role_name = 'Doctor'";
    } elseif ($user_type === 'staff') {
        $query .= " AND r.role_name = 'Staff'";
    } elseif ($user_type === 'student') {
        $query .= " AND r.role_name = 'Student'";
    } elseif ($user_type !== 'all') {
        $query .= " AND r.role_name IN ('Doctor', 'Staff', 'Student')";
    }
    
    // Filter by status
    if (!empty($user_status)) {
        $query .= " AND u.status = '" . $conn->quote($user_status) . "'";
    }
    
    $query .= " ORDER BY u.created_at DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Get Users Error: ' . $e->getMessage());
}

// ========== GET DEPARTMENTS ==========
$departments = [];
try {
    $dept_query = "SELECT department_id, department_name FROM departments ORDER BY department_name";
    $dept_stmt = $conn->prepare($dept_query);
    $dept_stmt->execute();
    $departments = $dept_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Get Departments Error: ' . $e->getMessage());
}

// ========== GET EDIT USER DATA ==========
if ($action === 'edit' && isset($_GET['user_id'])) {
    $edit_user_id = (int)$_GET['user_id'];
    try {
        $edit_query = "SELECT u.user_id, u.username, u.email, u.first_name, u.last_name, 
                              u.phone_number, u.status,
                              r.role_name,
                              d.specialization, d.license_number, d.department_id as doc_department,
                              s.job_title, s.department_id as staff_department
                       FROM users u
                       LEFT JOIN user_roles ur ON u.user_id = ur.user_id
                       LEFT JOIN roles r ON ur.role_id = r.role_id
                       LEFT JOIN doctors d ON u.user_id = d.user_id
                       LEFT JOIN staff s ON u.user_id = s.user_id
                       WHERE u.user_id = :user_id";
        $edit_stmt = $conn->prepare($edit_query);
        $edit_stmt->bindParam(':user_id', $edit_user_id);
        $edit_stmt->execute();
        $edit_user = $edit_stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log('Get Edit User Error: ' . $e->getMessage());
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="<?php echo WEB_ROOT; ?>/public/assets/css/sidebar.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> | Manage Users</title>
    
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
            --success: #00ACB1;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #00ACB1;
            --gradient-1: linear-gradient(135deg, #00ACB1 0%, #1F6C75 100%);
            --gradient-2: linear-gradient(135deg, #47878E 0%, #00ACB1 100%);
            --gradient-3: linear-gradient(135deg, #1F6C75 0%, #00ACB1 100%);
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

        #space-canvas {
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

        @keyframes pulse {
            0%, 100% {
                opacity: 1;
            }
            50% {
                opacity: 0.8;
            }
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

        .alert-success {
            background: rgba(0, 172, 177, 0.08);
            border: 1px solid rgba(0, 172, 177, 0.2);
            color: #00ACB1;
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.08);
            border: 1px solid rgba(239, 68, 68, 0.2);
            color: #dc2626;
        }

        /* Toolbar */
        .toolbar {
            display: flex;
            gap: 16px;
            align-items: center;
            margin-bottom: 28px;
            flex-wrap: wrap;
            background: var(--white);
            padding: 20px 24px;
            border-radius: 12px;
            border: 1px solid var(--border-color);
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        .search-box {
            flex: 1;
            min-width: 280px;
            position: relative;
        }

        .search-box input {
            width: 100%;
            padding: 10px 16px 10px 38px;
            background: var(--bg-primary);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            color: var(--text-dark);
            font-size: 13px;
            transition: all 0.2s ease;
        }

        .search-box input::placeholder {
            color: var(--text-light);
        }

        .search-box input:focus {
            outline: none;
            background: var(--white);
            border-color: var(--primary-teal);
            box-shadow: 0 0 0 3px rgba(0, 172, 177, 0.1);
        }

        .search-icon {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-light);
            pointer-events: none;
            font-size: 14px;
        }

        .toolbar-filters {
            display: flex;
            gap: 12px;
        }

        .filter-select {
            padding: 10px 14px;
            background: var(--bg-primary);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            color: var(--text-dark);
            font-size: 13px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .filter-select:focus {
            outline: none;
            background: var(--white);
            border-color: var(--primary-teal);
            box-shadow: 0 0 0 3px rgba(0, 172, 177, 0.1);
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 12px;
            margin-left: auto;
            flex-wrap: wrap;
            justify-content: flex-end;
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
            background: linear-gradient(135deg, #00ACB1 0%, #1F6C75 100%);
            color: white;
            box-shadow: 0 4px 12px rgba(0, 172, 177, 0.2);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 172, 177, 0.3);
        }

        .btn-secondary {
            background: var(--bg-primary);
            color: var(--text-dark);
            border: 1px solid var(--border-color);
        }

        .btn-secondary:hover {
            background: var(--white);
            border-color: var(--primary-teal);
            color: var(--primary-teal);
            box-shadow: 0 2px 8px rgba(0, 172, 177, 0.1);
        }

        .btn-danger {
            background: rgba(239, 68, 68, 0.08);
            color: #dc2626;
            border: 1px solid rgba(239, 68, 68, 0.2);
        }

        .btn-danger:hover {
            background: rgba(239, 68, 68, 0.15);
            border-color: rgba(239, 68, 68, 0.4);
        }

        .btn-small {
            padding: 8px 12px;
            font-size: 12px;
            gap: 4px;
        }

        /* Table Styles */
        .table-container {
            background: var(--white);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            overflow: auto;
            margin-bottom: 30px;
            box-shadow: 0 4px 12px rgba(0, 172, 177, 0.08);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1000px;
        }

        thead {
            background: linear-gradient(135deg, rgba(0, 172, 177, 0.06) 0%, rgba(31, 108, 117, 0.03) 100%);
            border-bottom: 1px solid var(--border-color);
            position: sticky;
            top: 0;
        }

        th {
            padding: 14px 16px;
            text-align: left;
            font-size: 12px;
            font-weight: 700;
            color: var(--text-gray);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            white-space: nowrap;
        }

        th:nth-child(1) { width: 18%; }
        th:nth-child(2) { width: 15%; }
        th:nth-child(3) { width: 18%; }
        th:nth-child(4) { width: 10%; }
        th:nth-child(5) { width: 12%; }
        th:nth-child(6) { width: 9%; }
        th:nth-child(7) { width: 10%; }
        th:nth-child(8) { width: 8%; }

        th:last-child {
            text-align: center;
        }

        tbody tr {
            border-bottom: 1px solid var(--border-color);
            transition: all 0.2s ease;
        }

        tbody tr:hover {
            background: rgba(0, 172, 177, 0.03);
        }

        tbody tr:last-child {
            border-bottom: none;
        }

        td {
            padding: 14px 16px;
            font-size: 13px;
            color: var(--text-dark);
            overflow: hidden;
            text-overflow: ellipsis;
        }

        td:last-child {
            text-align: center;
        }

        .user-name-cell {
            font-weight: 600;
            color: var(--text-dark);
        }

        .user-role-badge {
            display: inline-block;
            padding: 4px 10px;
            background: rgba(0, 172, 177, 0.1);
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            color: var(--primary-teal);
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        .user-role-badge.doctor {
            background: rgba(31, 108, 117, 0.1);
            color: #1F6C75;
        }

        .user-role-badge.staff {
            background: rgba(70, 135, 142, 0.1);
            color: #47878E;
        }

        .user-role-badge.student {
            background: rgba(0, 172, 177, 0.1);
            color: #00ACB1;
        }

        .user-status {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            text-transform: capitalize;
            letter-spacing: 0.3px;
        }

        .user-status.active {
            background: rgba(0, 172, 177, 0.1);
            color: #00ACB1;
        }

        .user-status.inactive {
            background: rgba(239, 68, 68, 0.1);
            color: #dc2626;
        }

        .user-status.suspended {
            background: rgba(245, 158, 11, 0.1);
            color: #d97706;
        }

        .table-actions {
            display: flex;
            gap: 6px;
            justify-content: center;
        }

        .table-actions form {
            display: inline;
        }

        /* Modal/Form Styles */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.3);
            backdrop-filter: blur(4px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            animation: fadeIn 0.2s ease;
        }

        .modal-overlay.show {
            display: flex;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
            }
            to {
                opacity: 1;
            }
        }

        .form-container {
            background: var(--white);
            border: 1px solid var(--border-color);
            border-radius: 14px;
            padding: 32px;
            max-width: 550px;
            width: 90%;
            max-height: 88vh;
            overflow-y: auto;
            box-shadow: 0 12px 48px rgba(0, 172, 177, 0.15);
            animation: slideUp 0.3s ease;
        }

        .form-header {
            margin-bottom: 24px;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--border-color);
        }

        .form-header h2 {
            font-size: 18px;
            font-weight: 700;
            background: var(--gradient-1);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 4px;
        }

        .form-header p {
            color: var(--text-gray);
            font-size: 13px;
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
            background: var(--bg-primary);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            color: var(--text-dark);
            font-size: 13px;
            transition: all 0.2s ease;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            background: var(--white);
            border-color: var(--primary-teal);
            box-shadow: 0 0 0 3px rgba(0, 172, 177, 0.1);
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
            gap: 14px;
        }

        .form-actions {
            display: flex;
            gap: 12px;
            margin-top: 24px;
            padding-top: 16px;
            border-top: 1px solid var(--border-color);
        }

        .form-actions .btn {
            flex: 1;
        }

        .modal-close-btn {
            position: absolute;
            top: 16px;
            right: 16px;
            background: none;
            border: none;
            color: var(--text-light);
            font-size: 22px;
            cursor: pointer;
            transition: color 0.2s ease;
            padding: 0;
            width: 28px;
            height: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-close-btn:hover {
            color: var(--text-dark);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 70px 40px;
            background: var(--white);
            border: 2px dashed var(--border-color);
            border-radius: 12px;
            margin-bottom: 30px;
        }

        .empty-state-icon {
            font-size: 3rem;
            margin-bottom: 14px;
            opacity: 0.4;
        }

        .empty-state-text {
            font-size: 14px;
            color: var(--text-gray);
            margin-bottom: 22px;
        }

        .pagination {
            display: flex;
            justify-content: center;
            gap: 8px;
            margin-top: 24px;
        }

        .pagination a,
        .pagination span {
            padding: 8px 12px;
            border: 1px solid var(--border-color);
            border-radius: 6px;
            color: var(--text-gray);
            text-decoration: none;
            font-size: 12px;
            transition: all 0.2s ease;
        }

        .pagination a:hover {
            background: rgba(6, 182, 212, 0.1);
            border-color: var(--primary-teal);
            color: var(--primary-teal);
        }

        @media (max-width: 1024px) {
            .main-content {
                margin-left: 280px;
            }

            .toolbar {
                flex-direction: column;
                align-items: stretch;
                gap: 14px;
            }

            .action-buttons {
                margin-left: 0;
                justify-content: flex-start;
            }

            .search-box {
                min-width: 100%;
            }

            .table-actions {
                gap: 6px;
            }

            .btn-small {
                padding: 8px 10px;
                font-size: 12px;
            }

            table {
                min-width: 900px;
            }

            td, th {
                padding: 12px 14px;
            }

            .btn {
                padding: 9px 14px;
                font-size: 12px;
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
                flex-direction: column;
                align-items: flex-start;
                padding: 24px 20px;
            }

            .page-header h1 {
                font-size: 1.6rem;
            }

            table {
                font-size: 12px;
                min-width: 800px;
            }

            td, th {
                padding: 10px 12px;
            }

            .form-row {
                grid-template-columns: 1fr;
                gap: 12px;
            }

            .form-container {
                padding: 22px;
                max-width: 95%;
            }

            .container-dashboard {
                padding: 0 16px;
            }

            .toolbar {
                padding: 14px 16px;
                gap: 12px;
            }

            .search-box input {
                padding: 9px 12px 9px 32px;
                font-size: 12px;
            }

            .filter-select {
                padding: 8px 10px;
                font-size: 12px;
            }

            .btn {
                padding: 8px 12px;
                font-size: 12px;
            }

            .user-role-badge {
                padding: 3px 7px;
                font-size: 10px;
            }

            .alert {
                padding: 12px 16px;
                font-size: 13px;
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
                    <div class="page-header-left">
                        <h1>👥 User Management</h1>
                        <p>Manage doctor, staff, and student accounts</p>
                    </div>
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

                <!-- Toolbar -->
                <div class="toolbar">
                    <div class="search-box">
                        <span class="search-icon">🔍</span>
                        <input type="text" id="searchInput" placeholder="Search by name, email, or username...">
                    </div>

                    <div class="toolbar-filters">
                        <select id="roleFilter" class="filter-select">
                            <option value="">All Roles</option>
                            <option value="doctor">Doctors</option>
                            <option value="staff">Staff</option>
                            <option value="student">Students</option>
                        </select>

                        <select id="statusFilter" class="filter-select">
                            <option value="">All Status</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>

                    <div class="action-buttons">
                        <a href="javascript:void(0)" onclick="openCreateModal('doctor')" class="btn btn-primary">
                            ➕ Doctor
                        </a>
                        <a href="javascript:void(0)" onclick="openCreateModal('staff')" class="btn btn-primary">
                            ➕ Staff
                        </a>
                    </div>
                </div>

                <!-- Users Table -->
                <?php if (count($users) > 0): ?>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Username</th>
                                    <th>Email</th>
                                    <th>Role</th>
                                    <th>Details</th>
                                    <th>Status</th>
                                    <th>Joined</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($users as $user): ?>
                                    <tr>
                                        <td class="user-name-cell"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></td>
                                        <td><?php echo htmlspecialchars($user['username']); ?></td>
                                        <td><?php echo htmlspecialchars($user['email']); ?></td>
                                        <td>
                                            <span class="user-role-badge <?php echo strtolower($user['role_name']); ?>">
                                                <?php echo htmlspecialchars($user['role_name'] ?? 'N/A'); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($user['role_name'] === 'Doctor' && !empty($user['specialization'])): ?>
                                                <small style="color: var(--muted-text);"><?php echo htmlspecialchars($user['specialization']); ?></small>
                                            <?php elseif ($user['role_name'] === 'Staff' && !empty($user['job_title'])): ?>
                                                <small style="color: var(--muted-text);"><?php echo htmlspecialchars($user['job_title']); ?></small>
                                            <?php else: ?>
                                                <small style="color: var(--muted-text);">—</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="user-status <?php echo $user['status']; ?>">
                                                <?php echo ucfirst($user['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <small style="color: var(--muted-text);"><?php echo date('M d, Y', strtotime($user['created_at'])); ?></small>
                                        </td>
                                        <td>
                                            <div class="table-actions">
                                                <a href="javascript:void(0)" onclick="openEditModal(<?php echo $user['user_id']; ?>)" class="btn btn-secondary btn-small">
                                                    ✏️
                                                </a>
                                                <form method="POST" action="" style="display: inline;">
                                                    <input type="hidden" name="form_action" value="delete_user">
                                                    <input type="hidden" name="user_id" value="<?php echo $user['user_id']; ?>">
                                                    <button type="submit" class="btn btn-danger btn-small" onclick="return confirm('Deactivate this user?');">
                                                        🗑️
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <div class="empty-state-icon">👤</div>
                        <div class="empty-state-text">No users found</div>
                        <a href="javascript:void(0)" onclick="openCreateModal('doctor')" class="btn btn-primary">
                            Create Your First User
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script src="<?php echo ASSETS_URL; ?>/js/jquery-3.6.0.min.js"></script>
    
    <!-- CREATE/EDIT MODAL -->
    <div id="userModal" class="modal-overlay">
        <div class="form-container" style="position: relative;">
            <button type="button" class="modal-close-btn" onclick="closeModal()">✕</button>
            
            <div class="form-header">
                <h2 id="modalTitle">Create User</h2>
                <p id="modalSubtitle">Fill in the form to create a new user account</p>
            </div>

            <form id="userForm" method="POST" action="">
                <input type="hidden" id="formAction" name="form_action" value="create_user">
                <input type="hidden" id="userId" name="user_id" value="">
                <input type="hidden" id="userRole" name="user_role" value="">

                <div class="form-row">
                    <div class="form-group">
                        <label>First Name *</label>
                        <input type="text" name="first_name" required>
                    </div>
                    <div class="form-group">
                        <label>Last Name *</label>
                        <input type="text" name="last_name" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Username *</label>
                        <input type="text" name="username" id="usernameField" required>
                    </div>
                    <div class="form-group">
                        <label>Email *</label>
                        <input type="email" name="email" required>
                    </div>
                </div>

                <div class="form-group">
                    <label>Phone Number</label>
                    <input type="tel" name="phone_number">
                </div>

                <!-- Doctor-specific fields -->
                <div id="doctorFields" style="display: none;">
                    <div class="form-row">
                        <div class="form-group">
                            <label>License Number *</label>
                            <input type="text" name="license_number" id="licenseNumber">
                        </div>
                        <div class="form-group">
                            <label>Department</label>
                            <select name="department_id" id="doctorDepartment">
                                <option value="">-- Select Department --</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?php echo $dept['department_id']; ?>">
                                        <?php echo htmlspecialchars($dept['department_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Specialization</label>
                        <input type="text" name="specialization" id="doctorSpecialization">
                    </div>
                </div>

                <!-- Staff-specific fields -->
                <div id="staffFields" style="display: none;">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Job Title *</label>
                            <input type="text" name="job_title" id="jobTitle">
                        </div>
                        <div class="form-group">
                            <label>Department</label>
                            <select name="department_id" id="staffDepartment">
                                <option value="">-- Select Department --</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?php echo $dept['department_id']; ?>">
                                        <?php echo htmlspecialchars($dept['department_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Hire Date</label>
                        <input type="date" name="hire_date" id="hireDate" value="<?php echo date('Y-m-d'); ?>">
                    </div>
                </div>

                <!-- Password fields - hidden for edit -->
                <div id="passwordFields">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Password *</label>
                            <input type="password" name="password" required>
                        </div>
                        <div class="form-group">
                            <label>Confirm Password *</label>
                            <input type="password" name="confirm_password" required>
                        </div>
                    </div>
                </div>

                <!-- Status field - hidden for create -->
                <div id="statusField" style="display: none;">
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                            <option value="suspended">Suspended</option>
                        </select>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary" id="submitBtn">Create Account</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Modal functions
        function openCreateModal(userType) {
            const modal = document.getElementById('userModal');
            const form = document.getElementById('userForm');
            
            form.reset();
            document.getElementById('userId').value = '';
            document.getElementById('formAction').value = 'create_user';
            document.getElementById('userRole').value = userType === 'doctor' ? 'Doctor' : 'Staff';
            
            document.getElementById('modalTitle').textContent = userType === 'doctor' ? 'Create Doctor Account' : 'Create Staff Account';
            document.getElementById('modalSubtitle').textContent = 'Fill in the form to create a new ' + userType + ' account';
            document.getElementById('submitBtn').textContent = 'Create Account';
            
            // Show/hide role-specific fields
            document.getElementById('doctorFields').style.display = userType === 'doctor' ? 'block' : 'none';
            document.getElementById('staffFields').style.display = userType === 'staff' ? 'block' : 'none';
            document.getElementById('passwordFields').style.display = 'block';
            document.getElementById('statusField').style.display = 'none';
            
            // Update required attributes based on role
            const licenseInput = document.getElementById('licenseNumber');
            const jobTitleInput = document.getElementById('jobTitle');
            if (userType === 'doctor') {
                licenseInput.required = true;
                jobTitleInput.required = false;
            } else {
                licenseInput.required = false;
                jobTitleInput.required = true;
            }
            
            // Enable username field
            document.querySelector('input[name="username"]').disabled = false;
            document.getElementById('usernameField').style.opacity = '1';
            
            modal.classList.add('show');
        }

        function openEditModal(userId) {
            const modal = document.getElementById('userModal');
            const form = document.getElementById('userForm');
            
            // Fetch user data
            fetch('get_user_data.php?user_id=' + userId)
                .then(response => response.json())
                .then(data => {
                    form.reset();
                    
                    document.getElementById('userId').value = data.user_id;
                    document.getElementById('formAction').value = 'update_user';
                    document.getElementById('userRole').value = data.role_name;
                    
                    document.getElementById('modalTitle').textContent = 'Edit User: ' + data.first_name + ' ' + data.last_name;
                    document.getElementById('modalSubtitle').textContent = 'Update user information';
                    document.getElementById('submitBtn').textContent = 'Update User';
                    
                    document.querySelector('input[name="first_name"]').value = data.first_name;
                    document.querySelector('input[name="last_name"]').value = data.last_name;
                    document.querySelector('input[name="username"]').value = data.username;
                    document.querySelector('input[name="username"]').disabled = true;
                    document.getElementById('usernameField').style.opacity = '0.5';
                    document.querySelector('input[name="email"]').value = data.email;
                    document.querySelector('input[name="phone_number"]').value = data.phone_number || '';
                    
                    // Show/hide role-specific fields
                    if (data.role_name === 'Doctor') {
                        document.getElementById('doctorFields').style.display = 'block';
                        document.getElementById('staffFields').style.display = 'none';
                        document.getElementById('licenseNumber').value = data.license_number || '';
                        document.getElementById('doctorDepartment').value = data.doc_department || '';
                        document.getElementById('doctorSpecialization').value = data.specialization || '';
                    } else if (data.role_name === 'Staff') {
                        document.getElementById('doctorFields').style.display = 'none';
                        document.getElementById('staffFields').style.display = 'block';
                        document.getElementById('jobTitle').value = data.job_title || '';
                        document.getElementById('staffDepartment').value = data.staff_department || '';
                        document.getElementById('hireDate').value = data.hire_date || '';
                    }
                    
                    document.getElementById('passwordFields').style.display = 'none';
                    document.getElementById('statusField').style.display = 'block';
                    document.querySelector('select[name="status"]').value = data.status;
                    
                    // Remove required validation for optional fields on edit
                    document.getElementById('licenseNumber').required = false;
                    document.getElementById('jobTitle').required = false;
                    
                    modal.classList.add('show');
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error loading user data');
                });
        }

        function closeModal() {
            document.getElementById('userModal').classList.remove('show');
        }

        // Close modal when clicking outside
        document.getElementById('userModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });

        // Set active menu item
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.menu-item').forEach(item => {
                item.classList.remove('active');
            });
            const menuItems = document.querySelectorAll('a[href*="manage_users"]');
            menuItems.forEach(item => {
                item.classList.add('active');
            });
            
            // Set up filter handlers
            setupFilters();
        });

        // Filter functionality
        function setupFilters() {
            const roleFilter = document.getElementById('roleFilter');
            const statusFilter = document.getElementById('statusFilter');
            
            // Get current filter values from URL
            const urlParams = new URLSearchParams(window.location.search);
            const currentType = urlParams.get('type') || '';
            const currentStatus = urlParams.get('status') || '';
            
            // Set current filter values
            if (roleFilter) {
                roleFilter.value = currentType;
                roleFilter.addEventListener('change', function() {
                    applyFilters();
                });
            }
            
            if (statusFilter) {
                statusFilter.value = currentStatus;
                statusFilter.addEventListener('change', function() {
                    applyFilters();
                });
            }
            
            // Search filter
            const searchInput = document.getElementById('searchInput');
            if (searchInput) {
                searchInput.addEventListener('keyup', function(e) {
                    const searchTerm = e.target.value.toLowerCase();
                    const tableRows = document.querySelectorAll('tbody tr');
                    
                    tableRows.forEach(row => {
                        const text = row.textContent.toLowerCase();
                        row.style.display = text.includes(searchTerm) ? '' : 'none';
                    });
                });
            }
        }

        function applyFilters() {
            const roleFilter = document.getElementById('roleFilter');
            const statusFilter = document.getElementById('statusFilter');
            
            const type = roleFilter.value;
            const status = statusFilter.value;
            
            // Build URL with parameters
            let url = window.location.pathname + '?action=list';
            if (type) {
                url += '&type=' + encodeURIComponent(type);
            }
            if (status) {
                url += '&status=' + encodeURIComponent(status);
            }
            
            // Redirect to apply filters
            window.location.href = url;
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
    </script>
</body>
</html>

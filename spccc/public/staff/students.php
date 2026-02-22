<?php
/**
 * Staff - Student/Patient Registration
 *
 * Staff can:
 * - Register new students (creates user + student role + students_patients)
 * - Update existing student registration data
 * - Staff CANNOT edit: consultations, prescriptions, doctor's notes
 *
 * Default email for new students: {student_id}@spcc.edu.ph
 * Default password: Student@123
 */

require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_STAFF);

$page_title = 'Student Registration';
$action = $_GET['action'] ?? 'list';
$success_message = '';
$error_message = '';
$edit_student = null;

define('DEFAULT_EMAIL_DOMAIN', '@spcc.edu.ph');
define('DEFAULT_PASSWORD', 'Student@123');

// ========== REGISTER NEW STUDENT ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register_student'])) {
    $student_id = trim($_POST['student_id'] ?? '');
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $phone = trim($_POST['phone_number'] ?? '');
    $date_of_birth = $_POST['date_of_birth'] ?? '';
    $gender = $_POST['gender'] ?? '';
    $blood_group = trim($_POST['blood_group'] ?? '');
    $allergies = trim($_POST['allergies'] ?? '');
    $chronic_conditions = trim($_POST['chronic_conditions'] ?? '');
    $emergency_contact_name = trim($_POST['emergency_contact_name'] ?? '');
    $emergency_contact_phone = trim($_POST['emergency_contact_phone'] ?? '');
    $emergency_contact_relationship = trim($_POST['emergency_contact_relationship'] ?? '');

    $errors = [];
    if (empty($student_id)) $errors[] = 'Student ID is required';
    if (empty($first_name)) $errors[] = 'First name is required';
    if (empty($last_name)) $errors[] = 'Last name is required';
    if (empty($date_of_birth)) $errors[] = 'Date of birth is required';
    if (empty($gender)) $errors[] = 'Gender is required';

    // Sanitize student_id for username (alphanumeric, dash, underscore)
    $username = preg_replace('/[^a-zA-Z0-9\-_]/', '', $student_id);
    if (empty($username)) $username = $student_id;

    // Default email: student_id@spcc.edu.ph
    $email = $username . DEFAULT_EMAIL_DOMAIN;

    // Check duplicate: username or email
    if (empty($errors)) {
        try {
            $conn = getDBConnection();
            $check = $conn->prepare("SELECT user_id FROM users WHERE username = :username OR email = :email");
            $check->execute([':username' => $username, ':email' => $email]);
            if ($check->rowCount() > 0) {
                $errors[] = 'Student ID already exists. Use a different Student ID or update existing record.';
            }
        } catch (Exception $e) {
            error_log('Staff Register Student Check: ' . $e->getMessage());
            $errors[] = 'Database error. Please try again.';
        }
    }

    if (empty($errors)) {
        try {
            $conn = getDBConnection();
            $conn->beginTransaction();

            $password_hash = password_hash(DEFAULT_PASSWORD, PASSWORD_BCRYPT);

            $user_sql = "INSERT INTO users (username, email, password_hash, first_name, last_name, phone_number, status)
                         VALUES (:username, :email, :password_hash, :first_name, :last_name, :phone, 'active')";
            $stmt = $conn->prepare($user_sql);
            $stmt->execute([
                ':username' => $username,
                ':email' => $email,
                ':password_hash' => $password_hash,
                ':first_name' => $first_name,
                ':last_name' => $last_name,
                ':phone' => $phone ?: null
            ]);

            $new_user_id = $conn->lastInsertId();
            $student_role_id = $conn->query("SELECT role_id FROM roles WHERE role_name = 'Student' LIMIT 1")->fetch(PDO::FETCH_ASSOC)['role_id'];

            $conn->prepare("INSERT INTO user_roles (user_id, role_id) VALUES (:uid, :rid)")
                ->execute([':uid' => $new_user_id, ':rid' => $student_role_id]);

            $sp_sql = "INSERT INTO students_patients (user_id, date_of_birth, gender, blood_group, allergies, chronic_conditions,
                        emergency_contact_name, emergency_contact_phone, emergency_contact_relationship, registration_date, status)
                      VALUES (:user_id, :dob, :gender, :blood_group, :allergies, :chronic, :ec_name, :ec_phone, :ec_rel, CURDATE(), 'active')";
            $sp_stmt = $conn->prepare($sp_sql);
            $sp_stmt->execute([
                ':user_id' => $new_user_id,
                ':dob' => $date_of_birth,
                ':gender' => $gender,
                ':blood_group' => $blood_group ?: null,
                ':allergies' => $allergies ?: null,
                ':chronic' => $chronic_conditions ?: null,
                ':ec_name' => $emergency_contact_name ?: null,
                ':ec_phone' => $emergency_contact_phone ?: null,
                ':ec_rel' => $emergency_contact_relationship ?: null
            ]);

            $conn->commit();
            $success_message = 'Student registered successfully! Username: ' . htmlspecialchars($username) . ', Email: ' . htmlspecialchars($email) . ', Default password: ' . DEFAULT_PASSWORD;
            $action = 'list';
        } catch (Exception $e) {
            $conn->rollBack();
            error_log('Staff Register Student: ' . $e->getMessage());
            $error_message = 'Failed to register student. Please try again.';
        }
    } else {
        $error_message = implode('<br>', $errors);
    }
}

// ========== UPDATE STUDENT (Registration data only - NO consultations/prescriptions) ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_student'])) {
    $student_patient_id = (int)($_POST['student_patient_id'] ?? 0);
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $phone = trim($_POST['phone_number'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $date_of_birth = $_POST['date_of_birth'] ?? '';
    $gender = $_POST['gender'] ?? '';
    $blood_group = trim($_POST['blood_group'] ?? '');
    $allergies = trim($_POST['allergies'] ?? '');
    $chronic_conditions = trim($_POST['chronic_conditions'] ?? '');
    $emergency_contact_name = trim($_POST['emergency_contact_name'] ?? '');
    $emergency_contact_phone = trim($_POST['emergency_contact_phone'] ?? '');
    $emergency_contact_relationship = trim($_POST['emergency_contact_relationship'] ?? '');

    $errors = [];
    if ($student_patient_id <= 0) $errors[] = 'Invalid student';
    if (empty($first_name)) $errors[] = 'First name is required';
    if (empty($last_name)) $errors[] = 'Last name is required';
    if (empty($email)) $errors[] = 'Email is required';
    if (empty($date_of_birth)) $errors[] = 'Date of birth is required';
    if (empty($gender)) $errors[] = 'Gender is required';

    if (empty($errors)) {
        try {
            $conn = getDBConnection();
            $conn->beginTransaction();

            $sel = $conn->prepare("SELECT user_id FROM students_patients WHERE student_patient_id = :id");
            $sel->execute([':id' => $student_patient_id]);
            $row = $sel->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                $conn->rollBack();
                $error_message = 'Student not found';
            } else {
                $user_id = $row['user_id'];

                // Check email not taken by another user (when changing email)
                $email_check = $conn->prepare("SELECT user_id FROM users WHERE email = :email AND user_id != :uid");
                $email_check->execute([':email' => $email, ':uid' => $user_id]);
                if ($email_check->rowCount() > 0) {
                    $conn->rollBack();
                    $error_message = 'Email is already used by another account.';
                } else {
                    $conn->prepare("UPDATE users SET first_name = :fn, last_name = :ln, email = :email, phone_number = :phone WHERE user_id = :uid")
                        ->execute([':fn' => $first_name, ':ln' => $last_name, ':email' => $email, ':phone' => $phone ?: null, ':uid' => $user_id]);

                    $conn->prepare("UPDATE students_patients SET date_of_birth = :dob, gender = :gender, blood_group = :bg, allergies = :all, chronic_conditions = :cc,
                                   emergency_contact_name = :ecn, emergency_contact_phone = :ecp, emergency_contact_relationship = :ecr
                                   WHERE student_patient_id = :spid")
                        ->execute([
                            ':dob' => $date_of_birth, ':gender' => $gender, ':bg' => $blood_group ?: null, ':all' => $allergies ?: null, ':cc' => $chronic_conditions ?: null,
                            ':ecn' => $emergency_contact_name ?: null, ':ecp' => $emergency_contact_phone ?: null, ':ecr' => $emergency_contact_relationship ?: null,
                            ':spid' => $student_patient_id
                        ]);

                    $conn->commit();
                    $success_message = 'Student information updated successfully.';
                    $action = 'list';
                }
            }
        } catch (Exception $e) {
            $conn->rollBack();
            error_log('Staff Update Student: ' . $e->getMessage());
            $error_message = 'Failed to update student. Please try again.';
        }
    } else {
        $error_message = implode('<br>', $errors);
    }
}

// ========== GET STUDENTS LIST ==========
$students = [];
$search = trim($_GET['search'] ?? '');
try {
    $conn = getDBConnection();
    $sql = "SELECT sp.student_patient_id, u.user_id, u.username as student_id, u.first_name, u.last_name, u.email, u.phone_number,
                   sp.date_of_birth, sp.gender, sp.blood_group, sp.allergies, sp.status, sp.created_at
            FROM students_patients sp
            INNER JOIN users u ON sp.user_id = u.user_id
            WHERE sp.status = 'active'";
    $params = [];
    if ($search !== '') {
        $sql .= " AND (u.username LIKE :search OR u.first_name LIKE :search2 OR u.last_name LIKE :search3 OR u.email LIKE :search4)";
        $params = [':search' => "%$search%", ':search2' => "%$search%", ':search3' => "%$search%", ':search4' => "%$search%"];
    }
    $sql .= " ORDER BY sp.created_at DESC LIMIT 200";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Staff Students List: ' . $e->getMessage());
}

// ========== GET EDIT STUDENT ==========
if ($action === 'edit' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    try {
        $conn = getDBConnection();
        $stmt = $conn->prepare("SELECT sp.*, u.username as student_id, u.first_name, u.last_name, u.email, u.phone_number
                               FROM students_patients sp INNER JOIN users u ON sp.user_id = u.user_id
                               WHERE sp.student_patient_id = :id AND sp.status = 'active'");
        $stmt->execute([':id' => $id]);
        $edit_student = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$edit_student) $action = 'list';
    } catch (Exception $e) {
        error_log('Staff Get Edit Student: ' . $e->getMessage());
        $action = 'list';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
        :root { --primary-teal: #00ACB1; --text-dark: #013047; --text-gray: #47878E; --border-color: #D5E4E6; --white: #fff; --bg: #f0f5f7; }
        * { box-sizing: border-box; font-family: 'Inter', sans-serif; }
        body { background: var(--bg); color: var(--text-dark); }
        .staff-layout .main-content { margin-left: 280px; padding: 40px 24px; }
        .page-header { background: linear-gradient(135deg, rgba(0,172,177,0.08) 0%, rgba(31,108,117,0.04) 100%); border-radius: 16px; padding: 32px; margin-bottom: 32px; border: 1px solid var(--border-color); }
        .page-header h1 { font-size: 1.8rem; font-weight: 700; color: var(--text-dark); }
        .page-header p { color: var(--text-gray); font-size: 14px; margin-top: 4px; }
        .toolbar { display: flex; gap: 16px; align-items: center; margin-bottom: 24px; flex-wrap: wrap; }
        .search-box { flex: 1; min-width: 260px; }
        .search-box input { width: 100%; padding: 10px 16px; border: 1px solid var(--border-color); border-radius: 8px; }
        .btn-teal { background: var(--primary-teal); color: var(--white); border: none; padding: 10px 18px; border-radius: 8px; font-weight: 600; text-decoration: none; }
        .btn-teal:hover { background: #00999e; color: var(--white); }
        .table-card { background: var(--white); border-radius: 12px; border: 1px solid var(--border-color); overflow: hidden; }
        .form-card { background: var(--white); border-radius: 12px; border: 1px solid var(--border-color); padding: 28px; max-width: 600px; }
        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-size: 12px; font-weight: 600; margin-bottom: 6px; color: var(--text-dark); }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px 14px; border: 1px solid var(--border-color); border-radius: 8px; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .badge-teal { background: rgba(0,172,177,0.15); color: var(--primary-teal); padding: 4px 10px; border-radius: 6px; font-size: 11px; }
        .note-box { background: rgba(0,172,177,0.06); border-left: 4px solid var(--primary-teal); padding: 12px 16px; border-radius: 8px; font-size: 13px; margin-bottom: 20px; }
    </style>
</head>
<body>
<div class="dashboard-wrapper staff-layout">
    <?php require_once INCLUDES_PATH . '/staff_sidebar.php'; ?>
    <main class="main-content">
        <div class="container-fluid">
            <div class="page-header">
                <h1>📋 Student / Patient Registration</h1>
                <p>Register new students or update existing registration data. Staff cannot edit consultations or doctor's notes.</p>
            </div>

            <?php if ($success_message): ?>
                <div class="alert alert-success"><?php echo $success_message; ?></div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="alert alert-danger"><?php echo $error_message; ?></div>
            <?php endif; ?>

            <?php if ($action === 'add'): ?>
                <div class="form-card">
                    <h5 class="mb-3">Register New Student</h5>
                    <div class="note-box">Email will be set to <strong>StudentID<?php echo htmlspecialchars(DEFAULT_EMAIL_DOMAIN); ?></strong>. Default password: <strong><?php echo htmlspecialchars(DEFAULT_PASSWORD); ?></strong></div>
                    <form method="POST">
                        <input type="hidden" name="register_student" value="1">
                        <div class="form-group">
                            <label>Student ID *</label>
                            <input type="text" name="student_id" required placeholder="e.g. 2024-001234" value="<?php echo htmlspecialchars($_POST['student_id'] ?? ''); ?>">
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>First Name *</label>
                                <input type="text" name="first_name" required value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>">
                            </div>
                            <div class="form-group">
                                <label>Last Name *</label>
                                <input type="text" name="last_name" required value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Phone Number</label>
                                <input type="text" name="phone_number" placeholder="09xxxxxxxxx" value="<?php echo htmlspecialchars($_POST['phone_number'] ?? ''); ?>">
                            </div>
                            <div class="form-group">
                                <label>Date of Birth *</label>
                                <input type="date" name="date_of_birth" required value="<?php echo htmlspecialchars($_POST['date_of_birth'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Gender *</label>
                                <select name="gender" required>
                                    <option value="">Select</option>
                                    <option value="male" <?php echo ($_POST['gender'] ?? '') === 'male' ? 'selected' : ''; ?>>Male</option>
                                    <option value="female" <?php echo ($_POST['gender'] ?? '') === 'female' ? 'selected' : ''; ?>>Female</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Blood Group</label>
                                <select name="blood_group">
                                    <option value="">Select</option>
                                    <?php foreach (['A+','A-','B+','B-','AB+','AB-','O+','O-'] as $bg): ?>
                                        <option value="<?php echo $bg; ?>" <?php echo ($_POST['blood_group'] ?? '') === $bg ? 'selected' : ''; ?>><?php echo $bg; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Allergies</label>
                            <textarea name="allergies" rows="2" placeholder="e.g. Penicillin, Shellfish"><?php echo htmlspecialchars($_POST['allergies'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-group">
                            <label>Chronic Conditions</label>
                            <textarea name="chronic_conditions" rows="2" placeholder="e.g. Asthma, Hypertension"><?php echo htmlspecialchars($_POST['chronic_conditions'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-group">
                            <label>Emergency Contact Name</label>
                            <input type="text" name="emergency_contact_name" value="<?php echo htmlspecialchars($_POST['emergency_contact_name'] ?? ''); ?>">
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Emergency Contact Phone</label>
                                <input type="text" name="emergency_contact_phone" value="<?php echo htmlspecialchars($_POST['emergency_contact_phone'] ?? ''); ?>">
                            </div>
                            <div class="form-group">
                                <label>Relationship</label>
                                <input type="text" name="emergency_contact_relationship" placeholder="e.g. Mother" value="<?php echo htmlspecialchars($_POST['emergency_contact_relationship'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="d-flex gap-2 mt-3">
                            <button type="submit" class="btn btn-teal">Register Student</button>
                            <a href="?action=list" class="btn btn-secondary">Cancel</a>
                        </div>
                    </form>
                </div>

            <?php elseif ($action === 'edit' && $edit_student): ?>
                <div class="form-card">
                    <h5 class="mb-3">Update Student (Registration Data Only)</h5>
                    <div class="note-box">Staff can only update registration data. Consultations and doctor's notes cannot be edited.</div>
                    <form method="POST">
                        <input type="hidden" name="update_student" value="1">
                        <input type="hidden" name="student_patient_id" value="<?php echo (int)$edit_student['student_patient_id']; ?>">
                        <div class="form-group">
                            <label>Student ID</label>
                            <input type="text" value="<?php echo htmlspecialchars($edit_student['student_id']); ?>" disabled class="bg-light">
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>First Name *</label>
                                <input type="text" name="first_name" required value="<?php echo htmlspecialchars($edit_student['first_name']); ?>">
                            </div>
                            <div class="form-group">
                                <label>Last Name *</label>
                                <input type="text" name="last_name" required value="<?php echo htmlspecialchars($edit_student['last_name']); ?>">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Email *</label>
                                <input type="email" name="email" required value="<?php echo htmlspecialchars($edit_student['email']); ?>">
                            </div>
                            <div class="form-group">
                                <label>Phone Number</label>
                                <input type="text" name="phone_number" value="<?php echo htmlspecialchars($edit_student['phone_number'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Date of Birth *</label>
                                <input type="date" name="date_of_birth" required value="<?php echo htmlspecialchars($edit_student['date_of_birth']); ?>">
                            </div>
                            <div class="form-group">
                                <label>Gender *</label>
                                <select name="gender" required>
                                    <option value="male" <?php echo $edit_student['gender'] === 'male' ? 'selected' : ''; ?>>Male</option>
                                    <option value="female" <?php echo $edit_student['gender'] === 'female' ? 'selected' : ''; ?>>Female</option>
                                    <option value="other" <?php echo $edit_student['gender'] === 'other' ? 'selected' : ''; ?>>Other</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Blood Group</label>
                            <select name="blood_group">
                                <option value="">Select</option>
                                <?php foreach (['A+','A-','B+','B-','AB+','AB-','O+','O-'] as $bg): ?>
                                    <option value="<?php echo $bg; ?>" <?php echo ($edit_student['blood_group'] ?? '') === $bg ? 'selected' : ''; ?>><?php echo $bg; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Allergies</label>
                            <textarea name="allergies" rows="2"><?php echo htmlspecialchars($edit_student['allergies'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-group">
                            <label>Chronic Conditions</label>
                            <textarea name="chronic_conditions" rows="2"><?php echo htmlspecialchars($edit_student['chronic_conditions'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-group">
                            <label>Emergency Contact Name</label>
                            <input type="text" name="emergency_contact_name" value="<?php echo htmlspecialchars($edit_student['emergency_contact_name'] ?? ''); ?>">
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Emergency Contact Phone</label>
                                <input type="text" name="emergency_contact_phone" value="<?php echo htmlspecialchars($edit_student['emergency_contact_phone'] ?? ''); ?>">
                            </div>
                            <div class="form-group">
                                <label>Relationship</label>
                                <input type="text" name="emergency_contact_relationship" value="<?php echo htmlspecialchars($edit_student['emergency_contact_relationship'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="d-flex gap-2 mt-3">
                            <button type="submit" class="btn btn-teal">Update Student</button>
                            <a href="?action=list" class="btn btn-secondary">Cancel</a>
                        </div>
                    </form>
                </div>

            <?php else: ?>
                <div class="toolbar">
                    <form method="GET" class="d-flex gap-2 flex-wrap" style="flex:1;">
                        <input type="hidden" name="action" value="list">
                        <div class="search-box">
                            <input type="text" name="search" placeholder="Search by Student ID, name, or email..." value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                        <button type="submit" class="btn btn-teal">Search</button>
                    </form>
                    <a href="?action=add" class="btn btn-teal">+ Register New Student</a>
                </div>

                <div class="table-card">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Student ID</th>
                                    <th>Full Name</th>
                                    <th>Email</th>
                                    <th>Phone</th>
                                    <th>Blood</th>
                                    <th>Allergies</th>
                                    <th>Registered</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students as $s): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($s['student_id']); ?></td>
                                    <td><?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?></td>
                                    <td><?php echo htmlspecialchars($s['email']); ?></td>
                                    <td><?php echo htmlspecialchars($s['phone_number'] ?? '—'); ?></td>
                                    <td><span class="badge-teal"><?php echo htmlspecialchars($s['blood_group'] ?? '—'); ?></span></td>
                                    <td><?php echo htmlspecialchars(substr($s['allergies'] ?? '—', 0, 30)); ?><?php echo strlen($s['allergies'] ?? '') > 30 ? '...' : ''; ?></td>
                                    <td><?php echo date('M d, Y', strtotime($s['created_at'])); ?></td>
                                    <td>
                                        <a href="?action=edit&id=<?php echo (int)$s['student_patient_id']; ?>" class="btn btn-sm btn-teal">Edit</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($students)): ?>
                                <tr><td colspan="8" class="text-center py-4 text-muted">No students found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php
/**
 * Student Profile - Read-only personal info from database.
 * Only password can be changed by the student.
 */
require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_STUDENT);

$user_id = $_SESSION['user_id'];
$page_title = 'Profile';

$student = null;
$address = null;
$adviser_info = null;
$section_info = null;
$student_patient_id = null;

try {
    $conn = getDBConnection();
    $stmt = $conn->prepare("
        SELECT u.user_id, u.username, u.first_name, u.last_name, u.email, u.phone_number, u.profile_picture,
               sp.student_patient_id, sp.course, sp.year_level, sp.date_of_birth, sp.gender, sp.blood_group,
               sp.allergies, sp.chronic_conditions, sp.emergency_contact_name, sp.emergency_contact_phone,
               sp.emergency_contact_relationship, sp.insurance_provider, sp.insurance_policy_number,
               sp.registration_date, sp.status
        FROM users u
        INNER JOIN students_patients sp ON sp.user_id = u.user_id AND sp.status = 'active'
        WHERE u.user_id = :uid
    ");
    $stmt->execute([':uid' => $user_id]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($student) {
        $student_patient_id = $student['student_patient_id'];

        // Address
        $stmt = $conn->prepare("SELECT street_address, city, state_province, postal_code, country FROM addresses WHERE student_patient_id = :spid AND is_primary = 1 LIMIT 1");
        $stmt->execute([':spid' => $student_patient_id]);
        $address = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$address) {
            $stmt = $conn->prepare("SELECT street_address, city, state_province, postal_code, country FROM addresses WHERE student_patient_id = :spid LIMIT 1");
            $stmt->execute([':spid' => $student_patient_id]);
            $address = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        // Adviser & section
        try {
            $stmt = $conn->prepare("
                SELECT a.first_name as adviser_first_name, a.last_name as adviser_last_name,
                       a.email as adviser_email, a.phone_number as adviser_phone,
                       s.section_name, s.section_code
                FROM student_sections ss
                INNER JOIN sections s ON ss.section_id = s.section_id
                LEFT JOIN advisers a ON COALESCE(ss.adviser_id, s.adviser_id) = a.adviser_id
                WHERE ss.student_patient_id = :spid AND ss.status = 'active' AND s.status = 'active'
                ORDER BY ss.academic_year DESC, ss.created_at DESC
                LIMIT 1
            ");
            $stmt->execute([':spid' => $student_patient_id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $adviser_info = [
                    'name' => trim(($row['adviser_first_name'] ?? '') . ' ' . ($row['adviser_last_name'] ?? '')),
                    'email' => $row['adviser_email'] ?? null,
                    'phone' => $row['adviser_phone'] ?? null
                ];
                $section_info = [
                    'name' => $row['section_name'] ?? null,
                    'code' => $row['section_code'] ?? null
                ];
            }
        } catch (Exception $e) {
            // student_sections may not exist
        }
    }
} catch (Exception $e) {
    error_log('Student profile load: ' . $e->getMessage());
}

$display_name = $student ? trim($student['first_name'] . ' ' . $student['last_name']) : ($_SESSION['user_name'] ?? 'Student');
$initials = $student ? strtoupper(substr($student['first_name'], 0, 1) . substr($student['last_name'], 0, 1)) : 'MD';
$user_email = $student['email'] ?? ($_SESSION['email'] ?? '');
$profile_picture_url = null;
if ($student && !empty($student['profile_picture'])) {
    $profile_picture_url = (strpos($student['profile_picture'], 'http') === 0 || strpos($student['profile_picture'], '//') === 0)
        ? $student['profile_picture']
        : (WEB_ROOT . '/public/uploads/profiles/' . $student['profile_picture']);
}

function formatYearLevel($year_level) {
    if (!$year_level) return 'N/A';
    $year_level = (int)$year_level;
    $ordinals = ['', '1st', '2nd', '3rd', '4th', '5th'];
    return ($ordinals[$year_level] ?? $year_level) . ' Year College';
}

function formatGender($g) {
    if (!$g) return 'N/A';
    return ucfirst(str_replace('_', ' ', $g));
}

function formatDate($d) {
    return $d ? date('F d, Y', strtotime($d)) : 'N/A';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Public+Sans:wght@300;400;500;600;700&display=swap');

        :root {
            --sidebar-bg: #1e3a8a;
            --sidebar-hover: #2b4cad;
            --main-bg: #f4f7fe;
            --text-main: #2b3674;
            --text-muted: #a3aed0;
        }

        body { font-family: 'Public Sans', sans-serif; background-color: var(--main-bg); color: var(--text-main); margin: 0; }

        .top-nav {
            background: white;
            padding: 15px 30px;
            display: flex;
            justify-content: flex-end;
            align-items: center;
            box-shadow: 0 2px 5px rgba(0,0,0,0.02);
        }
        .content-area { padding: 30px; }

        .breadcrumb-nav { margin-bottom: 16px; font-size: 14px; }
        .breadcrumb-nav a { color: var(--text-muted); text-decoration: none; }
        .breadcrumb-nav span { color: var(--text-main); font-weight: 500; }

        .page-header-section { margin-bottom: 24px; }
        .page-title { font-size: 28px; font-weight: 700; color: var(--text-main); margin: 0; }

        .ui-card {
            background: white;
            border-radius: 20px;
            padding: 25px;
            border: none;
            box-shadow: 0px 4px 20px rgba(0, 0, 0, 0.05);
            margin-bottom: 24px;
        }

        .card-title {
            font-weight: 700;
            font-size: 1.2rem;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 12px;
            border-bottom: 1px solid #e9ecef;
        }

        .info-label { color: #8b95b7; font-size: 0.85rem; margin-bottom: 2px; font-weight: 600; }
        .info-value { font-weight: 500; color: #1b2559; margin-bottom: 16px; }
        .info-value:last-child { margin-bottom: 0; }

        .profile-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            overflow: hidden;
            background: #e9ecef;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            font-weight: 600;
            color: #64748b;
        }
        .profile-avatar img { width: 100%; height: 100%; object-fit: cover; }

        .profile-header-row {
            display: flex;
            align-items: center;
            gap: 24px;
            margin-bottom: 24px;
        }

        .readonly-note {
            font-size: 12px;
            color: var(--text-muted);
            margin-top: 8px;
        }

        .btn-password {
            background: var(--sidebar-bg);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 14px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }
        .btn-password:hover { background: var(--sidebar-hover); color: white; }

        .card-deco {
            position: absolute;
            right: 10px;
            bottom: 10px;
            opacity: 0.5;
            width: 50px;
        }
    </style>
</head>
<body class="student-layout">
<?php require_once __DIR__ . '/../../private/includes/student_sidebar.php'; ?>
<div class="student-main">
    <header class="top-nav">
        <div class="d-flex align-items-center gap-4" style="margin-left: auto;">
            <span id="profile-time" class="fw-bold" style="font-size: 14px; color: var(--text-main);"></span>
            <i data-lucide="maximize" size="18"></i>
            <i data-lucide="search" size="18"></i>
        </div>
    </header>

    <main class="content-area">
        <nav class="breadcrumb-nav">
            <a href="<?php echo WEB_ROOT; ?>/public/student/dashboard.php">Dashboard</a>
            <span style="margin: 0 4px;">></span>
            <span>Profile</span>
        </nav>

        <div class="page-header-section">
            <h1 class="page-title">Profile</h1>
        </div>

        <?php if (!$student): ?>
        <div class="ui-card">
            <p class="text-muted mb-0">Could not load profile. Please contact clinic staff.</p>
        </div>
        <?php else: ?>

        <!-- Section 1: Profile Picture & Basic Info -->
        <div class="ui-card" style="position: relative;">
            <div class="card-title"><i data-lucide="user" class="text-primary"></i> Basic Information</div>
            <div class="profile-header-row">
                <div class="profile-avatar">
                    <?php if ($profile_picture_url): ?>
                    <img src="<?php echo htmlspecialchars($profile_picture_url); ?>" alt="Profile">
                    <?php else: ?>
                    <?php echo htmlspecialchars($initials); ?>
                    <?php endif; ?>
                </div>
                <div class="flex-grow-1">
                    <div class="info-label">Full Name</div>
                    <div class="info-value" style="font-size: 1.25rem;"><?php echo htmlspecialchars($display_name); ?></div>
                    <div class="info-label">Student ID</div>
                    <div class="info-value"><?php echo htmlspecialchars($student['username'] ?? 'N/A'); ?></div>
                    <div class="info-label">Email</div>
                    <div class="info-value"><?php echo htmlspecialchars($student['email'] ?? 'N/A'); ?></div>
                </div>
            </div>
            <p class="readonly-note">Personal information is managed by the clinic. Contact staff for updates.</p>
        </div>

        <div class="row g-4">
            <!-- Section 2: Personal Details -->
            <div class="col-md-6">
                <div class="ui-card" style="position: relative;">
                    <div class="card-title"><i data-lucide="id-card" class="text-primary"></i> Personal Details</div>
                    <div class="info-label">Date of Birth</div>
                    <div class="info-value"><?php echo formatDate($student['date_of_birth'] ?? null); ?></div>
                    <div class="info-label">Gender</div>
                    <div class="info-value"><?php echo formatGender($student['gender'] ?? null); ?></div>
                    <div class="info-label">Course</div>
                    <div class="info-value"><?php echo htmlspecialchars($student['course'] ?? 'N/A'); ?></div>
                    <div class="info-label">Year Level</div>
                    <div class="info-value"><?php echo formatYearLevel($student['year_level'] ?? null); ?></div>
                    <?php if ($section_info && !empty($section_info['name'])): ?>
                    <div class="info-label">Section</div>
                    <div class="info-value"><?php echo htmlspecialchars($section_info['name']); ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Section 3: Contact & Address -->
            <div class="col-md-6">
                <div class="ui-card" style="position: relative;">
                    <div class="card-title"><i data-lucide="map-pin" class="text-primary"></i> Contact & Address</div>
                    <div class="info-label">Phone</div>
                    <div class="info-value"><?php echo htmlspecialchars($student['phone_number'] ?? 'N/A'); ?></div>
                    <?php if ($address && (trim($address['street_address'] ?? '') !== '' || trim($address['city'] ?? '') !== '')): ?>
                    <div class="info-label">Address</div>
                    <div class="info-value">
                        <?php
                        $addr_parts = array_filter([
                            $address['street_address'] ?? '',
                            $address['city'] ?? '',
                            $address['state_province'] ?? '',
                            $address['postal_code'] ?? '',
                            $address['country'] ?? ''
                        ]);
                        echo htmlspecialchars(implode(', ', $addr_parts)) ?: 'N/A';
                        ?>
                    </div>
                    <?php else: ?>
                    <div class="info-label">Address</div>
                    <div class="info-value">N/A</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Section 4: Emergency Contact -->
        <div class="ui-card">
            <div class="card-title"><i data-lucide="phone-call" class="text-primary"></i> Emergency Contact</div>
            <div class="row">
                <div class="col-md-4">
                    <div class="info-label">Name</div>
                    <div class="info-value"><?php echo htmlspecialchars($student['emergency_contact_name'] ?? 'N/A'); ?></div>
                </div>
                <div class="col-md-4">
                    <div class="info-label">Phone</div>
                    <div class="info-value"><?php echo htmlspecialchars($student['emergency_contact_phone'] ?? 'N/A'); ?></div>
                </div>
                <div class="col-md-4">
                    <div class="info-label">Relationship</div>
                    <div class="info-value"><?php echo htmlspecialchars($student['emergency_contact_relationship'] ?? 'N/A'); ?></div>
                </div>
            </div>
        </div>

        <!-- Section 5: Password (only editable) -->
        <div class="ui-card">
            <div class="card-title"><i data-lucide="lock" class="text-primary"></i> Password</div>
            <p class="text-muted mb-3">Change your login password. This is the only information you can update.</p>
            <a href="<?php echo WEB_ROOT; ?>/public/change_password.php" class="btn-password">
                <i data-lucide="key" size="18"></i>
                Change Password
            </a>
        </div>

        <?php endif; ?>
    </main>
</div>

<script>
    lucide.createIcons();

    function updateTime() {
        var el = document.getElementById('profile-time');
        if (!el) return;
        var now = new Date();
        var h = now.getHours();
        var m = now.getMinutes();
        var s = now.getSeconds();
        var ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12 || 12;
        el.textContent = (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s + ' ' + ampm;
    }
    updateTime();
    setInterval(updateTime, 1000);
</script>
</body>
</html>

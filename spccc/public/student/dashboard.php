<?php
/**
 * Student Dashboard - UI Refreshed to match BCP Design
 */
require_once(__DIR__ . '/../../private/config/constants.php');
require_once(__DIR__ . '/../../private/config/database.php');
require_once(__DIR__ . '/../../private/includes/auth_check.php');

checkAuth(ROLE_STUDENT);

$user_id = $_SESSION['user_id'];
$page_title = 'Student Dashboard';

// Data fetching logic remains identical to your original code
$student = null;
$announcements = [];
$my_appointments = [];
$notifications = [];
$student_patient_id = null;

$conn = null;
try {
    $conn = getDBConnection();
    $stmt = $conn->prepare("
        SELECT u.user_id, u.username, u.first_name, u.last_name, u.email, u.phone_number, u.profile_picture,
               sp.student_patient_id, sp.course, sp.year_level, sp.registration_date, sp.status
        FROM users u
        INNER JOIN students_patients sp ON sp.user_id = u.user_id AND sp.status = 'active'
        WHERE u.user_id = :uid
    ");
    $stmt->execute([':uid' => $user_id]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($student) {
        $student_patient_id = $student['student_patient_id'];
    }
} catch (Exception $e) {
    error_log('Student Dashboard: ' . $e->getMessage());
}

// Fetch adviser and section information
$adviser_info = null;
$section_info = null;
if ($student_patient_id) {
    try {
        $stmt = $conn->prepare("
            SELECT 
                a.adviser_id,
                a.first_name as adviser_first_name,
                a.last_name as adviser_last_name,
                a.email as adviser_email,
                a.phone_number as adviser_phone,
                s.section_id,
                s.section_name,
                s.section_code,
                ss.academic_year,
                ss.semester
            FROM student_sections ss
            INNER JOIN sections s ON ss.section_id = s.section_id
            LEFT JOIN advisers a ON COALESCE(ss.adviser_id, s.adviser_id) = a.adviser_id
            WHERE ss.student_patient_id = :spid 
              AND ss.status = 'active'
              AND s.status = 'active'
            ORDER BY ss.academic_year DESC, ss.created_at DESC
            LIMIT 1
        ");
        $stmt->execute([':spid' => $student_patient_id]);
        $adviser_section = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($adviser_section) {
            $adviser_info = [
                'name' => trim(($adviser_section['adviser_first_name'] ?? '') . ' ' . ($adviser_section['adviser_last_name'] ?? '')),
                'email' => $adviser_section['adviser_email'] ?? null,
                'phone' => $adviser_section['adviser_phone'] ?? null
            ];
            $section_info = [
                'name' => $adviser_section['section_name'] ?? null,
                'code' => $adviser_section['section_code'] ?? null
            ];
        }
    } catch (Exception $e) {
        error_log('Student Dashboard Adviser Fetch: ' . $e->getMessage());
    }
}

// Announcements fetch
try {
    $stmt = $conn->prepare("SELECT announcement_id, title, image_path, media_type, created_at FROM announcements WHERE is_active = 1 ORDER BY display_order ASC, created_at DESC");
    $stmt->execute();
    $announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

$display_name = ($student && isset($student['first_name'])) ? trim($student['first_name'] . ' ' . $student['last_name']) : ($_SESSION['user_name'] ?? 'Student');
$initials = ($student) ? strtoupper(substr($student['first_name'], 0, 1) . substr($student['last_name'], 0, 1)) : 'MD';
$user_email = ($student && isset($student['email'])) ? $student['email'] : ($_SESSION['email'] ?? 'student@bcp.edu.ph');

// Get profile picture URL
$profile_picture_url = null;
if ($student && !empty($student['profile_picture'])) {
    $profile_picture_url = (strpos($student['profile_picture'], 'http') === 0 || strpos($student['profile_picture'], '//') === 0)
        ? $student['profile_picture']
        : (WEB_ROOT . '/public/uploads/profiles/' . $student['profile_picture']);
}

// Format year level
function formatYearLevel($year_level) {
    if (!$year_level) return 'N/A';
    $year_level = (int)$year_level;
    $ordinals = ['', '1st', '2nd', '3rd', '4th', '5th'];
    return ($ordinals[$year_level] ?? $year_level) . ' Year College';
}

// Format announcement media URL (files are under public/uploads/announcements/)
function formatAnnouncementImageUrl($image_path) {
    if (empty($image_path)) return '';
    if (strpos($image_path, 'http') === 0 || strpos($image_path, '//') === 0) {
        return $image_path;
    }
    $path = ltrim($image_path, '/');
    return WEB_ROOT . '/public/' . $path;
}

function getVideoMimeType($path) {
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $map = ['webm' => 'video/webm', 'ogg' => 'video/ogg', 'ogv' => 'video/ogg'];
    return $map[$ext] ?? 'video/mp4';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Public+Sans:wght@300;400;500;600;700&display=swap');

        :root {
            --sidebar-bg: #1e3a8a; /* Deep Blue */
            --sidebar-hover: #2b4cad;
            --main-bg: #f4f7fe;
            --text-main: #2b3674;
            --text-muted: #a3aed0;
        }

        body {
            font-family: 'Public Sans', sans-serif;
            background-color: var(--main-bg);
            color: var(--text-main);
            margin: 0;
        }

        /* Sidebar styles and layout in private/includes/student_sidebar.php */
        .top-nav {
            background: white;
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 5px rgba(0,0,0,0.02);
        }

        .content-area { padding: 30px; }

        /* CARDS */
        .ui-card {
            background: white;
            border-radius: 20px;
            padding: 25px;
            border: none;
            box-shadow: 0px 4px 20px rgba(0, 0, 0, 0.05);
            height: 100%;
            position: relative;
            overflow: hidden;
        }

        .card-title {
            font-weight: 700;
            font-size: 1.2rem;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .info-label { color: #8b95b7; font-size: 0.9rem; margin-bottom: 2px; font-weight: 600; }
        .info-value { font-weight: 500; color: #1b2559; margin-bottom: 15px; }

        .announcement-img {
            width: 100%;
            border-radius: 15px;
            margin-top: 15px;
        }

        /* Image Decorations in cards */
        .card-deco {
            position: absolute;
            right: 10px;
            bottom: 10px;
            opacity: 0.5;
            width: 60px;
        }
    </style>
</head>
<body class="student-layout">
<?php require_once __DIR__ . '/../../private/includes/student_sidebar.php'; ?>
<div class="student-main">
    <header class="top-nav">
        <div class="d-flex align-items-center gap-4" style="margin-left: auto;">
            <span id="dashboard-time" class="fw-bold" style="font-size: 14px; color: var(--text-main);"></span>
            <i data-lucide="maximize" size="18"></i>
            <i data-lucide="search" size="18"></i>
        </div>
    </header>

    <main class="content-area">
        <p class="mb-1" style="font-size: 14px; color: #a3aed0; font-weight: 500;">Dashboard</p>
        <h2 class="fw-bold mb-4" style="color: #1b2559;">Announcements</h2>

        <div class="row g-4">
            <div class="col-md-7">
                <div class="ui-card">
                    <div class="card-title"><i data-lucide="user" class="text-primary"></i> <?php echo htmlspecialchars($display_name); ?></div>
                    <div class="row">
                        <div class="col-6">
                            <div class="info-label">Course:</div>
                            <div class="info-value"><?php echo htmlspecialchars($student['course'] ?? 'N/A'); ?></div>
                            <div class="info-label">Email:</div>
                            <div class="info-value"><?php echo htmlspecialchars($user_email); ?></div>
                        </div>
                        <div class="col-6">
                            <div class="info-label">Student ID:</div>
                            <div class="info-value"><?php echo htmlspecialchars($student['username'] ?? ($student_patient_id ?? 'N/A')); ?></div>
                            <div class="info-label">Year Level:</div>
                            <div class="info-value"><?php echo formatYearLevel($student['year_level'] ?? null); ?></div>
                        </div>
                    </div>
                    <img src="https://cdn-icons-png.flaticon.com/512/3135/3135715.png" class="card-deco" alt="deco">
                </div>
            </div>

            <div class="col-md-5">
                <div class="ui-card">
                    <div class="card-title"><i data-lucide="users" class="text-primary"></i> ADVISER</div>
                    <?php if ($adviser_info && !empty($adviser_info['name'])): ?>
                        <div class="info-label">Name:</div>
                        <div class="info-value"><?php echo htmlspecialchars($adviser_info['name']); ?></div>
                        <?php if ($section_info && !empty($section_info['name'])): ?>
                            <div class="info-label">My Section:</div>
                            <div class="info-value"><?php echo htmlspecialchars($section_info['name']); ?></div>
                        <?php else: ?>
                            <div class="info-label">My Section:</div>
                            <div class="info-value">N/A</div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="info-label">Name:</div>
                        <div class="info-value">Not Assigned</div>
                        <div class="info-label">My Section:</div>
                        <div class="info-value">N/A</div>
                    <?php endif; ?>
                    <img src="https://cdn-icons-png.flaticon.com/512/1041/1041916.png" class="card-deco" alt="deco">
                </div>
            </div>

            <div class="col-12">
                <div class="ui-card">
                    <div class="card-title"><i data-lucide="megaphone" class="text-primary"></i> Announcements</div>
                    <hr class="text-muted opacity-25">
                    
                    <?php if (empty($announcements)): ?>
                        <div class="text-center py-5">
                            <img src="https://illustrations.popsy.co/amber/no-messages.svg" style="width: 200px;" alt="empty">
                            <p class="text-muted mt-3">No active announcements right now.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($announcements as $ann):
                            $media_url = formatAnnouncementImageUrl($ann['image_path']);
                            $is_video = ($ann['media_type'] ?? 'image') === 'video';
                        ?>
                            <div class="mb-5">
                                <?php if ($is_video): ?>
                                <video class="announcement-img" controls style="width:100%;max-height:400px;">
                                    <source src="<?php echo htmlspecialchars($media_url); ?>" type="<?php echo htmlspecialchars(getVideoMimeType($ann['image_path'])); ?>">
                                    Your browser does not support the video tag.
                                </video>
                                <?php else: ?>
                                <img src="<?php echo htmlspecialchars($media_url); ?>" class="announcement-img" alt="<?php echo htmlspecialchars($ann['title']); ?>">
                                <?php endif; ?>
                                <h5 class="mt-3 fw-bold"><?php echo htmlspecialchars($ann['title']); ?></h5>
                                <small class="text-muted"><?php echo date('F d, Y', strtotime($ann['created_at'])); ?></small>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</div><!-- .student-main -->

<script>
    // Initialize Lucide icons
    lucide.createIcons();

    // Live clock based on user's machine time (updates every second)
    function updateDashboardTime() {
        var el = document.getElementById('dashboard-time');
        if (!el) return;
        var now = new Date();
        var h = now.getHours();
        var m = now.getMinutes();
        var s = now.getSeconds();
        var ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12 || 12;
        el.textContent = (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s + ' ' + ampm;
    }
    updateDashboardTime();
    setInterval(updateDashboardTime, 1000);
</script>
</body>
</html>
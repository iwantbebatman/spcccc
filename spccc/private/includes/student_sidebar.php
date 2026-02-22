<?php
/**
 * Student Sidebar - BCP-style design (same as dashboard), collapsible like doctor sidebar.
 * Expects: ROLE_STUDENT checked, $user_id in session.
 * Optional from parent: $display_name, $initials, $user_email, $profile_picture_url (otherwise fetched here).
 */
$student_sidebar_menu = [
    [ 'label' => 'Dashboard',              'icon' => 'layout-dashboard', 'url' => '/public/student/dashboard.php' ],
    [ 'label' => 'My Appointments',         'icon' => 'clipboard-list',    'url' => '/public/student/appointments.php' ],
    [ 'label' => 'Prescriptions',          'icon' => 'pill',              'url' => '/public/student/prescriptions.php' ],
    [ 'label' => 'Consultation History',    'icon' => 'stethoscope',       'url' => '/public/student/consultation_history.php' ],
    [ 'label' => 'Profile',                 'icon' => 'user',              'url' => '/public/student/profile.php' ],
    [ 'label' => 'Logout',                  'icon' => 'log-out',           'url' => '/public/logout.php', 'class' => 'logout-item' ],
];
$student_sidebar_current = basename($_SERVER['SCRIPT_NAME']);

// Ensure display variables for sidebar (use from parent or fetch)
if (!isset($display_name) || !isset($user_email) || !isset($initials)) {
    $display_name = $_SESSION['user_name'] ?? 'Student';
    $user_email  = $_SESSION['email'] ?? 'student@bcp.edu.ph';
    $initials    = 'MD';
    $profile_picture_url = null;
    if (!empty($user_id) && function_exists('getDBConnection')) {
        try {
            $c = isset($conn) ? $conn : getDBConnection();
            $st = $c->prepare("SELECT u.first_name, u.last_name, u.email, u.profile_picture FROM users u INNER JOIN students_patients sp ON sp.user_id = u.user_id AND sp.status = 'active' WHERE u.user_id = :uid");
            $st->execute([':uid' => $user_id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $display_name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
                $user_email  = $row['email'] ?? $user_email;
                $initials    = strtoupper(substr($row['first_name'] ?? 'S', 0, 1) . substr($row['last_name'] ?? 'D', 0, 1));
                if (!empty($row['profile_picture'])) {
                    $profile_picture_url = (strpos($row['profile_picture'], 'http') === 0 || strpos($row['profile_picture'], '//') === 0)
                        ? $row['profile_picture']
                        : (WEB_ROOT . '/public/uploads/profiles/' . $row['profile_picture']);
                }
            }
        } catch (Exception $e) {
            error_log('Student Sidebar: ' . $e->getMessage());
        }
    }
}
if (!isset($profile_picture_url)) {
    $profile_picture_url = null;
}
?>
<style>
    @import url('https://fonts.googleapis.com/css2?family=Public+Sans:wght@300;400;500;600;700&display=swap');
    :root {
        --student-sidebar-bg: #1e3a8a;
        --student-sidebar-hover: #2b4cad;
    }
    .student-layout .student-sidebar {
        position: fixed;
        left: 0;
        top: 0;
        height: 100vh;
        width: 280px;
        background: var(--student-sidebar-bg);
        color: #fff;
        padding: 20px 0;
        display: flex;
        flex-direction: column;
        transition: transform 0.3s ease, visibility 0.3s ease;
        z-index: 100;
        overflow-y: auto;
    }
    .student-layout.sidebar-collapsed .student-sidebar {
        transform: translateX(-100%);
        visibility: hidden;
    }
    .student-layout .student-main {
        margin-left: 280px;
        transition: margin-left 0.3s ease;
    }
    .student-layout.sidebar-collapsed .student-main {
        margin-left: 0;
    }
    .student-layout .sidebar-toggle {
        position: fixed;
        top: 20px;
        left: 296px;
        width: auto;
        height: auto;
        min-width: 24px;
        min-height: 24px;
        border: none;
        background: transparent;
        box-shadow: none;
        cursor: pointer;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 5px;
        z-index: 102;
        transition: left 0.3s ease, opacity 0.2s;
        padding: 4px;
    }
    .student-layout .sidebar-toggle:hover {
        opacity: 0.75;
    }
    .student-layout .sidebar-toggle .hamburger-line {
        width: 18px;
        height: 2px;
        background: #1a1a1a;
        border-radius: 0;
        display: block;
    }
    .student-layout.sidebar-collapsed .sidebar-toggle {
        left: 20px;
    }
    .student-layout .profile-box {
        text-align: center;
        padding: 20px;
        margin-bottom: 20px;
    }
    .student-layout .avatar-circle {
        width: 80px;
        height: 80px;
        background: #334e9b;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 28px;
        font-weight: bold;
        margin: 0 auto 15px;
        border: 2px solid rgba(255,255,255,0.2);
        background-size: cover;
        background-position: center;
        background-repeat: no-repeat;
    }
    .student-layout .sidebar-label {
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: 1px;
        padding: 20px 25px 10px;
        color: #718ebf;
        font-weight: 700;
    }
    .student-layout .nav-link {
        color: rgba(255,255,255,0.7);
        padding: 12px 25px;
        display: flex;
        align-items: center;
        gap: 12px;
        text-decoration: none;
        transition: 0.3s;
        font-size: 0.95rem;
    }
    .student-layout .nav-link:hover,
    .student-layout .nav-link.active {
        background: var(--student-sidebar-hover);
        color: white;
    }
    .student-layout .nav-link.logout-item {
        color: rgba(255,200,200,0.9);
    }
    .student-layout .nav-link.logout-item:hover {
        background: rgba(180,60,60,0.4);
        color: #fff;
    }
    .student-layout .nav-link svg {
        width: 20px;
        height: 20px;
        flex-shrink: 0;
    }
    @media (max-width: 768px) {
        .student-layout .student-sidebar {
            transform: translateX(-100%);
        }
        .student-layout .student-sidebar.mobile-open {
            transform: translateX(0);
            visibility: visible;
        }
        .student-layout .student-main {
            margin-left: 0 !important;
        }
        .student-layout .sidebar-toggle {
            left: 20px !important;
        }
    }
</style>

<button type="button" class="sidebar-toggle student-sidebar-toggle" id="student-sidebar-toggle-btn" aria-label="Toggle menu">
    <span class="hamburger-line"></span>
    <span class="hamburger-line"></span>
    <span class="hamburger-line"></span>
</button>
<aside class="student-sidebar" id="student-sidebar">
    <div class="profile-box">
        <div class="avatar-circle" <?php if (!empty($profile_picture_url)): ?>style="background-image: url('<?php echo htmlspecialchars($profile_picture_url); ?>');"<?php endif; ?>>
            <?php if (empty($profile_picture_url)): ?><?php echo $initials; ?><?php endif; ?>
        </div>
        <h6 class="mb-0"><?php echo htmlspecialchars($display_name); ?></h6>
        <small class="text-white-50"><?php echo htmlspecialchars($user_email); ?></small>
    </div>
    <div class="sidebar-label">Student Dashboard</div>
    <?php foreach ($student_sidebar_menu as $item): ?>
        <?php
        $pageName = basename(parse_url($item['url'], PHP_URL_PATH));
        $isActive = ($student_sidebar_current === $pageName) ? 'active' : '';
        $cls = isset($item['class']) ? $item['class'] : '';
        ?>
        <a href="<?php echo htmlspecialchars(WEB_ROOT . $item['url']); ?>" class="nav-link <?php echo $isActive . ' ' . $cls; ?>">
            <i data-lucide="<?php echo htmlspecialchars($item['icon']); ?>"></i>
            <span><?php echo htmlspecialchars($item['label']); ?></span>
        </a>
    <?php endforeach; ?>
</aside>
<script>
(function() {
    var layout = document.querySelector('.student-layout');
    var sidebar = document.getElementById('student-sidebar');
    if (!layout) return;
    var key = 'student-sidebar-collapsed';
    if (localStorage.getItem(key) === '1') layout.classList.add('sidebar-collapsed');
    function handleToggle() {
        if (window.innerWidth <= 768 && sidebar) {
            sidebar.classList.toggle('mobile-open');
        } else {
            layout.classList.toggle('sidebar-collapsed');
            localStorage.setItem(key, layout.classList.contains('sidebar-collapsed') ? '1' : '0');
        }
    }
    document.querySelectorAll('.student-sidebar-toggle').forEach(function(el) { el.addEventListener('click', handleToggle); });
})();
</script>

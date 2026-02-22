<?php
/**
 * Staff Sidebar - Matches doctor dashboard style for UI consistency
 * Collapsible sidebar; staff is the link between students and doctors.
 */

$menuItems = [
    [ 'label' => 'Dashboard',           'icon' => '🎛️',  'url' => '/public/staff/dashboard.php' ],
    [ 'label' => 'Students',            'icon' => '👥',  'url' => '/public/staff/students.php' ],
    [ 'label' => 'Appointments',        'icon' => '📅',  'url' => '/public/staff/appointments.php' ],
    [ 'label' => 'Consultation Support','icon' => '🩺',  'url' => '/public/staff/consultation_support.php' ],
    [ 'label' => 'Profile',             'icon' => '👤',  'url' => '/public/staff/profile.php' ],
    [ 'label' => 'Logout',              'icon' => '🚪',  'url' => '/public/logout.php', 'class' => 'logout-item' ],
];

$currentPage = basename($_SERVER['SCRIPT_NAME']);

$staff_info = null;
try {
    if (isset($conn) && !empty($_SESSION['user_id'])) {
        $staff_id = (int) $_SESSION['user_id'];
        $query = "SELECT u.user_id, u.first_name, u.last_name, s.job_title
                  FROM users u
                  LEFT JOIN staff s ON u.user_id = s.user_id
                  WHERE u.user_id = :user_id";
        $stmt = $conn->prepare($query);
        $stmt->bindParam(':user_id', $staff_id, PDO::PARAM_INT);
        $stmt->execute();
        $staff_info = $stmt->fetch(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log('Staff Sidebar Info Error: ' . $e->getMessage());
}

if (!$staff_info) {
    if (isset($_SESSION['user_name'])) {
        $name_parts = explode(' ', $_SESSION['user_name'], 2);
        $staff_info = [
            'first_name' => $name_parts[0] ?? 'Staff',
            'last_name' => $name_parts[1] ?? '',
            'job_title' => 'Clinic Staff'
        ];
    } else {
        $staff_info = [
            'first_name' => 'Staff',
            'last_name' => '',
            'job_title' => 'Clinic Staff'
        ];
    }
}
?>
<style>
    .staff-layout .sidebar {
        position: fixed;
        left: 0;
        top: 0;
        height: 100vh;
        width: 280px;
        background: linear-gradient(180deg, #ffffff 0%, #e8f4f5 100%);
        border-right: 1px solid #D5E4E6;
        padding: 12px 0;
        display: flex;
        flex-direction: column;
        transition: transform 0.3s ease, visibility 0.3s ease;
        z-index: 100;
        overflow-y: auto;
        box-shadow: 2px 0 12px rgba(0, 172, 177, 0.08);
    }
    .staff-layout.sidebar-collapsed .sidebar {
        transform: translateX(-100%);
        visibility: hidden;
    }
    .staff-layout .main-content {
        margin-left: 280px;
        transition: margin-left 0.3s ease;
    }
    .staff-layout.sidebar-collapsed .main-content {
        margin-left: 0;
    }
    .staff-layout .sidebar-toggle {
        position: fixed;
        top: 16px;
        left: 296px;
        width: 44px;
        height: 44px;
        border: 1px solid #D5E4E6;
        border-radius: 8px;
        background: #fff;
        box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        cursor: pointer;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 5px;
        z-index: 102;
        transition: left 0.3s ease, background 0.2s, box-shadow 0.2s;
    }
    .staff-layout .sidebar-toggle:hover {
        background: #f0f9f9;
        box-shadow: 0 4px 12px rgba(0, 172, 177, 0.15);
    }
    .staff-layout .sidebar-toggle .hamburger-line {
        width: 20px;
        height: 2px;
        background: #00ACB1;
        border-radius: 1px;
    }
    .staff-layout.sidebar-collapsed .sidebar-toggle {
        left: 16px;
    }
    .staff-layout .sidebar-profile-section {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 20px 16px;
        margin-bottom: 16px;
        border-bottom: 1px solid #D5E4E6;
        min-height: 72px;
        flex-shrink: 0;
    }
    .staff-layout .profile-avatar {
        width: 48px;
        height: 48px;
        min-width: 48px;
        border-radius: 50%;
        background: linear-gradient(135deg, #00ACB1 0%, #1F6C75 100%);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        font-weight: 700;
        color: #fff;
        border: 2px solid #E8EEEF;
        box-shadow: 0 2px 8px rgba(0, 172, 177, 0.2);
    }
    .staff-layout .profile-info { flex: 1; display: flex; flex-direction: column; gap: 2px; }
    .staff-layout .profile-name { font-size: 13px; font-weight: 600; color: #013047; line-height: 1.2; word-break: break-word; }
    .staff-layout .profile-role { font-size: 11px; color: #47878E; text-transform: uppercase; letter-spacing: 0.5px; }
    .staff-layout .sidebar-menu {
        flex: 1;
        display: flex;
        flex-direction: column;
        gap: 4px;
        padding: 0 12px;
        overflow-y: auto;
    }
    .staff-layout .menu-item {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px;
        background: transparent;
        border: 1px solid transparent;
        border-radius: 8px;
        text-decoration: none;
        color: #47878E;
        transition: all 0.2s ease;
        cursor: pointer;
        position: relative;
        font-weight: 500;
        font-size: 13px;
        white-space: nowrap;
    }
    .staff-layout .menu-item:hover {
        background: rgba(0, 172, 177, 0.06);
        border-color: rgba(0, 172, 177, 0.2);
        color: #00ACB1;
    }
    .staff-layout .menu-item.active {
        background: rgba(0, 172, 177, 0.1);
        border-color: rgba(0, 172, 177, 0.3);
        color: #00ACB1;
        font-weight: 600;
    }
    .staff-layout .menu-item.active::before {
        content: '';
        position: absolute;
        left: 0;
        top: 0;
        bottom: 0;
        width: 3px;
        background: linear-gradient(135deg, #00ACB1 0%, #1F6C75 100%);
        border-radius: 0 2px 2px 0;
    }
    .staff-layout .menu-item.logout-item { color: #ef4444; }
    .staff-layout .menu-item.logout-item:hover {
        background: rgba(239, 68, 68, 0.08);
        border-color: rgba(239, 68, 68, 0.2);
        color: #dc2626;
    }
    .staff-layout .menu-icon {
        font-size: 1.3rem;
        flex-shrink: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        width: 28px;
    }
    .staff-layout .menu-label { font-size: 13px; font-weight: 500; line-height: 1.3; flex: 1; overflow: hidden; }
    @media (max-width: 768px) {
        .staff-layout .sidebar { transform: translateX(-100%); }
        .staff-layout .sidebar.mobile-open { transform: translateX(0); visibility: visible; }
        .staff-layout .main-content { margin-left: 0 !important; }
        .staff-layout .sidebar-toggle { left: 16px !important; }
    }
</style>

<button type="button" class="sidebar-toggle" id="staff-sidebar-toggle" aria-label="Toggle menu">
    <span class="hamburger-line"></span>
    <span class="hamburger-line"></span>
    <span class="hamburger-line"></span>
</button>
<aside class="sidebar">
    <nav class="sidebar-menu">
        <div class="sidebar-profile-section">
            <div class="profile-avatar">
                <?php
                $initials = strtoupper(substr($staff_info['first_name'], 0, 1) . substr($staff_info['last_name'], 0, 1));
                echo $initials ?: 'S';
                ?>
            </div>
            <div class="profile-info">
                <div class="profile-name">
                    <?php echo htmlspecialchars($staff_info['first_name'] . ' ' . $staff_info['last_name']); ?>
                </div>
                <div class="profile-role">
                    <?php echo htmlspecialchars($staff_info['job_title'] ?? 'Clinic Staff'); ?>
                </div>
            </div>
        </div>
        <?php foreach ($menuItems as $item): ?>
            <?php
            $pageName = basename(parse_url($item['url'], PHP_URL_PATH));
            $isActive = ($currentPage === $pageName) ? 'active' : '';
            $extraCls = $item['class'] ?? '';
            ?>
            <a href="<?= htmlspecialchars(WEB_ROOT . $item['url']); ?>"
               class="menu-item <?= $isActive . ' ' . $extraCls; ?>"
               title="<?= htmlspecialchars($item['label']); ?>">
                <div class="menu-icon"><?= $item['icon']; ?></div>
                <div class="menu-label"><?= htmlspecialchars($item['label']); ?></div>
            </a>
        <?php endforeach; ?>
    </nav>
</aside>
<script>
(function() {
    var toggle = document.getElementById('staff-sidebar-toggle');
    var layout = document.querySelector('.staff-layout');
    if (!toggle || !layout) return;
    var key = 'staff-sidebar-collapsed';
    if (localStorage.getItem(key) === '1') layout.classList.add('sidebar-collapsed');
    toggle.addEventListener('click', function() {
        layout.classList.toggle('sidebar-collapsed');
        localStorage.setItem(key, layout.classList.contains('sidebar-collapsed') ? '1' : '0');
    });
})();
</script>

<?php
/**
 * Admin Sidebar - Single file: menu + markup + collapsible behavior.
 * Merged from sidebar_menu.php. Use with .dashboard-wrapper and .main-content.
 */

$currentPage = basename($_SERVER['SCRIPT_NAME']);

$menuItems = [
    [ 'label' => 'Dashboard',       'icon' => '🎛️',  'url' => '/public/admin/dashboard.php' ],
    [ 'label' => 'User Management', 'icon' => '👤',  'url' => '/public/admin/manage_users.php' ],
    [ 'label' => 'Patient Records', 'icon' => '📋',  'url' => '/public/admin/patient_records.php' ],
    [ 'label' => 'Appointments',    'icon' => '📅',  'url' => '/public/admin/manage_appointments.php' ],
    [ 'label' => 'Consultations',   'icon' => '🩺',  'url' => '/public/admin/consultations.php' ],
    [ 'label' => 'Prescriptions',   'icon' => '💊',  'url' => '/public/admin/manage_prescriptions.php' ],
    [ 'label' => 'Analytics',       'icon' => '📊',  'url' => '/public/admin/analytics.php' ],
    [ 'label' => 'Announcements',   'icon' => '📢',  'url' => '/public/admin/manage_announcements.php' ],
    [ 'label' => 'Profile',         'icon' => '🔒',  'url' => '/public/admin/profile.php' ],
    [ 'label' => 'Logout',          'icon' => '🚪',  'url' => '/public/logout.php', 'class' => 'logout-item' ],
];
?>
<style>
    /* Admin sidebar collapsible */
    .dashboard-wrapper .admin-sidebar {
        transition: transform 0.3s ease, visibility 0.3s ease;
    }
    .dashboard-wrapper.sidebar-collapsed .admin-sidebar {
        transform: translateX(-100%);
        visibility: hidden;
    }
    .dashboard-wrapper .main-content {
        transition: margin-left 0.3s ease;
    }
    .dashboard-wrapper.sidebar-collapsed .main-content {
        margin-left: 0;
    }
    .dashboard-wrapper .admin-sidebar-toggle {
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
    .dashboard-wrapper .admin-sidebar-toggle:hover {
        background: #f0f9f9;
        box-shadow: 0 4px 12px rgba(0, 172, 177, 0.15);
    }
    .dashboard-wrapper .admin-sidebar-toggle .hamburger-line {
        width: 20px;
        height: 2px;
        background: #00ACB1;
        border-radius: 1px;
    }
    .dashboard-wrapper.sidebar-collapsed .admin-sidebar-toggle {
        left: 16px;
    }
    @media (max-width: 768px) {
        .dashboard-wrapper .admin-sidebar {
            transform: translateX(-100%);
        }
        .dashboard-wrapper .admin-sidebar.mobile-open {
            transform: translateX(0);
            visibility: visible;
        }
        .dashboard-wrapper .main-content {
            margin-left: 0 !important;
        }
        .dashboard-wrapper .admin-sidebar-toggle {
            left: 16px !important;
        }
    }
</style>

<button type="button" class="admin-sidebar-toggle admin-sidebar-toggle-trigger" id="admin-sidebar-toggle-btn" aria-label="Toggle menu">
    <span class="hamburger-line"></span>
    <span class="hamburger-line"></span>
    <span class="hamburger-line"></span>
</button>
<aside class="sidebar admin-sidebar" id="admin-sidebar">
    <nav class="sidebar-menu">
        <div class="sidebar-profile-section">
            <div class="profile-avatar">
                <?php
                if (isset($current_user) && is_array($current_user) && !empty($current_user['first_name']) && !empty($current_user['last_name'])) {
                    echo strtoupper(substr($current_user['first_name'], 0, 1) . substr($current_user['last_name'], 0, 1));
                } elseif (isset($_SESSION['user_id'])) {
                    echo '👤';
                }
                ?>
            </div>
            <div class="profile-info">
                <div class="profile-name">
                    <?php
                    if (isset($current_user) && is_array($current_user)) {
                        echo htmlspecialchars(($current_user['first_name'] ?? 'User') . ' ' . ($current_user['last_name'] ?? ''));
                    } else {
                        echo htmlspecialchars($_SESSION['username'] ?? 'Administrator');
                    }
                    ?>
                </div>
                <div class="profile-role">
                    <?php
                    if (isset($current_user) && is_array($current_user)) {
                        echo htmlspecialchars($current_user['role_name'] ?? 'Administrator');
                    } else {
                        echo htmlspecialchars($_SESSION['role'] ?? 'Administrator');
                    }
                    ?>
                </div>
            </div>
        </div>
        <?php foreach ($menuItems as $item): ?>
            <?php
            $pageName = basename($item['url']);
            $isActive = ($currentPage === $pageName) ? 'active' : '';
            $extraCls = $item['class'] ?? '';
            ?>
            <a href="<?php echo htmlspecialchars(WEB_ROOT . $item['url']); ?>"
               class="menu-item <?php echo $isActive . ' ' . $extraCls; ?>"
               title="<?php echo htmlspecialchars($item['label']); ?>">
                <div class="menu-icon"><?php echo $item['icon']; ?></div>
                <div class="menu-label"><?php echo htmlspecialchars($item['label']); ?></div>
            </a>
        <?php endforeach; ?>
    </nav>
</aside>
<script>
(function() {
    var layout = document.querySelector('.dashboard-wrapper');
    var sidebar = document.getElementById('admin-sidebar');
    if (!layout) return;
    var key = 'admin-sidebar-collapsed';
    if (localStorage.getItem(key) === '1') layout.classList.add('sidebar-collapsed');
    function handleToggle() {
        if (window.innerWidth <= 768 && sidebar) {
            sidebar.classList.toggle('mobile-open');
        } else {
            layout.classList.toggle('sidebar-collapsed');
            localStorage.setItem(key, layout.classList.contains('sidebar-collapsed') ? '1' : '0');
        }
    }
    document.querySelectorAll('.admin-sidebar-toggle-trigger').forEach(function(el) {
        el.addEventListener('click', handleToggle);
    });
})();
</script>

<?php
/**
 * Doctor Sidebar (single file: menu + markup + styles + script)
 * Collapsible sidebar; main content adjusts when toggle is clicked.
 */

$menuItems = [
    [ 'label' => 'Dashboard',        'icon' => '🎛️',  'url' => '/public/doctor/dashboard.php' ],
    [ 'label' => 'My Appointments',  'icon' => '📅',  'url' => '/public/doctor/manage_appointments.php' ],
    [ 'label' => 'Consultations',    'icon' => '📋',  'url' => '/public/doctor/consultations_list.php' ],
    [ 'label' => 'Prescriptions',   'icon' => '💊',  'url' => '/public/doctor/manage_prescriptions.php' ],
    [ 'label' => 'Patients',         'icon' => '👥',  'url' => '/public/doctor/manage_patients.php' ],
    [ 'label' => 'Analytics',        'icon' => '📊',  'url' => '/public/doctor/analytics.php' ],
    [ 'label' => 'Profile / Settings','icon' => '⚙️', 'url' => '/public/doctor/profile.php' ],
    [ 'label' => 'Logout',           'icon' => '🚪',  'url' => '/public/logout.php', 'class' => 'logout-item' ],
];

$currentPage = basename($_SERVER['SCRIPT_NAME']);

$doctor_info = null;
try {
    if (isset($conn) && !empty($user_id)) {
        $query = "SELECT u.user_id, u.first_name, u.last_name, d.specialization
                  FROM users u
                  LEFT JOIN doctors d ON u.user_id = d.user_id
                  WHERE u.user_id = :user_id";
        $doctor_stmt = $conn->prepare($query);
        $doctor_stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
        $doctor_stmt->execute();
        $doctor_info = $doctor_stmt->fetch(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log('Doctor Sidebar Info Error: ' . $e->getMessage());
}

if (!$doctor_info) {
    if (isset($_SESSION['user_name'])) {
        $name_parts = explode(' ', $_SESSION['user_name'], 2);
        $doctor_info = [
            'first_name' => $name_parts[0] ?? 'Doctor',
            'last_name' => $name_parts[1] ?? '',
            'specialization' => 'General Practitioner'
        ];
    } else {
        $doctor_info = [
            'first_name' => 'Doctor',
            'last_name' => '',
            'specialization' => 'General Practitioner'
        ];
    }
}
?>
<style>
    /* Doctor sidebar - completely hidden when collapsed */
    .doctor-layout .sidebar {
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
    .doctor-layout.sidebar-collapsed .sidebar {
        transform: translateX(-100%);
        visibility: hidden;
    }
    .doctor-layout .main-content {
        margin-left: 280px;
        transition: margin-left 0.3s ease;
    }
    .doctor-layout.sidebar-collapsed .main-content {
        margin-left: 0;
    }
    /* Toggle = three lines in a box, fixed in main area (not on sidebar) */
    .doctor-layout .sidebar-toggle {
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
    .doctor-layout .sidebar-toggle:hover {
        background: #f0f9f9;
        box-shadow: 0 4px 12px rgba(0, 172, 177, 0.15);
    }
    .doctor-layout .sidebar-toggle .hamburger-line {
        width: 20px;
        height: 2px;
        background: #00ACB1;
        border-radius: 1px;
        transition: transform 0.2s, opacity 0.2s;
    }
    .doctor-layout.sidebar-collapsed .sidebar-toggle {
        left: 16px;
    }
    .sidebar-profile-section {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 20px 16px;
        margin-bottom: 16px;
        border-bottom: 1px solid #D5E4E6;
        min-height: 72px;
        flex-shrink: 0;
    }
    .profile-avatar {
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
    .profile-info { flex: 1; display: flex; flex-direction: column; gap: 2px; }
    .profile-name { font-size: 13px; font-weight: 600; color: #013047; line-height: 1.2; word-break: break-word; }
    .profile-role { font-size: 11px; color: #47878E; text-transform: uppercase; letter-spacing: 0.5px; }
    .sidebar-menu {
        flex: 1;
        display: flex;
        flex-direction: column;
        gap: 4px;
        padding: 0 12px;
        overflow-y: auto;
        overflow-x: hidden;
    }
    .menu-item {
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
    .menu-item:hover {
        background: rgba(0, 172, 177, 0.06);
        border-color: rgba(0, 172, 177, 0.2);
        color: #00ACB1;
    }
    .menu-item.active {
        background: rgba(0, 172, 177, 0.1);
        border-color: rgba(0, 172, 177, 0.3);
        color: #00ACB1;
        font-weight: 600;
    }
    .menu-item.active::before {
        content: '';
        position: absolute;
        left: 0;
        top: 0;
        bottom: 0;
        width: 3px;
        background: linear-gradient(135deg, #00ACB1 0%, #1F6C75 100%);
        border-radius: 0 2px 2px 0;
    }
    .menu-item.logout-item { color: #ef4444; }
    .menu-item.logout-item:hover {
        background: rgba(239, 68, 68, 0.08);
        border-color: rgba(239, 68, 68, 0.2);
        color: #dc2626;
    }
    .menu-icon {
        font-size: 1.3rem;
        flex-shrink: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        width: 28px;
    }
    .menu-label { font-size: 13px; font-weight: 500; line-height: 1.3; flex: 1; overflow: hidden; }
    .sidebar-menu::-webkit-scrollbar { width: 6px; }
    .sidebar-menu::-webkit-scrollbar-track { background: transparent; }
    .sidebar-menu::-webkit-scrollbar-thumb { background: rgba(0, 172, 177, 0.25); border-radius: 3px; }
    .sidebar-menu::-webkit-scrollbar-thumb:hover { background: rgba(0, 172, 177, 0.5); }
    @media (max-width: 768px) {
        .doctor-layout .sidebar { transform: translateX(-100%); }
        .doctor-layout .sidebar.mobile-open { transform: translateX(0); visibility: visible; }
        .doctor-layout .main-content { margin-left: 0 !important; }
        .doctor-layout .sidebar-toggle { left: 16px !important; }
    }
</style>

<button type="button" class="sidebar-toggle" id="doctor-sidebar-toggle" aria-label="Toggle menu">
    <span class="hamburger-line"></span>
    <span class="hamburger-line"></span>
    <span class="hamburger-line"></span>
</button>
<aside class="sidebar">
    <nav class="sidebar-menu">
        <div class="sidebar-profile-section">
            <div class="profile-avatar">
                <?php
                if ($doctor_info) {
                    $initials = strtoupper(substr($doctor_info['first_name'], 0, 1) . substr($doctor_info['last_name'], 0, 1));
                    echo $initials;
                }
                ?>
            </div>
            <div class="profile-info">
                <div class="profile-name">
                    <?php echo $doctor_info ? htmlspecialchars($doctor_info['first_name'] . ' ' . $doctor_info['last_name']) : 'Doctor'; ?>
                </div>
                <div class="profile-role">
                    <?php echo $doctor_info ? htmlspecialchars($doctor_info['specialization'] ?? 'General Practitioner') : 'General Practitioner'; ?>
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
    var toggle = document.getElementById('doctor-sidebar-toggle');
    var layout = document.querySelector('.doctor-layout');
    if (!toggle || !layout) return;
    var key = 'doctor-sidebar-collapsed';
    if (localStorage.getItem(key) === '1') layout.classList.add('sidebar-collapsed');
    toggle.addEventListener('click', function() {
        layout.classList.toggle('sidebar-collapsed');
        localStorage.setItem(key, layout.classList.contains('sidebar-collapsed') ? '1' : '0');
    });
})();
</script>

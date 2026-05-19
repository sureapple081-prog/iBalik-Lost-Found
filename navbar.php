<?php
require_once __DIR__ . '/../auth/auth_check.php';

$current_file = basename($_SERVER['PHP_SELF']);
$is_homepage  = ($current_file == 'index.php');

// Pages that should NOT have a sidebar
$hide_sidebar = in_array($current_file, [
    'user_dashboard.php',
    'admin_dashboard.php',
    'report_item.php',
]);
$show_sidebar = !$is_homepage && !$hide_sidebar;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        :root {
            --primary-dark: #0f172a;
            --primary-darker: #1a2847;
            --primary-accent: #0ea5e9;
            --secondary-accent: #14b8a6;
            --text-primary: #cbd5e1;
            --text-secondary: #94a3b8;
            --border-color: #334155;
            --hover-bg: #253555;
        }

        body { background: var(--primary-dark); color: var(--text-primary); }

        /* ── NAVBAR ── */
        .navbar-custom {
            background: linear-gradient(180deg, var(--primary-dark) 0%, var(--primary-darker) 100%);
            border-bottom: 1px solid var(--border-color);
            box-shadow: 0 4px 20px rgba(0,0,0,.3);
            padding: 1rem 2rem;
            position: sticky;
            top: 0;
            z-index: 999;
        }

        .navbar-wrapper {
            display: flex;
            align-items: center;
            width: 100%;
            gap: 20px;
        }

        .navbar-brand-custom {
            font-size: 22px;
            font-weight: 700;
            background: linear-gradient(135deg, var(--primary-accent), var(--secondary-accent));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            flex-shrink: 0;
        }
        .navbar-brand-custom i { color: var(--primary-accent); -webkit-text-fill-color: var(--primary-accent); }
        .navbar-brand-custom:hover { text-decoration: none; }

        /* ── NAV LINKS ── */
        .nav-links {
            display: flex;
            gap: 4px;
            margin: 0 auto;
            list-style: none;
            padding: 0;
            align-items: center;
        }

        .nav-link-item a {
            color: var(--text-primary) !important;
            font-weight: 500;
            font-size: 14px;
            padding: 7px 13px;
            text-decoration: none;
            transition: color .2s, background .2s, box-shadow .2s;
            display: flex;
            align-items: center;
            gap: 6px;
            border-radius: 8px;
            border: 1px solid transparent;
        }
        .nav-link-item a:hover {
            color: var(--primary-accent) !important;
            background: rgba(14,165,233,.08);
        }
        .nav-link-item a.active {
            background: linear-gradient(135deg, var(--primary-accent), var(--secondary-accent));
            color: white !important;
            box-shadow: 0 5px 15px rgba(14,165,233,.3);
        }
        .nav-link-item a i { width: 14px; text-align: center; }

        /* ── AUTH SECTION ── */
        .auth-section {
            display: flex;
            gap: 12px;
            align-items: center;
            margin-left: auto;
            flex-shrink: 0;
        }

        .btn-auth {
            border-radius: 8px;
            padding: 8px 20px;
            font-weight: 600;
            font-size: 14px;
            transition: all .3s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
        }
        .btn-login  { color: var(--primary-accent); border: 1.5px solid var(--primary-accent); background: transparent; }
        .btn-login:hover  { background: rgba(14,165,233,.1); color: var(--primary-accent); }
        .btn-signup { background: linear-gradient(135deg, var(--primary-accent), var(--secondary-accent)); color: white; border: none; }
        .btn-signup:hover { transform: translateY(-2px); box-shadow: 0 10px 20px rgba(14,165,233,.3); color: white; }

        /* ── PROFILE DROPDOWN ── */
        .user-profile-wrapper { position: relative; }

        .user-profile-btn {
            background: transparent;
            border: none;
            padding: 8px 12px;
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            transition: background .2s;
            border-radius: 8px;
            color: var(--text-primary);
        }
        .user-profile-btn:hover { background: rgba(14,165,233,.1); }

        .user-avatar {
            width: 40px; height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary-accent), var(--secondary-accent));
            display: flex; align-items: center; justify-content: center;
            color: white; font-weight: bold; font-size: 14px;
        }

        .user-info { display: flex; flex-direction: column; text-align: left; }
        .user-name { font-weight: 600; font-size: 14px; color: white; }
        .user-role { font-size: 12px; color: var(--primary-accent); font-weight: 500; }

        .custom-dropdown-menu {
            position: absolute;
            top: calc(100% + 10px);
            right: 0;
            background: var(--primary-darker);
            border: 1px solid var(--border-color);
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0,0,0,.3);
            min-width: 220px;
            z-index: 2000;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: all .25s;
            list-style: none;
            padding: 8px 0;
            margin: 0;
        }
        .custom-dropdown-menu.show { opacity: 1; visibility: visible; transform: translateY(0); }

        .custom-dropdown-item {
            padding: 12px 20px;
            color: var(--text-primary);
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 10px;
            transition: all .2s;
            font-size: 14px;
            font-weight: 500;
            border: none;
            background: none;
            width: 100%;
            text-align: left;
            cursor: pointer;
        }
        .custom-dropdown-item:hover { background: var(--hover-bg); color: var(--primary-accent); padding-left: 25px; }
        .custom-dropdown-item i { width: 16px; text-align: center; color: var(--primary-accent); }

        .admin-tag {
            margin-left: auto;
            background: rgba(14,165,233,.15);
            color: var(--primary-accent);
            font-size: 9px;
            font-weight: 700;
            letter-spacing: .8px;
            padding: 2px 6px;
            border-radius: 4px;
            border: 1px solid rgba(14,165,233,.3);
        }

        .custom-dropdown-item.logout { color: #ef4444; }
        .custom-dropdown-item.logout i { color: #ef4444; }
        .custom-dropdown-item.logout:hover { color: #ef4444; background: rgba(239,68,68,.08); }
        .custom-dropdown-divider { height: 1px; background: var(--border-color); margin: 8px 0; }

        /* ── SIDEBAR ── */
        .sidebar-overlay {
            position: fixed; inset: 0;
            background: rgba(0,0,0,.5);
            opacity: 0; visibility: hidden;
            transition: all .3s; z-index: 1000;
        }
        .sidebar-overlay.active { opacity: 1; visibility: visible; }

        .sidebar {
            position: fixed;
            left: 0; top: 0;
            height: 100vh; width: 280px;
            background: linear-gradient(180deg, var(--primary-dark), var(--primary-darker));
            border-right: 1px solid var(--border-color);
            box-shadow: 4px 0 20px rgba(0,0,0,.3);
            z-index: 1001;
            transition: transform .3s;
            transform: translateX(-100%);
            overflow-y: auto;
            padding: 20px 0;
        }
        .sidebar.active { transform: translateX(0); }

        .sidebar-header {
            display: flex; align-items: center; justify-content: space-between;
            padding: 0 15px 20px;
            border-bottom: 1px solid var(--border-color);
            margin-bottom: 20px;
        }
        .sidebar-title {
            font-size: 16px; font-weight: 700;
            background: linear-gradient(135deg, var(--primary-accent), var(--secondary-accent));
            -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;
        }
        .sidebar-toggle-btn {
            background: none; border: none;
            color: var(--primary-accent); font-size: 20px; cursor: pointer;
            transition: all .3s; padding: 5px;
        }
        .sidebar-toggle-btn:hover { color: var(--secondary-accent); transform: rotate(180deg); }

        .sidebar-user-info {
            padding: 15px 20px;
            border-bottom: 1px solid var(--border-color);
            margin-bottom: 20px;
            display: flex; align-items: center; gap: 12px;
        }
        .sidebar-user-avatar {
            width: 40px; height: 40px; border-radius: 50%;
            background: linear-gradient(135deg, var(--primary-accent), var(--secondary-accent));
            display: flex; align-items: center; justify-content: center;
            color: white; font-weight: bold; font-size: 14px; flex-shrink: 0;
        }
        .sidebar-username { font-weight: 600; font-size: 13px; color: white; }
        .sidebar-user-role { font-size: 11px; color: var(--primary-accent); font-weight: 500; }

        .sidebar-menu { list-style: none; padding: 0; margin: 0; }
        .sidebar-menu-item { margin: 4px 0; }
        .sidebar-menu-item a {
            display: flex; align-items: center; gap: 12px;
            padding: 12px 20px;
            color: var(--text-primary); text-decoration: none;
            transition: all .2s; font-size: 14px; font-weight: 500;
        }
        .sidebar-menu-item a:hover { background: var(--hover-bg); color: var(--primary-accent); padding-left: 25px; }
        .sidebar-menu-item a i { width: 20px; text-align: center; color: var(--primary-accent); }
        .sidebar-menu-item a.logout { color: #ef4444; }
        .sidebar-menu-item a.logout i { color: #ef4444; }
        .sidebar-menu-item a.logout:hover { color: #ef4444; }

        .sidebar-section-label {
            padding: 6px 20px;
            font-size: 10px; font-weight: 700; letter-spacing: 1px;
            text-transform: uppercase; color: var(--text-secondary);
            margin-top: 8px;
        }
        .sidebar-divider { height: 1px; background: var(--border-color); margin: 8px 0; }

        .sidebar::-webkit-scrollbar { width: 6px; }
        .sidebar::-webkit-scrollbar-thumb { background: var(--border-color); border-radius: 3px; }

        @media (max-width: 960px) {
            .navbar-custom { padding: 1rem; }
            .nav-links { display: none; }
            .user-info { display: none; }
        }
    </style>
</head>
<body>

<?php if ($show_sidebar): ?>
    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <div class="sidebar-title">Menu</div>
            <button class="sidebar-toggle-btn" id="sidebarCloseBtn" type="button" title="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <?php if (isLoggedIn()): ?>
        <div class="sidebar-user-info">
            <div class="sidebar-user-avatar"><?php echo strtoupper(substr($_SESSION['username'], 0, 1)); ?></div>
            <div>
                <div class="sidebar-username"><?php echo htmlspecialchars($_SESSION['username']); ?></div>
                <div class="sidebar-user-role"><?php echo ucfirst($_SESSION['user_role']); ?></div>
            </div>
        </div>
        <?php endif; ?>
        <ul class="sidebar-menu">
            <li class="sidebar-menu-item"><a href="/"><i class="fas fa-home"></i> Home</a></li>
            <li class="sidebar-menu-item"><a href="/?filter=lost"><i class="fas fa-exclamation-circle"></i> Lost Items</a></li>
            <li class="sidebar-menu-item"><a href="/?filter=found"><i class="fas fa-check-circle"></i> Found Items</a></li>
            <li class="sidebar-menu-item"><a href="/pages/report_item.php?type=lost"><i class="fas fa-map-marker-alt"></i> Report Lost Item</a></li>
            <li class="sidebar-menu-item"><a href="/pages/report_item.php?type=found"><i class="fas fa-plus-circle"></i> Report Found Item</a></li>
            <li class="sidebar-menu-item"><a href="/#about"><i class="fas fa-info-circle"></i> About Us</a></li>
            <?php if (isLoggedIn()): ?>
                <div class="sidebar-divider"></div>
                <?php if (isAdmin()): ?>
                    <div class="sidebar-section-label">Admin</div>
                    <li class="sidebar-menu-item"><a href="/pages/admin_dashboard.php"><i class="fas fa-chart-line"></i> Admin Dashboard</a></li>
                    <li class="sidebar-menu-item"><a href="/admin/manage_users.php"><i class="fas fa-users"></i> Manage Users</a></li>
                    <div class="sidebar-divider"></div>
                <?php else: ?>
                    <li class="sidebar-menu-item"><a href="/pages/user_dashboard.php"><i class="fas fa-th-large"></i> Dashboard</a></li>
                <?php endif; ?>
                <li class="sidebar-menu-item"><a href="/pages/profile.php"><i class="fas fa-user"></i> My Profile</a></li>
                <li class="sidebar-menu-item"><a href="/pages/my_claims.php"><i class="fas fa-handshake"></i> My Claims</a></li>
                <div class="sidebar-divider"></div>
                <li class="sidebar-menu-item"><a href="/auth/logout.php" class="logout"><i class="fas fa-sign-out-alt"></i> Sign Out</a></li>
            <?php endif; ?>
        </ul>
    </aside>
<?php endif; ?>

<!-- ── NAVBAR ── -->
<nav class="navbar-custom" id="navbar">
    <div class="navbar-wrapper">

        <a class="navbar-brand-custom" href="/">
            <i class="fas fa-search"></i>
            <span>iBaLikPH</span>
        </a>

        <ul class="nav-links">
            <li class="nav-link-item"><a href="/"><i class="fas fa-home"></i> Home</a></li>

            <li class="nav-link-item">
                <a href="/?filter=lost" id="navLostBtn">
                    <i class="fas fa-exclamation-circle"></i> Lost Items
                </a>
            </li>
            <li class="nav-link-item">
                <a href="/?filter=found" id="navFoundBtn">
                    <i class="fas fa-check-circle"></i> Found Items
                </a>
            </li>

            <?php if (isLoggedIn()): ?>
            <li class="nav-link-item">
                <a href="/pages/report_item.php?type=lost">
                    <i class="fas fa-map-marker-alt"></i> Report Lost
                </a>
            </li>
            <li class="nav-link-item">
                <a href="/pages/report_item.php?type=found">
                    <i class="fas fa-plus-circle"></i> Report Found
                </a>
            </li>
            <?php endif; ?>

            <li class="nav-link-item">
                <?php if ($is_homepage): ?>
                    <a href="#about" id="navAboutBtn">
                        <i class="fas fa-info-circle"></i> About
                    </a>
                <?php else: ?>
                    <a href="/#about">
                        <i class="fas fa-info-circle"></i> About
                    </a>
                <?php endif; ?>
            </li>
        </ul>

        <div class="auth-section">
            <?php if (isLoggedIn()): ?>
                <?php
                $dashboardUrl   = isAdmin() ? '/pages/admin_dashboard.php' : '/pages/user_dashboard.php';
                $dashboardLabel = isAdmin() ? 'Admin Dashboard' : 'Dashboard';
                $dashboardIcon  = isAdmin() ? 'fas fa-chart-line' : 'fas fa-th-large';
                ?>
                <div class="user-profile-wrapper">
                    <button class="user-profile-btn" id="userDropdownBtn" type="button">
                        <div class="user-avatar"><?php echo strtoupper(substr($_SESSION['username'], 0, 1)); ?></div>
                        <div class="user-info">
                            <span class="user-name"><?php echo htmlspecialchars($_SESSION['username']); ?></span>
                            <span class="user-role"><?php echo ucfirst($_SESSION['user_role']); ?></span>
                        </div>
                    </button>
                    <ul class="custom-dropdown-menu" id="userDropdownMenu">
                        <li>
                            <a class="custom-dropdown-item" href="<?php echo $dashboardUrl; ?>">
                                <i class="<?php echo $dashboardIcon; ?>"></i>
                                <span><?php echo $dashboardLabel; ?></span>
                                <?php if (isAdmin()): ?><span class="admin-tag">ADMIN</span><?php endif; ?>
                            </a>
                        </li>
                        <li><a class="custom-dropdown-item" href="/pages/profile.php"><i class="fas fa-user"></i><span>My Profile</span></a></li>
                        <?php if (isAdmin()): ?>
                        <li><a class="custom-dropdown-item" href="/admin/manage_users.php"><i class="fas fa-users-cog"></i><span>Manage Users</span></a></li>
                        <?php endif; ?>
                        <li><div class="custom-dropdown-divider"></div></li>
                        <li><a class="custom-dropdown-item" href="/"><i class="fas fa-arrow-left"></i><span>Back to Site</span></a></li>
                        <li><a class="custom-dropdown-item logout" href="/auth/logout.php"><i class="fas fa-sign-out-alt"></i><span>Sign Out</span></a></li>
                    </ul>
                </div>
            <?php else: ?>
                <a href="/auth/login.php"    class="btn-auth btn-login"><i class="fas fa-sign-in-alt"></i> Login</a>
                <a href="/auth/register.php" class="btn-auth btn-signup"><i class="fas fa-user-plus"></i> Sign Up</a>
            <?php endif; ?>
        </div>

    </div>
</nav>

<script>
document.addEventListener('DOMContentLoaded', function () {

    // ── Dropdown ──
    const dropBtn  = document.getElementById('userDropdownBtn');
    const dropMenu = document.getElementById('userDropdownMenu');
    if (dropBtn && dropMenu) {
        dropBtn.addEventListener('click', function(e) { e.stopPropagation(); dropMenu.classList.toggle('show'); });
        document.addEventListener('click', function() { dropMenu.classList.remove('show'); });
    }

    // ── Sidebar ──
    const sidebar      = document.getElementById('sidebar');
    const overlay      = document.getElementById('sidebarOverlay');
    const closeBtn     = document.getElementById('sidebarCloseBtn');

    function openSidebar()  { if (sidebar) sidebar.classList.add('active'); if (overlay) overlay.classList.add('active'); document.body.style.overflow = 'hidden'; }
    function closeSidebar() { if (sidebar) sidebar.classList.remove('active'); if (overlay) overlay.classList.remove('active'); document.body.style.overflow = ''; }

    if (closeBtn)     closeBtn.addEventListener('click', closeSidebar);
    if (overlay)      overlay.addEventListener('click', closeSidebar);
    if (sidebar) {
        document.querySelectorAll('.sidebar-menu-item a').forEach(link => {
            link.addEventListener('click', function() { if (!this.classList.contains('logout')) closeSidebar(); });
        });
    }

    // ── About smooth scroll (homepage only) ──
    const aboutBtn = document.getElementById('navAboutBtn');
    if (aboutBtn) {
        aboutBtn.addEventListener('click', function(e) {
            const aboutSection = document.getElementById('about');
            if (aboutSection) {
                e.preventDefault();
                aboutSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    }

    // ── Active button highlight on homepage ──
    const isHomepage = (window.location.pathname === '/' || window.location.pathname.endsWith('index.php'));
    
    if (isHomepage) {
        const lostBtn  = document.getElementById('navLostBtn');
        const foundBtn = document.getElementById('navFoundBtn');
        const urlParams = new URLSearchParams(window.location.search);
        const currentFilter = urlParams.get('filter');

        // Set active class based on current filter
        if (currentFilter === 'lost' && lostBtn) {
            lostBtn.classList.add('active');
        } else if (currentFilter === 'found' && foundBtn) {
            foundBtn.classList.add('active');
        }

        // Add click handlers for filter buttons
        if (lostBtn) {
            lostBtn.addEventListener('click', function(e) {
                e.preventDefault();
                foundBtn.classList.remove('active');
                lostBtn.classList.add('active');
                window.location.href = '/?filter=lost';
            });
        }

        if (foundBtn) {
            foundBtn.addEventListener('click', function(e) {
                e.preventDefault();
                lostBtn.classList.remove('active');
                foundBtn.classList.add('active');
                window.location.href = '/?filter=found';
            });
        }
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') { closeSidebar(); if (dropMenu) dropMenu.classList.remove('show'); }
    });
});
</script>

</body>
</html>
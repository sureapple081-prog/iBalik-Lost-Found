// ======================================
// iBaLikPH SIDEBAR SYSTEM
// CLEAN + STABLE VERSION
// ======================================

document.addEventListener('DOMContentLoaded', function () {

    // =========================
    // ELEMENTS
    // =========================

    const sidebar =
        document.getElementById('userSidebar') ||
        document.getElementById('sidebar');

    const sidebarToggle =
        document.getElementById('hamBtn') ||
        document.getElementById('sidebarToggle');

    const sidebarClose =
        document.getElementById('sbClose') ||
        document.getElementById('sidebarClose');

    const sidebarOverlay =
        document.getElementById('sbOverlay') ||
        document.querySelector('.sidebar-overlay');

    if (!sidebar) return;

    // =========================
    // OPEN SIDEBAR
    // =========================

    function openSidebar() {

        if (sidebar.id === 'userSidebar') {
            sidebar.classList.add('open');
        } else {
            sidebar.classList.remove('closed');
        }

        if (sidebarOverlay) {
            sidebarOverlay.classList.add('active');
        }

        document.body.style.overflow = 'hidden';

        if (sidebarToggle) {
            sidebarToggle.setAttribute(
                'aria-expanded',
                'true'
            );
        }
    }

    // =========================
    // CLOSE SIDEBAR
    // =========================

    function closeSidebar() {

        if (sidebar.id === 'userSidebar') {
            sidebar.classList.remove('open');
        } else {
            sidebar.classList.add('closed');
        }

        if (sidebarOverlay) {
            sidebarOverlay.classList.remove('active');
        }

        document.body.style.overflow = '';

        if (sidebarToggle) {
            sidebarToggle.setAttribute(
                'aria-expanded',
                'false'
            );
        }
    }

    // =========================
    // TOGGLE BUTTON
    // =========================

    if (sidebarToggle) {

        sidebarToggle.addEventListener(
            'click',
            function () {

                const isOpen =
                    sidebar.classList.contains('open');

                if (isOpen) {
                    closeSidebar();
                } else {
                    openSidebar();
                }

            }
        );
    }

    // =========================
    // CLOSE BUTTON
    // =========================

    if (sidebarClose) {

        sidebarClose.addEventListener(
            'click',
            function () {
                closeSidebar();
            }
        );
    }

    // =========================
    // OVERLAY CLICK
    // =========================

    if (sidebarOverlay) {

        sidebarOverlay.addEventListener(
            'click',
            function () {
                closeSidebar();
            }
        );
    }

    // =========================
    // ESC KEY
    // =========================

    document.addEventListener(
        'keydown',
        function (e) {

            if (e.key === 'Escape') {
                closeSidebar();
            }

        }
    );

    // =========================
    // MOBILE AUTO CLOSE
    // =========================

    const sidebarLinks =
        sidebar.querySelectorAll(
            '.sidebar-link, .sb-link'
        );

    sidebarLinks.forEach(function (link) {

        link.addEventListener(
            'click',
            function () {

                if (window.innerWidth <= 768) {
                    closeSidebar();
                }

            }
        );

    });

    // =========================
    // DESKTOP RESET
    // =========================

    window.addEventListener(
        'resize',
        function () {

            if (window.innerWidth > 768) {

                if (sidebar.id !== 'userSidebar') {
                    sidebar.classList.remove('closed');
                }

                if (sidebarOverlay) {
                    sidebarOverlay.classList.remove(
                        'active'
                    );
                }

                document.body.style.overflow = '';
            }

        }
    );

    // =========================
    // LOGOUT CONFIRM
    // =========================

    const logoutLinks =
        document.querySelectorAll(
            'a[href="/auth/logout.php"], .sb-link.logout'
        );

    logoutLinks.forEach(function (link) {

        link.addEventListener(
            'click',
            function (e) {

                const confirmLogout =
                    confirm(
                        'Are you sure you want to logout?'
                    );

                if (!confirmLogout) {
                    e.preventDefault();
                }

            }
        );

    });

});
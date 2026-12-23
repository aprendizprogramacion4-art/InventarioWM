(() => {
const menuButton = document.querySelector('[data-menu-toggle]');
const navigation = document.getElementById('workspace-navigation');
const menu = document.querySelector('.mobile-navigation');
const sidebarToggle = document.querySelector('[data-sidebar-toggle]');
const accountMenu = document.querySelector('.workspace-account-menu');

if (navigation && sidebarToggle) {
    const narrowScreen = window.matchMedia('(max-width: 900px)');
    const sidebar = navigation.parentElement;
    const root = document.documentElement;
    let collapsed = root.classList.contains('workspace-compact');

    function saveWidth() {
        const mode = collapsed ? 'compact' : 'expanded';
        const secure = location.protocol === 'https:' ? '; Secure' : '';
        try {
            document.cookie = 'wm_sidebar=' + mode + '; Path=/; Max-Age=31536000; SameSite=Lax' + secure;
        } catch {
            // Local storage still works in browsers that block cookies.
        }
        try { localStorage.setItem('wm-sidebar-collapsed', String(collapsed)); } catch {}
    }

    if (collapsed && !root.hasAttribute('data-sidebar-saved')) saveWidth();

    function applySidebar() {
        const compact = !narrowScreen.matches && collapsed;
        document.documentElement.classList.toggle('workspace-compact', collapsed);
        sidebarToggle.setAttribute('aria-expanded', String(!compact));
        sidebarToggle.setAttribute('aria-label', compact ? 'Expandir menú' : 'Contraer menú');
        sidebarToggle.title = compact ? 'Expandir menú' : 'Contraer menú';
    }

    sidebarToggle.addEventListener('click', () => {
        collapsed = !collapsed;
        applySidebar();
        saveWidth();
    });

    // Move the same role-specific links and theme selector between layouts.
    function placeNavigation() {
        if (menu?.open) menu.close();
        if (menuButton) menuButton.hidden = !narrowScreen.matches || !menu?.showModal;
        sidebarToggle.hidden = narrowScreen.matches;
        applySidebar();
        if (narrowScreen.matches && menu?.showModal) {
            menu.append(navigation);
        } else if (navigation.parentElement !== sidebar) {
            sidebar.append(navigation);
        }
    }

    placeNavigation();
    narrowScreen.addEventListener('change', placeNavigation);
    if (menuButton && menu?.showModal) {
    menuButton.addEventListener('click', () => {
        menu.showModal();
        menu.scrollTop = 0;
        menuButton.setAttribute('aria-expanded', 'true');
    });
    menu.addEventListener('close', () => menuButton.setAttribute('aria-expanded', 'false'));
    menu.querySelector('.wm-close').addEventListener('click', () => menu.close());
    menu.addEventListener('click', (event) => {
        const outside = event.target === menu && event.clientX < menu.getBoundingClientRect().left;
        if (outside || event.target.closest('a')) {
            menu.close();
        }
    });
    }
}

if (accountMenu) {
    document.addEventListener('click', event => {
        if (!accountMenu.contains(event.target)) accountMenu.open = false;
    });
    accountMenu.addEventListener('keydown', event => {
        if (event.key === 'Escape' && accountMenu.open) {
            accountMenu.open = false;
            accountMenu.querySelector('summary').focus();
        }
    });
}

const scrollableTables = document.querySelectorAll('.table-scroll');
if (typeof ResizeObserver !== 'undefined') {
const tableObserver = new ResizeObserver((entries) => {
    for (const { target: container } of entries) {
        const scrolls = container.scrollWidth > container.clientWidth + 1;
        const section = container.closest('section');
        const heading = section?.querySelector('h2, h3, h1')?.textContent.trim();

        if (scrolls) {
            container.tabIndex = 0;
            container.setAttribute('role', 'region');
            container.setAttribute('aria-label', heading ? 'Tabla: ' + heading : 'Tabla desplazable');
        } else {
            container.removeAttribute('tabindex');
            container.removeAttribute('role');
            container.removeAttribute('aria-label');
        }
    }
});

scrollableTables.forEach((container) => tableObserver.observe(container));

}
})();

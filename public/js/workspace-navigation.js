const menuButton = document.querySelector('[data-menu-toggle]');
const navigation = document.getElementById('workspace-navigation');
const menu = document.querySelector('.mobile-navigation');
const accountActions = document.querySelector('.workspace-actions');

if (menuButton && navigation && accountActions && menu?.showModal) {
    const narrowScreen = window.matchMedia('(max-width: 900px)');
    const sidebar = navigation.parentElement;
    const account = accountActions.parentElement;

    // Move the same role-specific links and theme selector between layouts.
    function placeNavigation() {
        menu.close();
        menuButton.hidden = !narrowScreen.matches;
        if (narrowScreen.matches) {
            menu.append(navigation, accountActions);
        } else {
            sidebar.append(navigation);
            account.append(accountActions);
        }
    }

    placeNavigation();
    narrowScreen.addEventListener('change', placeNavigation);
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

const scrollableTables = document.querySelectorAll('.table-scroll');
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

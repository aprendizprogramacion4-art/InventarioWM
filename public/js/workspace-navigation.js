const menuButton = document.querySelector('[data-menu-toggle]');
const navigation = document.getElementById('workspace-navigation');

if (menuButton && navigation) {
    const narrowScreen = window.matchMedia('(max-width: 900px)');

    function setMenu(open) {
        menuButton.hidden = !narrowScreen.matches;
        menuButton.setAttribute('aria-expanded', String(open));
        navigation.hidden = narrowScreen.matches && !open;
    }

    setMenu(false);
    narrowScreen.addEventListener('change', () => setMenu(false));

    menuButton.addEventListener('click', () => {
        setMenu(menuButton.getAttribute('aria-expanded') !== 'true');
    });

    document.addEventListener('keydown', (event) => {
        if (!event.defaultPrevented && event.key === 'Escape' && menuButton.getAttribute('aria-expanded') === 'true') {
            setMenu(false);
            menuButton.focus();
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

(() => {
    'use strict';

    const storageKey = 'inventariowm-theme';
    const choices = ['system', 'light', 'dark'];
    const systemTheme = window.matchMedia('(prefers-color-scheme: dark)');
    let preference = 'system';
    let picker;

    function readPreference() {
        try {
            const saved = window.localStorage.getItem(storageKey);
            return choices.includes(saved) ? saved : 'system';
        } catch {
            return 'system';
        }
    }

    function applyTheme() {
        const theme = preference === 'system' ? (systemTheme.matches ? 'dark' : 'light') : preference;
        document.documentElement.dataset.theme = theme;

        if (picker) {
            picker.value = preference;
        }
    }

    // Laravel already rendered the saved width. Fall back for older installations.
    const root = document.documentElement;
    root.classList.add('wm-js');
    // Restore the plain navigation if a deferred asset fails to load.
    document.addEventListener('DOMContentLoaded', () => root.classList.remove('wm-js'));
    if (!root.hasAttribute('data-sidebar-saved')) {
        try {
            root.classList.toggle('workspace-compact', localStorage.getItem('wm-sidebar-collapsed') === 'true');
        } catch {
            // Leave the server-rendered layout intact.
        }
    }

    preference = readPreference();
    applyTheme();

    systemTheme.addEventListener('change', applyTheme);
    window.addEventListener('storage', (event) => {
        if (event.key === storageKey || event.key === null) {
            preference = readPreference();
            applyTheme();
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        picker = document.querySelector('[data-theme-picker]');
        if (!picker) {
            return;
        }

        applyTheme();
        picker.closest('[data-theme-control]').hidden = false;
        picker.addEventListener('change', () => {
            preference = picker.value;
            applyTheme();

            try {
                window.localStorage.setItem(storageKey, preference);
            } catch {
                // The theme still applies when browser storage is unavailable.
            }
        });
    });
})();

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

    // Restore the desktop layout before the browser paints any page content.
    try {
        document.documentElement.classList.toggle('workspace-compact',
            localStorage.getItem('wm-sidebar-collapsed') === 'true');
    } catch {
        // Keep the expanded layout when storage is blocked.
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

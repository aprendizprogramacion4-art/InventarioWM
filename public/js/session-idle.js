(() => {
    const options = document.currentScript.dataset;
    let timer;
    let deadline;
    function schedule(seconds) {
        clearTimeout(timer);
        deadline = Date.now() + seconds * 1000;
        timer = setTimeout(check, Math.min(seconds * 1000, 2147483647));
    }
    async function check() {
        clearTimeout(timer);
        try {
            // Another tab may have used the same session. Never renew it by polling.
            const response = await fetch(options.status, {
                cache: 'no-store', redirect: 'manual', headers: { Accept: 'application/json' }
            });
            if (response.type === 'opaqueredirect' || response.status === 401) {
                location.replace(options.login);
                return;
            }
            if (!response.ok) throw new Error();
            const { seconds } = await response.json();
            if (!Number.isFinite(seconds) || seconds < 1) throw new Error();
            schedule(seconds);
        } catch {
            schedule(30);
        }
    }
    schedule(Number(options.seconds));
    window.addEventListener('pageshow', event => {
        if (event.persisted) check();
    });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && Date.now() >= deadline) check();
    });
})();

// Live regions: <div data-live="name" data-live-url="..."> re-fetches its own HTML every few seconds.
// The server answers requests with an `X-Live: name` header with just that fragment.
// A response header `X-Live-Stop: 1` (e.g. a finished run) stops polling. Paused while the tab is hidden.

const INTERVAL_MS = 5000;

function startLive(el) {
    const url = el.dataset.liveUrl || window.location.href;
    let timer = null;
    let busy = false;

    async function refresh() {
        if (busy || document.hidden) return;
        busy = true;
        try {
            const res = await fetch(url, {
                headers: { 'X-Live': el.dataset.live, 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
                credentials: 'same-origin',
            });
            // Logged out (redirect to login) or an error: stop rather than paint a login page into the table.
            if (!res.ok || res.redirected) return stop();
            const html = await res.text();
            if (html !== el.innerHTML) {
                el.innerHTML = html;
                window.Alpine?.initTree(el);
            }
            el.dataset.liveUpdated = new Date().toLocaleTimeString();
            if (res.headers.get('X-Live-Stop') === '1') stop();
        } catch {
            // network blip: try again next tick
        } finally {
            busy = false;
        }
    }

    function stop() {
        clearInterval(timer);
        delete el.dataset.live;
    }

    timer = setInterval(refresh, INTERVAL_MS);
    document.addEventListener('visibilitychange', () => !document.hidden && refresh());
}

document.querySelectorAll('[data-live]').forEach(startLive);

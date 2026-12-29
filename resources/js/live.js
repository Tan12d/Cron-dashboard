// Live regions: <div data-live="name" data-live-url="..."> re-fetches its own HTML every few seconds.
// The server answers requests with an `X-Live: name` header with just that fragment.
// A response header `X-Live-Stop: 1` (e.g. a finished run) stops polling. Paused while the tab is hidden
// and while keyboard focus is inside the region, so a refresh never yanks focus away from the user.

const INTERVAL_MS = 5000;

function announce(message) {
    const region = document.getElementById('live-announcer');
    if (region) region.textContent = message;
}

function startLive(el) {
    const url = el.dataset.liveUrl || window.location.href;
    let timer = null;
    let busy = false;
    let last = null; // previous response; the browser's own innerHTML is normalised, so never compare to that

    async function refresh() {
        if (busy || document.hidden || el.contains(document.activeElement)) return;
        busy = true;
        try {
            const res = await fetch(url, {
                headers: { 'X-Live': el.dataset.live, 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
                credentials: 'same-origin',
            });
            // Logged out (redirect to login) or an error: stop rather than paint a login page into the table.
            if (!res.ok || res.redirected) return stop();
            const html = await res.text();
            if (html !== last) {
                const changed = last !== null;
                last = html;
                el.innerHTML = html;
                window.Alpine?.initTree(el);
                if (changed) announce(`${el.dataset.liveLabel || 'Content'} updated`);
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

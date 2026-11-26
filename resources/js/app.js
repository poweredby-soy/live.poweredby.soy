// Keeps the board live without reloads: fetch fresh markup every few seconds,
// swap it in, and count changed numbers up or down to their new values.

import { renderNotifyButton } from './notifications';

const POLL_MS = 15_000;
// A background tab only needs its icon kept current, and Chrome throttles its timers
// to once a minute anyway.
const HIDDEN_POLL_MS = 60_000;
const COUNT_MS = 900;

const readCounts = (root) =>
    Object.fromEntries([...root.querySelectorAll('[data-count]')].map((el) => [el.dataset.count, parseCount(el.textContent)]));

const parseCount = (text) => Number(text.replace(/[^\d.-]/g, '')) || 0;

function animateCounts(before) {
    document.querySelectorAll('[data-count]').forEach((el) => {
        const from = before[el.dataset.count];
        const to = parseCount(el.textContent);
        if (from === undefined || from === to) return;

        el.classList.add(to > from ? 'count-up' : 'count-down');
        const start = performance.now();
        const step = (now) => {
            const t = Math.min(1, (now - start) / COUNT_MS);
            const eased = 1 - (1 - t) ** 3;
            el.textContent = Math.round(from + (to - from) * eased).toLocaleString('en');
            if (t < 1) requestAnimationFrame(step);
            else setTimeout(() => el.classList.remove('count-up', 'count-down'), 600);
        };
        requestAnimationFrame(step);
    });
}

// The tab icon turns red while anyone is live. Swap whole elements, and only on a
// change: Firefox ignores an href change on an existing icon link.
function swapIcons(fresh) {
    const icons = (doc) => [...doc.querySelectorAll('link[rel="icon"]')];
    if (icons(fresh)[0]?.href === icons(document)[0]?.href) return;
    icons(document).forEach((el) => el.remove());
    document.head.append(...icons(fresh));
}

let lastFetch = 0;

async function refresh() {
    if (document.hidden && Date.now() - lastFetch < HIDDEN_POLL_MS) return;
    lastFetch = Date.now();
    try {
        const response = await fetch(location.href, { headers: { Accept: 'text/html' } });
        if (!response.ok) return;
        const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');
        swapIcons(fresh);
        // Nobody sees the board in a background tab; it catches up when shown again.
        if (document.hidden) return;
        const before = readCounts(document);
        document.title = fresh.title;
        document.body.replaceWith(fresh.body);
        animateCounts(before);
        tick();
        renderNotifyButton();
    } catch {
        // Offline or the server is restarting: keep showing the last good state.
    }
}

const ago = (seconds) => {
    if (seconds < 60) return `${Math.max(0, Math.round(seconds))}s ago`;
    if (seconds < 3600) return `${Math.floor(seconds / 60)}m ago`;
    return `${Math.floor(seconds / 3600)}h ago`;
};

const duration = (seconds) => {
    const m = Math.floor(seconds / 60);
    return m >= 60 ? `${Math.floor(m / 60)}h ${m % 60}m` : `${m}m`;
};

// Clocks that move every second between fetches.
function tick() {
    const now = Date.now() / 1000;
    const lastSync = Number(document.body.dataset.lastSync);
    const updated = document.querySelector('[data-updated]');
    if (updated && lastSync) updated.textContent = `Updated ${ago(now - lastSync)}`;
    document.querySelectorAll('[data-since]').forEach((el) => {
        el.textContent = duration(now - Number(el.dataset.since));
    });
}

setInterval(refresh, POLL_MS);
setInterval(tick, 1000);
document.addEventListener('visibilitychange', () => !document.hidden && refresh());
tick();

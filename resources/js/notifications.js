// Web Push: a footer button subscribes this browser to "<channel> is live"
// notifications, sent by the server whenever a stream starts.

const meta = (name) => document.querySelector(`meta[name="${name}"]`)?.content;

const vapidKey = meta('vapid-public-key');
const registration = vapidKey && 'serviceWorker' in navigator && 'PushManager' in window
    ? navigator.serviceWorker.register('/sw.js')
    : null;

// PushManager wants the VAPID key as bytes; the server hands it out base64url-encoded.
const keyBytes = (base64url) =>
    Uint8Array.from(atob(base64url.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));

const send = (method, body) =>
    fetch('/push-subscriptions', {
        method,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': meta('csrf-token') },
        body: JSON.stringify(body),
    });

async function subscribe(pushManager) {
    const subscription = await pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(vapidKey) });
    const response = await send('POST', {
        ...subscription.toJSON(),
        contentEncoding: (PushManager.supportedContentEncodings ?? ['aes128gcm'])[0],
    });
    if (!response.ok) await subscription.unsubscribe();
}

async function unsubscribe(subscription) {
    await send('DELETE', { endpoint: subscription.endpoint });
    await subscription.unsubscribe();
}

let state = null;

async function loadState() {
    const subscribed = Boolean(await (await registration).pushManager.getSubscription());
    const label = subscribed
        ? 'Notifications on'
        : Notification.permission === 'denied' ? 'Notifications blocked' : 'Notify me when live';
    state = { subscribed, label };
    renderNotifyButton();
}

async function toggle() {
    const { pushManager } = await registration;
    const subscription = await pushManager.getSubscription();
    try {
        await (subscription ? unsubscribe(subscription) : subscribe(pushManager));
    } catch {
        // Permission denied or the push service is unreachable: the label says which state we're in.
    }
    loadState();
}

// The board swaps in fresh markup every few seconds, so call this after each swap.
export function renderNotifyButton() {
    const button = document.querySelector('[data-notify]');
    if (!button || !state) return;

    button.textContent = state.label;
    button.setAttribute('aria-pressed', String(state.subscribed));
    button.hidden = false;
}

if (registration) {
    loadState();
    document.addEventListener('click', (event) => event.target.closest('[data-notify]') && toggle());
}

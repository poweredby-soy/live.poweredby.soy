// Shows "<channel> is live" pushes and opens the stream when one is clicked.

self.addEventListener('push', (event) => {
    const { title, ...options } = event.data.json();
    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    event.waitUntil(self.clients.openWindow(event.notification.data?.url ?? '/'));
});

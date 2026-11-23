// Bukla service worker (served at /sw.js by routes/web.php): shows panel push notifications.
self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch (e) {
        // a payload we cannot read still gets a generic notification
    }

    event.waitUntil(self.registration.showNotification(data.title || 'Bukla', {
        body: data.body || '',
        icon: '/icons/icon-192.png',
        badge: '/icons/icon-192.png',
        data: { url: data.url || '/panel' },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(event.notification.data?.url || '/panel', self.location.origin);
    if (url.origin !== self.location.origin) {
        return; // only ever open our own pages
    }

    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
        const open = windows.find((w) => w.url === url.href);

        return open ? open.focus() : self.clients.openWindow(url.href);
    }));
});

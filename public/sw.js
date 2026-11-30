/**
 * Service worker pour Web Push.
 *
 * Reçoit les notifications push du serveur et les affiche même quand l'onglet
 * est fermé. Au clic, ouvre l'URL portée par la notification.
 */

self.addEventListener('push', function (event) {
    'use strict';

    let data = { title: 'Veldra', body: '', url: '/' };

    try {
        if (event.data) {
            data = event.data.json();
        }
    } catch (e) {
        data.body = event.data ? event.data.text() : '';
    }

    const promise = self.registration.showNotification(data.title, {
        body: data.body,
        icon: data.icon || '/assets/img/icone-192.png',
        badge: data.badge || '/assets/img/icone-192.png',
        data: { url: data.url || '/' },
        vibrate: [100, 50, 100],
    });

    event.waitUntil(promise);
});

self.addEventListener('notificationclick', function (event) {
    'use strict';

    event.notification.close();

    const url = (event.notification.data && event.notification.data.url) || '/';

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (clientList) {
            for (const client of clientList) {
                if (client.url.includes(url) && 'focus' in client) {
                    return client.focus();
                }
            }

            if (clients.openWindow) {
                return clients.openWindow(url);
            }
        }),
    );
});
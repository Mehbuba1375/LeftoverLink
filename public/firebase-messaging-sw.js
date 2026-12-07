importScripts('https://www.gstatic.com/firebasejs/10.14.1/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/10.14.1/firebase-messaging-compat.js');

self.addEventListener('install', () => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

function getFirebaseConfigFromUrl() {
    try {
        const url = new URL(self.location.href);
        const apiKey = url.searchParams.get('apiKey') || '';
        const authDomain = url.searchParams.get('authDomain') || '';
        const projectId = url.searchParams.get('projectId') || '';
        const storageBucket = url.searchParams.get('storageBucket') || '';
        const messagingSenderId = url.searchParams.get('messagingSenderId') || '';
        const appId = url.searchParams.get('appId') || '';

        if (apiKey && projectId && messagingSenderId && appId) {
            const cfg = {
                apiKey,
                projectId,
                messagingSenderId,
                appId,
            };
            if (authDomain) cfg.authDomain = authDomain;
            if (storageBucket) cfg.storageBucket = storageBucket;
            return cfg;
        }
    } catch (e) {
        // Ignore malformed URL parameters
    }

    return null;
}

const config = getFirebaseConfigFromUrl();

if (config && typeof firebase !== 'undefined') {
    if (!firebase.apps.length) {
        firebase.initializeApp(config);
    }

    const messaging = firebase.messaging();

    messaging.onBackgroundMessage((payload) => {
        // Firebase Messaging 10.14.1 automatically displays payloads that include a `notification` block.
        if (payload && payload.notification) {
            return;
        }

        const data = (payload && payload.data) ? payload.data : {};
        const title = data.title || 'LeftoverLink';
        const body = data.body || 'You have a new update.';
        const actionUrl = data.action_url || '/';

        return self.registration.showNotification(title, {
            body,
            data: { action_url: actionUrl },
        });
    });
}

self.addEventListener('notificationclick', (event) => {
    const fcmMsg = event.notification && event.notification.data ? event.notification.data.FCM_MSG : null;
    if (fcmMsg && fcmMsg.fcmOptions && fcmMsg.fcmOptions.link) {
        return;
    }

    event.notification.close();
    const rawTarget = (event.notification.data && event.notification.data.action_url)
        || (fcmMsg && fcmMsg.data && fcmMsg.data.action_url)
        || '/';
    let targetUrl = '/';
    try {
        targetUrl = new URL(rawTarget, self.location.origin).href;
    } catch (e) {
        targetUrl = new URL('/', self.location.origin).href;
    }

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windowClients) => {
            for (const client of windowClients) {
                if (client.url === targetUrl && 'focus' in client) {
                    return client.focus();
                }
            }
            if (clients.openWindow) {
                return clients.openWindow(targetUrl);
            }
            return null;
        })
    );
});

/**
 * Arusha Dream Football Centre - Portal PWA Service Worker
 *
 * - Enables home-screen installation on Android, iOS (16.4+), and Desktop.
 * - Caches static shell assets for instant startup and shows a clean offline
 *   screen if the device drops connectivity at the pitch.
 * - Handles match-finished OS notifications and deep-links straight into
 *   Matches & Results when tapped.
 */

const CACHE_NAME = 'adfc-portal-v2';
const OFFLINE_URL = './offline.html';
const STATIC_ASSETS = [
  './offline.html',
  './assets/portal.css',
  './assets/portal.js',
  './assets/icons/icon-192.png',
  './assets/icons/icon-512.png',
  '../css/font-awesome.min.css'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => {
      return Promise.all(
        STATIC_ASSETS.map((url) =>
          cache.add(url).catch(() => null)
        )
      );
    }).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys
          .filter((key) => key !== CACHE_NAME)
          .map((key) => caches.delete(key))
      )
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;

  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // Never cache dynamic API JSON or PDF endpoints
  if (url.pathname.includes('/portal/api/') || url.pathname.includes('/applicant/pdf.php')) {
    return;
  }

  // Navigation requests (PHP pages): network-first, clean offline screen on failure
  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req).catch(() => caches.match(OFFLINE_URL))
    );
    return;
  }

  // Static portal assets (CSS, JS, icons): stale-while-revalidate for snappy app feel
  if (
    url.pathname.includes('/portal/assets/') ||
    url.pathname.endsWith('/font-awesome.min.css')
  ) {
    event.respondWith(
      caches.match(req).then((cached) => {
        const fetched = fetch(req)
          .then((networkRes) => {
            if (networkRes && networkRes.ok) {
              const copy = networkRes.clone();
              caches.open(CACHE_NAME).then((cache) => cache.put(req, copy));
            }
            return networkRes;
          })
          .catch(() => cached);
        return cached || fetched;
      })
    );
  }
});

// Receive notification requests from portal.js (fires native phone/OS notification)
self.addEventListener('message', (event) => {
  const data = event.data || {};
  if (data.type === 'SHOW_NOTIFICATION' && self.registration && self.registration.showNotification) {
    const title = data.title || 'Arusha Dream FC Portal';
    const options = {
      body: data.body || 'Tap to open the Admin Portal.',
      icon: './assets/icons/icon-192.png',
      badge: './assets/icons/icon-192.png',
      tag: data.tag || 'adfc-portal-alert',
      renotify: Boolean(data.renotify),
      requireInteraction: Boolean(data.requireInteraction),
      vibrate: [180, 90, 180],
      data: {
        url: data.url || './matches.php'
      }
    };
    event.waitUntil(self.registration.showNotification(title, options));
  }
});

// Focus or open the exact target page when the user taps a notification
self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const targetRel = (event.notification.data && event.notification.data.url) || './matches.php';
  const targetUrl = new URL(targetRel, self.registration.scope).href;

  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientsList) => {
      for (const client of clientsList) {
        if (client.url.startsWith(self.registration.scope) && 'focus' in client) {
          client.navigate(targetUrl).catch(() => null);
          return client.focus();
        }
      }
      if (self.clients.openWindow) {
        return self.clients.openWindow(targetUrl);
      }
      return null;
    })
  );
});

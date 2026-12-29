/* Patient Medicine Manager — Lightweight Service Worker
 * Caches ONLY static shell assets and the offline fallback page.
 * Dynamic PHP / MySQL responses are NEVER cached so dose statuses stay real-time.
 */
const CACHE_NAME = 'medmanager-static-v6';

const STATIC_ASSETS = [
  './offline.html',
  './assets/icons/icon-192.png',
  './assets/icons/icon-512.png',
  './assets/icons/icon.svg',
  './manifest.json'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => cache.addAll(STATIC_ASSETS)).catch(() => {})
  );
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys
          .filter((key) => key !== CACHE_NAME)
          .map((key) => caches.delete(key))
      )
    )
  );
  self.clients.claim();
});

self.addEventListener('fetch', (event) => {
  const { request } = event;

  // Never intercept non-GET requests (POST forms, dose toggles, uploads)
  if (request.method !== 'GET') {
    return;
  }

  const url = new URL(request.url);

  // Only handle same-origin requests
  if (url.origin !== self.location.origin) {
    return;
  }

  // Never cache dynamic PHP pages or uploaded prescriptions
  if (url.pathname.endsWith('.php') || url.pathname.includes('/uploads/')) {
    if (request.mode === 'navigate') {
      event.respondWith(
        fetch(request).catch(() => caches.match('./offline.html'))
      );
    }
    return;
  }

  // Cache-first for static assets (CSS, JS, icons, manifest)
  const isStaticAsset =
    url.pathname.includes('/assets/') ||
    url.pathname.endsWith('/manifest.json') ||
    url.pathname.endsWith('/offline.html');

  if (isStaticAsset) {
    event.respondWith(
      caches.match(request).then((cached) => {
        // An address with ?v=... never changes its content
        if (cached && url.search) return cached;
        if (cached) {
          // Refresh cache silently in the background
          fetch(request)
            .then((response) => {
              if (response && response.ok) {
                caches.open(CACHE_NAME).then((cache) => cache.put(request, response));
              }
            })
            .catch(() => {});
          return cached;
        }
        return fetch(request).then((response) => {
          if (response && response.ok) {
            const copy = response.clone();
            // Replaces the copy of an earlier version of the same file
            caches.open(CACHE_NAME).then((cache) =>
              cache.delete(request, { ignoreSearch: true }).then(() => cache.put(request, copy))
            );
          }
          return response;
        });
      })
    );
    return;
  }

  // Navigation fallback for root URL (e.g. /health/)
  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request).catch(() => caches.match('./offline.html'))
    );
  }
});

// Dose alarm sent by the server (cron/send_alarms.php), also while the app is closed
self.addEventListener('push', (event) => {
  let message = {};
  try {
    message = event.data ? event.data.json() : {};
  } catch (e) {}
  event.waitUntil(
    self.registration.showNotification(message.title || 'Time for your medicines', {
      body: message.body || 'Open the app to see your doses.',
      tag: message.tag || 'mm-alarm',
      renotify: true,
      requireInteraction: true,
      vibrate: [400, 150, 400, 150, 400],
      icon: './assets/icons/icon-192.png'
    })
  );
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const today = new URL('modules/dashboard/index.php', self.registration.scope).href;
  event.waitUntil(
    self.clients.matchAll({ type: 'window' }).then((windows) => {
      const open = windows.find((client) => client.url.startsWith(today));
      return open ? open.focus() : self.clients.openWindow(today);
    })
  );
});

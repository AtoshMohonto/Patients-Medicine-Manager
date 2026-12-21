/* Patient Medicine Manager — Lightweight Service Worker
 * Caches ONLY static shell assets and the offline fallback page.
 * Dynamic PHP / MySQL responses are NEVER cached so dose statuses stay real-time.
 */
const CACHE_NAME = 'medmanager-static-v1';

const STATIC_ASSETS = [
  './offline.html',
  './assets/css/style.css',
  './assets/js/app.js',
  './assets/js/medicines.js',
  './assets/js/catalog_autocomplete.js',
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
        if (cached) {
          // Refresh cache silently in the background
          fetch(request)
            .then((response) => {
              if (response && response.ok) {
                caches.open(CACHE_NAME).then((cache) => cache.put(request, response.clone()));
              }
            })
            .catch(() => {});
          return cached;
        }
        return fetch(request).then((response) => {
          if (response && response.ok) {
            const copy = response.clone();
            caches.open(CACHE_NAME).then((cache) => cache.put(request, copy));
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

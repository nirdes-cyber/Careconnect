/* CareConnect Safe PWA Service Worker
 * Security rule: NEVER cache authenticated HTML, PHP APIs, CSRF tokens, or PHI/chat data.
 * Only static fallback + icons/offline shell are cached.
 */
const CACHE_NAME = 'careconnect-static-v6';
const OFFLINE_URL = './offline.html';
const STATIC_ASSETS = [
  OFFLINE_URL,
  '../assets/image/logo.png'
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
      Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k)))
    )
  );
  self.clients.claim();
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;

  // Navigation requests: strictly network-first, offline fallback only
  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req).catch(() => caches.match(OFFLINE_URL))
    );
    return;
  }

  // Static images/icons only: never cache PHP/JSON/HTML responses
  const url = new URL(req.url);
  if (url.origin === self.location.origin && /\.(png|jpg|jpeg|webp|svg|ico|woff2?)$/i.test(url.pathname)) {
    event.respondWith(
      caches.match(req).then((cached) => cached || fetch(req).then((res) => {
        if (res && res.ok) {
          const clone = res.clone();
          caches.open(CACHE_NAME).then((cache) => cache.put(req, clone)).catch(() => {});
        }
        return res;
      }).catch(() => cached))
    );
  }
});

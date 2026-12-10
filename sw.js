/* Insight PWA — service worker leve (rede primeiro nas páginas PHP). */
const CACHE = 'insight-static-v1';
const PRECACHE = [
  './assets/icons/icon-192.png',
  './assets/icons/icon-512.png',
  './manifest.php',
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;

  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // Páginas PHP / API: sempre rede
  if (url.pathname.endsWith('.php') || url.pathname.includes('/api.php')) {
    event.respondWith(fetch(req).catch(() => caches.match('./index.php')));
    return;
  }

  // Estáticos: cache com fallback rede
  event.respondWith(
    caches.match(req).then((cached) => {
      const networked = fetch(req).then((res) => {
        if (res && res.ok && (url.pathname.includes('/assets/') || url.pathname.endsWith('.js') || url.pathname.endsWith('.css'))) {
          const copy = res.clone();
          caches.open(CACHE).then((c) => c.put(req, copy));
        }
        return res;
      }).catch(() => cached);
      return cached || networked;
    })
  );
});

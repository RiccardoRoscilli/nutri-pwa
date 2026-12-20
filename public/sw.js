/*
 * Service worker minimale e conservativo.
 * - Precache SOLO di asset statici pubblici e della pagina offline generica.
 * - Nessuna risposta dinamica (pagine, dati Inertia/JSON) viene mai messa in cache: nessun dato sanitario
 *   in Cache Storage. Le navigazioni vanno sempre in rete; offline si mostra /offline.html.
 * - L'aggiornamento si attiva solo quando la pagina lo chiede (SKIP_WAITING), dopo l'eventuale conferma.
 */
const VERSION = 'v2';
const CACHE = `nutri-static-${VERSION}`;
const PRECACHE = ['/offline.html', '/manifest.webmanifest', '/icons/icon-192.png', '/icons/icon-512.png'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((c) => c.addAll(PRECACHE)));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'SKIP_WAITING') self.skipWaiting();
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    if (req.mode === 'navigate') {
        event.respondWith(fetch(req).catch(() => caches.match('/offline.html')));
        return;
    }
    // Asset di build con hash: cache-first (immutabili, pubblici, senza dati personali).
    if (url.pathname.startsWith('/build/assets/') || PRECACHE.includes(url.pathname)) {
        event.respondWith(caches.match(req).then((hit) => hit || fetch(req).then((res) => {
            if (res.ok) { const copy = res.clone(); caches.open(CACHE).then((c) => c.put(req, copy)); }
            return res;
        })));
    }
});

// Web Push: testo generico, nessun dato sanitario; il deep link richiede login.
self.addEventListener('push', (event) => {
    let data = {};
    try { data = event.data ? event.data.json() : {}; } catch (e) { /* ignora */ }
    event.waitUntil(self.registration.showNotification(data.title || 'Dott.ssa Patrizia Roscilli', {
        body: data.body || 'Hai un promemoria.', icon: '/icons/icon-192.png', data: { url: data.url || '/' },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    event.waitUntil(self.clients.openWindow(event.notification.data.url || '/'));
});

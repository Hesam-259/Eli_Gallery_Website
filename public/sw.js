/* Eli Gallery service worker
 * Self-hosted static assets only. It caches public static assets and the
 * offline page. It never caches account, checkout, payment, admin, support,
 * cart, login, media/private or other dynamic/authenticated responses, and
 * never handles non-GET requests. The storefront still needs the server for
 * products, cart, checkout, account and admin operations.
 */
const VERSION = 'eli-v2';
const STATIC_CACHE = `${VERSION}-static`;
const OFFLINE_URL = '/offline.html';
const PRIVATE_PREFIXES = [
    '/account', '/admin', '/checkout', '/payment', '/cart', '/login', '/install',
    '/media/', '/livewire', '/support', '/order', '/track', '/api/', '/newsletter', '/logout',
];

const STATIC_ASSETS = [
    OFFLINE_URL,
    '/manifest.webmanifest',
    '/favicon.ico',
    '/images/placeholder.svg',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
    '/icons/apple-touch-icon.png',
    '/fonts/Vazirmatn-Regular.woff2',
    '/fonts/Vazirmatn-Medium.woff2',
    '/fonts/Vazirmatn-SemiBold.woff2',
    '/fonts/Vazirmatn-Bold.woff2',
    '/fonts/PlayfairDisplay-400.woff2',
    '/fonts/PlayfairDisplay-600.woff2',
    '/images/demo/hero.jpg',
    '/images/demo/coat.jpg',
    '/images/demo/dress.jpg',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE).then((cache) => cache.addAll(STATIC_ASSETS)).then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys.filter((key) => key !== STATIC_CACHE).map((key) => caches.delete(key))
            ))
            .then(() => self.clients.claim())
    );
});

function isPrivate(url) {
    return PRIVATE_PREFIXES.some((prefix) => url.pathname === prefix || url.pathname.startsWith(prefix + '/') || (prefix.endsWith('/') && url.pathname.startsWith(prefix)));
}

function isCacheableStatic(url) {
    return ['/build/', '/fonts/', '/icons/', '/images/'].some((prefix) => url.pathname.startsWith(prefix));
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;
    if (isPrivate(url)) return;

    if (isCacheableStatic(url)) {
        event.respondWith(
            caches.match(request).then((cached) => cached || fetch(request).then((response) => {
                if (response.ok && response.type === 'basic') {
                    const copy = response.clone();
                    caches.open(STATIC_CACHE).then((cache) => cache.put(request, copy));
                }
                return response;
            }))
        );
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() => caches.match(OFFLINE_URL))
        );
    }
});

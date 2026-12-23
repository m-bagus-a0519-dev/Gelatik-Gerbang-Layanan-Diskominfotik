/**
 * Service Worker PWA Gelatik (aman untuk sesi Inertia/cookie, docs/17 §5):
 * - Hanya menyimpan aset statis hasil build (/build/assets/*), ikon, dan /offline.html.
 * - Tidak pernah menyimpan halaman terautentikasi, respons X-Inertia JSON, atau berkas unduhan privat.
 * - Pembersihan cache saat logout tetap mempertahankan/mengisi ulang /offline.html agar mode luring selalu ramah.
 */
const CACHE_NAME = 'gelatik-static-v5';
const PRECACHE = ['/offline.html', '/favicon.svg', '/icons/icon-192.png', '/icons/icon-512.png'];

const OFFLINE_FALLBACK_HTML = '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sedang luring</title></head><body style="font-family:system-ui,sans-serif;background:#f4f6fa;color:#16213a;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:16px"><div style="max-width:360px;background:#fff;border:1px solid #e3e7ee;border-radius:16px;padding:24px;text-align:center"><h1 style="margin:0 0 8px;font-size:18px">Anda sedang luring</h1><p style="margin:0 0 16px;font-size:14px;color:#5b6478">Sambungkan internet untuk membuka Gelatik.</p><button onclick="location.reload()" style="width:100%;padding:12px;border:0;border-radius:12px;background:#13213f;color:#fff;font-weight:600;font-size:14px">Coba lagi</button></div></body></html>';

self.addEventListener('install', (event) => {
    // Jangan skipWaiting otomatis: versi baru diaktifkan lewat tombol "Muat ulang" (docs/14 §6).
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => cache.addAll(PRECACHE)),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('message', (event) => {
    if (!event.data) return;
    if (event.data.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
    if (event.data.type === 'CLEAR_CACHES') {
        event.waitUntil(
            caches.keys()
                .then((keys) => Promise.all(keys.map((k) => caches.delete(k))))
                .then(() => caches.open(CACHE_NAME).then((cache) => cache.addAll(PRECACHE).catch(() => {}))),
        );
    }
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;

    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    // Jangan pernah cache respons Inertia atau berkas privat.
    if (req.headers.get('X-Inertia') || /^\/(lampiran|hasil|keluaran|template|admin)\//.test(url.pathname)) {
        return;
    }

    // Strategi Cache-First khusus untuk aset statis hasil build Vite dan ikon publik.
    const isStaticAsset = url.pathname.startsWith('/build/assets/')
        || url.pathname.startsWith('/icons/')
        || url.pathname === '/favicon.svg'
        || url.pathname === '/offline.html';

    if (isStaticAsset) {
        event.respondWith(
            caches.match(req).then((hit) => hit || fetch(req).then((res) => {
                if (res && res.ok && res.type === 'basic') {
                    const copy = res.clone();
                    caches.open(CACHE_NAME).then((cache) => cache.put(req, copy));
                }
                return res;
            })),
        );
        return;
    }

    // Navigasi halaman: selalu jaringan dulu, jatuh ke /offline.html (atau fallback HTML) bila luring.
    if (req.mode === 'navigate') {
        event.respondWith(
            fetch(req).catch(() =>
                caches.match('/offline.html').then((res) => res || new Response(OFFLINE_FALLBACK_HTML, {
                    status: 503,
                    headers: { 'Content-Type': 'text/html; charset=UTF-8' },
                })),
            ),
        );
    }
});

// Notifikasi perangkat (docs/14 §4). Isinya hanya jenis kabar, nomor tiket, dan nama layanan.
self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch {
        // Isi tidak terbaca: tetap tampilkan kabar umum, karena peramban mewajibkan setiap push terlihat.
    }
    const url = typeof data.url === 'string' && data.url.startsWith('/') ? data.url : '/beranda';
    event.waitUntil(Promise.all([
        self.registration.showNotification(data.title || 'Ada kabar baru', { body: data.body || 'Buka portal untuk membacanya', icon: '/icons/icon-192.png', badge: '/icons/icon-192.png', tag: url, data: { url } }),
        self.navigator.setAppBadge && data.badge ? self.navigator.setAppBadge(data.badge).catch(() => {}) : null,
    ]));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(event.notification.data?.url || '/beranda', self.location.origin).href;
    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
        const open = list.find((c) => c.url.startsWith(self.location.origin));
        return open ? open.focus().then((c) => c.navigate(url)) : self.clients.openWindow(url);
    }));
});

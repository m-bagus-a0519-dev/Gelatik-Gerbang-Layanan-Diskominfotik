/**
 * Pengelola Service Worker PWA:
 * - deteksi versi baru (worker berstatus waiting) dan pemicu SKIP_WAITING lewat tombol Muat ulang;
 * - pembersihan cache saat logout (CLEAR_CACHES);
 * - pemberitahuan jaringan terputus saat navigasi Inertia gagal karena luring.
 */

let waitingWorker: ServiceWorker | null = null;
const updateListeners = new Set<() => void>();

export function hasPwaUpdate(): boolean {
    return waitingWorker !== null;
}

export function onPwaUpdate(cb: () => void): () => void {
    updateListeners.add(cb);
    if (waitingWorker) cb();
    return () => {
        updateListeners.delete(cb);
    };
}

function notifyUpdate(worker: ServiceWorker | null) {
    waitingWorker = worker;
    if (worker) {
        updateListeners.forEach((fn) => fn());
    }
}

export function applyPwaUpdate(): void {
    if (waitingWorker) {
        waitingWorker.postMessage({ type: 'SKIP_WAITING' });
        waitingWorker = null;
    } else if (typeof window !== 'undefined') {
        window.location.reload();
    }
}

/** Hapus cache SW saat pengguna keluar agar tidak ada sisa data statis sesi sebelumnya. */
export function clearPwaCaches(): void {
    if (typeof navigator === 'undefined' || !('serviceWorker' in navigator)) return;
    const ctrl = navigator.serviceWorker.controller;
    if (ctrl) {
        ctrl.postMessage({ type: 'CLEAR_CACHES' });
    }
    navigator.serviceWorker.getRegistration().then((reg) => {
        reg?.active?.postMessage({ type: 'CLEAR_CACHES' });
    }).catch(() => {});
}

export function registerPwaServiceWorker(): void {
    if (typeof window === 'undefined' || !('serviceWorker' in navigator)) return;
    if (!window.isSecureContext && window.location.hostname !== 'localhost' && window.location.hostname !== '127.0.0.1') return;

    let refreshing = false;
    navigator.serviceWorker.addEventListener('controllerchange', () => {
        if (refreshing) return;
        refreshing = true;
        window.location.reload();
    });

    window.addEventListener('load', () => {
        navigator.serviceWorker
            .register('/sw.js', { scope: '/' })
            .then((reg) => {
                if (reg.waiting) notifyUpdate(reg.waiting);
                reg.addEventListener('updatefound', () => {
                    const installing = reg.installing;
                    if (!installing) return;
                    installing.addEventListener('statechange', () => {
                        if (installing.state === 'installed' && navigator.serviceWorker.controller) {
                            notifyUpdate(installing);
                        }
                    });
                });
            })
            .catch(() => {
                // Abaikan bila SW diblokir kebijakan peramban lokal.
            });
    });
}

import { hasNativePush, nativePlatform, registerNativePush } from './shell';

/**
 * Langganan notifikasi perangkat ini (docs/14 §3–4): mendaftar setelah izin diberikan, mencocokkan ulang dengan server
 * setiap aplikasi dibuka, dan berhenti saat pengguna keluar. Kunci publik ada di <meta name="push-key"> bila superadmin
 * sudah menyalakan notifikasi.
 */

let nativeToken: string | null = null;

const meta = (name: string) => (typeof document === 'undefined' ? '' : document.querySelector<HTMLMetaElement>(`meta[name="${name}"]`)?.content ?? '');

export const pushKey = (): string => meta('push-key');

/** Perangkat ini bisa menerima notifikasi dari portal. */
export function pushSupported(): boolean {
    if (hasNativePush()) return true;
    return pushKey() !== '' && typeof navigator !== 'undefined' && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
}

async function send(method: 'POST' | 'DELETE', body: object): Promise<void> {
    const xsrf = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '';
    await fetch('/akun/push', {
        method, credentials: 'same-origin', keepalive: true, body: JSON.stringify(body),
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(xsrf) },
    });
}

const toBytes = (b64: string) => Uint8Array.from(atob(b64.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));

function sameKey(sub: PushSubscription, key: Uint8Array): boolean {
    const have = sub.options.applicationServerKey;
    if (!have) return true;
    const a = new Uint8Array(have);
    return a.length === key.length && a.every((v, i) => v === key[i]);
}

/** Pastikan langganan ada dan tercatat di server. Tidak pernah memunculkan kotak izin. */
export async function syncPush(): Promise<boolean> {
    try {
        const platform = nativePlatform();
        if (hasNativePush() && platform) {
            await registerNativePush(false, (token) => { nativeToken = token; void send('POST', { platform, endpoint: token }); });
            return true;
        }
        if (!pushSupported() || Notification.permission !== 'granted') return false;
        const key = toBytes(pushKey());
        const reg = await navigator.serviceWorker.ready;
        let sub = await reg.pushManager.getSubscription();
        if (sub && !sameKey(sub, key)) {
            await sub.unsubscribe();
            sub = null;
        }
        sub ??= await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
        const { endpoint, keys } = sub.toJSON();
        await send('POST', { platform: 'web', endpoint, keys });
        return true;
    } catch {
        return false; // Layanan push tidak terjangkau; dicoba lagi saat aplikasi dibuka berikutnya.
    }
}

/** Minta izin lewat aplikasi pembungkus. */
export async function requestNative(): Promise<'granted' | 'denied' | 'default'> {
    const platform = nativePlatform()!;
    return registerNativePush(true, (token) => { nativeToken = token; void send('POST', { platform, endpoint: token }); });
}

/** Hentikan notifikasi untuk akun ini di perangkat ini, dipakai saat keluar. */
export async function stopPush(): Promise<void> {
    try {
        if (nativeToken) return await send('DELETE', { endpoint: nativeToken });
        if (!('serviceWorker' in navigator)) return;
        const sub = await (await navigator.serviceWorker.getRegistration())?.pushManager?.getSubscription();
        if (sub) await send('DELETE', { endpoint: sub.endpoint });
    } catch {
        // Keluar tetap dilanjutkan walau jaringan bermasalah.
    }
}

/** Angka di ikon aplikasi. */
export function setBadge(count: number): void {
    const nav = navigator as Navigator & { setAppBadge?: (n: number) => Promise<void>; clearAppBadge?: () => Promise<void> };
    (count > 0 ? nav.setAppBadge?.(count) : nav.clearAppBadge?.())?.catch(() => {});
}

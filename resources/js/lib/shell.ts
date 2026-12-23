/**
 * Jembatan ke aplikasi pembungkus Android/iOS (docs/15). Cangkang dikenali dari User-Agent "Gelatik-App/…"; di sana
 * ajakan pasang disembunyikan dan izin notifikasi diminta lewat plugin PushNotifications milik Capacitor.
 */

interface PushPlugin {
    checkPermissions: () => Promise<{ receive: string }>;
    requestPermissions: () => Promise<{ receive: string }>;
    register: () => Promise<void>;
    addListener: (event: string, cb: (data: never) => void) => unknown;
}

export function nativePlatform(): 'android' | 'ios' | null {
    const m = typeof navigator === 'undefined' ? null : navigator.userAgent.match(/Gelatik-App\/[\w.]+ \((android|ios)\)/);
    return m ? (m[1] as 'android' | 'ios') : null;
}

function plugin(): PushPlugin | null {
    return (window as unknown as { Capacitor?: { Plugins?: { PushNotifications?: PushPlugin } } }).Capacitor?.Plugins?.PushNotifications ?? null;
}

export const hasNativePush = (): boolean => nativePlatform() !== null && plugin() !== null;

/** Minta izin (bila `ask`) lalu daftar ke FCM. Token dikirim lewat `onToken`; ketukan notifikasi membuka halamannya. */
export async function registerNativePush(ask: boolean, onToken: (token: string) => void): Promise<'granted' | 'denied' | 'default'> {
    const p = plugin();
    if (!p) return 'default';
    const { receive } = await (ask ? p.requestPermissions() : p.checkPermissions());
    if (receive !== 'granted') return receive === 'denied' ? 'denied' : 'default';
    p.addListener('registration', ((t: { value: string }) => onToken(t.value)) as never);
    p.addListener('pushNotificationActionPerformed', ((e: { notification?: { data?: { url?: string } } }) => {
        const url = e.notification?.data?.url;
        if (url?.startsWith('/')) window.location.assign(url);
    }) as never);
    await p.register();
    return 'granted';
}

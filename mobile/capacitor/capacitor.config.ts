import type { CapacitorConfig } from '@capacitor/cli';

/** Cangkang memuat portal langsung. Penanda User-Agent dibaca App\Support\NativeShell dan resources/js/lib/shell.ts. */
const config: CapacitorConfig = {
    appId: 'id.go.lampungprov.gelatik',
    appName: 'Gelatik',
    webDir: 'www',
    server: { url: 'https://ALAMAT-PORTAL', cleartext: false, allowNavigation: ['ALAMAT-PORTAL'], errorPath: 'luring.html' },
    android: { appendUserAgent: 'Gelatik-App/1.0 (android)' },
    ios: { appendUserAgent: 'Gelatik-App/1.0 (ios)' },
    plugins: { PushNotifications: { presentationOptions: ['badge', 'sound', 'alert'] } },
};

export default config;

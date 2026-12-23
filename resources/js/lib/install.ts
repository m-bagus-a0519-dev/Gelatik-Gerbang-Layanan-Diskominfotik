/**
 * Logika pemasangan PWA (docs/14 §2):
 * menangkap beforeinstallprompt, mendeteksi mode terpasang (standalone/appinstalled),
 * dan menjalankan 4 perilaku satu tombol install():
 * 1) kotak instal Chrome/Edge, 2) panduan iPhone/iPad, 3) peringatan browser dalam aplikasi (WhatsApp, dsb.),
 * 4) panduan manual (menu ⋮).
 */

import { nativePlatform } from './shell';

interface BeforeInstallPromptEvent extends Event {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

export type InstallOutcome = 'prompted' | 'ios' | 'in_app' | 'manual';

const INSTALLED_KEY = 'pwaTerpasang';
let deferredPrompt: BeforeInstallPromptEvent | null = null;
const listeners = new Set<() => void>();

function notify() {
    listeners.forEach((fn) => fn());
}

export function onInstallChange(cb: () => void): () => void {
    listeners.add(cb);
    return () => {
        listeners.delete(cb);
    };
}

export function initInstallCapture(): void {
    if (typeof window === 'undefined') return;
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferredPrompt = e as BeforeInstallPromptEvent;
        notify();
    });
    window.addEventListener('appinstalled', () => {
        deferredPrompt = null;
        try {
            window.localStorage.setItem(INSTALLED_KEY, '1');
        } catch {
            // Abaikan bila localStorage tidak tersedia.
        }
        notify();
    });
}

/** Halaman ini sedang dibuka dari aplikasi terpasang atau cangkang, bukan dari tab peramban. */
export function isAppWindow(): boolean {
    if (typeof window === 'undefined') return false;
    const nav = window.navigator as Navigator & { standalone?: boolean };
    return nativePlatform() !== null || window.matchMedia?.('(display-mode: standalone)').matches || nav.standalone === true;
}

export function isStandalone(): boolean {
    if (typeof window === 'undefined') return false;
    if (isAppWindow()) return true;
    try {
        return window.localStorage.getItem(INSTALLED_KEY) === '1';
    } catch {
        return false;
    }
}

export function isMobileViewport(): boolean {
    if (typeof window === 'undefined') return false;
    return window.matchMedia?.('(max-width: 768px)').matches ?? false;
}

export function isInAppBrowser(): boolean {
    if (typeof navigator === 'undefined') return false;
    return /FBAN|FBAV|Instagram|Line\/|WhatsApp|Telegram|wv\)/i.test(navigator.userAgent);
}

export function isIpad(): boolean {
    if (typeof navigator === 'undefined') return false;
    const ua = navigator.userAgent;
    return /iPad/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
}

export function isIos(): boolean {
    if (typeof navigator === 'undefined') return false;
    const ua = navigator.userAgent;
    return /iPhone|iPod|CriOS|FxiOS/i.test(ua) || isIpad();
}

export function hasNativePrompt(): boolean {
    return deferredPrompt !== null;
}

/** Satu pintu perilaku tombol "Pasang aplikasi" (4 kasus docs/14 §2). */
export async function install(): Promise<InstallOutcome> {
    if (deferredPrompt) {
        const promptEvent = deferredPrompt;
        deferredPrompt = null;
        try {
            await promptEvent.prompt();
            const choice = await promptEvent.userChoice;
            if (choice.outcome === 'accepted') {
                try {
                    window.localStorage.setItem(INSTALLED_KEY, '1');
                } catch {
                    // Abaikan.
                }
            }
            notify();
            return 'prompted';
        } catch {
            notify();
        }
    }
    if (isInAppBrowser()) {
        return 'in_app';
    }
    if (isIos()) {
        return 'ios';
    }
    return 'manual';
}

export function isDismissedForSession(key: string): boolean {
    try {
        return typeof window !== 'undefined' && window.sessionStorage.getItem(key) === '1';
    } catch {
        return false;
    }
}

export function dismissForSession(key: string): void {
    try {
        if (typeof window !== 'undefined') {
            window.sessionStorage.setItem(key, '1');
        }
    } catch {
        // Abaikan.
    }
}

export function undismiss(key: string): void {
    try {
        window.sessionStorage.removeItem(key);
    } catch {
        // Abaikan.
    }
}

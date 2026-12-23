/**
 * Pembantu status & permintaan izin notifikasi (docs/14 §3):
 * membedakan default (belum dijawab), granted (diizinkan), dan denied (diblokir),
 * mendeteksi kotak izin senyap Chrome (< 300ms tetap default), dan memberi panduan buka blokir per peramban.
 */

import { isAppWindow, isIos } from './install';
import { pushKey, pushSupported, requestNative, syncPush } from './push';
import { hasNativePush } from './shell';

export type NotifStatus = 'default' | 'granted' | 'denied' | 'unsupported';

let nativeStatus: NotifStatus = 'granted';

export function getNotificationStatus(): NotifStatus {
    // Di iPhone tanpa pemasangan, push memang belum ada; tetap "default" supaya ajakan memasang tampil.
    if (typeof window === 'undefined' || (!pushSupported() && !(pushKey() && isIos() && !isAppWindow()))) {
        return 'unsupported';
    }
    if (hasNativePush()) return nativeStatus;
    if (!('Notification' in window)) return 'default';
    return Notification.permission as NotifStatus;
}

export async function requestNotificationPermission(): Promise<{ status: NotifStatus; suppressed: boolean }> {
    if (typeof window === 'undefined' || (!hasNativePush() && !('Notification' in window))) {
        return { status: 'unsupported', suppressed: false };
    }
    if (hasNativePush()) {
        nativeStatus = await requestNative();
        return { status: nativeStatus, suppressed: false };
    }
    const before = performance.now();
    try {
        const result = (await Notification.requestPermission()) as NotifStatus;
        const elapsed = performance.now() - before;
        if (result === 'granted') void syncPush();
        // Jika Chrome menahan kotak izin (setelah ±3x diabaikan), janji selesai < 300ms dengan status tetap default.
        return { status: result, suppressed: result === 'default' && elapsed < 300 };
    } catch {
        return { status: getNotificationStatus(), suppressed: false };
    }
}

export function browserUnblockGuide(): { title: string; steps: string[] } {
    if (typeof navigator === 'undefined') {
        return {
            title: 'Cara mengaktifkan notifikasi',
            steps: ['Buka pengaturan izin situs di bilah alamat peramban.', 'Ubah Notifikasi menjadi Izinkan, lalu muat ulang halaman.'],
        };
    }
    const ua = navigator.userAgent;
    if (/iPhone|iPad|iPod/i.test(ua)) {
        return {
            title: 'Aktifkan notifikasi di iPhone / iPad',
            steps: [
                'Pastikan aplikasi sudah dipasang ke Layar Utama (notifikasi iOS hanya aktif di aplikasi terpasang).',
                'Buka Pengaturan iPhone → Notifikasi → pilih aplikasi portal ini.',
                'Nyalakan "Izinkan Notifikasi", lalu kembali ke aplikasi dan ketuk "Saya sudah mengizinkan".',
            ],
        };
    }
    if (/SamsungBrowser/i.test(ua)) {
        return {
            title: 'Aktifkan notifikasi di Samsung Internet',
            steps: [
                'Ketuk ikon gembok di samping alamat situs pada bilah alamat.',
                'Pilih Izin → Notifikasi → aktifkan Izinkan.',
                'Kembali ke halaman ini dan ketuk "Saya sudah mengizinkan".',
            ],
        };
    }
    if (/Android/i.test(ua)) {
        return {
            title: 'Aktifkan notifikasi di Chrome Android',
            steps: [
                'Ketuk ikon pengaturan situs (gembok / penggeser) di sebelah kiri alamat situs.',
                'Pilih Izin → Notifikasi → aktifkan.',
                'Kembali ke halaman ini dan ketuk "Saya sudah mengizinkan".',
            ],
        };
    }
    return {
        title: 'Aktifkan notifikasi di peramban komputer',
        steps: [
            'Klik ikon gembok atau pengaturan situs di sebelah kiri bilah alamat.',
            'Ubah izin Notifikasi dari "Blokir" menjadi "Izinkan".',
            'Klik "Saya sudah mengizinkan" atau muat ulang halaman.',
        ],
    };
}

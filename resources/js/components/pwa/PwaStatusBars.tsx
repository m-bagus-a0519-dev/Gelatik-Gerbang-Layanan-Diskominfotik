import { usePage } from '@inertiajs/react';
import { Bell, BellOff, Download, RefreshCw, WifiOff, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useBrand } from '@/components/Brand';
import { InstallGuideSheet, InstallPromptSheet } from '@/components/pwa/InstallFlow';
import { BottomSheet } from '@/components/ui/bottom-sheet';
import { Button } from '@/components/ui/button';
import { dismissForSession, install, isDismissedForSession, isIos, isStandalone, onInstallChange, type InstallOutcome } from '@/lib/install';
import { browserUnblockGuide, getNotificationStatus, requestNotificationPermission, type NotifStatus } from '@/lib/notifications-permission';
import { setBadge, syncPush } from '@/lib/push';
import { applyPwaUpdate, hasPwaUpdate, onPwaUpdate } from '@/lib/pwa';
import type { SharedProps } from '@/types';

/**
 * Peringatan mengambang (floating toast) PWA yang ringkas:
 * - Hanya SATU peringatan tampil pada satu waktu dengan prioritas:
 *   notifikasi diblokir > aplikasi belum dipasang (HP) > notifikasi belum aktif (HP).
 * - Mengambang tanpa mendorong isi halaman; tombol tutup (×) menyembunyikan sementara
 *   dan muncul lagi saat halaman dimuat ulang bila status belum berubah; ajakan pasang baru muncul lagi di kunjungan berikutnya.
 * - Ajakan pasang dan notifikasi tidak tampil di halaman yang diisi (formulir pengajuan dan permohonan).
 */

let synced = false;

export function PwaStatusBars({ authenticated, signingIn = false }: { authenticated: boolean; signingIn?: boolean }) {
    const brand = useBrand();
    const { props, url } = usePage<SharedProps>();
    const unread = props.notifications?.unread ?? 0;
    // Halaman yang diisi: pita bawah di HP menutupi tombol Lanjut dan Kirim.
    const onForm = /\/ajukan|^\/permohonan\/\d+/.test(url);
    const [offline, setOffline] = useState(() => (typeof navigator !== 'undefined' ? !navigator.onLine : false));
    const [updateReady, setUpdateReady] = useState(() => hasPwaUpdate());
    const [installed, setInstalled] = useState(() => isStandalone());
    const [notifStatus, setNotifStatus] = useState<NotifStatus>(() => getNotificationStatus());

    // State per muatan halaman (bukan sessionStorage): bisa di-close, lalu muncul lagi saat reload bila belum beres.
    const [closed, setClosed] = useState(false);
    // Ajakan pasang yang ditutup baru muncul lagi di kunjungan berikutnya (docs/14 §1).
    const [installClosed, setInstallClosed] = useState(() => isDismissedForSession('pwaBannerDismissed'));

    const [installGuide, setInstallGuide] = useState<Exclude<InstallOutcome, 'prompted'> | null>(null);
    const [unblockOpen, setUnblockOpen] = useState(false);

    useEffect(() => {
        const goOffline = () => setOffline(true);
        const goOnline = () => setOffline(false);
        const refreshNotif = () => setNotifStatus(getNotificationStatus());
        window.addEventListener('offline', goOffline);
        window.addEventListener('online', goOnline);
        window.addEventListener('pwa:offline-error', goOffline);
        window.addEventListener('focus', refreshNotif);
        const offUpdate = onPwaUpdate(() => setUpdateReady(true));
        const offInstall = onInstallChange(() => setInstalled(isStandalone()));
        return () => {
            window.removeEventListener('offline', goOffline);
            window.removeEventListener('online', goOnline);
            window.removeEventListener('pwa:offline-error', goOffline);
            window.removeEventListener('focus', refreshNotif);
            offUpdate();
            offInstall();
        };
    }, []);

    // Cocokkan langganan dengan server sekali per muatan halaman, tanpa memunculkan kotak izin.
    useEffect(() => {
        if (!authenticated || synced) return;
        synced = true;
        void syncPush();
    }, [authenticated]);
    useEffect(() => { if (authenticated) setBadge(unread); }, [authenticated, unread]);

    const triggerInstall = async () => {
        const res = await install();
        if (res !== 'prompted') setInstallGuide(res);
    };

    const triggerNotif = async () => {
        if (isIos() && !installed) {
            await triggerInstall();
            return;
        }
        const res = await requestNotificationPermission();
        setNotifStatus(res.status);
        if (res.suppressed || res.status === 'denied') {
            setUnblockOpen(true);
        }
    };

    const guide = browserUnblockGuide();

    const showBlocked = authenticated && !closed && notifStatus === 'denied';
    const showInstall = authenticated && !onForm && !installClosed && !showBlocked && !installed;
    const showNotifDefault = authenticated && !closed && !onForm && !showBlocked && installed && notifStatus === 'default';

    return (
        <>
            {offline && (
                <div role="status" className="fixed inset-x-3 top-3 z-50 mx-auto flex max-w-md items-center gap-2 rounded-full bg-slate-900/95 px-3.5 py-2 text-xs font-medium text-white shadow-lift backdrop-blur">
                    <WifiOff className="size-3.5 shrink-0 text-gold-400" />
                    <span className="truncate">Anda sedang luring. Data tidak disimpan di perangkat ini.</span>
                </div>
            )}

            {updateReady && (
                <div role="status" className="fixed inset-x-3 top-3 z-50 mx-auto flex max-w-sm items-center justify-between gap-2.5 rounded-full bg-brand-900/95 px-3.5 py-2 text-xs text-white shadow-lift backdrop-blur">
                    <span>Versi baru tersedia.</span>
                    <button type="button" onClick={applyPwaUpdate} className="inline-flex items-center gap-1 rounded-full bg-gold-400 px-2.5 py-1 text-[11px] font-bold text-brand-950">
                        <RefreshCw className="size-3" /> Muat ulang
                    </button>
                </div>
            )}

            {/* Peringatan mengambang ramping: Notifikasi diblokir */}
            {showBlocked && (
                <div
                    role="alert"
                    data-notif-blocked-banner
                    className="fixed inset-x-3 bottom-[72px] z-40 mx-auto flex max-w-md items-center gap-2.5 rounded-2xl border border-rose-200/90 bg-white/95 px-3 py-2 text-xs text-[#8A1F1F] shadow-lift backdrop-blur md:inset-x-auto md:bottom-auto md:right-5 md:top-[72px] md:max-w-sm"
                >
                    <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-[#FDECEC]">
                        <BellOff className="size-3.5 text-[#8A1F1F]" />
                    </span>
                    <div className="min-w-0 flex-1 leading-snug">
                        <p className="font-bold">Notifikasi diblokir</p>
                        <p className="mt-0.5 text-[11px] text-[#8A1F1F]/80">Aktifkan untuk memantau progres permohonan Anda</p>
                    </div>
                    <button
                        type="button"
                        onClick={() => setUnblockOpen(true)}
                        className="shrink-0 rounded-lg bg-[#8A1F1F] px-2.5 py-1.5 text-[11px] font-bold text-white hover:opacity-90"
                    >
                        Aktifkan
                    </button>
                    <button
                        type="button"
                        aria-label="Tutup peringatan"
                        onClick={() => setClosed(true)}
                        className="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                    >
                        <X className="size-3.5" />
                    </button>
                </div>
            )}

            {/* Peringatan mengambang ramping (khusus HP): Belum dipasang */}
            {showInstall && (
                <div
                    data-pwa-install-banner
                    className="fixed inset-x-3 bottom-[72px] z-40 mx-auto flex max-w-md items-center gap-2 rounded-2xl border border-gold-300/80 bg-white/95 px-3 py-2 text-xs text-brand-950 shadow-lift backdrop-blur md:hidden"
                >
                    <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-gold-100">
                        <Download className="size-3.5 text-brand-900" />
                    </span>
                    <span className="min-w-0 flex-1 truncate font-medium">
                        {isIos() ? 'Pasang ke layar utama iPhone' : `Pasang ${brand.name} di HP`}
                    </span>
                    <button
                        type="button"
                        onClick={triggerInstall}
                        className="shrink-0 rounded-lg bg-brand-900 px-2.5 py-1 text-[11px] font-bold text-gold-400"
                    >
                        Pasang
                    </button>
                    <button
                        type="button"
                        aria-label="Tutup peringatan pasang"
                        onClick={() => { dismissForSession('pwaBannerDismissed'); setInstallClosed(true); }}
                        className="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                    >
                        <X className="size-3.5" />
                    </button>
                </div>
            )}

            {/* Peringatan mengambang ramping (khusus HP): Notifikasi belum aktif */}
            {showNotifDefault && (
                <div
                    data-notif-default-banner
                    className="fixed inset-x-3 bottom-[72px] z-40 mx-auto flex max-w-md items-center gap-2 rounded-2xl border border-brand-200 bg-white/95 px-3 py-2 text-xs text-brand-900 shadow-lift backdrop-blur md:hidden"
                >
                    <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-brand-50">
                        <Bell className="size-3.5 text-brand-700" />
                    </span>
                    <span className="min-w-0 flex-1 truncate font-medium">Notifikasi belum aktif</span>
                    <button
                        type="button"
                        onClick={triggerNotif}
                        className="shrink-0 rounded-lg bg-brand-900 px-2.5 py-1 text-[11px] font-bold text-white"
                    >
                        Aktifkan
                    </button>
                    <button
                        type="button"
                        aria-label="Tutup pengingat notifikasi"
                        onClick={() => setClosed(true)}
                        className="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                    >
                        <X className="size-3.5" />
                    </button>
                </div>
            )}

            <InstallPromptSheet paused={signingIn || onForm} />
            <InstallGuideSheet outcome={installGuide} onClose={() => setInstallGuide(null)} />

            <BottomSheet
                open={unblockOpen}
                onOpenChange={setUnblockOpen}
                title={guide.title}
                description="Setelah izin diubah di pengaturan peramban, tekan tombol periksa ulang."
                footer={
                    <>
                        <Button variant="ghost" onClick={() => setUnblockOpen(false)}>Tutup</Button>
                        <Button onClick={() => { const next = getNotificationStatus(); setNotifStatus(next); if (next !== 'denied') setUnblockOpen(false); }}>
                            <RefreshCw className="size-4" /> Saya sudah mengizinkan
                        </Button>
                    </>
                }
            >
                <ol className="list-decimal space-y-2.5 pl-5 text-xs leading-relaxed text-ink">
                    {guide.steps.map((step, i) => <li key={i}>{step}</li>)}
                </ol>
            </BottomSheet>
        </>
    );
}

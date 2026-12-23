import { Bell, RefreshCw, X } from 'lucide-react';
import { useState } from 'react';
import { InstallGuideSheet } from '@/components/pwa/InstallFlow';
import { BottomSheet } from '@/components/ui/bottom-sheet';
import { Button } from '@/components/ui/button';
import { install, isIos, isStandalone, type InstallOutcome } from '@/lib/install';
import { browserUnblockGuide, getNotificationStatus, requestNotificationPermission, type NotifStatus } from '@/lib/notifications-permission';

/**
 * Kartu "Aktifkan notifikasi" untuk beranda, layar sukses pasca-aksi, dan pita detail permohonan berjalan.
 * Hanya memanggil Notification.requestPermission() setelah tombol diketuk pengguna.
 */
export function NotificationPromptCard({
    compact = false,
    title = 'Aktifkan notifikasi',
    description = 'Agar Anda langsung tahu saat tim meminta data, ada teguran, atau hasil akhir terbit.',
}: {
    compact?: boolean;
    title?: string;
    description?: string;
}) {
    const [status, setStatus] = useState<NotifStatus>(() => getNotificationStatus());
    const [closed, setClosed] = useState(false);
    const [suppressed, setSuppressed] = useState(false);
    const [guideOpen, setGuideOpen] = useState(false);
    const [installGuide, setInstallGuide] = useState<Exclude<InstallOutcome, 'prompted'> | null>(null);

    // Status 'denied' ditangani oleh peringatan mengambang ramping di PwaStatusBars agar tidak memakan ruang kartu besar.
    if (closed || status === 'granted' || status === 'denied' || status === 'unsupported') return null;

    const iosNeedsInstall = isIos() && !isStandalone();
    const guide = browserUnblockGuide();

    const onEnable = async () => {
        if (iosNeedsInstall) {
            const res = await install();
            if (res !== 'prompted') setInstallGuide(res);
            return;
        }
        const res = await requestNotificationPermission();
        setStatus(res.status);
        if (res.suppressed || res.status === 'denied') {
            setSuppressed(res.suppressed);
            setGuideOpen(true);
        }
    };

    return (
        <>
            <div
                data-notif-prompt-card
                className={
                    compact
                        ? 'mb-4 flex flex-wrap items-center gap-3 rounded-xl border border-brand-200 bg-brand-50 px-4 py-2.5 text-xs text-brand-900'
                        : 'mb-6 flex flex-col gap-3 rounded-2xl border border-brand-200 bg-white p-4 sm:flex-row sm:items-center'
                }
            >
                <span className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-brand-900 text-gold-400">
                    <Bell className="size-4" />
                </span>
                <div className="min-w-0 flex-1">
                    <p className="text-sm font-bold text-ink">
                        {iosNeedsInstall ? 'Pasang dulu ke layar utama untuk menerima notifikasi' : title}
                    </p>
                    <p className="mt-0.5 text-xs text-muted">
                        {suppressed
                            ? 'Peramban menahan kotak izin otomatis. Buka ikon gembok di bilah alamat untuk mengizinkan.'
                            : description}
                    </p>
                </div>
                <Button size="sm" variant="primary" onClick={onEnable}>
                    {iosNeedsInstall ? 'Cara pasang' : 'Aktifkan'}
                </Button>
                <button
                    type="button"
                    aria-label="Tutup sementara"
                    onClick={() => setClosed(true)}
                    className="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                >
                    <X className="size-4" />
                </button>
            </div>

            <BottomSheet
                open={guideOpen}
                onOpenChange={setGuideOpen}
                title={guide.title}
                description={suppressed ? 'Kotak izin ditahan peramban karena sebelumnya ditutup beberapa kali.' : 'Ikuti langkah berikut untuk membuka blokir notifikasi.'}
                footer={
                    <>
                        <Button variant="ghost" onClick={() => setGuideOpen(false)}>Tutup</Button>
                        <Button
                            onClick={() => {
                                const next = getNotificationStatus();
                                setStatus(next);
                                if (next === 'granted') setGuideOpen(false);
                            }}
                        >
                            <RefreshCw className="size-4" /> Saya sudah mengizinkan
                        </Button>
                    </>
                }
            >
                <ol className="list-decimal space-y-2.5 pl-5 text-xs leading-relaxed text-ink">
                    {guide.steps.map((step, i) => <li key={i}>{step}</li>)}
                </ol>
            </BottomSheet>
            <InstallGuideSheet outcome={installGuide} onClose={() => setInstallGuide(null)} />
        </>
    );
}

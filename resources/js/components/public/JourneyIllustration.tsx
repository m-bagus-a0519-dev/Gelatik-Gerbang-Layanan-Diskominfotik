import { CheckCircle2, ClipboardCheck, FileText, Wrench } from 'lucide-react';
import { Tapis } from '@/components/Tapis';

/**
 * Ilustrasi perjalanan permohonan di sisi kanan hero halaman depan publik (docs/16 §3):
 * belah ketupat bermotif tapis, jalur SVG putus-putus melewati 4 kartu langkah,
 * dan titik emas bergerak bolak-balik 6 detik (diam bila prefers-reduced-motion).
 */

const PATH_D = 'M 72 64 C 220 64, 240 132, 310 132 C 240 132, 160 202, 86 202 C 160 202, 235 274, 304 274';

const steps = [
    { title: 'Pengajuan', sub: 'OPD mengisi formulir online', icon: FileText, pos: 'left-2 top-3 sm:left-4' },
    { title: 'Verifikasi berkas', sub: 'Kelengkapan diperiksa pintu depan', icon: ClipboardCheck, pos: 'right-2 top-[92px] sm:right-3' },
    { title: 'Tim teknis bekerja', sub: 'Berurutan atau paralel sesuai alur', icon: Wrench, pos: 'left-2 top-[182px] sm:left-4' },
    { title: 'Hasil akhir', sub: 'Dokumen resmi diterima OPD', icon: CheckCircle2, pos: 'right-2 top-[270px] sm:right-3', gold: true },
];

export function JourneyIllustration() {
    return (
        <div className="relative mx-auto h-[356px] w-full max-w-[430px] select-none" aria-hidden="true">
            {/* Belah ketupat besar bermotif tapis di latar belakang */}
            <div className="absolute left-1/2 top-1/2 size-64 -translate-x-1/2 -translate-y-1/2 rotate-45 overflow-hidden rounded-3xl bg-brand-900/90 ring-1 ring-gold-400/25 sm:size-72">
                <Tapis className="h-full w-full -rotate-45 scale-125 text-gold-400" opacity={0.16} />
            </div>

            {/* Jalur putus-putus SVG & titik emas bergerak sepanjang jalur */}
            <svg viewBox="0 0 380 340" className="pointer-events-none absolute inset-0 h-full w-full overflow-visible">
                <path
                    d={PATH_D}
                    fill="none"
                    stroke="var(--color-gold-400)"
                    strokeWidth="2.2"
                    strokeDasharray="6 6"
                    strokeLinecap="round"
                    opacity="0.7"
                />
                <circle
                    r="6"
                    fill="var(--color-gold-400)"
                    stroke="var(--color-brand-900)"
                    strokeWidth="2.5"
                    className="journey-dot"
                    style={{ offsetPath: `path("${PATH_D}")` }}
                />
            </svg>

            {/* 4 kartu perjalanan permohonan */}
            {steps.map((s) => {
                const IconComp = s.icon;
                return (
                    <div
                        key={s.title}
                        className={`absolute flex w-[210px] items-center gap-3 rounded-2xl px-3.5 py-2.5 ring-1 sm:w-[232px] ${s.pos} ${
                            s.gold
                                ? 'bg-gold-400 text-brand-950 ring-gold-300'
                                : 'bg-white text-ink ring-slate-200/90'
                        }`}
                    >
                        <span
                            className={`flex size-9 shrink-0 items-center justify-center rounded-xl ${
                                s.gold ? 'bg-brand-900 text-gold-400' : 'bg-brand-900 text-gold-400'
                            }`}
                        >
                            <IconComp className="size-4" />
                        </span>
                        <span className="min-w-0">
                            <span className="block truncate text-[13px] font-bold leading-tight">{s.title}</span>
                            <span className={`block truncate text-[11px] ${s.gold ? 'text-brand-950/80' : 'text-muted'}`}>{s.sub}</span>
                        </span>
                    </div>
                );
            })}
        </div>
    );
}

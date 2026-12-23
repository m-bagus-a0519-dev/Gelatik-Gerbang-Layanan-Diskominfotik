import { useBrand } from '@/components/Brand';
import { MessageSquare, Send, X } from 'lucide-react';
import { useState } from 'react';
import { Tapis } from '@/components/Tapis';

/**
 * Asisten AI di pojok kanan bawah (docs/16 §5, bagian dari modul Ai):
 * hanya tampil bila sakelar modul_ai aktif. Tidak membaca data permohonan atau akun pengguna.
 */

interface Msg {
    from: 'bot' | 'user';
    text: string;
}

const quickQuestions = [
    'Bagaimana cara mengajukan layanan baru?',
    'Apa arti status Menunggu OPD?',
    'Bagaimana menyusun alur layanan baru?',
];

const answers: Record<string, string> = {
    'Bagaimana cara mengajukan layanan baru?':
        'Pilih layanan di katalog, klik Ajukan, lalu masuk dengan akun dinas OPD. Lengkapi formulir pengajuan dan unggah dokumen yang diminta. Nomor tiket akan diterbitkan otomatis.',
    'Apa arti status Menunggu OPD?':
        'Menunggu OPD berarti ada formulir perbaikan berkas, klarifikasi, atau pembukaan langkah berikutnya yang menunggu jawaban dari Perangkat Daerah. Waktu tunggu OPD tidak dihitung sebagai keterlambatan tim.',
    'Bagaimana menyusun alur layanan baru?':
        'Buka Penyusun layanan (khusus admin website), pilih Layanan baru, lalu ikuti 5 langkah: nama layanan, tim terlibat, susun alur dengan kotak OPD dan tugas tim, atur kebutuhan & formulir, lalu periksa dan terbitkan.',
};

export default function AssistantWidget() {
    const { name } = useBrand();
    const [open, setOpen] = useState(false);
    const [input, setInput] = useState('');
    const [messages, setMessages] = useState<Msg[]>([
        {
            from: 'bot',
            text: `Halo! Saya asisten panduan ${name}. Tanyakan cara mengajukan layanan, arti status langkah, atau susunan tugas tim dan kotak OPD.`,
        },
    ]);

    const ask = (q: string) => {
        const text = q.trim();
        if (!text) return;
        const reply =
            answers[text] ??
            'Untuk panduan lengkap berdasarkan SOP, admin website dapat mengunduh Panduan AI di menu Penyusun layanan. Untuk pertanyaan layanan tertentu, buka katalog layanan atau hubungi admin portal.';
        setMessages((prev) => [...prev, { from: 'user', text }, { from: 'bot', text: reply }]);
        setInput('');
    };

    return (
        <div className="fixed bottom-5 right-5 z-40">
            {open && (
                <div
                    role="dialog"
                    aria-label={`Asisten ${name}`}
                    className="mb-3 flex w-[380px] max-w-[calc(100vw-2rem)] flex-col overflow-hidden rounded-2xl border border-line bg-white shadow-lift"
                >
                    <div className="relative overflow-hidden bg-brand-900 px-4 py-3.5 text-white">
                        <Tapis className="pointer-events-none absolute inset-0 text-gold-400" opacity={0.13} />
                        <div className="relative flex items-center justify-between gap-2">
                            <div className="flex items-center gap-2.5">
                                <span className="flex size-8 items-center justify-center rounded-xl bg-gold-400 text-xs font-extrabold text-brand-950">AI</span>
                                <div>
                                    <p className="text-sm font-bold leading-tight">Asisten {name}</p>
                                    <p className="text-[11px] text-brand-200">Panduan penggunaan & alur layanan</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setOpen(false)}
                                aria-label="Tutup asisten"
                                className="rounded-lg p-1.5 text-brand-200 hover:bg-white/10 hover:text-white"
                            >
                                <X className="size-4" />
                            </button>
                        </div>
                    </div>

                    <div className="max-h-72 space-y-2.5 overflow-y-auto bg-canvas p-4 text-xs scrollbar-thin">
                        {messages.map((m, i) => (
                            <div key={i} className={m.from === 'user' ? 'flex justify-end' : 'flex justify-start'}>
                                <div
                                    className={
                                        m.from === 'user'
                                            ? 'max-w-[85%] rounded-2xl rounded-br-sm bg-brand-900 px-3.5 py-2.5 text-white'
                                            : 'max-w-[90%] rounded-2xl rounded-bl-sm border border-line bg-white px-3.5 py-2.5 leading-relaxed text-ink'
                                    }
                                >
                                    {m.text}
                                </div>
                            </div>
                        ))}
                    </div>

                    <div className="flex flex-wrap gap-1.5 border-t border-slate-100 bg-white px-3.5 py-2.5">
                        {quickQuestions.map((q) => (
                            <button
                                key={q}
                                type="button"
                                onClick={() => ask(q)}
                                className="rounded-full border border-line bg-canvas px-2.5 py-1 text-[11px] font-medium text-ink transition hover:border-brand-300 hover:bg-brand-50"
                            >
                                {q}
                            </button>
                        ))}
                    </div>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            ask(input);
                        }}
                        className="flex items-center gap-2 border-t border-slate-100 bg-white px-3.5 py-2.5"
                    >
                        <input
                            type="text"
                            value={input}
                            onChange={(e) => setInput(e.target.value)}
                            placeholder="Tulis pertanyaan singkat..."
                            className="h-9 flex-1 rounded-xl border border-line bg-canvas px-3 text-xs text-ink placeholder:text-slate-400 focus:border-brand-400 focus:bg-white focus:outline-none"
                        />
                        <button
                            type="submit"
                            aria-label="Kirim pertanyaan"
                            className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-brand-900 text-gold-400 transition hover:bg-brand-800"
                        >
                            <Send className="size-4" />
                        </button>
                    </form>

                    <p className="border-t border-slate-100 bg-slate-50 px-3.5 py-2 text-[11px] text-muted">
                        Asisten tidak membaca data permohonan atau akun Anda.
                    </p>
                </div>
            )}

            <button
                type="button"
                onClick={() => setOpen((v) => !v)}
                className="inline-flex items-center gap-2.5 rounded-full bg-brand-900 py-2.5 pl-3 pr-4 text-sm font-bold text-white shadow-lift ring-1 ring-gold-400/30 transition hover:bg-brand-800"
            >
                <span className="flex size-7 items-center justify-center rounded-full bg-gold-400 text-[11px] font-extrabold text-brand-950">AI</span>
                <span>Tanya asisten</span>
                <MessageSquare className="size-4 text-gold-400" />
            </button>
        </div>
    );
}

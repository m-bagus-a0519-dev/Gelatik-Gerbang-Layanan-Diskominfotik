import * as D from '@radix-ui/react-dialog';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ChevronDown, Eye, EyeOff, Lock, LogIn, Mail, Sparkles, X } from 'lucide-react';
import { useState } from 'react';
import { BrandMark, useBrand } from '@/components/Brand';
import { Tapis } from '@/components/Tapis';
import { Avatar } from '@/components/ui/misc';
import { isAppWindow, undismiss } from '@/lib/install';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

/**
 * Dialog masuk yang estetik di web mobile & desktop (docs/16 §4):
 * - Kepala navy bermotif Tapis emas + BrandMark bersinar, meluncur rapi sebagai lembar bawah di HP.
 * - Kolom Email & Kata sandi berikon dengan tombol intip kata sandi, validasi di dalam dialog.
 * - Mendukung masuk umum, masuk dari tombol Ajukan/ubin unggulan (intended), dan pesan ?sumber=pwa.
 */

export interface DemoItem {
    email: string;
    name: string;
    role: string;
    role_label: string;
    group: string;
    unit?: string | null;
}

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    serviceName?: string | null;
    intended?: string | null;
    demoAccounts: DemoItem[];
}

const demoOrder = ['Perangkat Daerah', 'Tim Verifikasi', 'Tim layanan', 'Pimpinan dan koordinator', 'Pengelola'];

export function LoginDialog({ open, onOpenChange, serviceName, intended, demoAccounts }: Props) {
    const brand = useBrand();
    const { app, features } = usePage<SharedProps>().props;
    const canRegister = features.includes('pendaftaran_mandiri');
    const [showPass, setShowPass] = useState(false);
    const form = useForm({
        email: '',
        password: '',
        aplikasi: isAppWindow(),
        intended: intended ?? '',
    });

    const groups = demoAccounts.reduce<Record<string, DemoItem[]>>((acc, d) => ((acc[d.group] ??= []).push(d), acc), {});

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform((data) => ({ ...data, intended: intended ?? '' }));
        // Ajakan memasang ditawarkan sekali lagi setelah masuk (docs/14 §2).
        form.post('/login', { preserveScroll: true, onSuccess: () => undismiss('pwaPromptDismissed') });
    };

    const fromPwa =
        (typeof window !== 'undefined' && window.location.search.includes('sumber=pwa')) ||
        (intended?.includes('sumber=pwa') ?? false);

    return (
        <D.Root open={open} onOpenChange={onOpenChange}>
            <D.Portal>
                <D.Overlay className="fixed inset-0 z-50 bg-brand-950/60 backdrop-blur-xs" />
                <D.Content
                    className={cn(
                        'fixed inset-x-0 bottom-0 z-50 flex max-h-[92dvh] w-full flex-col overflow-hidden rounded-t-3xl bg-white shadow-lift focus:outline-none',
                        'md:inset-auto md:left-1/2 md:top-1/2 md:max-w-[440px] md:-translate-x-1/2 md:-translate-y-1/2 md:rounded-3xl md:ring-1 md:ring-slate-200/80',
                    )}
                >
                    {/* Kepala kartu navy bertapis emas yang estetik */}
                    <div className="relative overflow-hidden bg-brand-900 px-6 pb-6 pt-5 text-white">
                        <Tapis className="pointer-events-none absolute inset-0 text-gold-400" opacity={0.16} />
                        <div className="pointer-events-none absolute -right-10 -top-10 size-36 rounded-full bg-gold-400/15 blur-2xl" />
                        <div className="mx-auto mb-3 h-1 w-10 rounded-full bg-white/25 md:hidden" aria-hidden="true" />

                        <div className="relative flex items-start justify-between gap-3">
                            <div className="flex items-center gap-3">
                                <div className="rounded-2xl bg-white/10 p-1.5 ring-1 ring-gold-400/30">
                                    <BrandMark logo={brand.logo} light className="size-9" />
                                </div>
                                <div className="min-w-0">
                                    <p className="text-[11px] font-semibold tracking-wide text-gold-300">{brand.name}</p>
                                    <D.Title className="text-lg font-extrabold leading-tight tracking-tight text-white">
                                        {serviceName ? `Masuk untuk mengajukan ${serviceName}` : 'Masuk ke portal'}
                                    </D.Title>
                                </div>
                            </div>
                            <D.Close
                                aria-label="Tutup dialog masuk"
                                className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-white/10 text-brand-100 transition hover:bg-white/20 hover:text-white"
                            >
                                <X className="size-4" />
                            </D.Close>
                        </div>

                        <D.Description className="relative mt-3 text-xs leading-relaxed text-brand-200">
                            {fromPwa
                                ? 'Masuk sekali untuk mulai menggunakan aplikasi.'
                                : serviceName
                                    ? 'Gunakan akun Anda. Setelah masuk, Anda langsung diarahkan ke formulir layanan.'
                                    : canRegister ? 'Belum punya akun? Pengguna OPD bisa mendaftar sendiri.' : 'Gunakan akun yang diberikan admin portal.'}
                        </D.Description>
                    </div>

                    {/* Isi formulir putih bersih */}
                    <div className="flex-1 overflow-y-auto px-6 py-5 pb-safe overscroll-contain-mobile scrollbar-thin md:pb-6">
                        <form className="space-y-4" onSubmit={submit}>
                            <div>
                                <label htmlFor="login-email" className="mb-1.5 block text-xs font-semibold text-ink">
                                    Email <span className="text-rose-500">*</span>
                                </label>
                                <div className="relative">
                                    <Mail className="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                                    <input
                                        id="login-email"
                                        type="email"
                                        required
                                        autoComplete="username"
                                        value={form.data.email}
                                        onChange={(e) => form.setData('email', e.target.value)}
                                        placeholder="nama@lampungprov.go.id"
                                        className={cn(
                                            'h-12 w-full rounded-2xl border bg-canvas pl-10 pr-4 text-sm text-ink placeholder:text-slate-400 transition focus:bg-white focus:outline-none focus:ring-2',
                                            form.errors.email ? 'border-rose-400 focus:ring-rose-200' : 'border-line focus:border-brand-500 focus:ring-brand-100',
                                        )}
                                    />
                                </div>
                                {form.errors.email && <p className="mt-1.5 text-xs font-medium text-rose-600">{form.errors.email}</p>}
                            </div>

                            <div>
                                <label htmlFor="login-password" className="mb-1.5 block text-xs font-semibold text-ink">
                                    Kata sandi <span className="text-rose-500">*</span>
                                </label>
                                <div className="relative">
                                    <Lock className="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                                    <input
                                        id="login-password"
                                        type={showPass ? 'text' : 'password'}
                                        required
                                        autoComplete="current-password"
                                        value={form.data.password}
                                        onChange={(e) => form.setData('password', e.target.value)}
                                        placeholder="Masukkan kata sandi"
                                        className={cn(
                                            'h-12 w-full rounded-2xl border bg-canvas pl-10 pr-11 text-sm text-ink placeholder:text-slate-400 transition focus:bg-white focus:outline-none focus:ring-2',
                                            form.errors.password ? 'border-rose-400 focus:ring-rose-200' : 'border-line focus:border-brand-500 focus:ring-brand-100',
                                        )}
                                    />
                                    <button
                                        type="button"
                                        onClick={() => setShowPass((v) => !v)}
                                        aria-label={showPass ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'}
                                        className="absolute right-2.5 top-1/2 flex size-8 -translate-y-1/2 items-center justify-center rounded-xl text-slate-400 hover:bg-slate-200/60 hover:text-ink"
                                    >
                                        {showPass ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                                    </button>
                                </div>
                                {form.errors.password && <p className="mt-1.5 text-xs font-medium text-rose-600">{form.errors.password}</p>}
                            </div>

                            {isAppWindow() && (
                                <label className="flex min-h-11 items-center gap-2.5 text-sm text-ink">
                                    <input type="checkbox" className="size-5 accent-brand-900" checked={form.data.aplikasi} onChange={(e) => form.setData('aplikasi', e.target.checked)} />
                                    Tetap masuk 30 hari di perangkat ini
                                </label>
                            )}

                            <button
                                type="submit"
                                disabled={form.processing}
                                className="flex h-12 w-full items-center justify-center gap-2 rounded-2xl bg-brand-900 px-5 text-sm font-bold text-gold-400 shadow-soft transition hover:bg-brand-800 active:scale-[0.99] disabled:opacity-60"
                            >
                                <LogIn className="size-4" />
                                <span>{serviceName ? 'Masuk dan lanjutkan' : 'Masuk sekarang'}</span>
                            </button>
                        </form>
                        {(app.mail_ready || canRegister) && (
                            <div className="mt-3 flex flex-wrap items-center justify-between gap-x-4 text-sm font-semibold text-brand-700">
                                {app.mail_ready && <Link href="/sandi/lupa" className="py-2 hover:underline">Lupa kata sandi</Link>}
                                {canRegister && <Link href="/daftar" className="py-2 hover:underline">Daftar akun OPD</Link>}
                            </div>
                        )}

                        {demoAccounts.length > 0 && (
                            <details className="group mt-5 rounded-2xl border border-line bg-canvas/80 p-3">
                                <summary className="flex cursor-pointer list-none items-center justify-between gap-2 text-xs font-semibold text-ink">
                                    <span className="flex items-center gap-1.5">
                                        <Sparkles className="size-3.5 text-gold-500" />
                                        Masuk cepat akun demo lokal (sandi: password)
                                    </span>
                                    <ChevronDown className="size-4 text-muted transition group-open:rotate-180" />
                                </summary>
                                <div className="mt-3 max-h-56 space-y-3 overflow-y-auto pr-1 scrollbar-thin">
                                    {demoOrder.filter((g) => groups[g]).map((g) => (
                                        <div key={g}>
                                            <p className="mb-1 text-[11px] font-semibold text-muted">{g}</p>
                                            <div className="grid gap-1.5 sm:grid-cols-2">
                                                {groups[g].map((d) => (
                                                    <button
                                                        key={d.email}
                                                        type="button"
                                                        onClick={() => router.post('/login/demo', { email: d.email, intended: intended ?? '' })}
                                                        className="flex items-center gap-2 rounded-xl bg-white p-2 text-left ring-1 ring-line transition hover:ring-brand-400"
                                                    >
                                                        <Avatar name={d.name} className="size-7 text-[10px]" />
                                                        <span className="min-w-0">
                                                            <span className="block truncate text-xs font-semibold text-ink">{d.name}</span>
                                                            <span className="block truncate text-[11px] text-muted">{d.unit ?? d.role_label}</span>
                                                        </span>
                                                    </button>
                                                ))}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </details>
                        )}
                    </div>
                </D.Content>
            </D.Portal>
        </D.Root>
    );
}

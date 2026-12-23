import * as M from '@radix-ui/react-dropdown-menu';
import { router, usePage } from '@inertiajs/react';
import { ChevronDown, ChevronRight, Download, KeyRound, LogOut, MonitorSmartphone, Repeat } from 'lucide-react';
import { useState } from 'react';
import { InstallGuideSheet } from '@/components/pwa/InstallFlow';
import { install, isStandalone, type InstallOutcome } from '@/lib/install';
import { signOut } from '@/lib/session';
import type { SharedProps } from '@/types';
import { PasswordDialog } from './PasswordDialog';
import { Avatar } from './ui/misc';
import { cn } from '@/lib/utils';

/** Menu akun di pojok bawah sidebar: nama, keanggotaan tim, ganti akun demo (bila aktif), ganti kata sandi, keluar. */

export function UserMenu({ dark, compact }: { dark?: boolean; compact?: boolean }) {
    const { user, demo_accounts: demo = [] } = usePage<SharedProps>().props.auth!;
    const [installGuide, setInstallGuide] = useState<Exclude<InstallOutcome, 'prompted'> | null>(null);
    const [changePassword, setChangePassword] = useState(false);
    const installed = isStandalone();
    const order = ['Perangkat Daerah', 'Tim Verifikasi', 'Tim layanan', 'Pimpinan dan koordinator', 'Pengelola'];
    const grouped = demo.reduce<Record<string, typeof demo>>((acc, d) => ((acc[d.group] ??= []).push(d), acc), {});
    const groups = Object.fromEntries(order.filter((g) => grouped[g]).map((g) => [g, grouped[g]]));
    const triggerInstall = async () => {
        const res = await install();
        if (res !== 'prompted') setInstallGuide(res);
    };
    return (
        <>
        <M.Root>
            <M.Trigger className={cn('flex items-center gap-2.5 rounded-xl p-1.5 pr-2 text-left transition-colors', dark ? 'hover:bg-white/10' : 'hover:bg-slate-100')}>
                <Avatar name={user.name} className={dark ? 'bg-gold-400 text-brand-950' : undefined} />
                {!compact && (
                    <span className="hidden min-w-0 flex-1 sm:block">
                        <span className={cn('block truncate text-sm font-semibold', dark ? 'text-white' : 'text-slate-900')}>{user.name}</span>
                        <span className={cn('block truncate text-xs', dark ? 'text-brand-200' : 'text-slate-500')}>{user.role_label}</span>
                    </span>
                )}
                <ChevronDown className={cn('size-4', dark ? 'text-brand-200' : 'text-slate-400')} />
            </M.Trigger>
            <M.Portal>
                <M.Content align="end" sideOffset={6} className="z-50 w-64 rounded-xl bg-white p-1.5 shadow-lift ring-1 ring-slate-200">
                    <div className="px-2.5 py-2">
                        <p className="text-sm font-semibold text-slate-900">{user.name}</p>
                        <p className="text-xs text-slate-500">{user.email}</p>
                        {user.teams.length > 0 ? (
                            <ul className="mt-1.5 space-y-0.5 text-xs text-slate-600">
                                {user.teams.map((t) => <li key={t.id}><span className="text-slate-400">{t.role === 'koordinator' ? 'Koordinator' : 'Anggota'} · </span>{t.name}</li>)}
                            </ul>
                        ) : (
                            <p className="mt-1.5 text-xs text-slate-600">{user.opd?.name ?? user.title}</p>
                        )}
                    </div>
                    {demo.length > 0 && (
                        <>
                            <M.Separator className="my-1 h-px bg-slate-100" />
                            <M.Sub>
                                <M.SubTrigger className="flex cursor-pointer items-center gap-2 rounded-lg px-2.5 py-2 text-sm text-slate-700 outline-none data-[highlighted]:bg-slate-100 data-[state=open]:bg-slate-100">
                                    <Repeat className="size-4" /> Ganti akun demo <ChevronRight className="ml-auto size-4 text-slate-400" />
                                </M.SubTrigger>
                                <M.Portal>
                                    <M.SubContent sideOffset={6} className="z-50 max-h-[70vh] w-72 overflow-y-auto rounded-xl bg-white p-1.5 shadow-lift ring-1 ring-slate-200 scrollbar-thin">
                                        {Object.entries(groups).map(([g, list]) => (
                                            <div key={g}>
                                                <M.Label className="px-2.5 pt-2 pb-1 text-[11px] font-semibold text-slate-400">{g}</M.Label>
                                                {list.map((d) => (
                                                    <M.Item key={d.email} disabled={d.email === user.email} onSelect={() => router.post('/ganti-akun-demo', { email: d.email })}
                                                        className="flex cursor-pointer flex-col rounded-lg px-2.5 py-1.5 outline-none data-[disabled]:cursor-default data-[disabled]:opacity-50 data-[highlighted]:bg-slate-100">
                                                        <span className="text-sm text-slate-800">{d.name}</span>
                                                        {d.unit && <span className="truncate text-xs text-slate-500">{d.unit}</span>}
                                                    </M.Item>
                                                ))}
                                            </div>
                                        ))}
                                    </M.SubContent>
                                </M.Portal>
                            </M.Sub>
                        </>
                    )}
                    {!installed && (
                        <>
                            <M.Separator className="my-1 h-px bg-slate-100" />
                            <M.Item onSelect={triggerInstall} className="flex cursor-pointer items-center gap-2 rounded-lg px-2.5 py-2 text-sm text-slate-700 outline-none data-[highlighted]:bg-slate-100">
                                <Download className="size-4" /> Pasang aplikasi
                            </M.Item>
                        </>
                    )}
                    <M.Separator className="my-1 h-px bg-slate-100" />
                    <M.Item onSelect={() => setChangePassword(true)} className="flex cursor-pointer items-center gap-2 rounded-lg px-2.5 py-2 text-sm text-slate-700 outline-none data-[highlighted]:bg-slate-100">
                        <KeyRound className="size-4" /> Ganti kata sandi
                    </M.Item>
                    <M.Item onSelect={() => router.get('/akun/perangkat')} className="flex cursor-pointer items-center gap-2 rounded-lg px-2.5 py-2 text-sm text-slate-700 outline-none data-[highlighted]:bg-slate-100">
                        <MonitorSmartphone className="size-4" /> Perangkat yang masuk
                    </M.Item>
                    <M.Item
                        onSelect={() => void signOut()}
                        className="flex cursor-pointer items-center gap-2 rounded-lg px-2.5 py-2 text-sm text-slate-700 outline-none data-[highlighted]:bg-slate-100"
                    >
                        <LogOut className="size-4" /> Keluar
                    </M.Item>
                </M.Content>
            </M.Portal>
        </M.Root>
        {changePassword && <PasswordDialog onClose={() => setChangePassword(false)} />}
        <InstallGuideSheet outcome={installGuide} onClose={() => setInstallGuide(null)} />
        </>
    );
}

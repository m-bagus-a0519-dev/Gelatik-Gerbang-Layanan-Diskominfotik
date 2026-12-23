import { router } from '@inertiajs/react';
import { Lightbulb } from 'lucide-react';
import { WorkingDaysCard, type WorkingDays } from '@/components/admin/WorkingDaysCard';
import { Card } from '@/components/ui/card';
import { PageHeader } from '@/components/ui/misc';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/utils';

/** Sakelar fitur dan bank ide (superadmin). */

interface Sw { id: number; key: string; label: string; description?: string; status: 'active' | 'inactive' | 'idea'; group: string }

const opts: { v: Sw['status']; l: string; c: string }[] = [
    { v: 'active', l: 'Aktif', c: 'bg-emerald-600 text-white' },
    { v: 'inactive', l: 'Nonaktif', c: 'bg-slate-700 text-white' },
    { v: 'idea', l: 'Bank ide', c: 'bg-gold-400 text-brand-950' },
];

export default function Switches({ switches, workingDays }: { switches: Sw[]; workingDays: WorkingDays }) {
    const groups = [...new Set(switches.map((s) => s.group))];
    return (
        <AppLayout title="Sakelar fitur" active="sakelar">
            <PageHeader title="Sakelar fitur" description="Nyalakan fitur saat dibutuhkan tanpa rilis ulang. Bank ide berisi gagasan yang dicatat dulu dan dibuat bila terbukti berguna." />
            <div className="space-y-6">
                <WorkingDaysCard value={workingDays} />
                {groups.map((g) => (
                    <section key={g}>
                        <h2 className="mb-2 flex items-center gap-2 text-sm font-semibold text-slate-700">{g === 'Bank ide' && <Lightbulb className="size-4 text-gold-500" />}{g}</h2>
                        <Card>
                            <ul className="divide-y divide-slate-100">
                                {switches.filter((s) => s.group === g).map((s) => (
                                    <li key={s.id} className="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center">
                                        <div className="min-w-0 flex-1">
                                            <p className="font-medium text-slate-900">{s.label}</p>
                                            <p className="text-sm text-slate-500">{s.description}</p>
                                        </div>
                                        <div className="flex shrink-0 rounded-lg bg-slate-100 p-0.5">
                                            {opts.map((o) => (
                                                <button key={o.v} onClick={() => s.status !== o.v && router.put(`/admin/sakelar/${s.id}`, { status: o.v }, { preserveScroll: true })}
                                                    className={cn('rounded-md px-3 py-1.5 text-xs font-semibold transition-colors', s.status === o.v ? o.c : 'text-slate-500 hover:text-slate-800')}>
                                                    {o.l}
                                                </button>
                                            ))}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    </section>
                ))}
            </div>
        </AppLayout>
    );
}

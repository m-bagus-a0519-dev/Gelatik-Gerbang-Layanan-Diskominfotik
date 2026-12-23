import { useForm } from '@inertiajs/react';
import { Save } from 'lucide-react';
import { FormDialog } from '@/components/ui/form-dialog';
import { cn } from '@/lib/utils';
import type { Account, CapabilityOption } from './account-types';

/** Superadmin mencentang kewenangan tambahan satu admin website (docs/19 §3). Hapus centang = cabut. */
export function CapabilityDialog({ account, options, onClose }: { account: Account; options: CapabilityOption[]; onClose: () => void }) {
    const form = useForm({ capabilities: account.capabilities ?? [] });
    const toggle = (v: string) => form.setData('capabilities', form.data.capabilities.includes(v) ? form.data.capabilities.filter((x) => x !== v) : [...form.data.capabilities, v]);
    return (
        <FormDialog onClose={onClose} title={`Kewenangan tambahan ${account.name}`} description="Centang bila ia perlu membantu tugas superadmin. Langsung berlaku setelah disimpan."
            submitLabel="Simpan" icon={<Save />} processing={form.processing}
            onSubmit={() => form.put(`/admin/pengguna/${account.id}/kewenangan`, { onSuccess: onClose, preserveScroll: true })}>
            <div className="space-y-2">
                {options.map((o) => {
                    const on = form.data.capabilities.includes(o.value);
                    return (
                        <label key={o.value} className={cn('flex cursor-pointer gap-3 rounded-xl px-4 py-3 ring-1 ring-inset transition-colors', on ? 'bg-gold-50 ring-gold-200' : 'ring-slate-200 hover:bg-slate-50')}>
                            <input type="checkbox" checked={on} onChange={() => toggle(o.value)} className="mt-0.5 size-4 accent-brand-800" />
                            <span>
                                <span className="block text-sm font-semibold text-slate-800">{o.label}</span>
                                <span className="block text-xs text-slate-500">{o.description}</span>
                            </span>
                        </label>
                    );
                })}
                <p className="pt-1 text-xs text-slate-500">Terhapus otomatis bila akunnya dinonaktifkan atau berganti jenis. Ia tidak bisa memberikannya ke orang lain.</p>
            </div>
        </FormDialog>
    );
}

import { useForm } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import { Field, Input } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';

/** Ganti kata sandi sendiri, dibuka dari menu akun semua peran (docs/19 §5). */
export function PasswordDialog({ onClose }: { onClose: () => void }) {
    const form = useForm({ current_password: '', password: '', password_confirmation: '' });
    const submit = () => form.put('/akun/sandi', { preserveScroll: true, onSuccess: onClose, onError: () => form.reset('current_password') });
    const input = (key: keyof typeof form.data, autoComplete: string) => (
        <Input type="password" autoComplete={autoComplete} value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} onKeyDown={(e) => e.key === 'Enter' && submit()} />
    );
    return (
        <FormDialog onClose={onClose} size="sm" title="Ganti kata sandi" submitLabel="Simpan kata sandi" icon={<KeyRound />} processing={form.processing} onSubmit={submit}
            disabled={!form.data.current_password || !form.data.password || !form.data.password_confirmation}>
            <div className="space-y-4">
                <Field label="Kata sandi lama" error={form.errors.current_password}>{input('current_password', 'current-password')}</Field>
                <Field label="Kata sandi baru" hint="Minimal 8 karakter. Perangkat lain akan dikeluarkan." error={form.errors.password}>{input('password', 'new-password')}</Field>
                <Field label="Ulangi kata sandi baru">{input('password_confirmation', 'new-password')}</Field>
            </div>
        </FormDialog>
    );
}

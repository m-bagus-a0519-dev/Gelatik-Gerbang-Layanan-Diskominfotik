import { router } from '@inertiajs/react';
import { Check, Copy, KeyRound, Plus } from 'lucide-react';
import { useState } from 'react';
import { KeyDialog } from '@/components/api-keys/KeyDialog';
import { NewKeyDialog } from '@/components/api-keys/NewKeyDialog';
import type { AccountOption, ApiKeyRow, BotService, Level, PackageOption } from '@/components/api-keys/types';
import { Slot } from '@/components/Slot';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { DataTable, type Column } from '@/components/ui/data-table';
import { FormDialog } from '@/components/ui/form-dialog';
import { EmptyState, PageHeader } from '@/components/ui/misc';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/AppLayout';
import { copyText } from '@/lib/copy';
import { formatDate, timeAgo } from '@/lib/utils';

interface Props {
    keys: ApiKeyRow[]; modules: { id: number; key: string; status: string }[]; canSwitch: boolean; levels: Level[]; services: BotService[]; accounts: AccountOption[];
    packages: PackageOption[]; endpoints: { api: string; mcp: string; aplikasi: string };
}

const moduleInfo: Record<string, { title: string; text: string; endpoint: 'api' | 'mcp' | 'aplikasi' }> = {
    modul_api: { title: 'API Layanan', text: 'Bot, LLM, dan otomasi. Isi data sesuai tingkat izin.', endpoint: 'api' },
    modul_aplikasi: { title: 'API Aplikasi', text: 'Aplikasi HP dan aplikasi lain. Pengguna login dengan akunnya.', endpoint: 'aplikasi' },
    modul_agen: { title: 'Akses Agen', text: 'Asisten portal dan agen AI luar lewat MCP. Hanya membaca.', endpoint: 'mcp' },
};

/** Superadmin: sakelar ketiga modul dan semua kuncinya dalam satu tempat (docs/21–23). */
export default function ApiKeysPage({ keys, modules, canSwitch, levels, services, accounts, packages, endpoints }: Props) {
    const [edit, setEdit] = useState<ApiKeyRow | 'new' | null>(null);
    const [revoke, setRevoke] = useState<ApiKeyRow | null>(null);
    const setState = (k: ApiKeyRow, state: string) => router.put(`/admin/akses-api/${k.id}/status`, { state }, { preserveScroll: true, onFinish: () => setRevoke(null) });
    const contentKeys = keys.filter((k) => k.module === 'layanan' && k.level >= 5 && k.state !== 'revoked');

    const columns: Column<ApiKeyRow>[] = [
        { key: 'name', header: 'Nama kunci', render: (k) => (
            <div>
                <p className="font-semibold text-slate-900">{k.name}</p>
                <p className="text-xs text-slate-500"><code>{k.prefix}…</code>{k.owner && ` · ${k.owner}`}</p>
                {k.webhook_error && k.state !== 'revoked' && <p className="mt-1 max-w-sm text-xs font-medium text-rose-700">Webhook gagal {k.webhook_failed_at && timeAgo(k.webhook_failed_at)}: {k.webhook_error}</p>}
            </div>
        ) },
        { key: 'scope', header: 'Izin', render: (k) => k.module === 'aplikasi'
            ? <div><p>Aplikasi: {k.packages?.map((p) => packages.find((x) => x.key === p)?.label.toLowerCase()).join(', ')}</p><p className="text-xs text-slate-500">{k.devices ? `${k.devices} perangkat masuk` : 'Belum ada perangkat'}</p></div>
            : k.module === 'agen'
            ? <div><p>Mewakili {k.user}</p><p className="text-xs text-slate-500">{k.content_key ? `Bisa membaca isi lewat ${k.content_key}` : 'Tanpa isi permohonan'}</p></div>
            : <div><p>Tingkat {k.level}: {levels[k.level - 1]?.label.toLowerCase()}</p><p className="text-xs text-slate-500">{k.service_ids === null ? 'Semua layanan yang dibuka' : `${k.service_ids.length} layanan`}</p></div> },
        { key: 'used', header: 'Terakhir dipakai', render: (k) => k.last_used_at ? timeAgo(k.last_used_at) : 'Belum pernah' },
        { key: 'state', header: 'Status', render: (k) => k.state === 'revoked' ? <Badge>Dicabut</Badge> : k.state === 'suspended' ? <Badge tone="amber">Ditangguhkan</Badge> : k.blocked ? <Badge tone="red">{k.blocked}</Badge>
            : <Badge tone="green" dot>Aktif{k.expires_at ? ` sampai ${formatDate(k.expires_at)}` : ''}</Badge> },
        { key: 'act', header: '', className: 'text-right', render: (k) => k.state !== 'revoked' && (
            <div className="flex justify-end gap-1">
                <Button variant="ghost" size="sm" onClick={() => setEdit(k)}>Atur</Button>
                <Button variant="ghost" size="sm" onClick={() => setState(k, k.state === 'suspended' ? 'resume' : 'suspend')}>{k.state === 'suspended' ? 'Aktifkan' : 'Tangguhkan'}</Button>
                <Button variant="ghost" size="sm" className="text-rose-700" onClick={() => setRevoke(k)}>Cabut</Button>
            </div>
        ) },
    ];

    return (
        <AppLayout title="Akses API" active="akses-api">
            <PageHeader title="Akses API" description="Satu tempat untuk semua kunci bot, aplikasi, dan agen AI. Izin tiap kunci diatur terpisah."
                actions={<Button onClick={() => setEdit('new')}><Plus /> Buat kunci</Button>} />
            <div className="mb-5 grid gap-4 md:grid-cols-3">
                {modules.map((m) => {
                    const info = moduleInfo[m.key];
                    const on = m.status === 'active';
                    return (
                        <Card key={m.id} className="p-5">
                            <div className="flex items-start justify-between gap-4">
                                <div>
                                    <p className="font-semibold text-slate-900">{info.title}</p>
                                    <p className="mt-0.5 text-sm text-slate-500">{info.text}</p>
                                </div>
                                {canSwitch
                                    ? <Switch checked={on} label={info.title} onCheckedChange={(v) => router.put(`/admin/sakelar/${m.id}`, { status: v ? 'active' : 'inactive' }, { preserveScroll: true })} />
                                    : <Badge tone={on ? 'green' : 'slate'}>{on ? 'Menyala' : 'Mati'}</Badge>}
                            </div>
                            {on ? <Endpoint url={endpoints[info.endpoint]} /> : <p className="mt-3 text-sm text-slate-500">Mati: semua kuncinya tidak bisa dipakai.</p>}
                        </Card>
                    );
                })}
            </div>
            <Card className="overflow-hidden">
                <DataTable rows={keys} rowKey={(k) => k.id} columns={columns} empty={<EmptyState icon={<KeyRound />} title="Belum ada kunci">Buat kunci pertama untuk bot atau agen AI.</EmptyState>} />
            </Card>
            <Slot name="admin.api-keys.bottom" />

            {edit && <KeyDialog row={edit === 'new' ? null : edit} options={{ packages, levels, services, accounts, contentKeys }} onClose={() => setEdit(null)} />}
            {revoke && (
                <FormDialog onClose={() => setRevoke(null)} size="sm" danger title={`Cabut ${revoke.name}?`} submitLabel="Cabut kunci" icon={<KeyRound />} onSubmit={() => setState(revoke, 'revoke')}>
                    <p className="text-sm text-slate-600">Kunci langsung tidak bisa dipakai dan tidak bisa diaktifkan lagi. Permohonan yang sudah masuk tetap berjalan. Untuk sementara, pilih Tangguhkan.</p>
                </FormDialog>
            )}
            <NewKeyDialog />
        </AppLayout>
    );
}

function Endpoint({ url }: { url: string }) {
    const [copied, setCopied] = useState(false);
    return (
        <div className="mt-3 flex items-center justify-between gap-2 rounded-lg bg-canvas px-3 py-2">
            <code className="min-w-0 truncate text-xs text-slate-700">{url}</code>
            <button type="button" aria-label="Salin alamat" className="rounded p-1.5 text-brand-700 hover:bg-white" onClick={async () => setCopied(await copyText(url))}>{copied ? <Check className="size-4" /> : <Copy className="size-4" />}</button>
        </div>
    );
}

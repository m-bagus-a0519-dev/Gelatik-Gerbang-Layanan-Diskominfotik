import { router } from '@inertiajs/react';
import { CheckCheck, CornerUpLeft, FileUp, Hand, LayoutPanelTop, MessageSquare, Play, Send, ShieldX, SkipForward, Undo2, UserRoundCog, Users } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Button, type ButtonProps } from '@/components/ui/button';
import { Field, Textarea } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';
import { MenuButton } from '@/components/ui/menu-button';
import { ConsolidateDialog } from './dialogs/ConsolidateDialog';
import { ReviewDialog, SendBackDialog } from './dialogs/ReviewDialogs';
import { CompleteDialog, MessageDialog, ReassignDialog, ShowCardDialog } from './dialogs/TeamDialogs';
import { NoteDialog, VerifyDialog } from './dialogs/VerificationDialogs';
import type { Action, ActionOf, StageData } from './types';

export type { Action, StageData } from './types';

/**
 * Tombol tindakan untuk satu tahap, sesuai daftar dari server (StageActionsPresenter).
 * Tindakan tanpa isian langsung dikirim; yang perlu isian membuka dialog di folder dialogs/.
 */
export function StageActions({ stage, onDecideItems }: { stage: StageData; onDecideItems?: () => void }) {
    const [open, setOpen] = useState<Action['type'] | null>(null);
    const close = () => setOpen(null);
    const get = <T extends Action['type']>(t: T) => stage.actions.find((x) => x.type === t) as ActionOf<T> | undefined;
    const post = (action: string) => router.post(`/tahap/${stage.id}/${action}`, {}, { preserveScroll: true });
    const btn = (t: Action['type'], label: ReactNode, icon: ReactNode, variant: ButtonProps['variant'] = 'secondary') =>
        get(t) && <Button size="sm" variant={variant} onClick={() => setOpen(t)}>{icon}{label}</Button>;

    // Penyederhanaan 15 Des: satu tombol utama per keadaan, lalu tiga kelompok: minta tindakan OPD, koordinasi internal, hentikan.
    const item = (t: Action['type'], label: string, hint: string, icon: ReactNode, danger = false) =>
        get(t) ? [{ label, hint, icon, danger, onSelect: () => setOpen(t) }] : [];
    const toOpd = [
        ...item('message', 'Pesan atau klarifikasi', 'OPD membaca pesan di halaman permohonan.', <MessageSquare />),
        ...item('show_card', 'Minta data atau berkas', 'Munculkan formulir tambahan untuk OPD, mis. perbaikan temuan.', <LayoutPanelTop />),
        ...item('return_to_opd', 'Kembalikan berkas', 'OPD memperbaiki berkas pengajuan; status menjadi Perbaikan.', <Undo2 />),
    ];
    const internal = [
        ...item('reassign', 'Alihkan ke anggota lain', 'Penanggung jawab langkah berganti.', <UserRoundCog />),
        ...item('send_back', 'Tinjau ulang langkah sebelumnya', 'Kembalikan masalah ke tim langkah sebelumnya.', <CornerUpLeft />),
        ...item('skip_stage', 'Lewati langkah ini', 'Khusus koordinator untuk langkah opsional yang tidak diperlukan.', <SkipForward />),
    ];
    const stop = item('reject', 'Tolak permohonan', 'Semua langkah dihentikan, wajib alasan.', <ShieldX />, true);

    return (
        <div className="flex flex-wrap gap-2">
            {get('accept') && <Button size="sm" onClick={() => post('accept')}><Play /> Mulai kerjakan</Button>}
            {btn('verify', 'Berkas lengkap', <CheckCheck />, 'primary')}
            {btn('consolidate', 'Kirim hasil akhir', <FileUp />, 'accent')}
            {btn('complete', 'Selesaikan langkah', <CheckCheck />, 'primary')}
            {btn('resolve_review', 'Jawab tinjauan ulang', <CornerUpLeft />, 'primary')}
            {get('dismiss_notice') && <Button size="sm" variant="soft" onClick={() => post('dismiss-notice')}>Lanjutkan pekerjaan</Button>}
            {get('decide_items') && onDecideItems && <Button size="sm" variant="secondary" onClick={onDecideItems}><Hand /> Putuskan item</Button>}
            <MenuButton label="Minta tindakan OPD" icon={<Send />} items={toOpd} />
            <MenuButton label="Koordinasi internal" icon={<Users />} items={internal} variant="ghost" />
            <MenuButton label="Hentikan" icon={<ShieldX />} items={stop} variant="ghost" />

            {open === 'verify' && <VerifyDialog stage={stage} action={get('verify')!} onClose={close} />}
            {open === 'return_to_opd' && (
                <NoteDialog stage={stage} action="return" title="Kembalikan berkas ke OPD" label="Apa yang perlu diperbaiki?" submit="Kembalikan" askFile onClose={close}
                    description="OPD akan menerima formulir perbaikan berisi catatan ini. Tim yang sedang bekerja paralel akan diberi tahu." />
            )}
            {open === 'reject' && (
                <NoteDialog stage={stage} action="reject" title="Tolak permohonan" label="Alasan penolakan" submit="Tolak permohonan" danger askIdentity={get('reject')?.has_account} onClose={close}
                    description="Semua langkah dihentikan. Gunakan bila permohonan tidak memenuhi syarat sama sekali." />
            )}
            {open === 'complete' && <CompleteDialog stage={stage} action={get('complete')!} onClose={close} />}
            {open === 'show_card' && <ShowCardDialog stage={stage} action={get('show_card')!} onClose={close} />}
            {open === 'message' && <MessageDialog stage={stage} onClose={close} />}
            {open === 'send_back' && <SendBackDialog stage={stage} action={get('send_back')!} onClose={close} />}
            {open === 'resolve_review' && <ReviewDialog stage={stage} onClose={close} />}
            {open === 'consolidate' && <ConsolidateDialog stage={stage} action={get('consolidate')!} onClose={close} />}
            {open === 'reassign' && <ReassignDialog stage={stage} action={get('reassign')!} onClose={close} />}
            {open === 'skip_stage' && <SkipStageDialog stage={stage} onClose={close} />}
        </div>
    );
}

function SkipStageDialog({ stage, onClose }: { stage: StageData; onClose: () => void }) {
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const submit = () => {
        setBusy(true);
        router.post(`/tahap/${stage.id}/lewati`, { reason }, { preserveScroll: true, onSuccess: onClose, onFinish: () => setBusy(false) });
    };
    return (
        <FormDialog title={`Lewati "${stage.name}"`} description="Langkah opsional ini akan ditandai dilewati dan langkah berikutnya langsung dilanjutkan." submitLabel="Lewati langkah" processing={busy} disabled={!reason.trim()} onSubmit={submit} onClose={onClose}>
            <Field label="Alasan melewati" required><Textarea rows={3} value={reason} placeholder="Jelaskan mengapa langkah opsional ini tidak diperlukan untuk permohonan ini." onChange={(e) => setReason(e.target.value)} /></Field>
        </FormDialog>
    );
}

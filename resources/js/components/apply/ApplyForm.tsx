import type { CardValue, SharedProps } from '@/types';
import { useForm, usePage } from '@inertiajs/react';
import { Siren } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { CardsStep } from './CardsStep';
import { ItemsStep } from './ItemsStep';
import { LetterStep, withLetterScan } from './LetterStep';
import { ReviewStep } from './ReviewStep';
import { StepRail } from './StepRail';
import { emptyLetter, initialCardValues, titleOf, validateStep, type ApplyData, type Catalogs, type Group, type IntakeData, type LetterData, type StepKey, type SubmissionCard, type TitleFrom } from './types';
import { Icon } from '@/components/icons';
import { Button } from '@/components/ui/button';
import { forgetDraft, readDraft, saveDraft } from '@/lib/apply-draft';
import { scrollToFirstError } from '@/lib/scroll-error';

/**
 * Formulir pengajuan layanan, bertahap: isi formulir → kebutuhan → tinjau dan kirim. Dipakai OPD dan
 * petugas yang mengajukan dari surat resmi (letter = langkah tambahan "Surat dan kontak"). Memegang state formulir;
 * isi tiap langkah ada di berkas *Step.
 */

export interface ApplyFormProps {
    service: { id: number; code: string; name: string; description: string; icon: string; emergency: boolean; require_items: boolean; title_from?: TitleFrom | null; phases: { name: string; opened_by: string; result_label?: string }[] };
    itemGroups: Group[]; cards: SubmissionCard[]; catalogs: Catalogs;
    /** Isi awal dari titipan bot milik akun ini. */
    intake?: IntakeData | null;
}

const mergeCards = (a: ApplyData['cards'], b?: ApplyData['cards']) => Object.fromEntries([...new Set([...Object.keys(a), ...Object.keys(b ?? {})])].map((k) => [k, { ...a[k], ...b?.[k] }]));

export function ApplyForm({ service, itemGroups, cards, catalogs, action, letter, intake }: ApplyFormProps & { action: string; letter?: boolean }) {
    const { upload: { types: uploadTypes }, auth } = usePage<SharedProps>().props;
    // Urutan dari uji 14 Des: OPD mulai dari surat permohonan, baru memilih kebutuhan.
    const steps = ([
        { key: 'surat', label: 'Surat dan kontak', show: !!letter },
        { key: 'kartu', label: 'Isi formulir', show: true },
        { key: 'item', label: 'Kebutuhan', show: itemGroups.length > 0 },
        { key: 'kirim', label: 'Tinjau dan kirim', show: true },
    ] as { key: StepKey; label: string; show: boolean }[]).filter((s) => s.show);
    const [step, setStep] = useState(0);
    // Isian yang belum terkirim bertahan saat halaman dimuat ulang, tombol Kembali, atau sesi habis (lib/apply-draft).
    const draftKey = `${auth?.user.id}:${action}:${intake?.id ?? ''}`;
    const [draft, setDraft] = useState(() => readDraft(draftKey, cards, itemGroups));
    const sent = useRef(false);
    const blank: ApplyData = {
        title: intake?.title ?? '', items: (intake?.items ?? []).map((i, n) => ({ ...i, uid: -(n + 1) })), files: {},
        cards: mergeCards(initialCardValues(cards), intake?.cards), ...(letter ? { letter: emptyLetter } : {}), ...(intake ? { intake_id: intake.id, kept: intake.files } : {}),
    };
    const form = useForm<ApplyData>(draft ? {
        ...blank, title: draft.title, items: draft.items, cards: mergeCards(blank.cards, draft.cards),
        ...(letter ? { letter: { ...emptyLetter, ...draft.letter, file: null } } : {}),
    } : blank);
    useEffect(() => {
        if (!sent.current) saveDraft(draftKey, form.data, blank, cards);
    }, [form.data]); // eslint-disable-line react-hooks/exhaustive-deps
    const startOver = () => {
        forgetDraft(draftKey);
        form.setData(blank);
        setLocal({});
        setStep(0);
        setDraft(null);
    };
    const serverErrors = form.errors as Record<string, string>;
    const [local, setLocal] = useState<Record<string, string>>({});
    const errors = { ...serverErrors, ...local };
    const itemById = useMemo(() => Object.fromEntries(itemGroups.flatMap((g) => g.items.map((i) => [i.id, i]))), [itemGroups]);
    const cur = steps[step].key;

    // K-1: pesan galat hilang begitu isiannya diperbaiki (tanpa memunculkan galat baru sebelum Lanjut ditekan).
    useEffect(() => {
        if (!Object.keys(local).length) return;
        const now = validateStep(cur, form.data, itemById, cards, service.require_items, !service.title_from);
        const kept = Object.fromEntries(Object.entries(local).filter(([k]) => k in now).map(([k]) => [k, now[k]]));
        if (Object.keys(kept).length !== Object.keys(local).length) setLocal(kept);
    }, [form.data]); // eslint-disable-line react-hooks/exhaustive-deps

    const next = () => {
        const e = validateStep(cur, form.data, itemById, cards, service.require_items, !service.title_from);
        setLocal(e);
        if (!Object.keys(e).length) setStep(step + 1);
        else scrollToFirstError();
    };
    const setCardValue = (id: number | string, key: string, v: CardValue) => form.setData('cards', { ...form.data.cards, [id]: { ...form.data.cards[id], [key]: v } });
    const setCardFile = (id: number | string, key: string, f: File | null) => {
        const { [key]: _old, ...rest } = form.data.files[id] ?? {};
        form.setData('files', { ...form.data.files, [id]: f ? { ...rest, [key]: f } : rest });
    };
    const setLetter = (patch: Partial<LetterData>) => {
        const next = { ...form.data, letter: { ...form.data.letter!, ...patch } };
        // Pindaian surat sekaligus mengisi "Surat permohonan" di formulir layanan, agar petugas tidak mengunggah dua kali.
        if ('file' in patch) next.files = withLetterScan(cards, form.data.files, patch.file ?? null, form.data.letter!.file, uploadTypes);
        form.setData(next);
    };
    const submit = () => {
        form.transform((d) => ({ ...d, items: d.items.map(({ uid: _u, ...rest }) => rest) }));
        // Galat data surat dari server: kembali ke langkahnya supaya terlihat di isian yang salah.
        form.post(action, {
            forceFormData: true,
            onError: (e) => Object.keys(e).some((k) => k.startsWith('letter.')) && setStep(0),
            onSuccess: (page) => {
                // Sesi yang habis juga berakhir "sukses" di halaman masuk; simpanan baru dihapus bila permohonannya benar terkirim.
                if (!page.url.startsWith('/permohonan/')) return;
                sent.current = true;
                forgetDraft(draftKey);
            },
        });
    };

    return (
        <div className="grid grid-cols-[minmax(0,1fr)] gap-8 lg:grid-cols-[220px_minmax(0,1fr)]">
            <StepRail steps={steps} step={step} phases={service.phases} />

            <div className="min-w-0 space-y-5">
                {draft && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-brand-50 px-4 py-3 text-sm text-brand-900 ring-1 ring-brand-100">
                        <p>Isian Anda yang belum terkirim dipulihkan. Berkas perlu dipilih ulang.</p>
                        <Button variant="ghost" size="sm" onClick={startOver}>Mulai dari awal</Button>
                    </div>
                )}
                {intake && (
                    <p className="rounded-xl bg-brand-50 px-4 py-3 text-sm text-brand-900 ring-1 ring-brand-100">Terisi dari berkas yang Anda kirim lewat bot ({intake.ticket}). Periksa, lengkapi bila perlu, lalu kirim.</p>
                )}
                {service.emergency && (
                    <div className="flex gap-3 rounded-xl bg-rose-50 p-4 text-sm text-rose-800 ring-1 ring-rose-200">
                        <Siren className="size-5 shrink-0" />
                        <p>Layanan darurat: tim langsung bertindak tanpa menunggu pemeriksaan berkas. Isi seringkas mungkin.</p>
                    </div>
                )}

                {cur === 'surat' && <LetterStep data={form.data.letter!} onChange={setLetter} errors={errors} />}
                {cur === 'kartu' && (
                    <CardsStep cards={cards} askTitle={!service.title_from} data={form.data} onTitle={(v) => form.setData('title', v)} onValue={setCardValue} onFile={setCardFile} errors={errors} />
                )}
                {cur === 'item' && (
                    <ItemsStep items={form.data.items} onItems={(v) => form.setData('items', v)} groups={itemGroups} itemById={itemById} catalogs={catalogs} errors={errors} required={service.require_items} />
                )}
                {cur === 'kirim' && (
                    <ReviewStep data={{ ...form.data, title: titleOf(form.data, service.title_from) }} cards={cards} catalogs={catalogs} serviceName={service.name} emergency={service.emergency} onBehalf={letter} itemById={itemById} serverError={Object.values(serverErrors)[0]} />
                )}

                {Object.keys(local).length > 0 && <p role="alert" className="text-right text-sm font-medium text-rose-600">{Object.keys(local).length} isian belum lengkap. Lihat tanda merah di atas.</p>}
                <div className="flex items-center justify-between">
                    <Button variant="ghost" onClick={() => setStep(Math.max(0, step - 1))} disabled={step === 0}>Kembali</Button>
                    {step < steps.length - 1 ? (
                        <Button onClick={next}>Lanjut</Button>
                    ) : (
                        <Button variant="accent" size="lg" onClick={submit} disabled={form.processing}>
                            <Icon name="inbox" className="size-4" /> {form.processing ? 'Mengirim…' : 'Kirim permohonan'}
                        </Button>
                    )}
                </div>
            </div>
        </div>
    );
}

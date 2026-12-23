import { CheckCircle2, Download, ExternalLink, FileText, RefreshCw } from 'lucide-react';
import { useState } from 'react';
import { ListCard } from '@/components/ui/list-card';
import { cn, formatDateTime } from '@/lib/utils';
import { ResultMessageDialog } from './dialogs/ResultMessageDialog';
import { ReissueDialog } from './dialogs/ReissueDialog';
import { OutputLink } from './StageHandover';
import type { ResultData } from './types';

/**
 * Kartu "Hasil resmi": dokumen administrasi dari Tim Verifikasi (atau hasil penutupan oleh tim) beserta lampiran teknis
 * dari tim. Hasil yang diterbitkan ulang tetap tampil dengan tanda "diganti".
 */
export function ResultList({ results }: { results: ResultData[] }) {
    const link = 'rounded-lg p-2 text-brand-800 hover:bg-brand-50';
    const [message, setMessage] = useState<ResultData | null>(null);
    const [reissue, setReissue] = useState<ResultData | null>(null);
    return (
        <ListCard className="overflow-hidden ring-emerald-200" description="Dokumen resmi dan hasil layanan untuk permohonan ini."
            title={<span className="flex items-center gap-2"><CheckCircle2 className="size-4 text-emerald-600" /> Hasil akhir</span>}>
            {results.map((res) => (
                <li key={res.id} className={cn('flex items-start gap-3 px-5 py-3.5', res.replaced && 'opacity-60')}>
                    <FileText className="mt-0.5 size-5 shrink-0 text-emerald-600" />
                    <div className="min-w-0 flex-1">
                        <p className="font-medium text-slate-900">{res.title}{res.replaced && <span className="ml-2 text-xs font-normal text-slate-500">(diganti)</span>}</p>
                        <p className="text-xs text-slate-500">{formatDateTime(res.created_at)}{res.sender ? `, oleh ${res.sender}` : ''}</p>
                        {res.note && <p className="mt-1 whitespace-pre-line text-sm text-slate-600">{res.note}</p>}
                        {res.attachments && res.attachments.length > 0 && (
                            <div className="mt-2 space-y-1">
                                <p className="text-xs font-semibold text-slate-500">Lampiran teknis</p>
                                {res.attachments.map((o) => <div key={o.id}><OutputLink o={o} /></div>)}
                            </div>
                        )}
                        {res.can_message && !res.replaced && (
                            <div className="mt-2 rounded-lg bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200">
                                <p className="text-xs font-semibold text-slate-500">Pesan di tautan pemohon</p>
                                <p className="whitespace-pre-line text-slate-700">{res.message || 'Belum ada pesan.'}</p>
                                <button type="button" onClick={() => setMessage(res)} className="py-1 text-xs font-semibold text-brand-700 hover:underline">{res.message ? 'Ubah pesan' : 'Tulis pesan'}</button>
                            </div>
                        )}
                        {res.can_reissue && (
                            <button onClick={() => setReissue(res)} className="mt-2 inline-flex items-center gap-1 text-xs font-medium text-brand-700 hover:underline"><RefreshCw className="size-3" /> Perbarui dokumen</button>
                        )}
                    </div>
                    {res.download && <a href={res.download} className={link} aria-label="Unduh"><Download className="size-4" /></a>}
                    {res.link && <a href={res.link} target="_blank" rel="noreferrer" className={link} aria-label="Buka tautan"><ExternalLink className="size-4" /></a>}
                </li>
            ))}
            {message && <ResultMessageDialog result={message} onClose={() => setMessage(null)} />}
            {reissue && <ReissueDialog result={reissue} onClose={() => setReissue(null)} />}
        </ListCard>
    );
}

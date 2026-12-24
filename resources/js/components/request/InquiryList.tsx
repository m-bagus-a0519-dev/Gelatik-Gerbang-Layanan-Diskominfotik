import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/form';
import { Avatar, EmptyState } from '@/components/ui/misc';
import { cn, formatDateTime, timeAgo } from '@/lib/utils';
import type { InquiryData } from './types';

/** Tab "Pimpinan": pertanyaan/teguran pimpinan dan jawaban tim. Tim yang dituju bisa menjawab di tempat. */
export function InquiryList({ inquiries }: { inquiries: InquiryData[] }) {
    if (!inquiries.length) return <EmptyState title="Belum ada pertanyaan pimpinan">Pimpinan bisa mengirim pertanyaan atau teguran bila ada langkah yang tertunda.</EmptyState>;
    return <div className="space-y-4">{inquiries.map((q) => <InquiryRow key={q.id} q={q} />)}</div>;
}

function InquiryRow({ q }: { q: InquiryData }) {
    const [answer, setAnswer] = useState('');
    return (
        <div className={cn('rounded-xl p-4 ring-1', q.kind === 'teguran' ? 'ring-rose-200' : 'ring-amber-200')}>
            <div className="flex items-start gap-3">
                <Avatar name={q.from} />
                <div className="min-w-0 flex-1">
                    <p className="text-sm"><b className="text-slate-900">{q.from}</b> <span className="text-slate-500">mengirim {q.kind} untuk {q.team ?? 'Tim Verifikasi'}, {timeAgo(q.created_at)}</span></p>
                    <p className="mt-1 text-slate-800">{q.message}</p>
                    {q.answer && (
                        <div className="mt-3 rounded-lg bg-slate-50 p-3 text-sm">
                            <p className="text-slate-800">{q.answer}</p>
                            <p className="mt-1 text-xs text-slate-500">{q.answered_by}, {formatDateTime(q.answered_at)}</p>
                        </div>
                    )}
                    {q.can_answer && (
                        <div className="mt-3 flex gap-2">
                            <Input value={answer} onChange={(e) => setAnswer(e.target.value)} placeholder="Tulis jawaban" className="flex-1" />
                            <Button disabled={!answer.trim()} onClick={() => router.post(`/pertanyaan/${q.id}/jawab`, { answer }, { preserveScroll: true })}>Jawab</Button>
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}

import { useEffect, useRef, useState } from 'react';
import type { Issue } from '@/lib/flow-validate';
import type { Definition } from '@/types';

/**
 * Hasil pemeriksaan sebelum terbit dari server (DefinitionValidator), diminta ulang 0,5 detik setelah perubahan
 * terakhir. Nilai awal dari props halaman, jadi daftar masalah langsung tampil saat halaman dibuka.
 */
export function useIssues(url: string, def: Definition, initial: Issue[]): { issues: Issue[]; checking: boolean } {
    const [issues, setIssues] = useState<Issue[]>(initial);
    const [checking, setChecking] = useState(false);
    const first = useRef(true);
    useEffect(() => {
        if (first.current) { first.current = false; return; }
        const ctrl = new AbortController();
        const t = setTimeout(async () => {
            setChecking(true);
            try {
                const xsrf = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
                const res = await fetch(url, {
                    method: 'POST', signal: ctrl.signal, credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ definition: def }),
                });
                if (res.ok) setIssues((await res.json()).issues);
            } catch {
                // dibatalkan oleh perubahan berikutnya atau jaringan putus: biarkan hasil terakhir
            } finally {
                setChecking(false);
            }
        }, 500);
        return () => { clearTimeout(t); ctrl.abort(); };
    }, [url, def]);
    return { issues, checking };
}

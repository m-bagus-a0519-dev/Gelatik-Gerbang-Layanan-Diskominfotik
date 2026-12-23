import { useEffect, useMemo, useRef, useState } from 'react';
import type { Analysis, Flow, FlowDefinition, FlowIssue } from './types';

export interface CheckResult { issues: FlowIssue[]; analysis: Analysis; definition: FlowDefinition; can_test?: boolean }

/** Kunci struktur alur tanpa koordinat x/y: menggeser kotak di kanvas tidak perlu memanggil server. */
function structuralKey(flow: Flow): string {
    return JSON.stringify({
        teams: flow.teams,
        edges: flow.edges,
        nodes: flow.nodes.map(({ x: _x, y: _y, ...rest }) => rest),
    });
}

/** Terjemahan dan pemeriksaan gambar alur oleh server, diminta ulang 0,4 detik setelah perubahan struktur terakhir. */
export function useFlowCheck(url: string, flow: Flow, initial: CheckResult): CheckResult & { checking: boolean; failed: boolean } {
    const [result, setResult] = useState(initial);
    const [checking, setChecking] = useState(false);
    const [failed, setFailed] = useState(false);
    const first = useRef(true);
    const flowRef = useRef(flow);
    flowRef.current = flow;
    const key = useMemo(() => structuralKey(flow), [flow]);

    useEffect(() => {
        if (first.current) { first.current = false; return; }
        const ctrl = new AbortController();
        setChecking(true);
        setFailed(false);
        const t = setTimeout(async () => {
            try {
                const xsrf = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
                const res = await fetch(url, {
                    method: 'POST', signal: ctrl.signal, credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ definition: { flow: flowRef.current } }),
                });
                if (res.ok) {
                    setResult(await res.json());
                    setFailed(false);
                } else {
                    setFailed(true);
                }
                setChecking(false);
            } catch {
                if (!ctrl.signal.aborted) {
                    setChecking(false);
                    setFailed(true);
                }
            }
        }, 400);
        return () => { clearTimeout(t); ctrl.abort(); };
    }, [url, key]);
    return { ...result, checking, failed };
}

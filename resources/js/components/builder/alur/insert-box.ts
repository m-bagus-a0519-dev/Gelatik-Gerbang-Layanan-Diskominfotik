import { nextId, patchBox, type Flow, type FlowBox, type FlowLine } from './types';

/**
 * Tombol + di daftar tim (docs/28 A1): kotak baru menjadi langkah terakhir sebelum Tim Verifikasi penutup, atau sebelum
 * "OPD menerima hasil" bila penutupnya belum ada, dan langsung tersambung. Garisnya garis biasa: bisa dihapus dan digeser.
 */
export function insertBox(flow: Flow, box: FlowBox): Flow {
    const at = Object.fromEntries(flow.nodes.map((n) => [n.id, n]));
    const into = (id: string) => flow.edges.filter((e) => e.to === id).map((e) => e.from);
    const outOf = (id: string) => flow.edges.filter((e) => e.from === id).map((e) => e.to);
    const end = flow.nodes.find((n) => n.kind === 'end')!;

    // Verifikasi penutup: hanya menuju akhir, dan bukan pemeriksa berkas tepat sesudah kotak OPD pembuka.
    const opens = (id: string) => at[id]?.kind === 'start' || !!at[id]?.new_phase;
    const closing = flow.nodes.filter((n) => n.kind === 'verif' && outOf(n.id).every((t) => t === end.id)
        && !into(n.id).some(opens) && (outOf(n.id).length > 0 || into(n.id).length > 0)).pop();
    const target = closing ?? end;

    let before = into(target.id);
    if (!before.length) {
        // Belum ada yang menuju penutup: sambung dari ujung alur yang sudah tersambung dari "OPD mengajukan".
        const seen = new Set<string>();
        const stack = flow.nodes.filter((n) => n.kind === 'start').map((n) => n.id);
        while (stack.length) {
            const id = stack.pop()!;
            if (seen.has(id)) continue;
            seen.add(id);
            stack.push(...outOf(id));
        }
        before = [...seen].filter((id) => id !== end.id && !outOf(id).length);
    }

    const prev = before.map((id) => at[id]).filter(Boolean);
    const x = Math.max(...prev.map((n) => n.x), 0) + GAP;
    let y = prev.length ? Math.round(prev.reduce((s, n) => s + n.y, 0) / prev.length) : target.y;
    // Penutup dan semua yang sejajar atau di kanannya bergeser agar urutannya terbaca dari kiri ke kanan.
    const shift = Math.max(0, x + GAP - target.x);
    const nodes = flow.nodes.map((n) => (n.x >= target.x && !before.includes(n.id) ? { ...n, x: n.x + shift } : n));
    while (nodes.some((n) => Math.abs(n.x - x) < 200 && Math.abs(n.y - y) < 80)) y += 96;

    return {
        ...flow, nodes: [...nodes, { ...box, x, y }],
        edges: [
            ...flow.edges.filter((e) => e.to !== target.id || !before.includes(e.from)),
            ...before.map((from) => ({ from, to: box.id })), { from: box.id, to: target.id },
        ],
    };
}

/** Tombol + di garis (docs/28 N2): kotak baru masuk di antara dua kotak; yang di kanan bergeser agar tidak bertumpuk. */
export function insertOnLine(flow: Flow, box: FlowBox, line: FlowLine): Flow {
    const from = flow.nodes.find((n) => n.id === line.from);
    const to = flow.nodes.find((n) => n.id === line.to);
    if (!from || !to) return flow;
    const forward = to.x > from.x;
    const shift = forward ? Math.max(0, from.x + 2 * GAP - to.x) : 0;
    const nodes = shift ? flow.nodes.map((n) => (n.x >= to.x ? { ...n, x: n.x + shift } : n)) : flow.nodes;
    const x = Math.round((from.x + to.x + shift) / 2);
    let y = Math.round((from.y + to.y) / 2);
    while (nodes.some((n) => Math.abs(n.x - x) < 200 && Math.abs(n.y - y) < 80)) y += 96;

    return {
        ...flow, nodes: [...nodes, { ...box, x, y }],
        edges: [...flow.edges.filter((e) => e.from !== line.from || e.to !== line.to), { from: line.from, to: box.id }, { from: box.id, to: line.to }],
    };
}

/**
 * Pilihan "Kirim hasil dulu" di kotak OPD (uji 29 Des F3): hasil lewat Tim Verifikasi, jadi semua garis masuk diarahkan ke satu
 * Tim Verifikasi tepat sebelum kotak itu. Yang sudah ada di salah satu cabang dipakai. Saat dimatikan, kotak itu dilepas lagi.
 */
export function setNewPhase(flow: Flow, id: string, on: boolean): Flow {
    const at = Object.fromEntries(flow.nodes.map((n) => [n.id, n]));
    const into = (x: string) => flow.edges.filter((e) => e.to === x).map((e) => e.from);
    const before = into(id);
    // Pemeriksa berkas tepat sesudah kotak OPD pembuka bukan penutup bagian.
    const closing = before.find((x) => at[x]?.kind === 'verif' && !at[x].package && flow.edges.filter((e) => e.from === x).length === 1
        && !into(x).some((p) => at[p]?.kind === 'start' || at[p]?.new_phase));
    const patched = patchBox(flow, id, { new_phase: on || undefined, ...(on ? {} : { auto: undefined }) });
    if (!on) return closing && before.length === 1 ? removeBox(patched, closing) : patched;
    if (!before.length || (closing && before.length === 1)) return patched;

    const box = at[id];
    const ver = closing ?? nextId(flow, 'v');
    const nodes = closing ? patched.nodes : [...patched.nodes.map((n) => (n.x >= box.x ? { ...n, x: n.x + GAP } : n)), { id: ver, kind: 'verif' as const, x: box.x, y: box.y }];
    return { ...patched, nodes, edges: [
        ...flow.edges.filter((e) => e.to !== id), ...before.filter((x) => x !== ver).map((from) => ({ from, to: ver })), { from: ver, to: id },
    ] };
}

/** Hapus kotak dan sambungkan lagi kotak sebelum dan sesudahnya, kecuali keduanya masih terhubung lewat jalur lain. */
export function removeBox(flow: Flow, id: string): Flow {
    const edges = flow.edges.filter((e) => e.from !== id && e.to !== id);
    const reaches = (a: string, b: string) => {
        const seen = new Set<string>();
        const stack = [a];
        while (stack.length) {
            const at = stack.pop()!;
            if (at === b) return true;
            if (seen.has(at)) continue;
            seen.add(at);
            stack.push(...edges.filter((e) => e.from === at).map((e) => e.to));
        }
        return false;
    };
    const before = flow.edges.filter((e) => e.to === id).map((e) => e.from);
    const after = flow.edges.filter((e) => e.from === id).map((e) => e.to);
    before.forEach((from) => after.forEach((to) => { if (!reaches(from, to) && !reaches(to, from)) edges.push({ from, to }); }));

    return { ...flow, nodes: flow.nodes.filter((b) => b.id !== id), edges };
}

const GAP = 250;

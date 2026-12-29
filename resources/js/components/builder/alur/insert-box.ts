import type { Flow, FlowBox } from './types';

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

const GAP = 250;

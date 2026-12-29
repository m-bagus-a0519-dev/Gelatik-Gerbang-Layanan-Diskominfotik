import * as Menu from '@radix-ui/react-dropdown-menu';
import { BaseEdge, EdgeLabelRenderer, getBezierPath, useViewport, type Edge, type EdgeProps } from '@xyflow/react';
import { Plus, Trash2 } from 'lucide-react';
import { memo } from 'react';
import { tc } from '@/lib/utils';
import type { BoxChoice } from './Palette';

export interface LineData extends Record<string, unknown> { onDelete?: () => void; onInsert?: (what: string) => void; choices?: BoxChoice[]; near?: 'source' | 'target' }

/** Garis alur: tombol + menyisipkan kotak di garis itu (docs/28 N2); garis yang dipilih bisa dihapus. */
export const LineEdge = memo(function LineEdge({ id, sourceX, sourceY, targetX, targetY, sourcePosition, targetPosition, style, markerEnd, selected, data }: EdgeProps<Edge<LineData>>) {
    const [path, midX, midY] = getBezierPath({ sourceX, sourceY, sourcePosition, targetX, targetY, targetPosition });
    // Garis panjang bisa lewat di belakang kotak lain; tombolnya ditaruh dekat kotak asal atau tujuan supaya tidak menutupi tulisan.
    const long = targetX - sourceX > 160;
    const [x, y] = !long || !data?.near ? [midX, midY] : data.near === 'source' ? [sourceX + 29, sourceY] : [targetX - 29, targetY];
    // Diagram panjang tampil kecil; tombolnya dibesarkan kembali secukupnya supaya tetap mudah ditekan.
    const scale = Math.min(1.8, Math.max(1, 1 / useViewport().zoom));
    const { onDelete, onInsert, choices = [] } = data ?? {};
    return (
        <>
            <BaseEdge id={id} path={path} markerEnd={markerEnd} style={style} interactionWidth={24} />
            {(onInsert || (selected && onDelete)) && (
                <EdgeLabelRenderer>
                    <div onClick={(e) => e.stopPropagation()} className="nodrag nopan pointer-events-auto absolute flex items-center gap-1"
                        style={{ transform: `translate(-50%, -50%) translate(${x}px,${y}px) scale(${scale})`, zIndex: selected ? 1002 : 1001 }}>
                        {onInsert && (
                            <Menu.Root modal={false}>
                                <Menu.Trigger aria-label="Sisipkan kotak di garis ini" title="Sisipkan kotak di sini"
                                    className="flex size-6 items-center justify-center rounded-full bg-white text-brand-800 shadow-sm ring-1 ring-slate-300 hover:bg-brand-50 hover:ring-brand-400 data-[state=open]:bg-brand-900 data-[state=open]:text-white">
                                    <Plus className="size-3.5" />
                                </Menu.Trigger>
                                <Menu.Portal>
                                    <Menu.Content sideOffset={6} collisionPadding={8} className="z-50 max-h-[var(--radix-dropdown-menu-content-available-height)] w-64 overflow-y-auto rounded-xl bg-white py-1 shadow-lg ring-1 ring-slate-200">
                                        <Menu.Label className="px-3 py-1.5 text-xs font-semibold text-slate-500">Sisipkan di sini</Menu.Label>
                                        {choices.map((c) => (
                                            <Menu.Item key={c.what} onSelect={() => onInsert(c.what)} className="flex cursor-pointer items-center gap-2.5 px-3 py-2 text-sm font-medium text-slate-800 outline-none data-[highlighted]:bg-slate-100">
                                                {c.icon ?? <span className={`size-3 shrink-0 rounded-full ${tc(c.color).dot}`} />}
                                                <span className="min-w-0 truncate">{c.label}</span>
                                            </Menu.Item>
                                        ))}
                                    </Menu.Content>
                                </Menu.Portal>
                            </Menu.Root>
                        )}
                        {selected && onDelete && (
                            <button type="button" onClick={onDelete} className="flex items-center gap-1 rounded-full bg-rose-600 px-2.5 py-1 text-xs font-medium whitespace-nowrap text-white shadow-md hover:bg-rose-700">
                                <Trash2 className="size-3" /> Hapus garis
                            </button>
                        )}
                    </div>
                </EdgeLabelRenderer>
            )}
        </>
    );
});

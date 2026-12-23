import type { TrackModel } from '@/lib/track';

/** Ukuran dan posisi titik progress bar. Satu sumber untuk titik, label, dan garis agar selalu sejajar. */

export const DOT = 38;
export const LABEL_W = 150;
export const COL_W = 176;
export const ROW_H = 104;
export const TOP = 64;
export const PAD_X = LABEL_W / 2 + 14;

export const cx = (col: number) => PAD_X + col * COL_W;
export const cy = (row: number) => TOP + row * ROW_H + DOT / 2;

export const sizeOf = (m: TrackModel) => ({ w: cx(m.cols - 1) + LABEL_W / 2 + 14, h: TOP + m.rows * ROW_H + 8 });

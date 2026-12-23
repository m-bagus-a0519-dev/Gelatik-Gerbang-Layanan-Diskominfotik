import { useId } from 'react';

/**
 * Motif belah ketupat halus terinspirasi kain tapis Lampung (emas 13% di atas navy).
 * Memakai useId agar beberapa pola tapis di halaman yang sama tidak saling menimpa.
 */
export function Tapis({ className, color = 'currentColor', opacity = 0.13 }: { className?: string; color?: string; opacity?: number }) {
    const id = useId();
    const patternId = `tapis-${id.replace(/:/g, '')}`;
    return (
        <svg className={className} aria-hidden="true" width="100%" height="100%">
            <defs>
                <pattern id={patternId} width="56" height="28" patternUnits="userSpaceOnUse">
                    <g fill="none" stroke={color} strokeWidth="1.2" opacity={opacity}>
                        <path d="M0 14 L14 2 L28 14 L42 2 L56 14" />
                        <path d="M0 14 L14 26 L28 14 L42 26 L56 14" />
                        <path d="M14 8 L20 14 L14 20 L8 14 Z" />
                        <path d="M42 8 L48 14 L42 20 L36 14 Z" />
                    </g>
                    <circle cx="28" cy="14" r="1.6" fill={color} opacity={opacity * 1.5} />
                </pattern>
            </defs>
            <rect width="100%" height="100%" fill={`url(#${patternId})`} />
        </svg>
    );
}

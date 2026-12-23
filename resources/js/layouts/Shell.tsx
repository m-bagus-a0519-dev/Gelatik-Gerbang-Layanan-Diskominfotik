import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { SharedProps } from '@/types';
import AppLayout from './AppLayout';
import PortalLayout from './PortalLayout';

/** Pilih tata letak sesuai peran: OPD → portal, lainnya → aplikasi internal. */
export default function Shell({ title, active, children, wide }: { title: string; active?: string; children: ReactNode; wide?: boolean }) {
    const role = usePage<SharedProps>().props.auth?.user.role;
    return role === 'opd' ? (
        <PortalLayout title={title} active={active}>{children}</PortalLayout>
    ) : (
        <AppLayout title={title} active={active} wide={wide}>{children}</AppLayout>
    );
}

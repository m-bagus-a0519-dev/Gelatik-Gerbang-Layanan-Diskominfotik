import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast, Toaster } from 'sonner';
import { PasswordGate } from '@/components/pwa/PasswordGate';
import type { SharedProps } from '@/types';

/** Menampilkan pesan flash dari server sebagai toast. */
export function Flash() {
    const { flash, errors, auth } = usePage<SharedProps>().props;
    useEffect(() => {
        if (flash?.success) toast.success(flash.success);
        if (flash?.error) toast.error(flash.error);
    }, [flash?.success, flash?.error]);
    useEffect(() => {
        const first = Object.entries(errors ?? {}).find(([k]) => k !== 'butuh_sandi')?.[1];
        if (first) toast.error(first);
    }, [errors]);
    return <><Toaster position="top-right" richColors closeButton toastOptions={{ className: 'font-sans' }} />{auth && <PasswordGate />}</>;
}

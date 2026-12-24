import { router } from '@inertiajs/react';
import { clearDrafts } from './apply-draft';
import { clearPwaCaches } from './pwa';
import { setBadge, stopPush } from './push';

/** Keluar dari portal: hentikan notifikasi perangkat ini, bersihkan cache dan isian yang belum terkirim, lalu akhiri sesi. */
export async function signOut(): Promise<void> {
    await Promise.race([stopPush(), new Promise((done) => setTimeout(done, 1500))]);
    setBadge(0);
    clearPwaCaches();
    clearDrafts();
    router.post('/logout');
}

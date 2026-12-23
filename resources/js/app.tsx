import '../css/app.css';
import { createInertiaApp, router } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { toast } from 'sonner';
import { initInstallCapture } from './lib/install';
import { registerPwaServiceWorker } from './lib/pwa';

const corePages = import.meta.glob('./pages/**/*.tsx');
const modulePages = import.meta.glob('../../modules/*/resources/js/pages/**/*.tsx');

function resolveModulePage(name: string) {
    const [modKey, pagePath] = name.slice('modul::'.length).split('/', 2);
    const rest = name.slice(`modul::${modKey}/`.length);
    const hit = Object.entries(modulePages).find(([k]) => {
        const m = k.match(/\.\.\/\.\.\/modules\/([^/]+)\/resources\/js\/pages\/(.+)\.tsx$/);
        return m && m[1].toLowerCase() === modKey.toLowerCase() && m[2] === rest;
    });
    if (!hit) throw new Error(`Halaman modul tidak ditemukan: ${name} (${pagePath ?? ''})`);
    return hit[1]();
}

createInertiaApp({
    // Nama portal ditambahkan oleh <PageTitle> karena bisa diubah superadmin.
    title: (title) => title,
    resolve: (name) => {
        if (name.startsWith('modul::')) {
            return resolveModulePage(name) as never;
        }
        // Dimuat per halaman supaya penyusun alur (React Flow + ELK) tidak membebani halaman lain.
        const page = corePages[`./pages/${name}.tsx`];
        if (!page) throw new Error(`Halaman tidak ditemukan: ${name}`);
        return page() as never;
    },
    setup({ el, App, props }) {
        createRoot(el!).render(<App {...props} />);
    },
    progress: { color: 'var(--color-gold-400)' },
});

// Tangkap beforeinstallprompt sejak awal, daftarkan SW, dan tangani galat jaringan Inertia dengan ramah.
initInstallCapture();
registerPwaServiceWorker();

if (typeof window !== 'undefined') {
    // Kiriman ditahan saat luring supaya isian tidak hilang (docs/14 §6); membuka halaman tetap dicoba.
    router.on('before', (event) => {
        if (!navigator.onLine && event.detail.visit.method !== 'get') {
            event.preventDefault();
            toast.error('Anda sedang luring. Isian belum terkirim; coba lagi setelah tersambung.');
        }
    });
    router.on('networkError', (event) => {
        if (!navigator.onLine) {
            event.preventDefault();
            window.dispatchEvent(new CustomEvent('pwa:offline-error'));
        }
    });
}

if (typeof window !== 'undefined') {
    window.addEventListener('vite:preloadError', (event) => {
        event.preventDefault();
        try {
            if (!window.sessionStorage.getItem('pwa_chunk_reloaded')) {
                window.sessionStorage.setItem('pwa_chunk_reloaded', '1');
                window.location.reload();
            }
        } catch {
            window.location.reload();
        }
    });
}

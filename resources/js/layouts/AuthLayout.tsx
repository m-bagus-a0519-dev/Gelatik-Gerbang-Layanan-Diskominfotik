import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Logo, PageTitle } from '@/components/Brand';
import { Tapis } from '@/components/Tapis';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';
import { Flash } from './Flash';

/** Kerangka halaman akun sebelum masuk (daftar, konfirmasi email, lupa sandi): panel navy bertapis dan isi putih. */
export function AuthLayout({ title, description, aside, wide, children }: { title: string; description?: ReactNode; aside?: ReactNode; wide?: boolean; children: ReactNode }) {
    const { hero } = usePage<SharedProps>().props;
    return (
        <>
            <PageTitle title={title} />
            <Flash />
            <div className={cn('grid min-h-screen bg-white text-ink', wide ? 'lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]' : 'lg:grid-cols-2')}>
                <div className="relative overflow-hidden bg-brand-900 px-6 py-5 text-white pt-safe lg:flex lg:flex-col lg:p-12">
                    <Tapis className="pointer-events-none absolute inset-0 text-gold-400" opacity={0.13} />
                    <a href="/" className="relative inline-block py-1" aria-label="Halaman depan"><Logo light /></a>
                    <div className="relative hidden lg:my-auto lg:block">
                        {aside ?? <p className="max-w-sm text-4xl font-extrabold leading-[1.12] tracking-[-0.02em]">{hero.title} <span className="text-gold-400">{hero.highlight}</span></p>}
                    </div>
                </div>
                <main className="flex flex-col justify-center px-6 py-10 pb-safe sm:px-12">
                    <div className={cn('mx-auto w-full', wide ? 'max-w-2xl' : 'max-w-md')}>
                        <h1 className="text-2xl font-bold tracking-tight text-ink">{title}</h1>
                        {description && <div className="mt-1 text-[15px] text-muted">{description}</div>}
                        <div className="mt-6">{children}</div>
                    </div>
                </main>
            </div>
        </>
    );
}

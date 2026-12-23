import { Link, usePage } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';
import AppLayout from '@/layouts/AppLayout';
import type { SharedProps } from '@/types';

/** Halaman penolakan dan halaman tidak ditemukan yang berpenjelasan (temuan UA-8), menggantikan "403 Forbidden" mentah. */
export default function ErrorPage({ status, message }: { status: number; message?: string | null }) {
    const { auth } = usePage<SharedProps>().props;
    const title = status === 404 ? 'Halaman tidak ditemukan' : 'Anda tidak punya akses ke halaman ini';
    const body = message || (status === 404
        ? 'Alamatnya mungkin salah atau datanya sudah tidak ada.'
        : 'Halaman ini untuk peran atau tim lain. Bila Anda baru dipindahkan tim, minta admin website memeriksa keanggotaan Anda.');
    const content = (
        <div className="mx-auto max-w-lg py-16 text-center">
            <ShieldAlert className="mx-auto size-10 text-slate-400" />
            <h1 className="mt-4 text-xl font-bold text-slate-900">{title}</h1>
            <p className="mt-2 text-sm text-slate-600">{body}</p>
            <Link href={auth?.user ? '/beranda' : '/login'} className="mt-6 inline-block rounded-lg bg-brand-800 px-4 py-2 text-sm font-semibold text-white">
                {auth?.user ? 'Kembali ke beranda' : 'Masuk'}
            </Link>
        </div>
    );
    return auth?.user ? <AppLayout title={title}>{content}</AppLayout> : content;
}

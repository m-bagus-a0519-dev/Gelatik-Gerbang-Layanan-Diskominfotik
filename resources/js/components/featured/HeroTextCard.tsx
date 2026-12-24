import { HeroPreview } from '@/components/featured/HeroPreview';
import { Card, CardHeader } from '@/components/ui/card';
import { Field, Input, Textarea } from '@/components/ui/form';
import type { Hero } from '@/types';

/** Isian teks hero halaman depan; isian yang dikosongkan kembali ke teks bawaan. */
export function HeroTextCard({ value, defaults, errors, onChange }: { value: Hero; defaults: Hero; errors: Partial<Record<string, string>>; onChange: (next: Hero) => void }) {
    const bind = (key: keyof Hero, maxLength: number) => ({
        value: value[key],
        maxLength,
        placeholder: defaults[key],
        onChange: (e: { target: { value: string } }) => onChange({ ...value, [key]: e.target.value }),
    });

    return (
        <Card className="mb-6 rounded-2xl border border-line shadow-none ring-0">
            <CardHeader title="Tulisan di halaman depan" description="Teks besar di bagian atas halaman depan publik. Kosongkan sebuah isian untuk memakai teks bawaan." />
            <div className="grid gap-6 px-5 pb-5 lg:grid-cols-2">
                <div className="space-y-4">
                    <Field label="Label kecil di atas judul" error={errors['hero.badge']}>
                        <Input {...bind('badge', 80)} />
                    </Field>
                    <Field label="Judul baris pertama" error={errors['hero.title']}>
                        <Input {...bind('title', 60)} />
                    </Field>
                    <Field label="Judul baris kedua (berwarna emas)" error={errors['hero.highlight']}>
                        <Input {...bind('highlight', 60)} />
                    </Field>
                    <Field label="Deskripsi" error={errors['hero.description']}>
                        <Textarea {...bind('description', 300)} />
                    </Field>
                </div>
                <HeroPreview value={value} defaults={defaults} />
            </div>
        </Card>
    );
}

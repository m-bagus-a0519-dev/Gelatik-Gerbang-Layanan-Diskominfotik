/** Salin teks; tanpa HTTPS peramban menolak papan klip, jadi pakai cara lama. Mengembalikan apakah berhasil. */
export async function copyText(text: string): Promise<boolean> {
    try {
        await navigator.clipboard.writeText(text);
        return true;
    } catch {
        const el = document.createElement('textarea');
        el.value = text;
        el.style.position = 'fixed';
        el.style.opacity = '0';
        // Di dalam dialog, fokus terkunci: tempel di dialognya supaya bisa dipilih.
        (document.querySelector('[role=dialog]') ?? document.body).appendChild(el);
        el.select();
        const ok = document.execCommand('copy');
        el.remove();
        return ok;
    }
}

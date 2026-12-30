/** Gulir ke pesan galat isian pertama. Dipanggil sesudah galatnya dipasang, karena formulir panjang bisa menyembunyikannya di luar layar. */
export function scrollToFirstError(root: ParentNode = document): void {
    setTimeout(() => root.querySelector('[data-field-error]')?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 50);
}

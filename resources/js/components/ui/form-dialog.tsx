import { Send } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from './button';
import { Dialog } from './dialog';

/**
 * Dialog formulir standar: judul, isi, tombol Batal + tombol kirim. Dipakai semua dialog tindakan
 * supaya tampilan dan perilaku (nonaktif saat memproses) seragam.
 */
export function FormDialog({ onClose, title, description, submitLabel, onSubmit, processing, disabled, danger, size, children, open = true, icon = <Send />, extra }: {
    onClose: () => void; title: ReactNode; description?: ReactNode; submitLabel: string; onSubmit: () => void;
    processing?: boolean; disabled?: boolean; danger?: boolean; size?: 'sm' | 'md' | 'lg' | 'xl'; children: ReactNode; open?: boolean; icon?: ReactNode; extra?: ReactNode;
}) {
    return (
        <Dialog
            open={open}
            onOpenChange={(v) => !v && onClose()}
            title={title}
            description={description}
            size={size}
            footer={
                <>
                    {extra}
                    <Button variant="ghost" onClick={onClose}>Batal</Button>
                    <Button variant={danger ? 'danger' : 'primary'} onClick={onSubmit} disabled={processing || disabled}>
                        {icon} {processing ? 'Memproses…' : submitLabel}
                    </Button>
                </>
            }
        >
            {children}
        </Dialog>
    );
}

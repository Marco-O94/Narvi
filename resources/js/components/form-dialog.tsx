import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { opener } from '@/components/confirm-dialog';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';

type Opened = { open: boolean; onOpenChange: (open: boolean) => void };

/** The dialogs of a row or of a screen, of which one is open at most. */
export function useDialogs<Name extends string>() {
    const [open, show] = useState<Name | null>(null);
    const dialog = (name: Name): Opened => ({
        open: open === name,
        onOpenChange: (isOpen) => show(isOpen ? name : null),
    });

    return { show, dialog };
}

/** A form that adds or changes one thing of a list. Render it outside the RowMenu that opens it. */
export function FormDialog({
    open,
    onOpenChange,
    title,
    description,
    children,
}: Opened & {
    title: string;
    /** Only what the title and the fields cannot say. */
    description?: ReactNode;
    /** The form, with its buttons. */
    children: ReactNode;
}) {
    const returnTo = useRef<HTMLElement | null>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                className="max-h-[90dvh] overflow-y-auto"
                {...(!description && { 'aria-describedby': undefined })}
                onOpenAutoFocus={() => {
                    returnTo.current = opener();
                }}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    returnTo.current?.focus();
                }}
            >
                <DialogTitle>{title}</DialogTitle>
                {description && (
                    <DialogDescription>{description}</DialogDescription>
                )}
                {children}
            </DialogContent>
        </Dialog>
    );
}

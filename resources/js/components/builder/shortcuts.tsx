import type { ReactNode } from 'react';
import { keysOf } from '@/components/builder/keys';
import { onRoot, useRoot } from '@/components/builder/root';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { msg, t } from '@/lib/t';

const shortcuts: [what: string, ...keys: string[]][] = [
    [msg('Select the block before or after'), '↑', '↓'],
    [msg('Select the parent, or the first block inside'), '←', '→'],
    [msg('Write in the block, or go to its settings'), 'Enter'],
    [msg('Finish writing, then select the parent'), 'Escape'],
    [msg('Move up or down'), 'Alt+↑', 'Alt+↓'],
    [msg('Move out of the parent, or into the block above'), 'Alt+←', 'Alt+→'],
    [msg('Duplicate'), 'Mod+D'],
    [msg('Copy, cut, paste'), 'Mod+C', 'Mod+X', 'Mod+V'],
    [msg('Delete'), 'Delete'],
    [msg('Undo, redo'), 'Mod+Z', 'Shift+Mod+Z'],
    [msg('Bold, italic, link, while you write'), 'Mod+B', 'Mod+I', 'Mod+K'],
    [msg('Save'), 'Mod+S'],
    [msg('Search the blocks, while Add is open'), 'Mod+K'],
    [msg('Open the menu of the block'), 'Shift+F10'],
    [msg('Cancel a drag, or leave the preview'), 'Escape'],
    [msg('Show these keys'), '?'],
];

/** Opened by its own button, or without one by "open". */
export const Shortcuts = ({
    trigger,
    open,
    onClose,
    onCloseAutoFocus,
}: {
    trigger?: ReactNode;
    open?: boolean;
    onClose?: () => void;
    onCloseAutoFocus?: (event: Event) => void;
}) => (
    <Dialog open={open} onOpenChange={(open) => !open && onClose?.()}>
        {trigger && <DialogTrigger asChild>{trigger}</DialogTrigger>}
        <DialogContent onCloseAutoFocus={onCloseAutoFocus}>
            <DialogHeader>
                <DialogTitle>{t('Keyboard shortcuts')}</DialogTitle>
                <DialogDescription>
                    {t('They work :where and in the navigator.', {
                        where: onRoot(useRoot()),
                    })}
                </DialogDescription>
            </DialogHeader>
            <dl className="divide-y text-sm/6">
                {shortcuts.map(([what, ...keys]) => (
                    <div
                        key={what}
                        className="flex items-center justify-between gap-4 py-1.5"
                    >
                        <dt>{t(what)}</dt>
                        <dd className="flex shrink-0 gap-1">
                            {keys.map((key) => (
                                <Keys key={key}>{keysOf(key)}</Keys>
                            ))}
                        </dd>
                    </div>
                ))}
            </dl>
        </DialogContent>
    </Dialog>
);

const Keys = ({ children }: { children: string }) => (
    <kbd className="rounded-sm border bg-muted px-1.5 font-sans text-xs/5 whitespace-nowrap">
        {children}
    </kbd>
);

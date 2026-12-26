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

const shortcuts: [what: string, ...keys: string[]][] = [
    ['Select the block before or after', '↑', '↓'],
    ['Select the parent, or the first block inside', '←', '→'],
    ['Write in the block, or go to its settings', 'Enter'],
    ['Finish writing, then select the parent', 'Escape'],
    ['Move up or down', 'Alt+↑', 'Alt+↓'],
    ['Move out of the parent, or into the block above', 'Alt+←', 'Alt+→'],
    ['Duplicate', 'Mod+D'],
    ['Copy, cut, paste', 'Mod+C', 'Mod+X', 'Mod+V'],
    ['Delete', 'Delete'],
    ['Undo, redo', 'Mod+Z', 'Shift+Mod+Z'],
    ['Bold, italic, link, while you write', 'Mod+B', 'Mod+I', 'Mod+K'],
    ['Save', 'Mod+S'],
    ['Search the blocks, while Add is open', 'Mod+K'],
    ['Open the menu of the block', 'Shift+F10'],
    ['Cancel a drag, or leave the preview', 'Escape'],
    ['Show these keys', '?'],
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
                <DialogTitle>Keyboard shortcuts</DialogTitle>
                <DialogDescription>
                    They work {onRoot(useRoot())} and in the navigator.
                </DialogDescription>
            </DialogHeader>
            <dl className="divide-y text-sm/6">
                {shortcuts.map(([what, ...keys]) => (
                    <div
                        key={what}
                        className="flex items-center justify-between gap-4 py-1.5"
                    >
                        <dt>{what}</dt>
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

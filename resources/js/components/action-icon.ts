import {
    ArrowLeft,
    ArrowRight,
    Ban,
    Check,
    CircleArrowUp,
    Download,
    EyeOff,
    Globe,
    LogIn,
    LogOut,
    Pencil,
    Plug,
    Plus,
    Power,
    RefreshCw,
    Reply,
    Save,
    Send,
    Trash2,
    Undo2,
    Upload,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Children, isValidElement } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import type { Button } from '@/components/ui/button';
import { own } from '@/lib/own';
import { english } from '@/lib/t';

/** By the first word, in English, of what is written on a button, which in the panel is what it does. */
const icons: Record<string, LucideIcon> = {
    add: Plus,
    back: ArrowLeft,
    cancel: Ban,
    change: Pencil,
    check: RefreshCw,
    connect: Plug,
    continue: ArrowRight,
    create: Plus,
    delete: Trash2,
    disconnect: Ban,
    give: Undo2,
    go: ArrowRight,
    install: Download,
    leave: LogOut,
    log: LogIn,
    move: ArrowRight,
    new: Plus,
    publish: Globe,
    refund: Undo2,
    refuse: Ban,
    remove: Trash2,
    replace: RefreshCw,
    reply: Reply,
    restore: Undo2,
    revoke: Ban,
    save: Save,
    send: Send,
    turn: Power,
    try: RefreshCw,
    unpublish: EyeOff,
    update: CircleArrowUp,
    upload: Upload,
    withdraw: Undo2,
};

/** The words that make, keep or bring back something: a button of theirs has its icon also beside the main one, such as "Save draft". */
const alsoQuiet = [
    'add',
    'create',
    'install',
    'new',
    'publish',
    'restore',
    'save',
    'upload',
];

/** Nothing when an icon or a spinner is there already. */
const firstWord = (content: ReactNode): string | undefined => {
    const first = Children.toArray(content)[0];

    if (typeof first === 'string') {
        return english(first.trim()).split(' ')[0].toLowerCase();
    }

    return isValidElement<{ children?: ReactNode }>(first)
        ? firstWord(first.props.children)
        : undefined;
};

/** The icon of a button that does something. A main one whose word is not in the list agrees to something, such as "Done". */
export const actionIcon = (
    content: ReactNode,
    variant: ComponentProps<typeof Button>['variant'],
): LucideIcon | undefined => {
    const word = firstWord(content);

    if (!word) {
        return undefined;
    }

    if (variant === 'default' || variant === 'destructive') {
        return own(icons, word) ?? Check;
    }

    return variant === 'outline' && alsoQuiet.includes(word)
        ? icons[word]
        : undefined;
};

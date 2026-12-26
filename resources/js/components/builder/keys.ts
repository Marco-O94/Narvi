import { t } from '@/lib/t';

export type Command =
    | 'previous'
    | 'next'
    | 'back'
    | 'forth'
    | 'up'
    | 'down'
    | 'into'
    | 'out'
    | 'write'
    | 'leave'
    | 'duplicate'
    | 'copy'
    | 'cut'
    | 'paste'
    | 'delete'
    | 'undo'
    | 'redo'
    | 'save'
    | 'menu'
    | 'shortcuts';

const plain: Record<string, Command> = {
    ArrowUp: 'previous',
    ArrowDown: 'next',
    ArrowLeft: 'back',
    ArrowRight: 'forth',
    Enter: 'write',
    Escape: 'leave',
    Delete: 'delete',
    Backspace: 'delete',
    ContextMenu: 'menu',
    '?': 'shortcuts',
};

const withAlt: Record<string, Command> = {
    ArrowUp: 'up',
    ArrowDown: 'down',
    ArrowLeft: 'out',
    ArrowRight: 'into',
};

const withMod: Record<string, Command> = {
    z: 'undo',
    y: 'redo',
    d: 'duplicate',
    c: 'copy',
    x: 'cut',
    v: 'paste',
    s: 'save',
};

/** What works wherever the focus is, but in a field. */
export const anywhere: Command[] = ['undo', 'redo', 'save', 'shortcuts'];

/** What a press of the keyboard asks for. */
export function commandOf(event: {
    key: string;
    altKey: boolean;
    shiftKey: boolean;
    ctrlKey: boolean;
    metaKey: boolean;
}): Command | undefined {
    const { key, altKey, shiftKey } = event;

    if (event.ctrlKey || event.metaKey) {
        const command = altKey ? undefined : withMod[key.toLowerCase()];

        return shiftKey ? (command === 'undo' ? 'redo' : undefined) : command;
    }

    if (altKey) {
        return shiftKey ? undefined : withAlt[key];
    }

    return key === 'F10' && shiftKey ? 'menu' : plain[key];
}

export const isMac = () =>
    typeof navigator !== 'undefined' &&
    /Mac|iP(hone|ad)/.test(navigator.platform);

/** "Mod+D" as it is written on the keyboard of the user. */
export const keysOf = (keys: string) =>
    (isMac()
        ? keys
              .replace('Mod+', '⌘')
              .replace('Alt+', '⌥')
              .replace('Shift+', '⇧')
              .replace('Delete', '⌫')
        : keys
              .replace('Mod+', 'Ctrl+')
              .replace('Shift', t('Shift', {}, 'key'))
              .replace('Delete', t('Delete', {}, 'key'))
    )
        .replace('Enter', t('Enter', {}, 'key'))
        .replace('Escape', t('Escape', {}, 'key'));

import {
    ArrowDown,
    ArrowUp,
    ClipboardPaste,
    Copy,
    CopyPlus,
    CornerLeftUp,
    IndentDecrease,
    IndentIncrease,
    Keyboard,
    Move,
    Paintbrush,
    Palette,
    Pencil,
    Plus,
    Scissors,
    Trash2,
    Ungroup,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { keysOf } from '@/components/builder/keys';
import { PointMenu } from '@/components/builder/point-menu';
import type { Point } from '@/components/builder/point-menu';
import {
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuShortcut,
} from '@/components/ui/dropdown-menu';

/** What can be done with the selected block. Undefined for what is not possible now. */
export type BlockActions = Record<
    | 'edit'
    | 'parent'
    | 'addSection'
    | 'duplicate'
    | 'copy'
    | 'cut'
    | 'paste'
    | 'copyStyle'
    | 'pasteStyle'
    | 'up'
    | 'down'
    | 'into'
    | 'out'
    | 'moveTo'
    | 'separate'
    | 'shortcuts'
    | 'remove',
    (() => void) | undefined
>;

type Entry = [
    name: keyof BlockActions,
    label: string,
    icon: LucideIcon,
    keys?: string,
];

const groups: Entry[][] = [
    [
        ['edit', 'Edit', Pencil],
        ['parent', 'Select the parent', CornerLeftUp, 'Esc'],
        ['addSection', 'Add a section after it…', Plus],
    ],
    [
        ['duplicate', 'Duplicate', CopyPlus, 'Mod+D'],
        ['copy', 'Copy', Copy, 'Mod+C'],
        ['cut', 'Cut', Scissors, 'Mod+X'],
        ['paste', 'Paste', ClipboardPaste, 'Mod+V'],
        ['copyStyle', 'Copy the style', Paintbrush],
        ['pasteStyle', 'Paste the style', Palette],
    ],
    [
        ['up', 'Move up', ArrowUp, 'Alt+↑'],
        ['down', 'Move down', ArrowDown, 'Alt+↓'],
        ['into', 'Move into the block above', IndentIncrease, 'Alt+→'],
        ['out', 'Move out of its parent', IndentDecrease, 'Alt+←'],
        ['moveTo', 'Move to…', Move],
    ],
    [
        ['separate', 'Turn into separate blocks', Ungroup],
        ['shortcuts', 'Keyboard shortcuts', Keyboard, '?'],
        ['remove', 'Delete', Trash2, 'Delete'],
    ],
];

export const BlockMenu = ({
    at,
    title,
    isComposite,
    pastesInside,
    actions,
    onClose,
    onCloseAutoFocus,
}: {
    at: Point | null;
    title: string;
    isComposite: boolean;
    /** Whether what is copied goes into the block, and not after it. */
    pastesInside: boolean;
    actions: BlockActions;
    onClose: () => void;
    onCloseAutoFocus: (event: Event) => void;
}) => (
    <PointMenu
        at={at}
        label={`${title} actions`}
        className="w-68"
        onClose={onClose}
        onCloseAutoFocus={onCloseAutoFocus}
    >
        {groups.map((entries, index) => (
            // eslint-disable-next-line react/no-array-index-key
            <div key={index} role="group">
                {index > 0 && <DropdownMenuSeparator />}
                {entries
                    .filter(([name]) => name !== 'separate' || isComposite)
                    .map(([name, label, Icon, keys]) => (
                        <DropdownMenuItem
                            key={name}
                            disabled={!actions[name]}
                            variant={
                                name === 'remove' ? 'destructive' : 'default'
                            }
                            onSelect={actions[name]}
                        >
                            <Icon aria-hidden="true" />
                            {name === 'paste'
                                ? pastesInside
                                    ? 'Paste inside'
                                    : 'Paste after'
                                : label}
                            {keys && (
                                <DropdownMenuShortcut className="tracking-normal">
                                    {keysOf(keys)}
                                </DropdownMenuShortcut>
                            )}
                        </DropdownMenuItem>
                    ))}
            </div>
        ))}
    </PointMenu>
);

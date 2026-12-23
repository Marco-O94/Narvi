import type { ReactNode } from 'react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

/** A place in the window, in pixels. */
export type Point = { x: number; y: number };

/** A menu that opens at a place, such as where the right button was pressed. */
export const PointMenu = ({
    at,
    label,
    className,
    onClose,
    onCloseAutoFocus,
    children,
}: {
    /** Null while it is closed. */
    at: Point | null;
    label: string;
    className?: string;
    onClose: () => void;
    /** When the focus would go back: there is no button that opened it. */
    onCloseAutoFocus: (event: Event) => void;
    children: ReactNode;
}) => (
    <DropdownMenu
        // A press on the page closes it, and selects what it was on.
        modal={false}
        open={at !== null}
        onOpenChange={(open) => !open && onClose()}
    >
        <DropdownMenuTrigger asChild>
            {/* What the menu holds on to. Nobody sees it or reaches it. */}
            <button
                type="button"
                aria-hidden="true"
                tabIndex={-1}
                className="pointer-events-none fixed size-0"
                style={{ left: at?.x, top: at?.y }}
            />
        </DropdownMenuTrigger>
        <DropdownMenuContent
            align="start"
            aria-labelledby={undefined}
            aria-label={label}
            collisionPadding={8}
            className={className}
            onCloseAutoFocus={onCloseAutoFocus}
        >
            {children}
        </DropdownMenuContent>
    </DropdownMenu>
);

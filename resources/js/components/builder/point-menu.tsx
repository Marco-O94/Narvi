import { useCallback } from 'react';
import type { ReactNode } from 'react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';

/** The menus of the builder come down a little as they fade in, whatever side they open on. */
export const menuLook =
    'rounded-lg shadow-floating duration-140 ease-motion [--tw-enter-scale:1]! [--tw-enter-translate-x:0]! [--tw-enter-translate-y:-4px]! [--tw-exit-scale:1]! [&_[role^=menuitem]]:min-h-8 [&_[role^=menuitem]]:cursor-pointer [&_[role^=menuitem]]:gap-2.5 [&_[role^=menuitem]]:rounded-sm [&_[role^=menuitem]]:transition-colors [&_[role^=menuitem]]:duration-140';

/** A place in the window, in pixels: a point, or the box of the button that was pressed. */
export type Point = Pick<DOMRect, 'x' | 'y'> &
    Partial<Pick<DOMRect, 'width' | 'height'>>;

/** Between what opens and what opened it, and between it and the edge of the window. */
const GAP = 6;
const EDGE = 8;

/** Under what opened it, or above, and always inside the window. */
export function placeAt(
    element: HTMLElement,
    { x, y, width = 0, height = 0 }: Point,
) {
    const { offsetWidth, offsetHeight } = element;
    const last = {
        left: window.innerWidth - offsetWidth - EDGE,
        top: window.innerHeight - offsetHeight - EDGE,
    };
    const below = y + height + GAP;
    const above = y - GAP - offsetHeight;
    const left = x > last.left ? x + width - offsetWidth : x;
    const top = below <= last.top ? below : above >= EDGE ? above : last.top;
    element.style.left = `${Math.max(EDGE, Math.min(left, last.left))}px`;
    element.style.top = `${Math.max(EDGE, top)}px`;
}

/** A menu that opens at a place, such as where the right button was pressed. */
export function PointMenu({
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
}) {
    const place = useCallback(
        (element: HTMLDivElement | null) => {
            // While it closes it has no place any more, and stays.
            if (element && at) {
                placeAt(element, at);
                // Also after a click: the arrows then start from there.
                element
                    .querySelector<HTMLElement>(
                        '[role=menuitem]:not([data-disabled])',
                    )
                    ?.focus({ preventScroll: true });
            }
        },
        [at],
    );

    return (
        <DropdownMenu
            // A press on the page closes it, and selects what it was on.
            modal={false}
            open={at !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DropdownMenuTrigger asChild>
                {/* What the menu holds on to: the corner of the window, from where placeAt() counts. Nobody sees it or reaches it. */}
                <button
                    type="button"
                    aria-hidden="true"
                    tabIndex={-1}
                    className="pointer-events-none fixed top-0 left-0 size-0"
                />
            </DropdownMenuTrigger>
            <DropdownMenuContent
                ref={place}
                align="start"
                sideOffset={0}
                avoidCollisions={false}
                aria-labelledby={undefined}
                aria-label={label}
                className={cn(
                    menuLook,
                    'fixed max-h-[calc(100dvh-1rem)] overflow-y-auto',
                    className,
                )}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {children}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

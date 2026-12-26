import * as Dialog from '@radix-ui/react-dialog';
import { useCallback, useRef } from 'react';
import type { ReactNode } from 'react';
import { menuLook, placeAt } from '@/components/builder/point-menu';
import { cn } from '@/lib/utils';

/** Something to read under the button that opens it. The page stays in sight, and a press on it closes this. */
export function Popover({
    trigger,
    open,
    onOpenChange,
    onCloseAutoFocus,
    className,
    children,
}: {
    trigger: ReactNode;
    open?: boolean;
    onOpenChange?: (open: boolean) => void;
    /** When the focus goes back to the trigger. Prevent it to send the focus elsewhere. */
    onCloseAutoFocus?: (event: Event) => void;
    /** For another width. */
    className?: string;
    /** With a PopoverTitle among them. */
    children: ReactNode;
}) {
    const button = useRef<HTMLButtonElement>(null);
    const place = useCallback((element: HTMLDivElement | null) => {
        if (element) {
            placeAt(element, button.current!.getBoundingClientRect());
        }
    }, []);

    return (
        <Dialog.Root modal={false} open={open} onOpenChange={onOpenChange}>
            <Dialog.Trigger ref={button} asChild>
                {trigger}
            </Dialog.Trigger>
            {/* Not in a portal: the next stop of the keyboard is what follows the button. */}
            <Dialog.Content
                ref={place}
                aria-describedby={undefined}
                className={cn(
                    menuLook,
                    'fixed z-50 max-h-[min(32rem,calc(100dvh-1rem))] w-80 max-w-[calc(100vw-1rem)] space-y-2 overflow-y-auto border bg-popover p-4 text-sm/5 wrap-anywhere text-popover-foreground outline-none data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0 [&_code]:rounded-sm [&_code]:bg-muted [&_code]:px-1 [&_code]:text-[13px]',
                    className,
                )}
                // Not the first control: that can be the one that takes the page away from its visitors.
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    (event.currentTarget as HTMLElement).focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {children}
            </Dialog.Content>
        </Dialog.Root>
    );
}

export const PopoverTitle = ({
    className,
    children,
}: {
    className?: string;
    children: ReactNode;
}) => (
    <Dialog.Title className={cn('text-[15px]/5.5 font-semibold', className)}>
        {children}
    </Dialog.Title>
);

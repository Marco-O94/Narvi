import { useId, useRef, useState } from 'react';
import type { ComponentProps } from 'react';
import { useOpener, useTarget } from '@/blocks/actions';

/**
 * A <details> that opens over the page, also without JavaScript. It closes with Escape and when the focus goes elsewhere, so that it never
 * covers what has the focus, and when a link in it is pressed, which can lead to a part of the same page. The action of another block
 * can open it too: the focus goes to its own button, so that all of this holds there.
 */
export function DetailsMenu(props: ComponentProps<'details'>) {
    const id = useId();
    const menu = useRef<HTMLDetailsElement>(null);
    const [isOpen, setOpen] = useState(false);
    const takeOpener = useOpener();

    useTarget(
        () => {
            const details = menu.current!;
            details.open = !details.open;

            if (details.open) {
                details.querySelector('summary')?.focus();
            }
        },
        { isOpen, controls: id },
    );

    return (
        <details
            {...props}
            ref={menu}
            id={id}
            onToggle={({ currentTarget }) => {
                setOpen(currentTarget.open);

                if (!currentTarget.open) {
                    takeOpener();
                }
            }}
            onClick={({ target, currentTarget }) => {
                if ((target as Element).closest('a')) {
                    currentTarget.open = false;
                }
            }}
            onKeyDown={({ key, currentTarget }) => {
                if (key === 'Escape') {
                    currentTarget.open = false;
                    (
                        takeOpener() ?? currentTarget.querySelector('summary')
                    )?.focus();
                }
            }}
            onBlur={({ currentTarget, relatedTarget }) => {
                // Null when nothing takes the focus, as when a link is clicked in Safari: closing then would lose the click.
                if (
                    relatedTarget &&
                    !currentTarget.contains(relatedTarget) &&
                    // A button that closes it by itself: closed already, the press would open it again.
                    relatedTarget.getAttribute('aria-controls') !== id
                ) {
                    currentTarget.open = false;
                }
            }}
        />
    );
}

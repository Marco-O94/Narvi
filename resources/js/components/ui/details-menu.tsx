import { useEffect, useId, useRef, useState } from 'react';
import type { ComponentProps } from 'react';
import { useOpener, useTarget } from '@/blocks/actions';

/**
 * A <details> that opens over the page, also without JavaScript. It closes with Escape, with a press elsewhere and when the focus goes elsewhere, so that it never
 * covers what has the focus, and when a link in it is pressed, which can lead to a part of the same page. The action of another block
 * can open it too, where the page shows it, and the focus goes to its own button. That button may get the focus again and leave it open.
 */
export function DetailsMenu(props: ComponentProps<'details'>) {
    const own = useId();
    const { id = own } = props;
    const menu = useRef<HTMLDetailsElement>(null);
    const [isOpen, setOpen] = useState(false);
    const takeOpener = useOpener();

    useTarget(
        () => {
            const details = menu.current!;

            // The width of the page can hide it.
            if (details.checkVisibility?.() === false) {
                return;
            }

            details.open = !details.open;

            if (details.open) {
                details.querySelector('summary')?.focus();
            }
        },
        { isOpen, controls: id },
    );

    // On the page and not on the menu: the focus can be on the button of an action, outside it.
    useEffect(() => {
        const details = menu.current!;
        const onKeyDown = ({ key }: KeyboardEvent) => {
            if (key === 'Escape' && details.open) {
                details.open = false;
                (takeOpener() ?? details.querySelector('summary'))?.focus();
            }
        };
        const onElsewhere = ({ target }: Event) => {
            if (
                !details.contains(target as Element) &&
                // A button that closes it by itself: closed already, the press would open it again.
                !(target as Element).closest?.(`[aria-controls="${id}"]`)
            ) {
                details.open = false;
            }
        };
        const onResize = () => {
            if (details.checkVisibility?.() === false) {
                details.open = false;
            }
        };

        document.addEventListener('keydown', onKeyDown);
        document.addEventListener('focusin', onElsewhere);
        document.addEventListener('pointerdown', onElsewhere);
        window.addEventListener('resize', onResize);

        return () => {
            document.removeEventListener('keydown', onKeyDown);
            document.removeEventListener('focusin', onElsewhere);
            document.removeEventListener('pointerdown', onElsewhere);
            window.removeEventListener('resize', onResize);
        };
    }, [id, takeOpener]);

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
        />
    );
}

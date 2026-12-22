import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import type { HTMLMotionProps } from 'motion/react';
import { useEffect, useRef } from 'react';
import type { ReactNode, Ref } from 'react';
import { cn } from '@/lib/utils';

/**
 * The movement of the panel, always short and only where something changes. The public site and the blocks must not use
 * it: this file is not in lib/ or in ui/, from which a block may import. Nor may a layout, because app.tsx sends those to
 * every visitor. What is written in CSS follows the same preference of the user, in app.css.
 */

/** Every animation of the panel takes its timing from here, so that who asked for less movement gets none. */
function useTiming() {
    return {
        duration: useReducedMotion() ? 0 : 0.18,
        ease: 'easeOut',
    } as const;
}

/** A list whose AnimatedItem children fade in and out, while the others slide to their new place. */
export function AnimatedList({
    ordered = false,
    className,
    children,
}: {
    ordered?: boolean;
    className?: string;
    children: ReactNode;
}) {
    const list = useRef<HTMLElement>(null);
    const List = ordered ? motion.ol : motion.ul;

    // The last item takes the list with it: the keyboard then goes on from the content of the page. Later than the
    // list below, which comes first when it is still there.
    useEffect(
        () => () => {
            setTimeout(() => {
                // A test can end, and take the document away, before this runs.
                if (
                    typeof document !== 'undefined' &&
                    document.activeElement === document.body
                ) {
                    document
                        .querySelector<HTMLElement>('main[tabindex]')
                        ?.focus({ preventScroll: true });
                }
            }, 100);
        },
        [],
    );

    return (
        <List
            ref={list as Ref<never>}
            tabIndex={-1}
            layoutScroll
            className={cn('relative outline-none', className)}
        >
            <AnimatePresence
                initial={false}
                mode="popLayout"
                onExitComplete={() => {
                    // The button that removed the item is gone with it: without this the keyboard starts again from the
                    // top of the page. Later, because the dialog also moves the focus when it closes.
                    setTimeout(() => {
                        // A test can end, and take the document away, before this runs.
                        if (
                            typeof document !== 'undefined' &&
                            document.activeElement === document.body
                        ) {
                            list.current?.focus({ preventScroll: true });
                        }
                    }, 50);
                }}
            >
                {children}
            </AnimatePresence>
        </List>
    );
}

export function AnimatedItem(
    props: HTMLMotionProps<'li'> & { ref?: Ref<HTMLLIElement> },
) {
    return (
        <motion.li
            layout="position"
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            exit={{ opacity: 0 }}
            transition={useTiming()}
            {...props}
        />
    );
}

/** Fades in what takes the place of something else. Give it a key that says what it shows. */
export function Appear({
    from = {},
    ...props
}: HTMLMotionProps<'div'> & { from?: { y?: number; scale?: number } }) {
    return (
        <motion.div
            initial={{ opacity: 0, ...from }}
            animate={{ opacity: 1, y: 0, scale: 1 }}
            transition={useTiming()}
            {...props}
        />
    );
}

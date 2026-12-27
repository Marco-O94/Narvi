import type { ComponentProps } from 'react';

/**
 * A <details> that opens over the page, also without JavaScript. It closes with Escape and when the focus goes elsewhere, so that it never
 * covers what has the focus, and when a link in it is pressed, which can lead to a part of the same page.
 */
export function DetailsMenu(props: ComponentProps<'details'>) {
    return (
        <details
            {...props}
            onClick={({ target, currentTarget }) => {
                if ((target as Element).closest('a')) {
                    currentTarget.open = false;
                }
            }}
            onKeyDown={({ key, currentTarget }) => {
                if (key === 'Escape') {
                    currentTarget.open = false;
                    currentTarget.querySelector('summary')?.focus();
                }
            }}
            onBlur={({ currentTarget, relatedTarget }) => {
                // Null when nothing takes the focus, as when a link is clicked in Safari: closing then would lose the click.
                if (relatedTarget && !currentTarget.contains(relatedTarget)) {
                    currentTarget.open = false;
                }
            }}
        />
    );
}

import type { ComponentProps } from 'react';

/**
 * A <details> that opens over the page, also without JavaScript. It closes with Escape and when the focus goes elsewhere, so that it never
 * covers what has the focus.
 */
export function DetailsMenu(props: ComponentProps<'details'>) {
    return (
        <details
            {...props}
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

import { createContext } from 'react';
import type { ComponentProps } from 'react';

/** Whether a block with code draws its windows where it stands, open: in the builder, or nobody could see them and write in them. */
export const InPlaceContext = createContext(false);

/** A window as a part of the page. It keeps the look that its block gives it, and not its place over the page. */
export const InPlace = ({
    style,
    ...props
}: Pick<ComponentProps<'div'>, 'className' | 'style' | 'children'>) => (
    <div
        {...props}
        data-state="open"
        style={{
            ...style,
            position: 'relative',
            inset: 'auto',
            zIndex: 'auto',
            translate: 'none',
            transform: 'none',
            maxHeight: 'none',
            animation: 'none',
        }}
    />
);

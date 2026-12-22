import { createContext, useContext } from 'react';
import type { ComponentProps } from 'react';

/** The path of the page that the public site shows. Null in previews and fixtures. */
export const CurrentPageContext = createContext<string | null>(null);

/** A link that says when it leads to the page it is on. */
export function PageLink({ href, ...props }: ComponentProps<'a'>) {
    const page = useContext(CurrentPageContext);

    return (
        <a
            href={href}
            aria-current={page !== null && href === page ? 'page' : undefined}
            {...props}
        />
    );
}

import { createContext, useContext } from 'react';
import type { CSSProperties } from 'react';

/** Where a block with code draws what it opens outside itself: an element with its style. Undefined for all the others, which use the page. */
export const SentPortalContext = createContext<HTMLElement | undefined>(
    undefined,
);

export const useSentPortal = () => useContext(SentPortalContext);

/** The theme of the site, for the windows of a page that the panel shows: they are outside the element that has it. */
export const DialogThemeContext = createContext<CSSProperties | undefined>(
    undefined,
);

import { createContext, useContext } from 'react';

/** Where a block with code draws what it opens outside itself: an element with its style. Undefined for all the others, which use the page. */
export const SentPortalContext = createContext<HTMLElement | undefined>(
    undefined,
);

export const useSentPortal = () => useContext(SentPortalContext);

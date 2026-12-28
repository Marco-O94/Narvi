import { createContext, useContext } from 'react';
import { msg, t } from '@/lib/t';

/**
 * Whose blocks are built: those of a page, or those of the header or the footer of the site. They are the same blocks under the
 * same checks, but only a page gets sections around the blocks outside one, a draft, an address and a layout. A template of pages
 * is built as a page, whose SitePart says that it is none.
 */
export type Root = 'page' | 'header' | 'footer';

export const RootContext = createContext<Root>('page');

/** The language of what is built, when it is not one that the site has alone. */
export const LanguageContext = createContext<string | undefined>(undefined);

/**
 * The page that is built, for the blocks that show what the site knows about it. `parts` is what the modules keep about it, as text:
 * it changes when one of them saves.
 */
export const PageContext = createContext<{ id?: number; parts?: string }>({});

export const useRoot = () => useContext(RootContext);

/** Where a block without a parent is. */
export const onRoot = (root: Root) =>
    t(
        root === 'page'
            ? 'on the page'
            : root === 'header'
              ? 'in the header'
              : 'in the footer',
    );

/** What is built, as a title. */
export const nameOfRoot = (root: Root | 'template') =>
    t(
        {
            page: msg('Page'),
            header: msg('Header'),
            footer: msg('Footer'),
            template: msg('Template'),
        }[root],
    );

/** The element whose children are the blocks, as Frame draws it. The page of the canvas has the root as an attribute. */
export const HOLDER =
    ':is([data-root=page] main, [data-root=header] header:has(+ main), [data-root=footer] main + footer)';

/** What stands under the blocks, and moves with their height. */
export const UNDER =
    '[data-page-end], [data-around=after], [data-root=header] main, :is([data-root=page], [data-root=header]) main + footer';

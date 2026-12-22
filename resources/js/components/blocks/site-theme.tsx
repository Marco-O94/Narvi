import { usePage } from '@inertiajs/react';
import { createContext, useContext } from 'react';
import type { CSSProperties } from 'react';
import { useAppearance } from '@/hooks/use-appearance';

/** The custom properties of the public site, as App\Theme derives them, by appearance. */
export type SiteTokens = Record<'light' | 'dark', CSSProperties>;

const Tokens = createContext<CSSProperties | undefined>(undefined);

/** Gives the previews inside it other tokens than those of the saved theme. */
export const SiteThemeProvider = Tokens.Provider;

/** The style that makes blocks look as on the public site: of the saved theme, in the appearance of the panel. */
export function useSiteTheme(): CSSProperties | undefined {
    const given = useContext(Tokens);
    const { siteTheme } = usePage().props;
    const { resolvedAppearance } = useAppearance();

    return given ?? siteTheme?.[resolvedAppearance];
}

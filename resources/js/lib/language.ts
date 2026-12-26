import { own } from '@/lib/own';
import list from '../../../schemas/languages.json';

/** The names by tag of every language that a site can choose. PHP reads the same file in App\Languages. */
const names: Record<string, string> = list;

export const languageTags = Object.keys(names);

/** "Italian" for "it", and the tag itself for one that a site has from before the list. */
export const languageName = (tag: string) => own(names, tag) ?? tag;

/**
 * The path to propose for a page in a language, as usualPath() of App\Models\Page: under its tag, or at the root in that of the site, which is the
 * first of the languages. Another page may be there: only the server knows, and refuses the save.
 */
export function usualPath(path: string, language: string, languages: string[]) {
    const parts = path.split('/').filter(Boolean);

    if (languages.some((tag) => tag.toLowerCase() === parts[0])) {
        parts.shift();
    }

    return `/${[...(language === languages[0] ? [] : [language.toLowerCase()]), ...parts].join('/')}`;
}

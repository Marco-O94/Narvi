import { own } from '@/lib/own';
import list from '../../../schemas/languages.json';

/** The names by tag of every language that a site can choose. PHP reads the same file in App\Languages. */
const names: Record<string, string> = list;

export const languageTags = Object.keys(names);

/** "Italian" for "it", and the tag itself for one that a site has from before the list. */
export const languageName = (tag: string) => own(names, tag) ?? tag;

import type { BlockType } from '@/components/blocks/tree';
import { inside } from '@/lib/error-words';
import { languageName } from '@/lib/language';
import { language, t } from '@/lib/t';

/** The blocks with their titles in the language of the panel. That of a block of the site itself is the words of a person. */
export const inPanelWords = (catalogue: BlockType[]) =>
    catalogue.map((type) =>
        type.type.startsWith('site/')
            ? type
            : { ...type, title: t(type.title) },
    );

/** The name of a language inside a sentence, which only English writes with a capital. */
export const languageInText = (tag: string) =>
    language() === 'en' ? languageName(tag) : inside(languageName(tag));

import { afterEach, expect, test } from 'vite-plus/test';
import type { BlockType } from '@/components/blocks/tree';
import { inPanelWords, languageInText } from '@/components/builder/in-words';
import { speak } from '@/lib/t';

const block = (type: string, title: string) => ({ type, title }) as BlockType;

afterEach(() => speak());

test('only English writes a language with a capital inside a sentence', async () => {
    expect(languageInText('it')).toBe('Italian');

    await speak('it');

    expect(languageInText('it')).toBe('italiano');
});

test('the title of a block of the site is not translated', async () => {
    await speak('it');

    expect(
        inPanelWords([
            block('core/section', 'Section'),
            block('site/section', 'Section'),
        ]).map(({ title }) => title),
    ).toEqual(['Sezione', 'Section']);
});

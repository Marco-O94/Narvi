import { afterEach, expect, test } from 'vite-plus/test';
import {
    findBlocks,
    firstSentence,
    inSentences,
} from '@/components/blocks/block-groups';
import { humanise, itemName, wordOf } from '@/components/blocks/schema';
import { speak } from '@/lib/t';

afterEach(() => speak());

const described = 'One image, with an optional caption. Spaces of a site.';

test('a description stays as it is in English', () => {
    expect(inSentences(described)).toBe(described);
    expect(firstSentence(described)).toBe(
        'One image, with an optional caption.',
    );
});

test('blocks and their settings speak Italian, and what nobody translated stays', async () => {
    await speak('it');

    expect(inSentences(described)).toBe(
        "Un'immagine, con una didascalia facoltativa. Spaces of a site.",
    );
    expect(firstSentence(described)).toBe(
        "Un'immagine, con una didascalia facoltativa.",
    );
    expect(humanise('buttonHref')).toBe('Link del pulsante');
    // The label of the list is Italian already, and has no English plural to cut.
    expect(itemName(undefined, humanise('images'))).toBe('Immagine');
    expect(wordOf('check', ['unordered', 'check'])).toBe('Segno di spunta');

    const image = {
        type: 'core/image',
        title: 'Image',
        description: described,
    };
    expect(findBlocks([image], 'immag')).toHaveLength(1);
    expect(findBlocks([image], 'didascalia')).toHaveLength(1);
});

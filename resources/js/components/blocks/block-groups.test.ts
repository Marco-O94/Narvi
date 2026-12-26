import { readdirSync } from 'node:fs';
import { expect, test } from 'vite-plus/test';
import {
    blockLook,
    findBlocks,
    firstSentence,
    groupBlocks,
} from '@/components/blocks/block-groups';

test('every block of the core has a group of its own', () => {
    for (const name of readdirSync('blocks/core')) {
        expect(blockLook(`core/${name}`).group, name).not.toBe(
            'Modules and this site',
        );
    }
});

test('blocks are listed by group, unknown ones last, without empty groups', () => {
    const groups = groupBlocks([
        { type: 'site/constructor' },
        { type: 'core/text' },
        { type: 'core/call-to-action' },
        { type: 'core/hero' },
    ]);

    expect(
        groups.map(({ title, blocks }) => [
            title,
            ...blocks.map(({ type }) => type),
        ]),
    ).toEqual([
        ['Ready-made sections', 'core/hero', 'core/call-to-action'],
        ['Text', 'core/text'],
        ['Modules and this site', 'site/constructor'],
    ]);
});

const catalogue = [
    ['core/hero', 'Hero', 'A heading, a text and a button.'],
    ['core/carousel', 'Carousel', 'The latest pictures, one after the other.'],
    ['core/heading', 'Heading', 'A title.'],
    ['site/test-intro', 'Welcome', 'What it is.'],
    ['core/quote', 'Quote', 'What a customer said in a test.'],
].map(([type, title, description]) => ({ type, title, description }));

const found = (search: string) =>
    findBlocks(catalogue, search).map(({ title, blocks }) => [
        title,
        ...blocks.map((block) => block.title),
    ]);

test('a search finds first what has the text in its name, then whole words of the descriptions', () => {
    expect(found('heading')).toEqual([
        ['Text', 'Heading'],
        ['In the description', 'Hero'],
    ]);
    // Not the Carousel, whose description says "latest".
    expect(found(' Test ')).toEqual([
        ['Modules and this site', 'Welcome'],
        ['In the description', 'Quote'],
    ]);
    expect(found('button heading')).toEqual([['In the description', 'Hero']]);
    expect(found('head')).toEqual([['Text', 'Heading']]);
});

test('a search finds a type, and the blocks of a namespace', () => {
    expect(found('core/quote')).toEqual([['Text', 'Quote']]);
    expect(found('site/')).toEqual([['Modules and this site', 'Welcome']]);
    // Every block of Narvi is of "core".
    expect(found('core')).toEqual([]);
});

test('without a search every block is there', () => {
    expect(found('').flat()).toHaveLength(5 + 4);
});

test('the first sentence ends at a full stop before a space', () => {
    expect(firstSentence('Shows version 1.5 of it. Use it well.')).toBe(
        'Shows version 1.5 of it.',
    );
    expect(firstSentence('No full stop')).toBe('No full stop');
});

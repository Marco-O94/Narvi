import { readdirSync } from 'node:fs';
import { expect, test } from 'vite-plus/test';
import {
    blockLook,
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

test('the first sentence ends at a full stop before a space', () => {
    expect(firstSentence('Shows version 1.5 of it. Use it well.')).toBe(
        'Shows version 1.5 of it.',
    );
    expect(firstSentence('No full stop')).toBe('No full stop');
});

import { expect, test } from 'vite-plus/test';
import { changedParts, lineDiff } from '@/lib/line-diff';

const signs = { same: ' ', added: '+', removed: '-' };
const diff = (before: string, after: string) =>
    lineDiff(before, after).map(({ change, text }) => signs[change] + text);

test('it says which lines went and which came, and keeps the others', () => {
    expect(diff('a\nb\nc\nd', 'a\nx\nc\nd\ne')).toEqual([
        ' a',
        '-b',
        '+x',
        ' c',
        ' d',
        '+e',
    ]);
    expect(diff('a\na', 'a')).toEqual([' a', '-a']);
    expect(diff('a', 'a')).toEqual([' a']);
});

test('the lines far from a change are apart, to fold them', () => {
    const parts = (before: string, after: string) =>
        changedParts(lineDiff(before, after)).map(
            ({ isFar, lines }) =>
                (isFar ? '~' : '') + lines.map(({ text }) => text).join(''),
        );

    expect(
        parts(
            'abcdefghijkl'.split('').join('\n'),
            'abcdefgXijkl'.split('').join('\n'),
        ),
    ).toEqual(['~abcd', 'efghXijk', '~l']);
    expect(parts('a\nb', 'a\nc')).toEqual(['abc']);
});

test('two long texts with nothing in common do not stop the page', () => {
    const lines = (name: string) =>
        Array.from({ length: 3000 }, (_, index) => name + index).join('\n');
    const found = diff(`first\n${lines('a')}`, `first\n${lines('b')}`);

    expect(found).toHaveLength(6001);
    expect([found[0], found[1], found.at(-1)]).toEqual([
        ' first',
        '-a0',
        '+b2999',
    ]);
});

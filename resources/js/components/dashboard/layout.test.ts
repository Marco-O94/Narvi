import { expect, test } from 'vite-plus/test';
import { put, reshape, step, without } from '@/components/dashboard/layout';
import type { Section } from '@/components/dashboard/layout';

const sections: Section[] = [
    { columns: [['a', 'b']] },
    { columns: [['c'], []], wide: true },
];

test('one step at a time reaches every place, and stops at the ends', () => {
    const walk = (by: -1 | 1, from: Section[]) => {
        const seen: string[] = [];
        let now = from;

        for (let to = step(now, 'a', by); to; to = step(now, 'a', by)) {
            seen.push(`${to.section}/${to.column}/${to.index}`);
            now = put(now, 'a', to);
        }

        return { seen, now };
    };

    const down = walk(1, sections);
    expect(down.seen).toEqual(['0/0/1', '1/0/0', '1/0/1', '1/1/0']);
    expect(walk(-1, down.now)).toEqual({
        seen: ['1/0/1', '1/0/0', '0/0/1', '0/0/0'],
        now: sections,
    });
    expect(step(sections, 'not there', 1)).toBeNull();
});

test('a component is in one place only, the position counting the others', () => {
    expect(
        put(sections, 'a', { section: 0, column: 0, index: 1 })[0].columns,
    ).toEqual([['b', 'a']]);
    expect(
        put(sections, 'new', { section: 1, column: 1, index: Infinity })[1]
            .columns,
    ).toEqual([['c'], ['new']]);
    expect(without(sections, 'c')[1]).toEqual({
        columns: [[], []],
        wide: true,
    });
});

test('fewer columns keep every component', () => {
    const three = { columns: [['a'], ['b'], ['c']] };

    expect(reshape(three, { columns: 1, wide: false }).columns).toEqual([
        ['a', 'b', 'c'],
    ]);
    expect(reshape(three, { columns: 2, wide: true })).toEqual({
        columns: [['a'], ['b', 'c']],
        wide: true,
    });
    expect(
        reshape({ columns: [['a']] }, { columns: 3, wide: false }).columns,
    ).toEqual([['a'], [], []]);
});

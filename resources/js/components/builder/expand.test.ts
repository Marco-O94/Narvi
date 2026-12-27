import { expect, test } from 'vite-plus/test';
import type { BlockType } from '@/components/blocks/tree';
import {
    drawable,
    EMPTY,
    expand,
    instead,
    NO_IMAGE,
    originOf,
} from '@/components/builder/expand';
import type { Part } from '@/components/builder/expand';
import fixture from '../../../../tests/fixtures/expand.json';

const catalogue = fixture.catalogue as unknown as BlockType[];

const withoutOrigins = ({
    id,
    slot,
    type,
    props,
    children,
}: Part): unknown => ({
    id,
    slot,
    type,
    props,
    children: children.map(withoutOrigins),
});

test('a composite expands here as it does on the server', () => {
    for (const { name, node, expanded } of fixture.cases) {
        expect(withoutOrigins(expand(node, catalogue)!), name).toEqual(
            expanded,
        );
    }
});

test('a text of a composite that is inside a block with code keeps its prop in the fallback', () => {
    const row = expand(
        { type: 'test/filled', props: { words: 'A' } },
        catalogue,
    )!;

    expect(originOf(row.children[1].children[0].origins, 'text')).toBe('words');
    // Which the composite leaves out.
    expect(originOf(row.children[0]?.origins, 'text')).toBeNull();
});

test('a value of a part tells which prop it comes from, through composites', () => {
    const card = expand(
        { type: 'test/card', props: { title: 'A', note: 'B' } },
        catalogue,
    )!;

    expect(originOf(card.origins, 'items/0/label')).toBe('title');
    expect(originOf(card.origins, 'items/1')).toBe('note');
    expect(originOf(card.origins, 'items/2')).toBeNull();
    expect(originOf(card.children[0].origins, 'text')).toBe('title');
    expect(originOf(card.children[1].origins, 'text')).toBeNull();
    expect(originOf({ items: 'list' }, 'items/3/label')).toBe('list/3/label');

    const pair = expand(
        { type: 'test/pair', props: { first: 'A' } },
        catalogue,
    )!;

    expect(
        pair.children.map(({ origins }) => originOf(origins, 'items/0/label')),
    ).toEqual(['first', 'second']);
    // Fixed by the composite in the middle.
    expect(originOf(pair.children[0].origins, 'note')).toBeNull();
});

test('a block with a part that is not installed, or without an end, is not drawn', () => {
    const loop = (type: string, inner: string) => ({
        ...catalogue[0],
        type,
        kind: 'composite' as const,
        tree: { type: inner, props: {}, children: [] },
    });

    expect(expand({ type: 'test/none', props: {} }, catalogue)).toBeNull();
    expect(
        expand({ type: 'test/a', props: {} }, [loop('test/a', 'test/none')]),
    ).toBeNull();
    expect(
        expand({ type: 'test/a', props: {} }, [
            loop('test/a', 'test/b'),
            loop('test/b', 'test/a'),
        ]),
    ).toBeNull();
});

test('what stands in for a block with code is drawn as a composite, also inside one', () => {
    const [card] = catalogue.filter(({ type }) => type === 'test/card');
    const sent = [
        ...catalogue.filter(({ type }) => type !== 'test/card'),
        {
            ...card,
            kind: 'primitive',
            tree: null,
            fallback: card.tree,
        } as const,
    ];
    const pair = { type: 'test/pair', props: { first: 'A' } };

    expect(expand(pair, sent)).toEqual(expand(pair, catalogue));
    expect(expand({ type: 'test/card', props: {} }, sent)?.type).toBe(
        'test/box',
    );

    // While its code runs it is a block of its own, and the fallback waits.
    const running = sent.map((type) =>
        type.type === 'test/card' ? { ...type, file: '/card.js' } : type,
    );
    const { children } = expand(pair, running)!;
    expect(children[0]).toMatchObject({
        type: 'test/card',
        props: { title: 'A', note: 'Always' },
        origins: { title: 'first' },
    });
    expect(instead(children[0], running)).toEqual(
        expand(pair, catalogue)!.children[0],
    );
});

test('a component gets what its schema promises, whatever a draft holds', () => {
    const schema = {
        type: 'object',
        required: ['text', 'level', 'src', 'items'],
        properties: {
            text: { type: 'string' },
            level: { type: 'integer', enum: [1, 2, 3] },
            src: { type: 'string', format: 'image' },
            items: {
                type: 'array',
                items: {
                    type: 'object',
                    required: ['label'],
                    properties: { label: { type: 'string' } },
                },
            },
            note: { type: 'string' },
        },
    };

    expect(drawable(schema, { text: 4, level: 9, items: [{}, 'x'] })).toEqual({
        text: EMPTY,
        level: 1,
        src: NO_IMAGE,
        items: [{ label: EMPTY }, { label: EMPTY }],
    });
    expect(
        drawable(schema, { text: 'a', items: 'b', note: 'c' }),
    ).toMatchObject({ text: 'a', items: [], note: 'c' });
});

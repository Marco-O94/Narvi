// @vitest-environment jsdom
import { act, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import { ActionTargetsContext } from '@/components/blocks/action-input';
import { ObjectFields } from '@/components/blocks/field';
import type { Props } from '@/components/blocks/schema';
import { copyOf } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { separate } from '@/components/builder/clipboard';
import { targetsOf } from '@/components/builder/document';
import button from '../../../../blocks/core/button/block.json';
import carousel from '../../../../blocks/core/carousel/block.json';
import dialog from '../../../../blocks/core/dialog/block.json';
import image from '../../../../blocks/core/image/block.json';
import tabs from '../../../../blocks/core/tabs/block.json';
import text from '../../../../blocks/core/text/block.json';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.mock('@inertiajs/react', () => ({ useHttp: () => ({}) }));
Element.prototype.scrollIntoView = () => {};
Element.prototype.hasPointerCapture = () => false;

const person = {
    ...text,
    type: 'site/person',
    title: 'Person',
    kind: 'composite',
    tree: {
        type: 'core/dialog',
        id: 'more',
        props: { title: { $bind: 'text' } },
        children: [
            {
                type: 'core/image',
                id: 'photo',
                props: { action: { do: 'close', target: 'more' } },
                children: [],
            },
        ],
    },
};
const catalogue = [
    button,
    carousel,
    dialog,
    image,
    tabs,
    text,
    person,
] as unknown as BlockType[];
const block = (
    id: string,
    type: string,
    props: Props = {},
    children: BlockInstance[] = [],
): BlockInstance => ({ id, type, version: 1, props, children });

const blocks = [
    block('w', 'core/dialog', { title: 'How to measure' }),
    block('p', 'core/tabs', { label: 'Prices', labels: ['Summer', ''] }),
    block('c', 'core/carousel', { label: 'Works' }, [
        block('one', 'core/text', { text: 'A table' }),
    ]),
    block('ada', 'site/person', { text: 'Ada' }),
];

test('a person chooses a block by what it says, then what the press does, and the link goes', async () => {
    const page = document.body.appendChild(document.createElement('div'));
    let current: Props = {};

    function Editor() {
        const [value, setValue] = useState<Props>({ label: 'Go', href: '/a' });
        current = value;

        return (
            <ActionTargetsContext
                value={targetsOf(blocks, catalogue, 'pressed')}
            >
                <ObjectFields
                    schema={(button as unknown as BlockType).props}
                    value={value}
                    path="/props"
                    errors={{}}
                    only={(name) => name === 'action'}
                    onChange={setValue}
                />
            </ActionTargetsContext>
        );
    }

    act(() => createRoot(page).render(<Editor />));

    const press = (element: Element, key: string) =>
        act(async () => {
            element.dispatchEvent(
                new KeyboardEvent('keydown', { key, bubbles: true }),
            );
        });
    /** What a list offers, and the choice of one. */
    const choose = async (index: number, name: string) => {
        await press(page.querySelectorAll('[role=combobox]')[index], 'Enter');
        const options = [...document.querySelectorAll('[role=option]')];
        const names = options.map((option) => option.textContent);
        await press(options[names.indexOf(name)], 'Enter');

        return names;
    };

    // Without the JSON and the ids that follow for agents.
    expect(page.querySelector('p')!.textContent).toBe(
        'What a press does to another block of the page.',
    );
    expect(await choose(0, 'Tabs: Prices')).toEqual([
        'Not set',
        'Dialog: How to measure',
        'Tabs: Prices',
        'Carousel: Works',
        'Person: Ada',
    ]);
    expect(current).toEqual({
        label: 'Go',
        action: { do: 'show', target: 'p', index: 1 },
    });

    expect(await choose(1, 'Show the next one')).toEqual([
        'Show Summer',
        'Show 2',
        'Show the next one',
        'Show the one before',
    ]);
    expect(current.action).toEqual({ do: 'next', target: 'p' });

    await choose(0, 'Not set');
    expect(current).toEqual({ label: 'Go' });
});

test('what another window hides is no choice, and a window always is', () => {
    const tabs = (id: string) => block(id, 'core/tabs', { labels: ['a'] });
    const page = [
        tabs('page'),
        block('w', 'core/dialog', {}, [tabs('in'), block('b', 'core/button')]),
        block('go', 'core/button'),
    ];
    const ids = (pressed: string) =>
        targetsOf(page, catalogue, pressed).map(({ id }) => id);

    expect(ids('go')).toEqual(['page', 'w']);
    expect(ids('b')).toEqual(['w', 'in']);
});

test('a copy acts on the copy of its target, and on the same block outside it', () => {
    const copy = copyOf(
        block('box', 'core/box', {}, [
            block('i', 'core/image', { action: { do: 'open', target: 'w' } }),
            block('b', 'core/button', { action: { do: 'open', target: 'x' } }),
            block('w', 'core/dialog'),
        ]),
    );
    const [inside, outside, dialog] = copy.children;

    expect(dialog.id).not.toBe('w');
    expect(inside.props.action).toEqual({ do: 'open', target: dialog.id });
    expect(outside.props.action).toEqual({ do: 'open', target: 'x' });
});

test('the same press does a second thing, which a copy also keeps', async () => {
    const page = document.body.appendChild(document.createElement('div'));
    let current: Props = {};

    function Editor() {
        const [value, setValue] = useState<Props>({
            label: 'Go',
            action: { do: 'close', target: 'w' },
        });
        current = value;

        return (
            <ActionTargetsContext value={targetsOf(blocks, catalogue, 'x')}>
                <ObjectFields
                    schema={(button as unknown as BlockType).props}
                    value={value}
                    path="/props"
                    errors={{}}
                    only={(name) => name === 'action'}
                    onChange={setValue}
                />
            </ActionTargetsContext>
        );
    }

    act(() => createRoot(page).render(<Editor />));
    const press = (element: Element) =>
        act(async () => {
            element.dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
            );
        });
    const choose = async (index: number, name: string) => {
        await press(page.querySelectorAll('[role=combobox]')[index]);
        await press(
            [...document.querySelectorAll('[role=option]')].find(
                ({ textContent }) => textContent === name,
            )!,
        );
    };

    await choose(2, 'Tabs: Prices');
    expect(current.action).toEqual({
        do: 'close',
        target: 'w',
        next: [{ do: 'show', target: 'p', index: 1 }],
    });

    const copy = copyOf(
        block('box', 'core/box', {}, [
            block('b', 'core/button', {
                action: {
                    do: 'close',
                    target: 'x',
                    next: [{ do: 'open', target: 'w' }],
                },
            }),
            block('w', 'core/dialog'),
        ]),
    );
    expect(copy.children[0].props.action).toEqual({
        do: 'close',
        target: 'x',
        next: [{ do: 'open', target: copy.children[1].id }],
    });

    await choose(2, 'Not set');
    expect(current.action).toEqual({ do: 'close', target: 'w' });
});

test('a composite that becomes its blocks stays a target, and keeps the actions of its tree', () => {
    const made = separate(blocks, 'ada', catalogue)!;
    const window = made.blocks.at(-1)!;

    expect([made.id, window.id, window.type]).toEqual([
        'ada',
        'ada',
        'core/dialog',
    ]);
    expect(window.children[0].id).toMatch(/^[A-Za-z0-9_-]{1,64}$/);
    expect(window.children[0].props.action).toEqual({
        do: 'close',
        target: 'ada',
    });
});

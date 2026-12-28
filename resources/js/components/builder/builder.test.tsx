// @vitest-environment jsdom
import axe from 'axe-core';
import { act, useState } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { toast } from 'sonner';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { Builder } from '@/components/builder/builder';
import type { BuilderProps } from '@/components/builder/builder';
import type { SitePart } from '@/components/builder/save';
import { placeAt } from '@/components/builder/point-menu';
import { settle as settleMotion } from '@/components/builder/motion';
import { TooltipProvider } from '@/components/ui/tooltip';
import { BlockText } from '@/lib/block-text';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.stubGlobal(
    'ResizeObserver',
    class {
        observe() {}
        unobserve() {}
        disconnect() {}
    },
);

Element.prototype.scrollIntoView = () => {};

const drawn = vi.hoisted(() => ({
    texts: [] as string[],
    sent: [] as object[],
    /** The addresses that they went to. */
    saved: [] as string[],
    visited: [] as string[],
    /** What the server finds in the blocks, and why it does not save them. */
    found: null as {
        violations: object[];
        warnings: object[];
        fields?: Record<string, string>;
        tokens?: object;
    } | null,
    asked: null as unknown,
    refused: null as Record<string, string> | null,
    isBusy: false,
    /** What the server says of the revision, and the addresses that were asked. */
    latest: { revision: 1, change: null } as object,
    revisions: [] as string[],
}));

/** Each writes a word that is not saved. */
vi.mock('@/components/builder/module-parts', () => ({
    ModuleParts: ({
        parts,
        onDirty,
    }: {
        parts: { name: string }[];
        onDirty: (parts: Record<string, boolean>) => void;
    }) =>
        parts.map(({ name }) => (
            <button
                key={name}
                type="button"
                onClick={() => onDirty({ [name]: true })}
            >
                Write in {name}
            </button>
        )),
}));

vi.mock('@/blocks/components', () => ({
    components: {
        'core/section': ({ children }: { children?: ReactNode }) => (
            <section>{children}</section>
        ),
        'core/grid': ({ children }: { children?: ReactNode }) => (
            <div>{children}</div>
        ),
        'core/box': ({ children }: { children?: ReactNode }) => (
            <div>{children}</div>
        ),
        'core/text': ({ text, note }: { text: string; note?: string }) => {
            drawn.texts.push(text);

            if (text === 'fail') {
                throw new Error('It cannot draw this.');
            }

            return (
                <p>
                    <BlockText at="text" value={text} format="inline" />
                    {note && <BlockText at="note" value={note} />}
                </p>
            );
        },
        'core/list': ({ items }: { items: string[] }) => (
            <ul>
                {items.map((item, index) => (
                    // eslint-disable-next-line react/no-array-index-key
                    <li key={index}>
                        <BlockText at={`items/${index}`} value={item} />
                    </li>
                ))}
            </ul>
        ),
        'core/tabs': ({
            labels,
            children,
        }: {
            labels: string[];
            children?: ReactNode;
        }) => (
            <div>
                {labels.map((label, index) => (
                    // eslint-disable-next-line react/no-array-index-key
                    <b key={index}>
                        <BlockText at={`labels/${index}`} value={label} />
                    </b>
                ))}
                {children}
            </div>
        ),
        // Its links twice, as core/nav has them when it folds.
        'core/menu': ({ links }: { links: string[] }) =>
            [true, false].map((hidden) => (
                <ul key={String(hidden)} hidden={hidden}>
                    {links.map((link, index) => (
                        // eslint-disable-next-line react/no-array-index-key
                        <li key={index}>
                            <BlockText at={`links/${index}`} value={link} />
                        </li>
                    ))}
                </ul>
            )),
        'core/button': ({ label }: { label: string }) => (
            <a href="/away">
                <BlockText at="label" value={label} />
            </a>
        ),
    },
}));
vi.mock('@inertiajs/react', () => ({
    Form: () => null,
    Link: () => null,
    router: {
        on: () => () => {},
        visit: (to: string | { url: string }) =>
            drawn.visited.push(typeof to === 'string' ? to : to.url),
    },
    usePage: () => ({ url: '/admin/pages/1/edit', props: {}, flash: {} }),
    useHttp: () => ({
        submit: (
            { url }: { url: string },
            on: { onSuccess: (found: object) => void },
        ) => {
            if (url.includes('/revision')) {
                drawn.revisions.push(url);
                on.onSuccess(drawn.latest);
            } else if (drawn.found) {
                on.onSuccess(drawn.found);
            }

            return Promise.resolve();
        },
        transform: (blocks: () => object) => {
            drawn.asked = blocks();
        },
        cancel: () => {},
    }),
    useForm: () => {
        let send = () => ({});
        // eslint-disable-next-line react-hooks/rules-of-hooks
        const [errors, setErrors] = useState({});

        return {
            errors,
            clearErrors: () => {},
            processing: drawn.isBusy,
            transform: (callback: typeof send) => {
                send = callback;
            },
            submit: (
                { url }: { url: string },
                on: { onError: (errors: Record<string, string>) => void },
            ) => {
                drawn.sent.push(send());
                drawn.saved.push(url);

                if (drawn.refused) {
                    setErrors(drawn.refused);
                    on.onError(drawn.refused);
                }
            },
        };
    },
}));

const text = { type: 'string', format: 'inline' };
const type = (name: string, more: Partial<BlockType>): BlockType => ({
    type: `core/${name}`,
    version: 1,
    kind: 'primitive',
    title: name,
    description: 'For the test.',
    props: { type: 'object', properties: {} },
    children: [],
    tree: null,
    ...more,
});
const catalogue = [
    type('section', { children: ['*'] }),
    type('grid', { children: ['*'] }),
    type('box', { children: ['*'] }),
    type('text', {
        props: {
            type: 'object',
            required: ['text'],
            properties: { text, note: { type: 'string' } },
        },
    }),
    type('list', {
        props: {
            type: 'object',
            required: ['items'],
            properties: {
                items: {
                    type: 'array',
                    items: { type: 'string' },
                    maxItems: 9,
                },
            },
        },
    }),
    type('menu', {
        props: {
            type: 'object',
            required: ['links'],
            properties: {
                links: {
                    type: 'array',
                    items: { type: 'string' },
                    maxItems: 9,
                },
            },
        },
    }),
    type('stack', { children: ['*'] }),
    type('page-content', {}),
    type('tabs', {
        children: ['*'],
        props: {
            type: 'object',
            required: ['labels'],
            properties: {
                labels: {
                    type: 'array',
                    items: { type: 'string', title: 'Label', maxLength: 40 },
                    maxItems: 8,
                },
            },
        },
    }),
    type('button', {
        props: {
            type: 'object',
            required: ['label'],
            properties: { label: { type: 'string' } },
        },
    }),
    type('drawing', {
        kind: 'markup',
        children: ['*'],
        props: {
            type: 'object',
            required: ['title'],
            properties: { title: text },
        },
        drawing: {
            nodes: [
                {
                    tag: 'h2',
                    attributes: {},
                    children: [{ prop: 'title', format: 'inline' }],
                },
                { slot: true },
            ],
            style: '',
        },
    }),
    type('places', {
        kind: 'markup',
        children: ['*'],
        drawing: {
            nodes: [{ slot: 'menu' }, { slot: true }],
            style: '',
            slots: ['menu', ''],
        },
    }),
    type('turning', { children: ['*'], fallback: null, held: true }),
    type('waiting', {
        children: ['*'],
        fallback: {
            type: 'core/places',
            props: {},
            children: [
                {
                    type: 'core/text',
                    props: { text: 'Beside' },
                    children: [],
                },
                {
                    $bind: 'children',
                    slot: 'menu',
                    type: '',
                    props: {},
                    children: [],
                },
            ],
        },
        held: true,
    }),
    type('running', {
        children: ['*'],
        props: {
            type: 'object',
            required: ['title'],
            properties: { title: { type: 'string' } },
        },
        fallback: {
            type: 'core/text',
            props: { text: 'In its place' },
            children: [],
        },
        held: false,
        // As build-source.ts writes it.
        file: `data:text/javascript,${encodeURIComponent(`
            export const imports = ['react/jsx-runtime', '@/lib/block-text', '@/components/ui/dialog'];
            export const style = '.wide { width: 50vw }';
            export default (require, module) => {
                const { jsx, jsxs } = require('react/jsx-runtime');
                const { BlockText } = require('@/lib/block-text');
                const { Dialog, DialogContent, DialogTitle, DialogTrigger } = require('@/components/ui/dialog');
                module.exports.default = (props) => {
                    if (props.title === 'fails') {
                        throw new Error('It fails.');
                    }

                    return jsxs('div', {
                        'data-props': Object.keys(props).join(),
                        children: [
                            jsx('h2', { children: jsx(BlockText, { at: 'title', value: props.title }) }),
                            jsxs(Dialog, { children: [
                                jsx(DialogTrigger, { children: 'More' }),
                                jsx(DialogContent, { style: { width: 'min(90vw, 40rem)', position: 'absolute' }, children: jsx(DialogTitle, { children: jsx(BlockText, { at: 'title', value: props.title }) }) }),
                            ] }),
                            props.children,
                        ],
                    });
                };
            };`)}`,
    }),
    type('call', {
        kind: 'composite',
        props: {
            type: 'object',
            required: ['title'],
            properties: { title: text },
        },
        tree: {
            type: 'core/section',
            props: {},
            children: [
                {
                    type: 'core/text',
                    props: { text: { $bind: 'title' } },
                    children: [],
                },
                {
                    type: 'core/button',
                    props: { label: 'Fixed' },
                    children: [],
                },
            ],
        },
    }),
];

const block = (
    id: string,
    name: string,
    props: object = {},
    children: BlockInstance[] = [],
): BlockInstance => ({
    id,
    type: `core/${name}`,
    version: 1,
    props: { ...props },
    children,
});

let root: Root;
let container: HTMLElement;

/** A part of the site, with the others around it. */
const openPart = (name: SitePart['name'], blocks: BlockInstance[]) =>
    act(() =>
        root.render(
            <TooltipProvider>
                <Builder
                    page={null}
                    part={{
                        name,
                        blocks,
                        revision: 7,
                        ...(name === 'template' && {
                            template: {
                                module: 'articles',
                                name: 'article',
                                title: 'Template of the articles',
                                back: {
                                    href: '/admin/articles',
                                    title: 'Articles',
                                },
                                example: null,
                            },
                        }),
                    }}
                    history={null}
                    catalogue={catalogue}
                    frame={frame}
                    canEditSite
                />
            </TooltipProvider>,
        ),
    );

const frame = {
    header: [{ type: 'core/text', props: { text: 'Top' }, children: [] }],
    footer: [{ type: 'core/text', props: { text: 'Bottom' }, children: [] }],
};

const pageOf = (blocks: BlockInstance[]): BuilderProps['page'] & object => ({
    id: 1,
    title: 'A page',
    path: '/a',
    description: null,
    seo_title: null,
    share_image: null,
    noindex: false,
    layout: 'template',
    appearance: 'auto',
    published: false,
    revision: 1,
    blocks,
});

const open = (
    blocks: BlockInstance[],
    canEditSite = false,
    more: Partial<BuilderProps> = {},
) =>
    act(() =>
        root.render(
            <TooltipProvider>
                <Builder
                    page={pageOf(blocks)}
                    history={null}
                    catalogue={catalogue}
                    frame={canEditSite ? frame : { header: [], footer: [] }}
                    canEditSite={canEditSite}
                    {...more}
                />
            </TooltipProvider>,
        ),
    );

beforeEach(() => {
    drawn.texts = [];
    drawn.sent = [];
    drawn.saved = [];
    drawn.visited = [];
    drawn.found = null;
    drawn.refused = null;
    drawn.isBusy = false;
    drawn.latest = { revision: 1, change: null };
    drawn.revisions = [];
    container = document.body.appendChild(document.createElement('div'));
    root = createRoot(container);
});

afterEach(() => {
    act(() => root.unmount());
    container.remove();
});

const on = (id: string, inside = '[data-text]') => {
    const element = container.querySelector(`main [data-block="${id}"]`)!;

    return element.querySelector<HTMLElement>(inside) ?? element;
};
const press = (
    element: Element,
    name: string,
    at = { x: 0, y: 0 },
    pointerType = 'mouse',
) =>
    act(
        () =>
            void element.dispatchEvent(
                new PointerEvent(name, {
                    bubbles: true,
                    pointerType,
                    clientX: at.x,
                    clientY: at.y,
                }),
            ),
    );
const click = (element: Element) => {
    const event = new MouseEvent('click', {
        bubbles: true,
        cancelable: true,
        detail: 1,
    });
    act(() => {
        element.dispatchEvent(new MouseEvent('pointerdown', { bubbles: true }));
        element.dispatchEvent(event);
    });

    return event;
};
const key = (name: string, held: KeyboardEventInit = {}) =>
    act(
        () =>
            void document.activeElement!.dispatchEvent(
                new KeyboardEvent('keydown', {
                    key: name,
                    ...held,
                    bubbles: true,
                    cancelable: true,
                }),
            ),
    );
const mod = { ctrlKey: true };
const alt = { altKey: true };
const button = (name: string) =>
    [...document.querySelectorAll<HTMLElement>('button, [role=menuitem]')].find(
        (element) =>
            (element.ariaLabel ?? element.textContent).trim().startsWith(name),
    )!;
/** Menus and dialogs give the focus back in a later task. */
const settle = () =>
    act(() => new Promise((resolve) => setTimeout(resolve, 60)));
const rows = () => [
    ...container.querySelectorAll<HTMLElement>('[role=tree] [data-row]'),
];
const row = () =>
    container.querySelector('[role=tree] [aria-selected=true]')?.textContent;
const host = () => container.querySelector<HTMLElement>('[data-writing]');
const write = (value: string) =>
    act(() => {
        host()!.textContent = value;
        host()!.dispatchEvent(new InputEvent('input', { bubbles: true }));
    });
const stored = () => {
    const save = [...container.querySelectorAll('button')].find(
        ({ textContent }) => textContent === 'Save draft',
    )!;
    click(save);

    return (drawn.sent.at(-1) as { blocks: BlockInstance[] }).blocks;
};

test('the first press selects, the second writes, and the other blocks are not drawn again', () => {
    open([
        block('s', 'section', {}, [
            block('a', 'text', { text: 'one' }),
            block('b', 'text', { text: 'two' }),
        ]),
    ]);
    click(on('a'));
    expect(host()).toBeNull();
    expect(container.textContent).toContain('text');

    click(on('a'));
    expect(host()?.textContent).toBe('one');

    drawn.texts = [];
    write('one more');
    expect(new Set(drawn.texts)).toEqual(new Set(['one more']));
    // React must leave alone what is being written.
    expect(host()?.textContent).toBe('one more');

    key('Escape');
    expect(host()).toBeNull();
    expect(stored()[0].children.map(({ props }) => props.text)).toEqual([
        'one more',
        'two',
    ]);
});

test('a text of a ready-made block is written in its own props, and a fixed one cannot be', () => {
    open([block('c', 'call', { title: 'Title' })]);
    click(on('c'));
    click(on('c'));
    write('Better');
    key('Enter');
    expect(stored()[0]).toEqual({
        ...block('c', 'call'),
        props: { title: 'Better' },
    });

    const link = container.querySelector('main a')!;
    expect(link.querySelector('[data-text]')).toBeNull();
    // And it leads nowhere.
    expect(click(link).defaultPrevented).toBe(true);
    expect(host()).toBeNull();
});

test('a markup block is drawn from the catalogue, and its text and the blocks in it are written in place', () => {
    open([
        block('d', 'drawing', { title: 'Title' }, [
            block('t', 'text', { text: 'one' }),
        ]),
    ]);
    const title = on('d', 'h2');
    click(on('d'));
    click(on('d'));
    write('Better');
    // The same element, and not one that is new at each letter.
    expect(on('d', 'h2')).toBe(title);
    key('Escape');
    click(on('t'));
    click(on('t'));
    write('two');
    key('Escape');

    // The builder has put a section around it.
    const [drawing] = stored()[0].children;
    expect(drawing.props).toEqual({ title: 'Better' });
    expect(drawing.children[0].props).toEqual({ text: 'two' });
});

test('a block goes in the place of a markup block that is chosen for it', () => {
    open([
        block('p', 'places', {}, [
            { ...block('a', 'text', { text: 'one' }), slot: 'menu' },
            block('b', 'text', { text: 'two' }),
        ]),
    ]);
    const place = (id: string) =>
        on(id).closest('[data-markup-slot]')!.getAttribute('data-markup-slot');
    expect([place('a'), place('b')]).toEqual(['menu', '']);

    click(on('b'));
    const field = document.querySelector('[data-path="/slot"]')!;
    expect(field.textContent).toContain('Place');
    // The first letter of the choice, as a person types it on the closed list.
    act(
        () =>
            void field
                .querySelector('[role=combobox]')!
                .dispatchEvent(
                    new KeyboardEvent('keydown', { key: 'm', bubbles: true }),
                ),
    );
    expect(place('b')).toBe('menu');
    expect(stored()[0].children[0].children[1].slot).toBe('menu');
});

test('the blocks inside one with code are written in place too', () => {
    open([
        block('s', 'section', {}, [
            block('r', 'turning', {}, [block('a', 'text', { text: 'one' })]),
        ]),
    ]);
    click(on('a'));
    click(on('a'));
    write('two');
    key('Escape');

    expect(stored()[0].children[0].children[0].props).toEqual({ text: 'two' });
});

test('a block with code that visitors get is drawn by its file, and is written, selected and saved as any other', async () => {
    const page = (title: string) =>
        block('s', 'section', {}, [
            block('r', 'running', { title }, [
                block('a', 'text', { text: 'one' }),
            ]),
        ]);
    open([page('Turns')]);
    await settle();
    await settle();

    const sent = () => container.querySelector('main [data-sent]')!;
    expect(sent().textContent).toContain('TurnsMoreTurnsone');
    expect(container.textContent).not.toContain('In its place');
    // Its own props and the blocks in it: nothing of the builder.
    expect(
        sent().querySelector('[data-props]')!.getAttribute('data-props'),
    ).toBe('title,children');
    // It asks for the width of the page, not of the window.
    expect(sent().querySelector('style')!.textContent).toMatch(
        /\.wide \{ width: [\d.]+px \}/,
    );

    // Its window is closed on the page: here it stands open where the block is, and its texts are written too.
    const window = sent().querySelector<HTMLElement>('[data-state=open]')!;
    expect(window.style.position).toBe('relative');
    expect(window.style.width).toMatch(/calc\(var\(--page-width\) \* 0\.9\)/);
    click(window);
    click(on('r', '[data-state=open] [data-text]'));
    expect(host()!.textContent).toBe('Turns');
    key('Escape');

    click(on('a'));
    click(on('a'));
    write('two');
    key('Escape');
    click(on('r', 'h2 [data-text]'));
    click(on('r', 'h2 [data-text]'));
    write('Goes on');
    key('Escape');
    const [{ children }] = stored();
    expect(children[0].props).toEqual({ title: 'Goes on' });
    expect(children[0].children[0].props).toEqual({ text: 'two' });
});

test('an error in the code of a block leaves its fallback, and the blocks in it, until its values are others', async () => {
    const quiet = vi.spyOn(console, 'error').mockImplementation(() => {});
    open([
        block('r', 'running', { title: 'fails' }, [
            block('a', 'text', { text: 'one' }),
        ]),
        block('b', 'text', { text: 'after' }),
    ]);
    await settle();
    await settle();

    expect(container.querySelector('main')!.textContent).toContain(
        'In its placeoneafter',
    );
    expect(quiet.mock.calls.flat().map(String).join()).toContain('It fails.');
    quiet.mockRestore();

    // From the path to what is selected.
    click(on('a'));
    click(button('running'));
    const field = container.querySelector<HTMLInputElement>(
        '[data-path="/props/title"] input, [data-path="/props/title"] textarea',
    )!;
    act(() => {
        Object.getOwnPropertyDescriptor(
            Object.getPrototypeOf(field) as object,
            'value',
        )!.set!.call(field, 'works');
        field.dispatchEvent(new Event('input', { bubbles: true }));
    });
    expect(container.querySelector('main')!.textContent).toContain('worksMore');
    expect(container.querySelector('main')!.textContent).not.toContain(
        'In its place',
    );
});

test('the blocks inside one that waits stand in the place that its fallback has for them, and are written there', () => {
    open([
        block('w', 'waiting', {}, [
            block('a', 'text', { text: 'one' }),
            block('b', 'text', { text: 'two' }),
        ]),
        block('e', 'waiting', {}),
    ]);
    const menu = container.querySelector('[data-markup-slot=menu]')!;
    expect(menu.textContent).toBe('onetwo');
    expect(container.querySelector('main')!.textContent).toContain(
        'onetwoBeside',
    );
    // An empty one takes its first block there.
    expect(
        container.querySelectorAll('[data-markup-slot=menu]')[1].textContent,
    ).toContain('Add a block');

    click(on('a'));
    click(on('a'));
    write('three');
    key('Escape');
    const [{ children }] = stored();
    expect(children[0].children[0].props).toEqual({ text: 'three' });
});

test('a blank page has colours of its own, which wait while it has the header of the site', () => {
    const theme = { background: { light: '#fcf1e2', dark: null } };
    drawn.found = {
        violations: [],
        warnings: [],
        fields: {},
        tokens: { light: { '--background': '#fcf1e2' }, dark: {} },
    };
    vi.useFakeTimers();
    open([block('a', 'text', { text: 'one' })], false, {
        page: {
            id: 1,
            title: 'A page',
            path: '/a',
            description: null,
            seo_title: null,
            share_image: null,
            noindex: false,
            layout: 'blank',
            theme,
            appearance: 'light',
            published: false,
            revision: 1,
            blocks: [block('a', 'text', { text: 'one' })],
        },
    });
    act(() => void vi.advanceTimersByTime(500));
    expect(
        container.querySelector('main')!.closest('[style*="--background"]'),
    ).not.toBeNull();

    click(button('Page'));
    click(button('Layout'));
    const choose = (first: string) =>
        act(
            () =>
                void document.querySelector('#layout')!.dispatchEvent(
                    new KeyboardEvent('keydown', {
                        key: first,
                        bubbles: true,
                    }),
                ),
        );
    const sent = () => {
        stored();

        return drawn.sent.at(-1) as { layout: string; theme: unknown };
    };
    choose('t');
    expect(sent()).toMatchObject({ layout: 'template', theme: null });
    // Two letters in a row are the start of one word.
    act(() => void vi.advanceTimersByTime(2000));
    choose('n');
    expect(sent()).toMatchObject({ layout: 'blank', theme });
    vi.useRealTimers();
});

test('Enter in a list adds an item, and in an empty one ends it', () => {
    open([block('s', 'section', {}, [block('l', 'list', { items: ['one'] })])]);
    click(on('l'));
    click(on('l'));
    key('Enter');
    expect(host()?.textContent).toBe('');

    write('two');
    key('Enter');
    key('Enter');
    expect(host()).toBeNull();
    expect(stored()[0].children[0].props.items).toEqual(['one', 'two']);
});

test('of a text that is there twice, the keys write in the one that is shown', () => {
    const rects = vi
        .spyOn(Element.prototype, 'getClientRects')
        .mockImplementation(function (this: Element) {
            return (this.closest('[hidden]')
                ? []
                : [{}]) as unknown as DOMRectList;
        });
    open([block('s', 'section', {}, [block('m', 'menu', { links: ['one'] })])]);
    click(on('m'));
    key('Enter');
    expect(host()?.textContent).toBe('one');
    expect(host()!.closest('[hidden]')).toBeNull();

    key('Enter');
    expect(host()?.textContent).toBe('');
    expect(host()!.closest('[hidden]')).toBeNull();
    rects.mockRestore();
});

test('a tab that is removed takes its content with it, and the message brings both back', async () => {
    open([
        block('s', 'section', {}, [
            block('t', 'tabs', { labels: ['One', 'Two'] }, [
                block('a', 'text', { text: 'first' }),
                block('b', 'text', { text: 'second' }),
            ]),
        ]),
    ]);
    const tabs = () => stored()[0].children[0];
    const inside = () => tabs().children.map(({ id }) => id);

    click(on('t'));
    click(button('Move Label 1 down'));
    expect(inside()).toEqual(['b', 'a']);
    click(button('Remove Label 1'));
    await settle();
    expect(inside()).toEqual(['a']);
    const { title, action } = toast.getToasts().at(-1) as unknown as {
        title: string;
        action: { onClick: () => void };
    };
    expect(title).toBe('Tab removed, with what it showed');
    act(() => action.onClick());
    expect(inside()).toEqual(['b', 'a']);

    // The same when a label is emptied on the page.
    click(on('t', '[data-text="labels/1"]'));
    write('');
    key('Enter');
    expect(tabs().props.labels).toEqual(['Two']);
    expect(inside()).toEqual(['b']);
});

test('a grip pressed while a label is empty ends the writing first, and labels and contents stay together', () => {
    open([
        block('s', 'section', {}, [
            block('t', 'tabs', { labels: ['One', 'Two', 'Three'] }, [
                block('a', 'text', { text: 'first' }),
                block('b', 'text', { text: 'second' }),
                block('c', 'text', { text: 'third' }),
            ]),
        ]),
    ]);
    const boxes = vi
        .spyOn(Element.prototype, 'getBoundingClientRect')
        .mockImplementation(function (this: Element) {
            const index = [
                ...container.querySelectorAll('[data-item]'),
            ].indexOf(this);

            return new DOMRect(0, Math.max(index, 0) * 50, 200, 40);
        });
    const focused = vi.spyOn(document, 'hasFocus').mockReturnValue(true);
    const dragLast = () => {
        const grip = [
            ...container.querySelectorAll('[data-item] [title="Drag to move"]'),
        ].at(-1)!;
        press(grip, 'pointerdown', { x: 0, y: 120 });
        press(document.body, 'pointermove', { x: 0, y: 5 });
        press(document.body, 'pointerup', { x: 0, y: 5 });
    };
    const tabs = () => {
        const { props, children } = stored()[0].children[0];

        return [props.labels, children.map(({ id }) => id)];
    };

    click(on('t'));
    click(on('t', '[data-text="labels/0"]'));
    write('');
    // The emptied one goes, and what was pressed is not where it was: nothing is dragged.
    dragLast();
    expect(tabs()).toEqual([
        ['Two', 'Three'],
        ['b', 'c'],
    ]);

    dragLast();
    expect(tabs()).toEqual([
        ['Three', 'Two'],
        ['c', 'b'],
    ]);
    focused.mockRestore();
    boxes.mockRestore();
});

test('an optional text that is left empty is taken out, and a required one stays', () => {
    open([
        block('s', 'section', {}, [
            block('a', 'text', { text: 'one', note: 'x' }),
        ]),
    ]);

    for (const path of ['note', 'text']) {
        const target = () => on('a', `[data-text="${path}"]`);
        click(target());

        if (!host()) {
            click(target());
        }

        write('');
        key('Escape');
    }

    expect(stored()[0].children[0].props).toEqual({ text: '' });
});

test('a block that fails, or is not installed, leaves the rest of the page', () => {
    vi.spyOn(console, 'error').mockImplementation(() => {});
    open([
        block('s', 'section', {}, [
            block('a', 'text', { text: 'fail' }),
            block('b', 'text', { text: 'fine' }),
        ]),
        block('x', 'gone'),
    ]);

    const page = container.querySelector('main')!.textContent;
    expect(page).toContain('cannot be shown');
    expect(page).toContain('fine');
    expect(page).toContain('core/gone is not installed');
    // What cannot be drawn is still selected, to mend it or to delete it.
    click(on('x'));
    key('Delete');
    expect(container.querySelector('main')!.textContent).not.toContain('gone');
});

test('a press in the library adds after the selection, and undo takes it back', () => {
    open([
        block('s', 'section', {}, [
            block('a', 'text', { text: 'one' }),
            block('b', 'text', { text: 'two' }),
        ]),
    ]);
    const press = (name: string) => click(button(name));
    click(on('a'));
    press('Add');
    press('Add button');
    expect(stored()[0].children.map(({ type }) => type)).toEqual([
        'core/text',
        'core/button',
        'core/text',
    ]);

    // The tile that was pressed is gone, and the keys work on the new block.
    press('Add');
    press('Add button');
    key('Enter');
    expect(host()).not.toBeNull();
    key('Escape');
    press('Undo');

    press('Undo');
    expect(stored()[0].children).toHaveLength(2);
});

const two = () => [
    block('s', 'section', {}, [
        block('a', 'text', { text: 'one' }),
        block('b', 'text', { text: 'two' }),
    ]),
    block('t', 'section', {}, [block('c', 'text', { text: 'three' })]),
];
const texts = (blocks: BlockInstance[]) =>
    blocks.map(({ children }) => children.map(({ props }) => props.text));

test('the keys do on the page what the menu does', () => {
    open(two());
    click(on('a'));

    key('d', mod);
    expect(texts(stored())).toEqual([['one', 'one', 'two'], ['three']]);
    // The copy is selected, and the block around it after it is gone.
    key('Delete');
    expect(texts(stored())).toEqual([['one', 'two'], ['three']]);
    key('z', mod);
    key('z', { ...mod, shiftKey: true });
    key('z', mod);
    key('z', mod);

    key('ArrowRight');
    key('ArrowDown', alt);
    expect(texts(stored())).toEqual([['two', 'one'], ['three']]);
    key('x', mod);
    key('ArrowDown');
    expect(texts(stored())).toEqual([['two'], ['three']]);
    key('v', mod);
    expect(texts(stored())).toEqual([['two', 'one'], ['three']]);
});

test('a key is left to the field and to the button that has the focus', () => {
    open(two());
    click(on('a'));
    const field = container.querySelector('textarea')!;
    act(() => field.focus());
    key('Delete');
    key('d', mod);
    act(() => button('Panel').focus());
    key('Delete');
    expect(texts(stored())).toEqual([['one', 'two'], ['three']]);

    act(() => field.focus());
    key('Escape');
    key('Delete');
    expect(texts(stored())).toEqual([['two'], ['three']]);
});

test('the keys that save work while a text is written', () => {
    open(two());
    click(on('a'));
    click(on('a'));
    write('changed');
    drawn.sent = [];
    key('s', mod);
    expect(drawn.sent).toHaveLength(1);
    expect(
        texts((drawn.sent[0] as { blocks: BlockInstance[] }).blocks),
    ).toEqual([['changed', 'two'], ['three']]);
});

test('the navigator goes through the page with the keys, and shows the block that is selected', () => {
    open(two());
    click(button('Navigator'));
    expect(rows()).toHaveLength(5);

    click(on('b'));
    expect(row()).toContain('two');
    act(() => rows()[2].focus());
    key('ArrowLeft');
    expect(row()).toContain('section');
    key('ArrowLeft');
    expect(rows()).toHaveLength(3);
    key('ArrowRight');
    expect(rows()).toHaveLength(5);

    // The focus stays in the tree when its row goes.
    key('ArrowDown');
    key('Delete');
    expect(rows()).toHaveLength(4);
    expect(document.activeElement).toBe(rows()[0]);
});

test('the menu of a block opens with the keys, and gives them back to the page', async () => {
    open(two());
    click(on('a'));
    key('F10', { shiftKey: true });
    await settle();
    expect(document.activeElement?.closest('[role=menu]')).not.toBeNull();

    click(button('Duplicate'));
    await settle();
    expect(texts(stored())).toEqual([['one', 'one', 'two'], ['three']]);
    expect(button('Duplicate')).toBeDefined();
    act(() => container.querySelector<HTMLElement>('[data-canvas]')!.focus());
    key('Delete');
    expect(texts(stored())).toEqual([['one', 'two'], ['three']]);
});

test('the menu starts at its first entry also after a click, and stays inside the window', async () => {
    open(two());
    click(on('a'));
    click(button('More'));
    await settle();
    expect(document.activeElement?.textContent).toBe('Edit');
    key('Escape');
    await settle();

    const placed = (height: number, y: number) => {
        const element = document.createElement('div');
        Object.defineProperties(element, {
            offsetWidth: { value: 272 },
            offsetHeight: { value: height },
        });
        placeAt(element, {
            x: window.innerWidth - 50,
            y,
            width: 28,
            height: 28,
        });

        return [element.style.left, element.style.top];
    };
    const left = `${window.innerWidth - 50 + 28 - 272}px`;
    expect(placed(400, 100)).toEqual([left, '134px']);
    expect(placed(400, 600)).toEqual([left, '194px']);
    // No room under it, nor above.
    expect(placed(500, 400)).toEqual([
        left,
        `${window.innerHeight - 500 - 8}px`,
    ]);
    expect(placed(2000, 400)).toEqual([left, '8px']);
});

test('the status says who sees the page, beside the button', async () => {
    open(two());
    click(button('Draft'));
    const shown = document.querySelector('[role=dialog]')!;
    expect(shown.textContent).toContain('until you publish');
    expect(document.activeElement).toBe(shown);
    key('Escape');
    await settle();
    expect(document.querySelector('[role=dialog]')).toBeNull();
    expect(document.activeElement).toBe(button('Draft'));
});

test('an empty text says what to write', () => {
    open([block('s', 'section', {}, [block('a', 'text', { text: '' })])]);
    expect(on('a').textContent).toBe('Write a text');
    click(on('a'));
    click(on('a'));
    expect(host()?.dataset.placeholder).toBe('Write a text');
});

test('a section is added where the button of the page is, and the library adds there too', () => {
    open(two());
    click(container.querySelector('[data-gap="1"]')!);
    click(button('1 column'));
    expect(stored().map(({ children }) => children.length)).toEqual([2, 0, 1]);

    click(container.querySelector('[data-gap="0"]')!);
    click(button('Or choose from all blocks'));
    click(button('Add list'));
    expect(stored()[0].children[0].type).toBe('core/list');
});

test('the preview has nothing of the builder, and a link in it leads nowhere', () => {
    open([
        block('s', 'section', {}, [block('l', 'button', { label: 'Go' })]),
        block('e', 'section'),
    ]);
    click(on('l'));
    click(button('Preview'));
    expect(container.querySelector('[role=tree], [data-part=bar]')).toBeNull();
    expect(container.querySelector('[data-text]')).toBeNull();
    expect(click(container.querySelector('main a')!).defaultPrevented).toBe(
        true,
    );
    key('Delete');
    key('Escape');
    expect(container.querySelector('[data-part=bar]')).not.toBeNull();
    expect(stored()).toHaveLength(2);
});

test('a ready-made block becomes the blocks it is made of', async () => {
    open([block('c', 'call', { title: 'Title' })]);
    click(on('c'));
    key('ContextMenu');
    click(button('Turn into separate blocks'));
    await settle();
    const [section] = stored();
    expect(section.type).toBe('core/section');
    expect(section.children.map(({ props }) => props)).toEqual([
        { text: 'Title' },
        { label: 'Fixed' },
    ]);
});

test('a press in a label that is being written only places the caret', () => {
    open([block('s', 'section', {}, [block('l', 'button', { label: 'Go' })])]);
    click(on('l'));
    click(on('l'));
    expect(click(host()!).defaultPrevented).toBe(true);
    expect(host()?.textContent).toBe('Go');
});

test('a drag that begins while an empty item is written moves the block and does not bring the item back', async () => {
    // jsdom has no layout: each block is a band of 100 pixels, inside the page of 1000.
    const tops: Record<string, [number, number]> = {
        s: [0, 400],
        l: [50, 100],
        a: [200, 100],
        t: [400, 400],
        c: [500, 100],
    };
    const box = vi
        .spyOn(Element.prototype, 'getBoundingClientRect')
        .mockImplementation(function (this: Element) {
            const [top, height] = tops[
                (this as HTMLElement).dataset.block ?? ''
            ] ?? [0, 1000];

            return new DOMRect(0, top, 1000, height);
        });
    open([
        block('s', 'section', {}, [
            block('l', 'list', { items: ['one'] }),
            block('a', 'text', { text: 'two' }),
        ]),
        block('t', 'section', {}, [block('c', 'text', { text: 'three' })]),
    ]);
    click(on('l'));
    click(on('l'));
    key('Enter');
    expect(host()?.textContent).toBe('');

    const frames = () =>
        act(() => new Promise((resolve) => setTimeout(resolve, 80)));
    press(on('c'), 'pointerdown', { x: 500, y: 550 });
    press(document.body, 'pointermove', { x: 500, y: 540 });
    await frames();
    press(document.body, 'pointermove', { x: 500, y: 290 });
    await frames();
    press(document.body, 'pointerup', { x: 500, y: 290 });
    await settle();
    box.mockRestore();

    expect(stored()[0].children.map(({ id, props }) => [id, props])).toEqual([
        ['l', { items: ['one'] }],
        ['a', { text: 'two' }],
        ['c', { text: 'three' }],
    ]);
    // Its section is empty and goes, with a word and a way back.
    expect(stored()).toHaveLength(1);
    const { title, action } = toast.getToasts().at(-1) as unknown as {
        title: string;
        action: { onClick: () => void };
    };
    expect(title).toBe('text moved, and its empty section removed');
    act(() => action.onClick());
    expect(stored().map(({ children }) => children.length)).toEqual([2, 1]);
});

test('each button that adds a block says where, and the copy of a page that fades is not read', () => {
    open([
        block('s', 'section', {}, [
            block('g', 'grid', {}, [block('x', 'box'), block('y', 'box')]),
        ]),
        block('t', 'section'),
    ]);
    const names = (all = container.querySelectorAll('[data-empty-block]')) =>
        [...all].map((element) => element.ariaLabel);
    const expected = [
        'Add a block in column 1 of 2, grid, section 1 of 2',
        'Add a block in column 2 of 2, grid, section 1 of 2',
        'Add a block in section 2 of 2',
    ];
    expect(names()).toEqual(expected);

    // Another width: the old look fades over the new one, and it is a copy with the same buttons.
    const boxes = vi
        .spyOn(Element.prototype, 'getBoundingClientRect')
        .mockReturnValue(new DOMRect(0, 0, 100, 50));
    Element.prototype.animate = () => ({ cancel: () => {} }) as Animation;
    document.elementsFromPoint = () => [];
    click(button('Phone'));
    expect(names()).toEqual([...expected, ...expected]);
    expect(
        names(
            container.querySelectorAll(
                '[data-empty-block]:not([inert] *, [aria-hidden=true] *)',
            ),
        ),
    ).toEqual(expected);
    settleMotion();
    expect(names()).toEqual(expected);

    // Nothing moves in a tab that nobody sees, or the copy would stay there.
    const hidden = vi.spyOn(document, 'hidden', 'get').mockReturnValue(true);
    click(button('Desktop'));
    expect(names()).toEqual(expected);
    hidden.mockRestore();
    Reflect.deleteProperty(Element.prototype, 'animate');
    Reflect.deleteProperty(document, 'elementsFromPoint');
    boxes.mockRestore();
});

test('a tile has a plus and a grip, is a button with a name, and can be dragged onto the page', async () => {
    const box = vi
        .spyOn(Element.prototype, 'getBoundingClientRect')
        .mockImplementation(function (this: Element) {
            const { block, tile } = (this as HTMLElement).dataset;

            return tile === undefined
                ? new DOMRect(400, block === undefined ? 0 : 100, 600, 800)
                : new DOMRect(20, 100, 130, 76);
        });
    open([block('s', 'section')]);
    const tile = button('Add button')!;
    // Both are hints on the button, so the keyboard needs no other stop: its focus shows them.
    const hints = [...tile.querySelectorAll('span[aria-hidden]')];
    expect(hints).toHaveLength(2);
    hints.forEach((hint) =>
        expect(hint.className).toContain(
            'group-focus-visible/tile:opacity-100',
        ),
    );
    expect(tile.tabIndex).toBe(0);
    expect(
        container.querySelector<HTMLElement>('[data-empty-block]')?.tabIndex,
    ).toBe(0);

    const frames = () =>
        act(() => new Promise((resolve) => setTimeout(resolve, 80)));
    press(tile, 'pointerdown', { x: 60, y: 130 });
    press(document.body, 'pointermove', { x: 64, y: 130 });
    expect(tile.hasAttribute('data-held')).toBe(false);
    press(document.body, 'pointermove', { x: 700, y: 500 });
    expect(tile.hasAttribute('data-held')).toBe(true);
    await frames();
    press(document.body, 'pointerup', { x: 700, y: 500 });
    await settle();
    box.mockRestore();
    expect(tile.hasAttribute('data-held')).toBe(false);
    expect(stored()[0].children.map(({ type }) => type)).toEqual([
        'core/button',
    ]);
});

test('with a section selected a click in the library adds at its end, also with a hand that shakes', async () => {
    // jsdom has no layout, and what has no size is not picked up. The page is under the panel, as in a narrow window.
    const box = vi
        .spyOn(Element.prototype, 'getBoundingClientRect')
        .mockImplementation(function (this: Element) {
            return this.hasAttribute('data-tile')
                ? new DOMRect(20, 100, 130, 76)
                : new DOMRect(0, 0, 1000, 800);
        });
    open([block('s', 'section'), block('t', 'section')]);
    const inside = () =>
        stored().map(({ id, children }) => [
            id,
            children.map(({ type }) => type),
        ]);
    // The first press on the empty one opens the library.
    click(on('s', '[data-empty-block]'));
    expect(container.textContent).toContain('at the end of section');
    click(button('Add button'));
    expect(inside()).toEqual([
        ['s', ['core/button']],
        ['t', []],
    ]);

    click(button('Undo'));
    click(on('s', '[data-empty-block]'));
    const tile = button('Add button');
    press(tile, 'pointerdown', { x: 60, y: 110 });
    press(document.body, 'pointermove', { x: 67, y: 112 });
    expect(tile.hasAttribute('data-held')).toBe(true);
    // A slow one too.
    await act(() => new Promise((resolve) => setTimeout(resolve, 350)));
    press(document.body, 'pointerup', { x: 67, y: 112 });
    await settle();
    box.mockRestore();
    expect(inside()).toEqual([
        ['s', ['core/button']],
        ['t', []],
    ]);
});

test('a finger that goes sideways picks a tile up, and one that goes down scrolls', async () => {
    // jsdom has no layout, and what has no size is not picked up.
    const box = vi
        .spyOn(Element.prototype, 'getBoundingClientRect')
        .mockReturnValue(new DOMRect(20, 100, 130, 76));
    open(two());
    const tile = button('Add button')!;
    press(tile, 'pointerdown', { x: 60, y: 130 }, 'touch');
    press(document.body, 'pointermove', { x: 62, y: 160 }, 'touch');
    expect(tile.hasAttribute('data-held')).toBe(false);
    press(document.body, 'pointercancel', { x: 62, y: 160 }, 'touch');

    press(tile, 'pointerdown', { x: 60, y: 130 }, 'touch');
    press(document.body, 'pointermove', { x: 90, y: 135 }, 'touch');
    expect(tile.hasAttribute('data-held')).toBe(true);
    press(document.body, 'pointercancel', { x: 90, y: 135 }, 'touch');
    await settle();
    box.mockRestore();
    expect(tile.hasAttribute('data-held')).toBe(false);
});

test('Escape takes a tile back, and nothing is added', async () => {
    // jsdom has no layout, and what has no size is not picked up.
    const box = vi
        .spyOn(Element.prototype, 'getBoundingClientRect')
        .mockReturnValue(new DOMRect(20, 100, 130, 76));
    open(two());
    const tile = button('Add button')!;
    press(tile, 'pointerdown', { x: 60, y: 130 });
    press(document.body, 'pointermove', { x: 300, y: 300 });
    expect(tile.hasAttribute('data-held')).toBe(true);
    key('Escape');
    await settle();
    box.mockRestore();
    expect(tile.hasAttribute('data-held')).toBe(false);
    expect(button('Undo')?.getAttribute('aria-disabled')).toBe('true');

    // The button goes up late, over the tile: that is the end of the drag, not a click.
    await new Promise((done) => setTimeout(done, 120));
    press(tile, 'pointerup', { x: 60, y: 130 });
    click(tile);
    expect(button('Undo')?.getAttribute('aria-disabled')).toBe('true');
    // The next click is a real one.
    await new Promise((done) => setTimeout(done, 80));
    click(tile);
    expect(button('Undo')?.getAttribute('aria-disabled')).not.toBe('true');
});

test('the end of the page adds a section', () => {
    open([]);
    click(button('Add a section: 1 column'));
    expect(stored().map(({ type }) => type)).toEqual(['core/section']);
});

test('a page from before the sections is saved before it is published', () => {
    open([block('a', 'text', { text: 'one' })]);
    drawn.sent = [];
    click(button('Publish'));
    expect(drawn.sent).toMatchObject([
        { blocks: [{ type: 'core/section', children: [{ id: 'a' }] }] },
    ]);
});

test('the library adds somewhere else when the chosen block is gone', () => {
    open(two());
    click(button('Add'));
    click(button('Add box'));
    click(button('Add a block inside'));
    click(button('Undo'));
    click(button('Add list'));
    expect(stored().flatMap(({ children }) => children)).toHaveLength(4);

    // A section never goes inside another block.
    click(on('a'));
    key('Escape');
    click(button('Add a block inside'));
    click(button('Add section'));
    expect(stored().map(({ type }) => type)).toEqual(
        Array(stored().length).fill('core/section'),
    );
});

test('the button of a message says what it takes back', async () => {
    open(two());
    click(on('a'));
    key('d', mod);
    click(on('b'));
    key('Delete');
    const { action } = toast.getToasts().at(-1) as unknown as {
        action: { onClick: () => void };
    };
    act(() => action.onClick());
    expect(container.textContent).toContain('Undone: Delete text');
    expect(texts(stored())).toEqual([['one', 'one', 'two'], ['three']]);
});

test('the header is saved with its name and its revision, and gets no section around its blocks', () => {
    openPart('header', [block('a', 'text', { text: 'one' })]);
    expect(button('Page')).toBeUndefined();
    expect(button('Publish')).toBeUndefined();
    expect(button('Unpublish')).toBeUndefined();

    click(button('Add list'));
    click(button('Save and publish'));
    expect(drawn.sent).toEqual([
        {
            header: [
                block('a', 'text', { text: 'one' }),
                expect.objectContaining({ type: 'core/list' }),
            ],
            revision: 7,
        },
    ]);
});

test('a block of the footer moves out of its section, which stays, and says where it is', () => {
    openPart('footer', [
        block('s', 'section', {}, [block('a', 'text', { text: 'one' })]),
    ]);
    click(
        container.querySelector('main + footer [data-block="a"] [data-text]')!,
    );
    key('ArrowLeft', alt);
    expect(container.textContent).toContain(
        'Moved: text, 2 of 2 in the footer',
    );
    click(button('Save and publish'));
    expect(drawn.sent).toEqual([
        {
            footer: [
                block('s', 'section'),
                block('a', 'text', { text: 'one' }),
            ],
            revision: 7,
        },
    ]);
});

test('the header has no band under it, and what is added goes into its section', () => {
    openPart('header', [
        block('s', 'section', {}, [block('a', 'text', { text: 'one' })]),
    ]);
    const saved = () => {
        click(button('Save and publish'));

        return (drawn.sent.at(-1) as { header: BlockInstance[] }).header;
    };

    expect(container.querySelector('[data-page-end]')).toBeNull();
    click(button('Add list'));
    expect(saved()[0].children.map(({ type }) => type)).toEqual([
        'core/text',
        'core/list',
    ]);

    // Between the sections it gets its own, as on a page.
    click(button('Add a section after section'));
    click(button('Or choose from all blocks'));
    click(button('Add list'));
    expect(
        saved().map(({ type, children }) => [type, children.length]),
    ).toEqual([
        ['core/section', 2],
        ['core/section', 1],
    ]);
});

test('Checks follows the path of the page while it is typed', async () => {
    const checked = () =>
        act(() => new Promise((resolve) => setTimeout(resolve, 450)));
    const type = (value: string) =>
        act(() => {
            const field = document.querySelector<HTMLInputElement>('#path')!;
            Object.getOwnPropertyDescriptor(
                HTMLInputElement.prototype,
                'value',
            )!.set!.call(field, value);
            field.dispatchEvent(new Event('input', { bubbles: true }));
        });
    drawn.found = { violations: [], warnings: [], fields: {} };
    open(two());
    click(button('Page'));

    drawn.found.fields = { path: 'Not a path.' };
    type('a b');
    await checked();
    expect(drawn.asked).toMatchObject({
        id: 1,
        fields: { title: 'A page', path: 'a b' },
    });
    expect(document.querySelector('#path-error')?.textContent).toBe(
        'Not a path.',
    );
    // A page that cannot be saved cannot be published.
    click(button('Publish'));
    expect(drawn.sent).toEqual([]);
    expect(document.body.textContent).toContain('To fix before saving');
    key('Escape');

    drawn.found = { violations: [], warnings: [], fields: {} };
    type('/b');
    await checked();
    expect(document.querySelector('#path-error')).toBeNull();
});

test('after a change the outline is on what is under the pointer now', () => {
    open([
        block('s', 'section', {}, [
            block('a', 'text', { text: 'one' }),
            block('l', 'list', { items: ['two'] }),
        ]),
    ]);
    const boxes = vi
        .spyOn(Element.prototype, 'getBoundingClientRect')
        .mockReturnValue(new DOMRect(0, 0, 100, 50));
    const outlined = () =>
        container.querySelector('[data-part=hover] [data-part=tag]')
            ?.textContent;
    act(
        () =>
            void window.dispatchEvent(
                new PointerEvent('pointermove', {
                    pointerType: 'mouse',
                    clientX: 5,
                    clientY: 5,
                }),
            ),
    );
    press(on('a'), 'pointerover', { x: 5, y: 5 });
    expect(outlined()).toBe('text');

    // The text moves away, and the list comes to where the mouse is.
    Element.prototype.animate = () => ({ cancel: () => {} }) as Animation;
    document.elementsFromPoint = () => [on('l')];
    click(on('a'));
    key('ArrowDown', alt);
    expect(outlined()).toBe('list');
    settleMotion();
    Reflect.deleteProperty(Element.prototype, 'animate');
    Reflect.deleteProperty(document, 'elementsFromPoint');
    boxes.mockRestore();
});

test('before the header is saved the builder says that visitors see it at once', () => {
    openPart('header', []);
    const save = button('Save and publish');
    expect(
        document.getElementById(save.getAttribute('aria-describedby')!)!
            .textContent,
    ).toBe('Visitors see it at once, on every page.');

    click(button('Live'));
    expect(document.body.textContent).toContain(
        'visitors see what you save at once',
    );
});

test('a header with something to fix is not saved, and Checks says what', async () => {
    drawn.found = {
        violations: [{ path: '/0/props/text', message: 'Too long.' }],
        warnings: [],
    };
    openPart('header', [block('a', 'text', { text: 'one' })]);
    await act(() => new Promise((resolve) => setTimeout(resolve, 450)));
    expect(drawn.asked).toEqual({
        blocks: [block('a', 'text', { text: 'one' })],
        part: 'header',
    });

    click(button('Save and publish'));
    await settle();
    expect(drawn.sent).toEqual([]);
    expect(document.body.textContent).toContain('To fix before saving');
    expect(document.body.textContent).toContain('Too long.');

    // The keys follow the same rule.
    key('Escape');
    key('s', mod);
    expect(drawn.sent).toEqual([]);

    // In the preview too, which ends: its bar has no Checks.
    key('Escape');
    click(button('Preview'));
    expect(document.body.textContent).not.toContain('To fix before saving');
    key('s', mod);
    await settle();
    expect(container.querySelector('[data-builder] > .hidden')).toBeNull();
    expect(document.body.textContent).toContain('To fix before saving');
    expect(drawn.sent).toEqual([]);

    // What was found is about the blocks before the change: the server decides.
    click(button('Add list'));
    key('s', mod);
    expect(drawn.sent).toHaveLength(1);
});

test('what is left to fix is said for people, at its field, until the field changes', async () => {
    drawn.found = {
        violations: [
            {
                path: '/0/children/0/props',
                message: 'The required properties (text) are missing',
            },
            {
                path: '/0/children/1/props/items/1',
                message: 'The string must not be empty',
            },
        ],
        warnings: [],
        fields: {},
    };
    open([
        block('s', 'section', {}, [
            block('a', 'text'),
            block('b', 'list', { items: ['one', ''] }),
        ]),
    ]);
    await act(() => new Promise((resolve) => setTimeout(resolve, 450)));
    expect(button('Checks').textContent).toContain('2 to look at');
    click(button('Checks'));
    await settle();
    expect(document.body.textContent).toContain('text, TextWrite the text.');
    expect(document.body.textContent).toContain(
        'list, Item 2Write item 2 of the list.',
    );
    key('Escape');

    press(on('a'), 'pointerdown');
    click(on('a'));
    const [field] = container.querySelectorAll<HTMLTextAreaElement>(
        '[data-path="/props/text"] textarea',
    );
    expect(field.getAttribute('aria-invalid')).toBe('true');
    Object.getOwnPropertyDescriptor(
        HTMLTextAreaElement.prototype,
        'value',
    )!.set!.call(field, 'Hello');
    act(() => {
        field.dispatchEvent(new Event('input', { bubbles: true }));
    });
    // At once, and not when the server has looked again.
    expect(field.getAttribute('aria-invalid')).toBeNull();
    expect(button('Checks').textContent).toContain('1 to look at');
});

test('a refused save finds nothing more to fix than Checks does, and Checks says each thing once', async () => {
    const message = 'The string must not be empty';
    drawn.found = {
        violations: [
            { path: '/0/children/0/props/text', message },
            // The words of another rule about the same field.
            {
                path: '/0/children/0/props/text',
                message: 'This field is required.',
            },
            { path: '/0/children/1/props/items/0', message },
        ],
        warnings: [],
        fields: {},
    };
    open([
        block('s', 'section', {}, [
            block('a', 'text', { text: '' }),
            block('l', 'list', { items: [''] }),
        ]),
    ]);
    await act(() => new Promise((resolve) => setTimeout(resolve, 450)));
    const count = () => button('Checks').textContent;
    expect(count()).toContain('2 to look at');

    // The server names what stops this save, and why it matters on a public page.
    drawn.refused = {
        'blocks/0/children/0/props/text': message,
        blocks: 'The page is public, so visitors would see this at once. Fix the violations.',
    };
    stored();
    expect(count()).toContain('2 to look at');
    click(button('Checks'));
    await settle();
    expect(document.querySelectorAll('[role=dialog] li')).toHaveLength(2);
});

test('a save that is refused for the path leaves what was found in the blocks', async () => {
    drawn.found = {
        violations: [],
        warnings: [{ path: '/0', message: 'This section is empty.' }],
        fields: {},
    };
    open([block('s', 'section')]);
    await act(() => new Promise((resolve) => setTimeout(resolve, 450)));
    drawn.refused = { path: 'Another page has this path.' };
    stored();
    expect(button('Checks').textContent).toContain('2 to look at');
});

test('why the server refused the footer is shown at the block', () => {
    drawn.refused = { 'footer/0/props/text': 'Too long.' };
    openPart('footer', [block('a', 'text', { text: 'one' })]);
    click(button('Save and publish'));
    expect(button('Checks').textContent).toContain('1 to look at');
    click(container.querySelector('main + footer [data-text]')!);
    expect(container.textContent).toContain('Too long.');
});

/** The window is used again, and the builder asks for the revision. */
const comeBack = () => act(() => void window.dispatchEvent(new Event('focus')));
const changedTo = (revision: number) => ({
    revision,
    change: {
        revision: revision - 1,
        summary: 'blocks changed',
        user: null,
        token: null,
        local: true,
        replaced_at: new Date().toISOString(),
    },
});
const notices = () =>
    [...container.querySelectorAll('[role=alert]')].map(
        ({ textContent }) => textContent,
    );

test('a change by somebody else is said when it happens, with what a reload would lose', () => {
    open(two(), false, {
        moduleParts: [{ name: 'articles/article', props: {} }],
    });
    comeBack();
    expect(notices()).toEqual([]);

    drawn.latest = changedTo(2);
    comeBack();
    expect(drawn.revisions).toEqual(
        Array(2).fill('/admin/pages/1/revision?revision=1'),
    );
    expect(notices()).toEqual([
        'This page was changed after you opened itLocal agent, just now: blocks changed.Reload to see the current version.Reload',
    ]);

    // The fields of a module are saved apart from the page, and a reload takes them too.
    click(button('Write in articles/article'));
    expect(notices()[0]).toContain('discards what you have not saved');
    expect(button('Reload')).toBeDefined();
});

test('the notice of a change waits for a save, and is not said twice', () => {
    drawn.latest = changedTo(2);
    open(two());
    comeBack();
    expect(notices()).toHaveLength(1);

    drawn.isBusy = true;
    open(two());
    expect(notices()).toEqual([]);

    drawn.isBusy = false;
    drawn.refused = { revision: 'This page was changed.' };
    open(two());
    stored();
    expect(notices()).toHaveLength(1);
    expect(notices()[0]).toContain('Not saved');
});

test('the header hears of a change of the site, a page that is gone says so, and a new page has nobody to ask', () => {
    drawn.latest = changedTo(8);
    openPart('header', two());
    comeBack();
    expect(drawn.revisions).toEqual(['/admin/site/revision?revision=7']);
    expect(notices()[0]).toContain('This site was changed');

    act(() => root.unmount());
    root = createRoot(container);
    drawn.latest = { revision: null, change: null };
    open(two());
    comeBack();
    expect(notices()[0]).toContain('This page was deleted');
    expect(notices()[0]).toContain('cannot be saved');
    expect(button('Reload')).toBeUndefined();

    act(() => root.unmount());
    root = createRoot(container);
    drawn.revisions = [];
    open([], false, { page: null });
    comeBack();
    expect(drawn.revisions).toEqual([]);
});

test('during a drag no notice comes or goes: the page stays where it was measured', async () => {
    // jsdom has no layout, and what has no size is not picked up.
    const box = vi
        .spyOn(Element.prototype, 'getBoundingClientRect')
        .mockReturnValue(new DOMRect(20, 100, 130, 76));
    open(two());
    const take = () => {
        const tile = button('Add button');
        press(tile, 'pointerdown', { x: 60, y: 130 });
        press(document.body, 'pointermove', { x: 300, y: 300 });
        expect(tile.hasAttribute('data-held')).toBe(true);
    };

    const letGo = () => {
        key('Escape');
        press(document.body, 'pointerup', { x: 300, y: 300 });

        return settle();
    };

    take();
    drawn.latest = changedTo(2);
    comeBack();
    expect(notices()).toEqual([]);
    await letGo();
    comeBack();
    expect(notices()).toHaveLength(1);

    take();
    expect(notices()).toHaveLength(1);
    await letGo();
    box.mockRestore();
});

test('an agent is asked for a page that is saved, and a new one says to save it first', async () => {
    open([], false, { page: null });
    click(button('Ask an agent'));
    const shown = () => document.querySelector('[role=dialog]')!;
    expect(shown().textContent).toContain('Save the page first');
    expect(shown().querySelector('textarea')).toBeNull();
    key('Escape');
    await settle();

    open(two());
    click(button('Ask an agent'));
    expect(shown().textContent).not.toContain('Save the page first');
    expect(shown().querySelector('textarea')).not.toBeNull();
});

test('the locked parts lead to their own builder', () => {
    const lead = () =>
        (
            toast.getToasts().at(-1) as unknown as {
                action: { label: string; onClick: () => void };
            }
        ).action;
    open(two(), true);
    click(container.querySelector('main + footer p')!);
    expect(lead().label).toBe('Edit the footer');
    act(() => lead().onClick());

    openPart('footer', []);
    click(container.querySelector('header:has(+ main) p')!);
    act(() => lead().onClick());
    expect(drawn.visited).toEqual(['/admin/site/footer', '/admin/site/header']);
});

const line = (text: string) => ({
    type: 'core/text',
    props: { text },
    children: [],
});
const dressed = (href: string | null) => ({
    frame: {
        ...frame,
        template: {
            before: [line('Above')],
            after: [line('Below')],
            title: 'Template of the articles',
            href,
        },
    },
});

test('the template of a page stands around its blocks, locked, and leads to its own builder', () => {
    const main = () => container.querySelector('main')!;
    open(two(), false, dressed('/admin/site/templates/articles/article'));
    expect(main().firstElementChild?.textContent).toBe('Above');
    expect(main().lastElementChild?.textContent).toBe('Below');

    click(main().querySelector('[data-around=before] p')!);
    const said = toast.getToasts().at(-1) as unknown as {
        title: string;
        action: { label: string; onClick: () => void };
    };
    expect(said.title).toBe(
        'The template is shared by every page that uses it',
    );
    expect(said.action.label).toBe('Edit the template');
    act(() => said.action.onClick());
    expect(drawn.visited).toEqual(['/admin/site/templates/articles/article']);
    // It is no part of what is saved.
    expect(stored().map(({ id }) => id)).toEqual(two().map(({ id }) => id));
});

test('who is no administrator reads who can change the template, and a blank page shows none', () => {
    open(two(), false, dressed(null));
    click(container.querySelector('[data-around=after] p')!);
    expect(toast.getToasts().at(-1)).toMatchObject({
        description: 'An administrator can change it.',
        action: undefined,
    });

    click(button('Page'));
    expect(container.querySelector('[data-around]')).not.toBeNull();
    act(() => root.unmount());
    root = createRoot(container);
    open(two(), false, {
        ...dressed(null),
        page: { ...pageOf(two()), layout: 'blank' },
    });
    expect(container.querySelector('[data-around]')).toBeNull();
});

test('a template is built around the place of the content, which stays at the top level, and is saved at its own address', async () => {
    const content = 'The content of each page goes here.';
    drawn.found = { violations: [], warnings: [] };
    openPart('template', [
        block('s', 'section', {}, [block('a', 'text', { text: 'one' })]),
        block('c', 'page-content'),
    ]);
    expect(container.textContent).toContain('Template of the articles');
    expect(container.querySelector('main')!.textContent).toContain(content);
    expect(container.querySelector('[data-page-end]')).not.toBeNull();
    expect(button('Page')).toBeUndefined();
    await act(() => new Promise((resolve) => setTimeout(resolve, 450)));
    expect(drawn.asked).toMatchObject({ part: 'template' });
    expect(drawn.asked).not.toHaveProperty('fields');

    // Between the sections, and never in one.
    click(on('c'));
    key('ArrowRight', alt);
    expect(container.textContent).toContain('It cannot go there');
    key('ArrowUp', alt);

    // After it a block gets a section, as on a page.
    click(button('Add'));
    click(button('Add list'));
    click(button('Save and publish'));
    expect(drawn.saved.at(-1)).toBe('/admin/site/templates/articles/article');
    const { template, revision } = drawn.sent.at(-1) as {
        template: BlockInstance[];
        revision: number;
    };
    expect(revision).toBe(7);
    expect(template.map(({ type }) => type)).toEqual([
        'core/page-content',
        'core/section',
        'core/section',
    ]);
});

test('only a template offers the place of the content', () => {
    open(two());
    expect(button('Add page-content')).toBeUndefined();
    openPart('footer', two());
    expect(button('Add page-content')).toBeUndefined();
    act(() => root.unmount());
    root = createRoot(container);
    openPart('template', []);
    expect(button('Add page-content')).toBeDefined();
});

test('axe finds nothing to mend', async () => {
    const violations = async () =>
        (
            await axe.run(document.body, {
                rules: {
                    // jsdom has no layout.
                    'color-contrast': { enabled: false },
                    // The page on the canvas has its own landmarks, so what is around it cannot be one.
                    region: { enabled: false },
                },
            })
        ).violations.map(({ id, nodes }) => [id, nodes[0].html]);
    openPart('header', two());
    click(button('Navigator'));
    expect(await violations()).toEqual([]);
    act(() => root.unmount());
    root = createRoot(container);

    open(two());
    expect(await violations()).toEqual([]);

    click(button('Navigator'));
    click(on('a'));
    expect(await violations()).toEqual([]);

    key('ContextMenu');
    await settle();
    expect(await violations()).toEqual([]);
    key('Escape');
    await settle();

    click(button('Preview'));
    expect(await violations()).toEqual([]);
});

test('the keys that save the page save what is open over it instead, and never press another button', () => {
    open([block('s', 'section')]);
    drawn.sent = [];
    const saved = vi.fn((event: Event) => event.preventDefault());
    const dialog = document.body.appendChild(document.createElement('div'));
    dialog.addEventListener('submit', saved);
    dialog.innerHTML =
        '<div role="dialog"><form id="part" data-save><input></form><button form="part">Save</button></div>' +
        '<div role="dialog"><form><input><button>Restore</button></form></div>';
    const [field, other] = dialog.querySelectorAll('input');

    field.focus();
    key('s', mod);
    expect(saved).toHaveBeenCalledTimes(1);
    other.focus();
    key('s', mod);
    expect(saved).toHaveBeenCalledTimes(1);
    expect(drawn.sent).toEqual([]);

    other.blur();
    dialog.remove();
    key('s', mod);
    expect(drawn.sent).toHaveLength(1);
});

test('a page that is always light or dark is shown so, and the button of the bar cannot change it', () => {
    const page = {
        id: 1,
        title: 'A page',
        path: '/a',
        description: null,
        seo_title: null,
        share_image: null,
        noindex: false,
        layout: 'blank' as const,
        published: false,
        revision: 1,
        blocks: [],
    };
    const dark = 'Show the site in its dark colours';
    const light = 'Show the site in its light colours';

    open([], false, { page: { ...page, appearance: 'dark' } });
    expect(button(light).ariaDisabled).toBe('true');
    click(button(light));
    expect(button(light)).toBeDefined();
    act(() => root.unmount());

    root = createRoot(container);
    open([], false, { page: { ...page, appearance: 'auto' } });
    click(button(dark));
    expect(button(light).ariaDisabled).toBeNull();
});

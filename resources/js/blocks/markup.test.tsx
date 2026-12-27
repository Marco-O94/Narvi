// @vitest-environment jsdom
import { act } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { hydrateRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { renderToString } from 'react-dom/server';
import { afterEach, expect, test, vi } from 'vite-plus/test';
import '@/blocks/components';
import { Blocks, Frame } from '@/blocks/frame';
import { holdsMain } from '@/blocks/markup';
import type { Drawing } from '@/blocks/markup';
import type { BlockNode } from '@/blocks/render';
import lists from '../../../schemas/markup.json';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ url: '/', props: { errors: {} }, flash: {} }),
}));
vi.stubGlobal('matchMedia', () => ({
    matches: false,
    addEventListener: () => {},
    removeEventListener: () => {},
}));

type Node = Drawing['nodes'][number];

const element = (
    tag: string,
    attributes: Record<string, string | { prop: string }> = {},
    ...children: Node[]
): Node => ({ tag, attributes, children });

const block = (
    nodes: Node[],
    props: Record<string, unknown> = {},
    children: BlockNode[] = [],
    style = '',
): BlockNode => ({
    type: 'site/drawing',
    props,
    children,
    drawing: { nodes, style },
});

const photo = '/storage/media/a.jpg';
const images = {
    [photo]: {
        width: 4000,
        height: 1000,
        variants: [480, 960, 1600].map((width) => ({
            src: `/storage/media/a-${width}.webp`,
            width,
        })),
    },
};

let clean = () => {};
afterEach(() => clean());

/** The blocks as the server writes them and the browser takes them over, without a word in the console. */
function show(...blocks: BlockNode[]) {
    return showWith({ images }, ...blocks);
}

function showWith(
    around: Pick<ComponentProps<typeof Frame>, 'images' | 'lead'>,
    ...blocks: BlockNode[]
) {
    const page: ReactNode = (
        <Frame header={[]} footer={[]} {...around} hasMain={holdsMain(blocks)}>
            <Blocks blocks={blocks} />
        </Frame>
    );
    const container = document.createElement('div');
    const said = vi.spyOn(console, 'error');
    container.innerHTML = renderToString(page);
    document.body.append(container);
    let root: Root;
    act(() => {
        root = hydrateRoot(container, page);
    });
    clean = () => {
        act(() => root.unmount());
        container.remove();
        said.mockRestore();
    };

    expect(said).not.toHaveBeenCalled();

    return container;
}

test('nothing on the lists runs code, asks something or leaves its place', () => {
    const names = Object.values(lists.attributes).flatMap(Object.keys);

    expect([...lists.html, ...lists.svg]).not.toEqual(
        expect.arrayContaining([
            expect.stringMatching(
                /^(script|style|iframe|object|embed|form|input|select|textarea|link|meta|base|template|foreignObject|set|animate.*)$/i,
            ),
        ]),
    );
    // A shape and an image that a drawing repeats, and what a press does: none is an address that is written.
    expect(lists.attributes.use.href).toBe('local');
    expect(lists.attributes.image.href).toBe('image');
    expect(lists.attributes.button).toEqual({ action: 'action' });
    expect(names.join(' ')).not.toMatch(
        /\bon|style|srcset|target|download|ping|xlink|data-|dangerous/i,
    );
});

test('a drawing becomes elements, with its props in their places', () => {
    const container = show(
        block(
            [
                element(
                    'a',
                    { href: { prop: 'to' }, class: 'more big' },
                    { prop: 'label' },
                    ' ',
                    { prop: 'count' },
                ),
                element(
                    'svg',
                    { viewBox: '0 0 9 9', 'aria-label': { prop: 'label' } },
                    element('title', {}, { prop: 'label' }, ': ', {
                        prop: 'count',
                    }),
                    element('circle', {
                        r: { prop: 'count' },
                        'stroke-width': '2',
                    }),
                ),
                element('img', { src: { prop: 'photo' }, alt: '' }),
                element('img', { src: { prop: 'none' }, alt: '' }),
                element('img', { src: { prop: 'other' }, alt: '' }),
            ],
            {
                to: '/more',
                label: '<b>Go</b>',
                count: 3,
                photo: '/a.png',
                other: '//example.net/a.png',
            },
        ),
    );

    expect(container.querySelector('a')!.outerHTML).toBe(
        '<a href="/more" class="_more _big">&lt;b&gt;Go&lt;/b&gt;<!-- --> <!-- -->3</a>',
    );
    expect(container.querySelector('svg')!.outerHTML).toBe(
        '<svg viewBox="0 0 9 9" aria-label="&lt;b&gt;Go&lt;/b&gt;"><title>&lt;b&gt;Go&lt;/b&gt;: 3</title><circle r="3" stroke-width="2"></circle></svg>',
    );
    // Without an address, or with one that no link would take, there is no image, and not a broken one.
    expect(container.querySelectorAll('img')).toHaveLength(1);
});

test('a prop that the page leaves out has its default, and any other nothing', () => {
    const container = show(
        block([
            element('p', { class: { prop: 'tone' } }, { prop: 'missing' }, {
                prop: 'text',
                default: 'Hello',
            } as Node),
        ]),
    );

    expect(container.querySelector('p')!.outerHTML).toBe('<p>Hello</p>');
});

test.each([
    ['an element', element('script')],
    ['an element of another kind', element('path')],
    ['HTML in a drawing', element('svg', {}, element('div'))],
])('%s that is not on the lists leaves the block out', (_, node) => {
    const said = vi.spyOn(console, 'error').mockImplementation(() => {});

    expect(() => renderToString(<Blocks blocks={[block([node])]} />)).toThrow(
        'A markup block cannot have',
    );
    said.mockRestore();
});

test('an attribute or an address that is not on the lists is left out', () => {
    const container = show(
        block(
            [
                element('p', {
                    onclick: 'alert(1)',
                    style: 'color: red',
                    role: 'button',
                    constructor: 'x',
                }),
                element('a', { href: { prop: 'to' } }),
                element('a', { href: 'https://example.com' }),
            ],
            { to: 'javascript:alert(1)' },
        ),
    );

    expect(container.querySelector('p')!.outerHTML).toBe('<p></p>');
    const [first, second] = container.querySelectorAll('a');
    expect(first.outerHTML).toBe('<a></a>');
    // Only ever a part of the block.
    expect(second.getAttribute('href')).toMatch(/^#.+-https:/);
});

test('each use of a block has ids of its own, and all that names one follows', () => {
    const drawing = block(
        [
            element(
                'svg',
                { 'aria-labelledby': 'name more' },
                element('title', { id: 'name' }, '1'),
                element('desc', { id: 'more' }, '2'),
                element('linearGradient', { id: 'fade' }),
                element('linearGradient', { id: 'next', href: '#fade' }),
                element('path', { fill: 'url(#{{fade}})' }),
            ),
            element('a', { href: '#name' }, '3'),
        ],
        {},
        [],
        '@scope (#{{}}) to ([data-markup-slot]){path{stroke:url(#{{fade}});}}',
    );
    const container = show(drawing, drawing);
    const ids = [...container.querySelectorAll('[id]')].map(({ id }) => id);

    expect(new Set(ids).size).toBe(ids.length);

    for (const host of container.querySelectorAll('[data-markup]')) {
        const [scope] = host.querySelectorAll('[id]');
        const at = (name: string) => `${scope.id}-${name}`;
        const get = (selector: string, name: string) =>
            host.querySelector(selector)!.getAttribute(name);

        expect(get('title', 'id')).toBe(at('name'));
        expect(get('svg', 'aria-labelledby')).toBe(
            `${at('name')} ${at('more')}`,
        );
        expect(get('path', 'fill')).toBe(`url(#${at('fade')})`);
        expect(get('linearGradient[href]', 'href')).toBe(`#${at('fade')}`);
        expect(get('a', 'href')).toBe(`#${at('name')}`);
        expect(host.querySelector('style')!.textContent).toBe(
            `@scope (#${scope.id}) to ([data-markup-slot]){path{stroke:url(#${at('fade')});}}`,
        );
    }
});

test('the blocks of the page are in the slot, where the style of the block ends', () => {
    const container = show(
        block([element('div', { class: 'around' }, { slot: true })], {}, [
            { type: 'core/text', props: { text: 'Inside' }, children: [] },
            block([element('p', {}, '2')]),
        ]),
    );

    const slot = container.querySelector('._around > [data-markup-slot]')!;
    expect(slot.children).toHaveLength(2);
    expect(slot.firstElementChild!.textContent).toBe('Inside');
    expect(slot.querySelector(':scope > [data-markup] p')!.textContent).toBe(
        '2',
    );
});

test('it stands still where no block moves by itself', () => {
    const node = block([element('p')]);

    expect(
        show(node).querySelector('[data-markup]')!.getAttribute('data-markup'),
    ).toBe('');
    // Without the state of a page, as an example of the panel.
    expect(renderToString(<Blocks blocks={[node]} />)).toContain(
        'data-markup="still"',
    );
});

test('a button of the block acts on another one of the page', () => {
    const container = show(
        block(
            [
                element(
                    'button',
                    {
                        class: 'card',
                        id: 'press',
                        action: { prop: 'open' },
                        'aria-label': { prop: 'name' },
                    },
                    element('strong', {}, { prop: 'name' }),
                ),
            ],
            { open: { do: 'open', target: 'kyoto' }, name: 'Kyoto' },
        ),
        {
            id: 'kyoto',
            type: 'core/dialog',
            props: { title: 'Three days' },
            children: [],
        },
    );
    const button = container.querySelector('button')!;

    expect(button.type).toBe('button');
    expect(button.className).toContain('_card');
    expect(button.id).toMatch(/-press$/);
    expect(button.getAttribute('aria-label')).toBe('Kyoto');
    expect(button.getAttribute('aria-expanded')).toBe('false');
    expect(button.hasAttribute('action')).toBe(false);

    act(() => button.click());
    expect(document.querySelector('[role=dialog]')!.textContent).toContain(
        'Three days',
    );
    expect(button.getAttribute('aria-expanded')).toBe('true');
});

test('each block goes in the place that it names, and any other in the usual one', () => {
    const child = (text: string, slot?: string): BlockNode => ({
        type: 'core/text',
        props: { text },
        children: [],
        ...(slot && { slot }),
    });
    const texts = (slots: string[]) => {
        const node = block(
            [
                element('header', {}, { slot: slots[0] || true }),
                element('div', {}, { slot: slots[1] || true }),
            ],
            {},
            [child('A'), child('B', 'menu'), child('C', 'gone'), child('D')],
        );
        node.drawing!.slots = slots;
        const container = show(node);
        const found = ['header', 'div'].map(
            (tag) =>
                container.querySelector(
                    `[data-markup] ${tag} > [data-markup-slot]`,
                )!.textContent,
        );
        clean();
        clean = () => {};

        return found;
    };

    expect(texts(['menu', ''])).toEqual(['B', 'ACD']);
    expect(texts(['', 'menu'])).toEqual(['ACD', 'B']);
    expect(texts(['menu', 'side'])).toEqual(['ABCD', '']);
});

test('a style shows an image of the library, and no other', () => {
    const styleOf = (value?: string, width = 4000) => {
        const node = block(
            [element('p')],
            value === undefined ? {} : { paper: value },
            [],
            'p{background:url({{$paper}}) repeat, linear-gradient(red, red);}',
        );
        node.drawing!.images = [{ prop: 'paper' }];
        images[photo].width = width;
        const text = show(node).querySelector('style')!.textContent;
        clean();
        clean = () => {};
        images[photo].width = 4000;

        return text.replace(/ repeat.*/, '');
    };

    // The largest copy, in the size of the original.
    expect(styleOf(photo)).toBe(
        'p{background:image-set(url("/storage/media/a-1600.webp") 0.4000x)',
    );
    // Also at its own width, where the server says which of the two files it is.
    expect(styleOf(photo, 1600)).toBe(
        'p{background:url("/storage/media/a-1600.webp")',
    );
    expect(styleOf('/storage/media/b.png')).toBe(
        'p{background:url("/storage/media/b.png")',
    );

    for (const refused of [
        undefined,
        'https://example.com/a.png',
        '/logout',
        '/storage/media/../a',
        '/storage/media/a.png") red;} * {top:0',
    ]) {
        expect(styleOf(refused)).toBe('p{background:none');
    }
});

test('an image of a drawing is one of the library', () => {
    const draw = (address: string) =>
        block(
            [
                element(
                    'svg',
                    { 'aria-hidden': 'true' },
                    element('image', { href: { prop: 'photo' }, width: '9' }),
                ),
            ],
            { photo: address },
        );
    const container = show(draw(photo), draw('https://example.com/a.png'));
    const [image, ...others] = container.querySelectorAll('image');

    expect(image.outerHTML).toBe(
        '<image width="9" href="/storage/media/a-1600.webp"></image>',
    );
    expect(others).toHaveLength(0);
});

/** A browser that says these sizes of every element once the functions that it gives are called. */
function measureAs(box: { width: number; height: number }) {
    const tell: (() => void)[] = [];
    vi.stubGlobal(
        'ResizeObserver',
        class {
            constructor(listener: (entries: unknown[]) => void) {
                this.listener = listener;
            }

            listener;

            observe(target: Element) {
                tell.push(() => this.listener([{ target, contentRect: box }]));
            }

            disconnect() {}
        },
    );

    return tell;
}

test('an image that is cropped at its sides gets a copy as wide as it is drawn', () => {
    const box = { width: 300, height: 600 };
    const tell = measureAs(box);
    const container = show(
        block(
            [
                element('img', {
                    src: { prop: 'photo' },
                    alt: '',
                    id: 'tree',
                    class: 'photo',
                }),
            ],
            { photo },
            [],
            'img{object-fit:cover;}',
        ),
    );
    const image = container.querySelector('img')!;
    expect(image.id).toMatch(/-tree$/);
    expect(image.sizes).toBe('auto, 100vw');

    image.style.objectFit = 'contain';
    act(() => tell.forEach((one) => one()));
    expect(image.sizes).toBe('auto, 100vw');

    // As "cover", but stretched and not cropped.
    image.style.objectFit = 'fill';
    act(() => tell.forEach((one) => one()));
    expect(image.sizes).toBe('2400px');

    // The larger copy is there already.
    box.height = 200;
    act(() => tell.forEach((one) => one()));
    expect(image.sizes).toBe('2400px');
    vi.stubGlobal('ResizeObserver', undefined);
});

test('the first image keeps the copy that the server preloaded when it is large enough', () => {
    const tell = measureAs({ width: 300, height: 400 });
    const sizes = 'max(100vw, calc(4 * (100svh)))';
    const container = showWith(
        { images: { [photo]: { ...images[photo], sizes } }, lead: photo },
        block([element('img', { src: { prop: 'photo' }, alt: '' })], { photo }),
    );
    const image = container.querySelector('img')!;
    const chosen = vi.spyOn(image, 'currentSrc', 'get');
    image.style.objectFit = 'cover';
    expect(image.sizes).toBe(sizes);

    chosen.mockReturnValue('https://example.com/storage/media/a-1600.webp');
    act(() => tell.forEach((one) => one()));
    expect(image.sizes).toBe(sizes);

    // The frame is taller than the style said.
    chosen.mockReturnValue('https://example.com/storage/media/a-960.webp');
    act(() => tell.forEach((one) => one()));
    expect(image.sizes).toBe('max(100vw, 1600px)');
    vi.stubGlobal('ResizeObserver', undefined);
});

test('a place has the name that the page gives it, and what unfolds can start open', () => {
    const container = show(
        block(
            [
                element('section', { id: { prop: 'place' }, lang: 'ja' }),
                element('aside', { id: { prop: 'wrong' } }),
                element('details', { open: '' }, element('summary', {}, '1')),
                element('details', {}, element('summary', {}, '2')),
                element('time', { datetime: '2026' }, '3'),
            ],
            { place: 'prices', wrong: 'a b' },
        ),
    );

    expect(container.querySelector('section')!.outerHTML).toBe(
        '<section id="prices" lang="ja"></section>',
    );
    expect(container.querySelector('aside')!.outerHTML).toBe('<aside></aside>');
    expect(
        [...container.querySelectorAll('details')].map(({ open }) => open),
    ).toEqual([true, false]);
    expect(container.querySelector('time')!.dateTime).toBe('2026');
});

test('a page has one <main>, also when a block brings it', () => {
    const main = (container: Element) =>
        [...container.querySelectorAll('main')].map(({ textContent }) =>
            textContent.trim(),
        );

    expect(main(show(block([element('p', {}, '1')])))).toEqual(['1']);
    clean();
    expect(
        main(
            show(
                block([element('div', {}, { slot: true })], {}, [
                    block([element('nav', {}, '1'), element('main', {}, '2')]),
                ]),
            ),
        ),
    ).toEqual(['2']);
});

test('only a block that mixes its colours with the page is no layer of its own', () => {
    const node = block([element('p')]);
    const blending = block([element('p')]);
    blending.drawing!.blends = true;

    expect(
        [...show(node, blending).querySelectorAll('[data-markup]')].map(
            (host) => host.hasAttribute('data-blends'),
        ),
    ).toEqual([false, true]);
});

test('an image of a page is one of this site', () => {
    const container = show(
        ...[
            '/images/a.svg',
            'https://example.com/a.png',
            '//example.com/a',
        ].map((src) =>
            block([element('img', { src: { prop: 'src' }, alt: '' })], {
                src,
            }),
        ),
    );

    expect(
        [...container.querySelectorAll('img')].map((image) =>
            image.getAttribute('src'),
        ),
    ).toEqual(['/images/a.svg']);
});

test('what unfolds around a <nav> is a menu, which goes away with a press on a link', () => {
    const container = show(
        block([
            element(
                'details',
                { class: 'menu' },
                element('summary', { 'aria-label': '1' }),
                element('nav', {}, element('a', { href: '#a' }, '2')),
            ),
        ]),
    );
    const menu = container.querySelector('details')!;
    expect(menu.className).toBe('_menu');

    menu.open = true;
    act(() => menu.querySelector('a')!.click());
    expect(menu.open).toBe(false);

    menu.open = true;
    act(
        () =>
            void document.body.dispatchEvent(
                new Event('pointerdown', { bubbles: true }),
            ),
    );
    expect(menu.open).toBe(false);
});

test('a link stops under a bar that stays at the top', () => {
    const height = vi
        .spyOn(Element.prototype, 'clientHeight', 'get')
        .mockReturnValue(5000);
    const box = vi
        .spyOn(Element.prototype, 'getBoundingClientRect')
        .mockReturnValue({ width: window.innerWidth, height: 80 } as DOMRect);
    const bar = block(
        [
            element(
                'div',
                {},
                element('header', { class: 'bar' }, '1'),
                element('p', {}, '2'),
            ),
        ],
        {},
        [],
        '._bar{position:sticky;top:10px;}',
    );
    show(bar);
    const { scrollPaddingTop } = document.documentElement.style;
    height.mockRestore();
    box.mockRestore();

    expect(scrollPaddingTop).toBe('90px');
    clean();
    expect(document.documentElement.style.scrollPaddingTop).toBe('');
});

test('around a design from edge to edge the section adds nothing, and a row shows its own buttons alone', () => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            disconnect() {}
        },
    );
    const container = show({
        type: 'core/section',
        props: { width: 'bleed', padding: 'lg' },
        children: [
            {
                type: 'core/carousel',
                props: { label: 'Works', arrows: 'none', phone: 'whole' },
                children: [block([element('p', {}, '1')])],
            },
        ],
    });
    const classes = [...container.querySelectorAll('section')]
        .flatMap((section) => [section, section.firstElementChild!])
        .slice(0, 2)
        .map(({ className }) => className)
        .join(' ');

    expect(classes).toContain('max-w-none');
    expect(classes).not.toMatch(/\b(px|py|gap)-|veil|band/);
    expect(
        [...container.querySelectorAll('button')].every((button) =>
            button.closest('.hidden'),
        ),
    ).toBe(true);
    expect(
        container.querySelector('[data-markup]')!.closest('.basis-full'),
    ).not.toBeNull();
    vi.stubGlobal('ResizeObserver', undefined);
});

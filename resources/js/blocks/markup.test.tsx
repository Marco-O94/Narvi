// @vitest-environment jsdom
import { act } from 'react';
import type { ReactNode } from 'react';
import { hydrateRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { renderToString } from 'react-dom/server';
import { afterEach, expect, test, vi } from 'vite-plus/test';
import '@/blocks/components';
import { Blocks, Frame } from '@/blocks/frame';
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

let clean = () => {};
afterEach(() => clean());

/** The blocks as the server writes them and the browser takes them over, without a word in the console. */
function show(...blocks: BlockNode[]) {
    const page: ReactNode = (
        <Frame header={[]} footer={[]} images={{}}>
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
                /^(script|style|iframe|object|embed|form|input|button|select|textarea|link|meta|base|template|foreignObject|use|image|set|animate.*)$/i,
            ),
        ]),
    );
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

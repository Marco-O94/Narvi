// @vitest-environment jsdom
import { act } from 'react';
import type { ReactElement, ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, expect, test, vi } from 'vite-plus/test';
import Catalogue from '@/pages/admin/blocks/index';
import BlockPage from '@/pages/admin/blocks/show';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

vi.mock('@inertiajs/react', async () => ({
    Head: () => null,
    Link: ({ children }: { children: ReactNode }) => <a href="#">{children}</a>,
    Form: () => null,
    useHttp: () => ({}),
    useRemember: (await import('react')).useState,
}));
vi.mock('@/hooks/use-mobile', () => ({ useIsMobile: () => false }));
// It measures itself, which jsdom cannot do.
vi.mock('@/components/blocks/block-stage', () => ({
    BlockStage: ({ tree }: { tree: { props: { text: string } }[] }) => (
        <p data-stage="">{tree[0].props.text}</p>
    ),
}));
vi.mock('@/routes/admin/blocks', () => ({
    index: () => '',
    show: () => '',
    download: { url: () => '' },
    downloadAll: { url: () => '' },
}));
vi.mock('@/actions/App/Http/Controllers/Admin/BlockController', () => ({
    default: { store: { form: () => ({}) }, destroy: { form: () => ({}) } },
}));

const example = (name: string) => ({
    name,
    tree: { type: 'core/heading', props: { text: name }, children: [] },
});

let root: Root;

function render(element: ReactElement) {
    const container = document.body.appendChild(document.createElement('div'));
    root = createRoot(container);
    act(() => root.render(element));

    return container;
}

afterEach(() => {
    act(() => root.unmount());
    document.body.replaceChildren();
});

test('the catalogue finds a block by its type, and gives all of them back', () => {
    const block = (type: string, title: string) => ({
        type,
        title,
        source: 'shipped' as const,
        description: 'What it is. How to use it.',
        fixtures: [example('default')],
    });
    const container = render(
        <Catalogue
            canManage={false}
            blocks={[block('core/text', 'Text'), block('site/x', 'Banner')]}
        />,
    );
    const status = () => container.querySelector('[role=status]')?.textContent;
    const search = (text: string) =>
        act(() => {
            const field = container.querySelector('input')!;
            Object.getOwnPropertyDescriptor(
                HTMLInputElement.prototype,
                'value',
            )!.set!.call(field, text);
            field.dispatchEvent(new Event('input', { bubbles: true }));
        });

    expect(status()).toBe('2 blocks');

    search(' SITE/ ');
    expect(status()).toBe('1 block');
    expect(container.querySelector('h2')?.textContent).toBe(
        'Modules and this site',
    );

    search('nothing');
    const clear = [...container.querySelectorAll('button')].find(
        ({ textContent }) => textContent === 'Clear filters',
    )!;
    act(() => clear.click());
    expect(status()).toBe('2 blocks');
    expect(document.activeElement).toBe(container.querySelector('input'));
});

test('the page of a block opens on a usual example, and says its settings and uses in words', () => {
    const container = render(
        <BlockPage
            canManage={false}
            usages={['page /about', 'header', 'core/hero/block.json']}
            block={{
                type: 'core/heading',
                kind: 'primitive',
                source: 'shipped',
                title: 'Heading',
                description: 'A title.',
                children: ['*'],
                data: null,
                fixtures: [example('minimal'), example('page-title')],
                props: {
                    type: 'object',
                    required: ['text'],
                    properties: {
                        text: { type: 'string', description: 'The words.' },
                        wide: { type: 'boolean', default: false },
                        level: { type: 'integer', enum: [1, 2], default: 2 },
                    },
                },
            }}
        />,
    );
    const rows = [...container.querySelectorAll('tbody tr')].map((row) =>
        [...row.children].map(({ textContent }) => textContent),
    );

    expect(container.querySelector('[data-stage]')?.textContent).toBe(
        'page-title',
    );
    expect(rows).toEqual([
        ['textrequired', 'The words.', 'Text', 'Default: None'],
        ['wide', '', 'Yes or no', 'Default: No'],
        ['level', '', '12', 'Default: 2'],
    ]);
    expect(
        [...container.querySelectorAll('dd li')].map(
            ({ textContent }) => textContent,
        ),
    ).toEqual(['Page /about', 'The header of the site', 'Block core/hero']);
});

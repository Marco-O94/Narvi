// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { Builder } from '@/components/builder/builder';
import { TooltipProvider } from '@/components/ui/tooltip';
import button from '../../../../blocks/core/button/block.json';
import carousel from '../../../../blocks/core/carousel/block.json';
import dialog from '../../../../blocks/core/dialog/block.json';
import section from '../../../../blocks/core/section/block.json';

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

vi.mock('@inertiajs/react', () => ({
    Form: () => null,
    Link: () => null,
    router: { on: () => () => {}, visit: () => {} },
    usePage: () => ({ url: '/admin/pages/1/edit', props: {}, flash: {} }),
    useHttp: () => ({
        submit: () => Promise.resolve(),
        transform: () => {},
        cancel: () => {},
    }),
    useForm: () => ({ errors: {}, clearErrors: () => {}, transform: () => {} }),
}));

const block = (
    id: string,
    type: string,
    props = {},
    children: BlockInstance[] = [],
): BlockInstance => ({
    id,
    type: `core/${type}`,
    version: 1,
    props,
    children,
});

test('in the builder a press selects and writes, and in its preview it acts', () => {
    const container = document.body.appendChild(document.createElement('div'));
    act(() =>
        createRoot(container).render(
            <TooltipProvider>
                <Builder
                    page={{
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
                        blocks: [
                            block('s', 'section', {}, [
                                // Its own buttons work once it is selected. That of a slide does not.
                                block('c', 'carousel', { label: 'Works' }, [
                                    block('b', 'button', {
                                        label: 'More',
                                        action: { do: 'open', target: 'w' },
                                    }),
                                ]),
                                block('w', 'dialog', { title: 'Terms' }),
                            ]),
                        ],
                    }}
                    history={null}
                    catalogue={
                        [
                            button,
                            carousel,
                            dialog,
                            section,
                        ] as unknown as BlockType[]
                    }
                    frame={{ header: [], footer: [] }}
                    canEditSite={false}
                />
            </TooltipProvider>,
        ),
    );
    const press = (element: Element) =>
        act(() => {
            element.dispatchEvent(
                new MouseEvent('pointerdown', { bubbles: true }),
            );
            element.dispatchEvent(
                new MouseEvent('click', {
                    bubbles: true,
                    cancelable: true,
                    detail: 1,
                }),
            );
        });
    const more = () => container.querySelector('main [data-action]')!;
    const opened = () => document.querySelector('[role=dialog]');

    // Without a button the window alone is there, to be selected and written in.
    expect(
        container.querySelector('main [data-block=w]')!.textContent,
    ).toContain('Terms');

    press(more());
    press(more());
    expect(opened()).toBeNull();
    expect(container.querySelector('[data-writing]')!.textContent).toBe('More');

    press(
        [...container.querySelectorAll('button')].find(
            (one) => (one.ariaLabel ?? one.textContent) === 'Preview',
        )!,
    );
    press(more());
    expect(opened()!.querySelector('h2')!.textContent).toBe('Terms');
});

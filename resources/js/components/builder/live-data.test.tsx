// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import type { BlockType } from '@/components/blocks/tree';
import { CanvasBlock, CanvasContext } from '@/components/builder/canvas-block';
import type { CanvasTools } from '@/components/builder/canvas-block';
import { PageContext } from '@/components/builder/root';

type Answers = {
    onSuccess: (answer: { data: object | null }) => void;
    onNetworkError: () => void;
};

const http = vi.hoisted(() => ({ asked: [] as unknown[], on: {} as unknown }));

vi.mock('@/blocks/components', () => ({
    components: {
        'demo/products': ({ data }: { data: { names: string[] } }) => (
            <p>{data.names.join()}</p>
        ),
    },
}));
vi.mock('@inertiajs/react', () => ({
    useHttp: () => ({
        transform: (question: () => object) => http.asked.push(question()),
        submit: (_: unknown, on: Answers) => {
            http.on = on;

            return Promise.resolve();
        },
        cancel: () => {},
    }),
}));
vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const products: BlockType = {
    type: 'demo/products',
    version: 1,
    kind: 'primitive',
    title: 'Products',
    description: 'For the test.',
    props: { type: 'object', properties: { category: { type: 'string' } } },
    children: [],
    data: 'demo/products',
};
const tools = {
    catalogue: [products],
    elements: { mark: () => ({ observe() {}, unobserve() {} }) },
} as unknown as CanvasTools;

beforeEach(() => {
    vi.useFakeTimers();
    http.asked = [];
});
afterEach(() => void vi.useRealTimers());

test('it asks with what the page stores, also inside a composite, and not with what stands for a missing text', () => {
    const required: BlockType = {
        ...products,
        props: { ...products.props, required: ['category'] },
    };
    const composite: BlockType = {
        ...required,
        type: 'site/latest',
        data: undefined,
        kind: 'composite',
        tree: {
            type: 'demo/products',
            props: { category: { $bind: 'category' } },
            children: [],
        } as BlockType['tree'],
    };
    const root = createRoot(document.createElement('div'));

    for (const type of ['demo/products', 'site/latest']) {
        for (const props of [{ category: '' }, {}]) {
            act(() =>
                root.render(
                    <CanvasContext
                        value={{ ...tools, catalogue: [required, composite] }}
                    >
                        <CanvasBlock
                            key={type + JSON.stringify(props)}
                            block={{
                                id: 'a',
                                type,
                                version: 1,
                                props,
                                children: [],
                            }}
                        />
                    </CanvasContext>,
                ),
            );
            act(() => void vi.advanceTimersByTime(300));
        }
    }

    expect(http.asked).toEqual(
        [{ category: '' }, {}, { category: '' }, {}].map((props) => ({
            type: 'demo/products',
            props,
        })),
    );
    act(() => root.unmount());
});

test('the canvas asks the site what a block with a source shows, once for each question', () => {
    const container = document.createElement('div');
    const root = createRoot(container);
    const show = (category: string) =>
        act(() =>
            root.render(
                <CanvasContext value={tools}>
                    <CanvasBlock
                        block={{
                            id: 'a',
                            type: 'demo/products',
                            version: 1,
                            props: { category },
                            children: [],
                        }}
                    />
                </CanvasContext>,
            ),
        );
    const answer = (say: (on: Answers) => void) =>
        act(() => {
            vi.advanceTimersByTime(300);
            say(http.on as Answers);
        });

    show('c');
    show('chairs');
    expect(container.textContent).toBe('Loading Products…');

    answer((on) => on.onSuccess({ data: { names: ['Oak', 'Ash'] } }));
    expect(container.textContent).toBe('Oak,Ash');

    show('chairs');
    act(() => void vi.advanceTimersByTime(300));
    expect(http.asked).toEqual([
        { type: 'demo/products', props: { category: 'chairs' } },
    ]);

    show('tables');
    // What was there stays until the answer comes.
    expect(container.textContent).toBe('Oak,Ash');
    answer((on) => on.onNetworkError());
    expect(container.textContent).toContain('Visitors do not see it');
    act(() => root.unmount());
});

test('it says which page it is on, and asks again when a module saves what it keeps about that page', () => {
    const root = createRoot(document.createElement('div'));

    for (const parts of ['before', 'before', 'after']) {
        act(() =>
            root.render(
                <PageContext value={{ id: 7, parts }}>
                    <CanvasContext value={tools}>
                        <CanvasBlock
                            block={{
                                id: 'a',
                                type: 'demo/products',
                                version: 1,
                                props: {},
                                children: [],
                            }}
                        />
                    </CanvasContext>
                </PageContext>,
            ),
        );
        act(() => void vi.advanceTimersByTime(300));
    }

    const question = { type: 'demo/products', props: {}, page: 7 };
    expect(http.asked).toEqual([question, question]);
    act(() => root.unmount());
});

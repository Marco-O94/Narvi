// @vitest-environment jsdom
import { act, useState } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import { ObjectFields } from '@/components/blocks/field';
import { AnchorsContext } from '@/components/blocks/link-input';
import { forPeople, isBlank, wordOf } from '@/components/blocks/schema';
import type { Props, PropSchema } from '@/components/blocks/schema';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const images = [
    {
        id: 1,
        src: '/storage/media/chair.jpg',
        name: 'a.jpg',
        alt: 'A chair',
        digital_source_type: 'trainedAlgorithmicMedia',
    },
    { id: 2, src: '/storage/media/table.jpg', name: 'b.jpg', alt: null },
];

type Answers = {
    onSuccess: (answer: object) => void;
    onError: (errors: object) => void;
};

const uploaded = vi.fn<(answers: Answers) => void>();
const transform = vi.fn();
const cancel = vi.fn();
const submit = vi.fn(({ url }: { url: string }, answers?: Answers) => {
    if (url === '/admin/media') {
        uploaded(answers!);

        return Promise.resolve();
    }

    const search = new URLSearchParams(url.split('?')[1]).get('search') ?? '';
    const link = (label: string, to: string | null) => ({
        label,
        url: to,
        active: false,
    });

    if (url.startsWith('/admin/pages/links')) {
        return Promise.resolve({
            data: [
                {
                    title: 'About us',
                    path: '/about',
                    published: false,
                    anchors: ['team'],
                },
                {
                    title: 'Prices',
                    path: '/prices',
                    published: true,
                    anchors: [],
                },
            ],
            links: [],
            search,
        });
    }

    return Promise.resolve({
        linked: true,
        media: {
            data: images.filter(({ name }) => name.includes(search)),
            links: [
                link('Previous', null),
                link('1', '/library?page=1'),
                link('2', '/library?page=2'),
                link('Next', '/library?page=2'),
            ],
            from: 1,
            to: 2,
            total: 4,
            search,
        },
    });
});

vi.mock('@inertiajs/react', () => ({
    useHttp: () => ({ submit, transform, cancel, processing: false }),
}));

function edit(
    properties: Record<string, PropSchema>,
    initial: Props = {},
    required: string[] = [],
    around = (fields: ReactNode) => fields,
) {
    const container = document.createElement('div');
    let current = initial;
    let last: { name: string; order: number[] } | undefined;

    function Editor() {
        const [value, setValue] = useState(initial);
        current = value;

        return around(
            <ObjectFields
                schema={{ type: 'object', properties, required }}
                value={value}
                path=""
                errors={{}}
                onChange={(next, arranged) => {
                    setValue(next);
                    last = arranged;
                }}
            />,
        );
    }

    act(() => createRoot(container).render(<Editor />));

    return {
        container,
        value: () => current,
        /** What the last change did to a list. */
        arranged: () => last,
        click: (name: string) =>
            act(() =>
                [...container.querySelectorAll('button')]
                    .find(
                        (button) =>
                            (button.ariaLabel ?? button.textContent) === name,
                    )!
                    .click(),
            ),
    };
}

test('a value is blank only when leaving it out means the same', () => {
    expect(isBlank({ type: 'string' }, '')).toBe(true);
    expect(isBlank({ type: 'boolean' }, false)).toBe(true);
    expect(isBlank({ type: 'array' }, [])).toBe(true);

    expect(isBlank({ type: 'string', enum: ['', 'a'] }, '')).toBe(false);
    expect(isBlank({ type: 'boolean', enum: [true, false] }, false)).toBe(
        false,
    );
    expect(isBlank({ type: 'array', default: ['one'] }, [])).toBe(false);
});

test('an optional object is added, also with its defaults, and removed', () => {
    const editor = edit({
        cta: {
            type: 'object',
            required: ['label', 'tone'],
            properties: {
                label: { type: 'string' },
                tone: { type: 'string', enum: ['info'], default: 'info' },
            },
        },
    });

    expect(editor.container.querySelector('input, textarea')).toBeNull();

    editor.click('Add Cta');
    expect(editor.value()).toEqual({ cta: { label: '', tone: 'info' } });

    editor.click('Remove Cta');
    expect(editor.value()).toEqual({});
});

test('the values of a choice are words for people', () => {
    const sizes = ['sm', 'md', '2xl'];
    expect(sizes.map((size) => wordOf(size, sizes))).toEqual([
        'Small',
        'Normal',
        'Extra large 2',
    ]);

    const across = ['start', 'center', 'end'];
    expect(across.map((side) => wordOf(side, across))).toEqual([
        'Left',
        'Centre',
        'Right',
    ]);
    const down = ['stretch', ...across];
    expect(wordOf('start', down)).toBe('Top');
    expect(wordOf('start', ['baseline', ...down])).toBe('Left or top');
    expect(wordOf('end', across, 'contentPosition')).toBe('Bottom');

    expect(wordOf('primary', ['none', 'primary'])).toBe('Brand colour');
    expect(wordOf('primary', ['primary', 'secondary'])).toBe('Primary');
    // Those that nobody listed, and those written for people already.
    expect(wordOf('with-seconds', [])).toBe('With seconds');
    expect(wordOf('constructor', [])).toBe('Constructor');
    expect(wordOf('Dark red', [])).toBe('Dark red');
    expect(wordOf(3, [])).toBe('3');
});

test('a choice shows its default as any other value, and is left out of the data with it', () => {
    const editor = edit(
        {
            tone: {
                type: 'string',
                enum: ['default', 'muted'],
                default: 'default',
            },
            level: { type: 'integer', enum: [1, 2] },
        },
        { tone: 'muted' },
    );
    const shown = () =>
        [...editor.container.querySelectorAll('[role=combobox]')].map(
            ({ textContent }) => textContent,
        );
    expect(shown()).toEqual(['Quiet', 'Not set']);

    const other = edit({
        tone: {
            type: 'string',
            enum: ['default', 'muted'],
            default: 'default',
        },
    });
    expect(other.container.querySelector('[role=combobox]')?.textContent).toBe(
        'Normal',
    );
});

test('a person reads only the first sentence of what a prop is, at any depth, and that of a choice in a tooltip', () => {
    const description =
        'The links, most important first. Use "sm" in a header.';

    expect(
        forPeople({
            type: 'array',
            description,
            items: {
                type: 'object',
                properties: {
                    label: { type: 'string', description },
                    size: { type: 'string', enum: ['sm', 'md'], description },
                },
            },
        }),
    ).toEqual({
        type: 'array',
        description: 'The links, most important first.',
        items: {
            type: 'object',
            properties: {
                label: {
                    type: 'string',
                    description: 'The links, most important first.',
                },
                size: {
                    type: 'string',
                    enum: ['sm', 'md'],
                    tip: 'The links, most important first.',
                },
            },
        },
    });
});

const shipped = Object.values(
    import.meta.glob<{ type: string; props: PropSchema }>(
        ['/blocks/core/*/block.json', '/modules/*/blocks/*/*/block.json'],
        { eager: true, import: 'default' },
    ),
);

test('the help of every block of Narvi is short, and names no value of a choice and no prop as the data does', () => {
    const wrong: string[] = [];
    const read = (schema: PropSchema, at: string, names: string[]) => {
        const help = schema.description ?? '';

        if (
            help.length > 130 ||
            help.includes('URL') ||
            [...names, ...(schema.enum ?? [])].some((name) =>
                help.includes(`"${String(name)}"`),
            )
        ) {
            wrong.push(`${at}: ${help}`);
        }

        const properties = Object.entries(schema.properties ?? {});
        const inside = [...names, ...properties.map(([name]) => name)];
        properties.forEach(([name, property]) =>
            read(property, `${at}/${name}`, inside),
        );

        if (schema.items) {
            read(schema.items, `${at}/*`, names);
        }
    };
    shipped.forEach(({ type, props }) => read(forPeople(props), type, []));

    expect(shipped.length).toBeGreaterThan(30);
    expect(wrong).toEqual([]);
});

test('one of a few numbers is a row of buttons, and pressing the chosen one keeps it', () => {
    const editor = edit(
        { level: { type: 'integer', enum: [1, 2, 3] } },
        { level: 2 },
        ['level'],
    );
    const group = editor.container.querySelector('[role=radiogroup]')!;
    expect(group.getAttribute('aria-label')).toBe('Level');
    expect(group.querySelector('[aria-checked=true]')?.textContent).toBe('2');

    editor.click('3');
    expect(editor.value()).toEqual({ level: 3 });
    editor.click('3');
    expect(editor.value()).toEqual({ level: 3 });
});

test('a list shows its default and can be emptied', () => {
    const editor = edit({
        tags: {
            type: 'array',
            items: { type: 'string', maxLength: 20 },
            default: ['one', 'two'],
        },
    });

    expect(
        [...editor.container.querySelectorAll('input')].map(
            ({ value }) => value,
        ),
    ).toEqual(['one', 'two']);

    editor.click('Remove Tag 1');
    expect(editor.value()).toEqual({ tags: ['two'] });

    editor.click('Remove Tag 1');
    expect(editor.value()).toEqual({ tags: [] });
});

test('an item with fields shows its text and is closed, and a new one is open', () => {
    const editor = edit(
        {
            links: {
                type: 'array',
                items: {
                    type: 'object',
                    required: ['label'],
                    properties: { label: { type: 'string', maxLength: 20 } },
                },
            },
        },
        { links: [{ label: 'About' }] },
    );
    expect(editor.container.querySelector('input')).toBeNull();

    editor.click('About');
    expect(editor.container.querySelector('input')!.value).toBe('About');

    editor.click('About');
    editor.click(' Add item');
    expect(editor.container.querySelectorAll('input')).toHaveLength(1);
    expect(editor.container.querySelector('input')!.value).toBe('');
});

test('the names of HTML are said in plain words, and an address has one line', () => {
    const editor = edit({
        buttonHref: { type: 'string', pattern: '^/[a-z]*$' },
        text: { type: 'string', pattern: '\\S' },
    });

    expect(editor.container.textContent).toContain('Button link');
    expect(editor.container.querySelectorAll('input')).toHaveLength(1);
    expect(editor.container.querySelectorAll('textarea')).toHaveLength(1);
});

test('removing the last item of a list moves the focus to the button that adds one', () => {
    const editor = edit(
        { tags: { type: 'array', items: { type: 'string' }, maxItems: 1 } },
        { tags: ['one'] },
    );
    document.body.append(editor.container);

    editor.click('Remove Tag 1');
    expect(document.activeElement?.textContent).toBe(' Add item');
    editor.container.remove();
});

test('an item moves up and down, and the focus goes with it', () => {
    const editor = edit(
        {
            links: {
                type: 'array',
                items: {
                    type: 'object',
                    properties: { label: { type: 'string', maxLength: 20 } },
                },
            },
        },
        { links: [{ label: 'a' }, { label: 'b' }, { label: 'c' }] },
    );
    document.body.append(editor.container);
    const labels = () =>
        (editor.value().links as Props[]).map(({ label }) => label).join('');

    editor.click('a');
    editor.click('Move Link 1 down');
    expect(labels()).toBe('bac');
    expect(document.activeElement?.ariaLabel).toBe('Move Link 2 down');
    // The one that was open stays open.
    expect(editor.container.querySelector('input')!.value).toBe('a');

    editor.click('Move Link 2 down');
    editor.click('Move Link 3 down');
    expect(labels()).toBe('bca');
    editor.click('Move Link 3 up');
    expect(labels()).toBe('bac');
    editor.container.remove();
});

test('an item is dragged by its grip, and says where each one came from', () => {
    const editor = edit(
        { points: { type: 'array', maxItems: 5, items: { type: 'string' } } },
        { points: ['a', 'b', 'c'] },
    );
    document.body.append(editor.container);
    const items = [
        ...editor.container.querySelectorAll<HTMLElement>('[data-item]'),
    ];
    items.forEach((item, index) => {
        item.getBoundingClientRect = () => new DOMRect(0, index * 50, 200, 40);
    });
    const send = (target: EventTarget, name: string, clientY = 0) =>
        act(
            () =>
                void target.dispatchEvent(
                    new PointerEvent(name, {
                        bubbles: true,
                        button: 0,
                        clientY,
                    }),
                ),
        );
    const grab = () =>
        send(
            items[0].querySelector('[title="Drag to move"]')!,
            'pointerdown',
            20,
        );
    const points = () => (editor.value().points as string[]).join('');

    grab();
    send(window, 'pointermove', 70);
    expect(items[0].style.translate).toBe('0px 50px');
    expect(items[1].style.translate).toBe('0px -50px');
    expect(items[2].style.translate).toBe('');
    // It stays in its list.
    send(window, 'pointermove', 900);
    expect(items[0].style.translate).toBe('0px 108px');
    expect(points()).toBe('abc');

    act(
        () =>
            void window.dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Escape' }),
            ),
    );
    send(window, 'pointerup', 900);
    expect(points()).toBe('abc');
    expect(items.map(({ style }) => style.translate)).toEqual(['', '', '']);

    grab();
    send(window, 'pointermove', 120);
    send(window, 'pointerup', 120);
    expect(points()).toBe('bca');
    expect(editor.arranged()).toEqual({ name: 'points', order: [1, 2, 0] });
    expect(items[0].hasAttribute('data-dragged')).toBe(false);

    editor.click(' Add item');
    expect(editor.arranged()!.order).toEqual([0, 1, 2, -1]);
    editor.click('Remove Point 2');
    expect(editor.arranged()!.order).toEqual([0, 2, 3]);
    editor.container.remove();
});

const image: Record<string, PropSchema> = {
    src: { type: 'string', format: 'image' },
    alt: { type: 'string' },
};

/** Open the picker and choose the image with this alternative text or name. */
async function pick(editor: ReturnType<typeof edit>, name: string) {
    editor.click('Choose Image from the library');
    // The library answers in a later task.
    await act(() => new Promise((resolve) => setTimeout(resolve)));
    act(() =>
        document
            .querySelector<HTMLButtonElement>(`button[title*="${name}"]`)!
            .click(),
    );
}

test('an image from the library brings its alternative text when there is none', async () => {
    const empty = edit(image, { src: '', alt: '' });
    await pick(empty, 'A chair');
    expect(empty.value()).toEqual({
        src: '/storage/media/chair.jpg',
        alt: 'A chair',
    });

    // Replacing the image keeps what the author has now.
    await pick(empty, 'b.jpg');
    expect(empty.value()).toEqual({
        src: '/storage/media/table.jpg',
        alt: 'A chair',
    });
});

test('the picker names each image and says what it misses', async () => {
    const editor = edit(image, {});
    editor.click('Choose Image from the library');
    await act(() => new Promise((resolve) => setTimeout(resolve)));
    const [chair, table] = document.querySelectorAll('button[title*=".jpg"]');

    expect(chair.textContent).toContain('a.jpg');
    expect(chair.textContent).toContain('Made with AI');
    expect(chair.textContent).not.toContain('No alternative text');
    expect(table.textContent).toContain('No alternative text');
    act(() => (chair as HTMLButtonElement).click());
});

test('an image uploaded in the picker is chosen, and a refused one says why', async () => {
    const editor = edit(image, {});
    const input = () =>
        document.querySelector<HTMLInputElement>('input[type=file]')!;
    const choose = (file: File) => {
        Object.defineProperty(input(), 'files', { value: [file] });
        act(() => {
            input().dispatchEvent(new Event('change', { bubbles: true }));
        });
    };
    editor.click('Choose Image from the library');
    await act(() => new Promise((resolve) => setTimeout(resolve)));

    const file = new File(['x'], 'sofa.jpg', { type: 'image/jpeg' });
    choose(file);
    expect(transform.mock.lastCall![0]()).toEqual({ file });
    act(() =>
        uploaded.mock.lastCall![0].onError({ file: 'The image has code.' }),
    );
    expect(document.querySelector('[role=dialog]')!.textContent).toContain(
        'The image has code.',
    );

    act(() =>
        uploaded.mock.lastCall![0].onSuccess({
            image: { src: '/storage/media/sofa.jpg', alt: null },
        }),
    );
    expect(editor.value()).toEqual({ src: '/storage/media/sofa.jpg' });
    expect(document.querySelector('input[type=file]')).toBeNull();
    // What still comes after it is closed chooses nothing.
    expect(cancel).toHaveBeenCalled();
});

test('an image without a sibling for its alternative text sets only itself', async () => {
    const editor = edit({ src: image.src });
    await pick(editor, 'A chair');
    expect(editor.value()).toEqual({ src: '/storage/media/chair.jpg' });
});

test('the picker searches and opens the other pages of the library', async () => {
    const editor = edit({ src: image.src });
    editor.click('Choose Image from the library');
    const settle = () =>
        act(() => new Promise((resolve) => setTimeout(resolve)));
    await settle();

    const input = document.querySelector<HTMLInputElement>(
        'input[type="search"]',
    )!;
    act(() => {
        // React listens to the setter of the element.
        Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value',
        )!.set!.call(input, 'b.jpg');
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    act(() => {
        input.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
        );
    });
    await settle();

    expect(submit.mock.lastCall![0].url).toBe(
        '/admin/media/library?search=b.jpg',
    );
    expect(document.querySelector('button[title*="A chair"]')).toBeNull();
    expect(document.querySelector('button[title*="b.jpg"]')).not.toBeNull();

    act(() =>
        document
            .querySelector<HTMLButtonElement>('button[aria-label="Next page"]')!
            .click(),
    );
    await settle();
    expect(submit.mock.lastCall![0].url).toBe('/library?page=2');
});

test('the address of an image can be typed', () => {
    const editor = edit(image, { src: '/images/a.jpg' });
    expect(editor.container.querySelector('input')!.value).toBe(
        '/images/a.jpg',
    );
});

test('a value that an unfinished draft holds in the wrong form can be replaced', () => {
    const editor = edit(
        {
            tags: { type: 'array', items: { type: 'string', maxLength: 20 } },
            links: {
                type: 'array',
                items: {
                    type: 'object',
                    properties: { label: { type: 'string', maxLength: 20 } },
                },
            },
            cta: { type: 'object', properties: { label: { type: 'string' } } },
        },
        { tags: 'one', links: ['two'], cta: [] },
    );

    editor.click('Add Cta');
    expect(editor.value()).toEqual({ tags: 'one', links: ['two'], cta: {} });
});

test('a text with bold, italic and links has more than one line', () => {
    const { container } = edit({ text: { type: 'string', format: 'inline' } });

    expect(container.querySelector('textarea')).not.toBeNull();
});

test('a link is typed, or is a page of the site', async () => {
    const editor = edit({ buttonHref: { type: 'string' } }, {});
    editor.click('Button link: choose a page of this site');
    await act(() => new Promise((resolve) => setTimeout(resolve)));
    act(() =>
        [...document.querySelectorAll('button')]
            .find(({ textContent }) => textContent.includes('/about, draft'))!
            .click(),
    );
    expect(editor.value()).toEqual({ buttonHref: '/about' });
});

test('a link goes to a place on another page, and those of the open page are the ones on the screen', async () => {
    const open = async (path: string | null, anchors: string[]) => {
        const editor = edit(
            { buttonHref: { type: 'string' } },
            {},
            [],
            (fields) => (
                <AnchorsContext value={{ path, anchors }}>
                    {fields}
                </AnchorsContext>
            ),
        );
        editor.click('Button link: choose a page of this site');
        await act(() => new Promise((resolve) => setTimeout(resolve)));

        return editor;
    };
    const find = (name: string) =>
        [...document.querySelectorAll('button')].find(
            (button) => (button.ariaLabel ?? button.textContent) === name,
        );

    const header = await open(null, []);
    expect(find('Anchors on Prices')).toBeUndefined();
    expect(find('/about#team')).toBeUndefined();
    act(() => find('Anchors on About us')!.click());
    expect(find('Anchors on About us')!.ariaExpanded).toBe('true');
    act(() => find('/about#team')!.click());
    expect(header.value()).toEqual({ buttonHref: '/about#team' });

    const about = await open('/about', ['now']);
    expect(find('Anchors on About us')).toBeUndefined();
    act(() => find('/about#now')!.click());
    expect(about.value()).toEqual({ buttonHref: '/about#now' });
});

test('of a markup block a link and an action stay together, and of any other the last one stays', () => {
    const container = document.body.appendChild(document.createElement('div'));
    const changed = vi.fn();
    const link = (hasManyPresses: boolean) => {
        act(() =>
            createRoot(
                container.appendChild(document.createElement('div')),
            ).render(
                <ObjectFields
                    schema={{
                        type: 'object',
                        properties: {
                            href: { type: 'string', role: 'link' },
                            open: { type: 'object', role: 'action' },
                        },
                    }}
                    value={{ href: '/a', open: { do: 'open', target: 'b' } }}
                    path=""
                    errors={{}}
                    only={(name) => name === 'href'}
                    hasManyPresses={hasManyPresses}
                    onChange={changed}
                />,
            ),
        );
        const input = container.lastElementChild!.querySelector('input')!;
        act(() => {
            Object.getOwnPropertyDescriptor(
                HTMLInputElement.prototype,
                'value',
            )!.set!.call(input, '/b');
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });

        return Object.keys(changed.mock.lastCall![0] as object).sort();
    };

    expect(link(true)).toEqual(['href', 'open']);
    expect(link(false)).toEqual(['href']);
});

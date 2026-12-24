// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { renderToString } from 'react-dom/server';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import { components } from '@/blocks/components';
import { RenderBlock } from '@/blocks/render';
import { MeasurementContext } from '@/lib/consent';
import { choice, measurePage } from '@/lib/measure';
import type { Measurement, Purpose } from '@/lib/measure';
import choicesFixtures from '../blocks/measurement/choices/fixtures.json';
import questionFixtures from '../blocks/measurement/consent/fixtures.json';

const sent = vi.hoisted(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );

    return vi.fn();
});

vi.mock('@/lib/measure-scripts', () => ({
    scripts: {
        '../measurement/demo/exempt.ts': () =>
            Promise.resolve({ default: () => ({ send: sent }) }),
        '../measurement/demo/one.ts': () =>
            Promise.resolve({ default: () => ({ send: sent }) }),
        '../measurement/demo/two.ts': () =>
            Promise.resolve({ default: () => ({ send: sent }) }),
    },
}));

const tool = (name: string, purpose: Purpose) => ({
    name: `demo/${name}`,
    title: `Tool ${name}`,
    purpose,
    settings: {},
    version: 'v1',
    leaves: [],
});

const blocks = (
    <>
        <main>The page</main>
        <RenderBlock
            node={{
                type: 'measurement/consent',
                props: {},
                data: questionFixtures[0].data,
                children: [],
            }}
            components={components}
        />
        <RenderBlock
            node={{
                type: 'measurement/choices',
                props: {},
                data: choicesFixtures[0].data,
                children: [],
            }}
            components={components}
        />
    </>
);

let root: Root;

const show = async (measurement?: Measurement | null) => {
    if (measurement) {
        measurePage({ url: '/', props: { measurement } });
    }

    await act(async () => {
        root.render(
            <MeasurementContext value={measurement}>
                {blocks}
            </MeasurementContext>,
        );
    });
};
const question = () => document.querySelector('section');
const button = (name: string) =>
    [...document.querySelectorAll('button')].find(
        ({ textContent }) => textContent === name,
    );
const press = (name: string) => act(async () => button(name)?.click());

beforeEach(() => {
    document.cookie = 'narvi_consent=; path=/; max-age=0';
    sent.mockClear();
    root = createRoot(document.body.appendChild(document.createElement('div')));
});

afterEach(() => {
    act(() => root.unmount());
    document.body.innerHTML = '';
});

test('with nothing to ask there is neither a question nor a button', async () => {
    await show(null);
    expect(document.body.textContent).toBe('The page');

    await show({ consent: '1', tools: [tool('exempt', 'necessary')] });
    expect(document.body.textContent).toBe('The page');
});

test('the server keeps the place of the button, which works only with JavaScript, and draws no question', () => {
    const measurement = { consent: '1', tools: [tool('one', 'statistics')] };
    const html = renderToString(
        <MeasurementContext value={measurement}>{blocks}</MeasurementContext>,
    );

    expect(html).toMatch(/<button[^>]* invisible"[^>]*>Privacy choices/);
    expect(html).not.toContain('May we measure');
});

test('the question comes first in the page, names the tools and takes no focus', async () => {
    await show({ consent: '1', tools: [tool('one', 'statistics')] });

    expect(question()?.getAttribute('aria-label')).toBe(
        'May we measure your visit?',
    );
    expect(document.body.firstElementChild?.contains(question())).toBe(true);
    expect(question()?.textContent).toContain('Tool one');
    expect(document.activeElement).toBe(document.body);
    // One purpose needs no list of choices, and each answer is one press on a button that looks the same.
    expect(question()?.querySelector('[role="checkbox"]')).toBeNull();
    expect(button('Refuse')?.className).toBe(button('Accept')?.className);

    await press('Refuse');
    expect(question()).toBeNull();
    expect(choice()?.purposes).toEqual([]);
    expect(document.querySelector('[role="status"]')?.textContent).toBe(
        'Your choice is saved.',
    );
    // Also seen, beside the button that opens the question again, and heard once.
    expect(button('Privacy choices')?.parentElement?.textContent).toBe(
        'Privacy choicesYour choice is saved.',
    );
    expect(document.querySelectorAll('[role="status"]')).toHaveLength(1);
    expect(sent).not.toHaveBeenCalled();
});

test('a visitor can agree to one purpose, and find and change the choice later', async () => {
    const measurement = {
        consent: '2',
        tools: [tool('one', 'statistics'), tool('two', 'marketing')],
    };
    await show(measurement);
    const boxes = () => [
        ...document.querySelectorAll<HTMLElement>('[role="checkbox"]'),
    ];
    const states = () => boxes().map((box) => box.getAttribute('aria-checked'));
    expect(states()).toEqual(['false', 'false']);

    await act(async () => boxes()[1].click());
    await press('Accept selected');
    expect(choice()).toMatchObject({ version: '2', purposes: ['marketing'] });
    await vi.waitFor(() => expect(sent).toHaveBeenCalledOnce());

    // It does not come back by itself.
    await show({ ...measurement });
    expect(question()).toBeNull();
    expect(button('Privacy choices')?.className).not.toContain('invisible');

    button('Privacy choices')?.focus();
    await press('Privacy choices');
    expect(document.activeElement).toBe(question());
    expect(states()).toEqual(['false', 'true']);

    await press('Accept');
    expect(choice()?.purposes).toEqual(['statistics', 'marketing']);
    expect(document.activeElement).toBe(button('Privacy choices'));
});

test('a yes to one tool does not tick the purpose for the next one', async () => {
    const [one, two] = [tool('one', 'statistics'), tool('two', 'marketing')];
    await show({ consent: '1', tools: [one] });
    await press('Accept');

    await show({
        consent: '1',
        tools: [one, { ...one, name: 'demo/exempt' }, two],
    });
    expect(
        [...document.querySelectorAll('[role="checkbox"]')].map((box) =>
            box.getAttribute('aria-checked'),
        ),
    ).toEqual(['false', 'false']);
});

test('in the builder both show themselves in their place, and store nothing', async () => {
    await show();

    expect(question()?.className).not.toContain('fixed');
    await press('Accept');
    await press('Privacy choices');
    expect(question()).not.toBeNull();
    expect(document.cookie).not.toContain('narvi_consent');
});

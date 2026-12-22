// @vitest-environment jsdom
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, expect, test, vi } from 'vite-plus/test';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { StepStatus } from '@/components/step-status';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
// Who asked for less movement: every change is done at once.
vi.stubGlobal('matchMedia', () => ({
    matches: true,
    addEventListener: () => {},
    removeEventListener: () => {},
    addListener: () => {},
    removeListener: () => {},
}));

function mount(content: ReactNode) {
    const container = document.body.appendChild(document.createElement('div'));
    const root = createRoot(container);
    act(() => root.render(content));

    return {
        container,
        update: (next: ReactNode) => act(() => root.render(next)),
        unmount: () => act(() => root.unmount()),
    };
}

afterEach(() => document.body.replaceChildren());

const list = (names: string[]) => (
    <AnimatedList>
        {names.map((name) => (
            <AnimatedItem key={name}>
                <button>{name}</button>
            </AnimatedItem>
        ))}
    </AnimatedList>
);

test('a removed item leaves the list, and the keyboard stays there', async () => {
    const { container, update } = mount(list(['One', 'Two', 'Three']));
    const items = () =>
        [...container.querySelectorAll('li')].map((item) => item.textContent);

    [...container.querySelectorAll('button')][1].focus();
    update(list(['One', 'Three']));

    await vi.waitFor(() => expect(items()).toEqual(['One', 'Three']));
    await vi.waitFor(() =>
        expect(document.activeElement).toBe(container.querySelector('ul')),
    );
});

test('when the last item takes the list with it, the keyboard goes to the content', async () => {
    const { container, update } = mount(
        <main tabIndex={-1}>{list(['One'])}</main>,
    );

    container.querySelector('button')!.focus();
    update(
        <main tabIndex={-1}>
            <p>Nothing here.</p>
        </main>,
    );

    await vi.waitFor(() =>
        expect(document.activeElement).toBe(container.querySelector('main')),
    );
});

test('the focus is not taken from where the user already moved it', async () => {
    const outside = document.body.appendChild(document.createElement('input'));
    const { container, update } = mount(list(['One', 'Two']));

    outside.focus();
    update(list(['One']));

    await vi.waitFor(() =>
        expect(container.querySelectorAll('li')).toHaveLength(1),
    );
    await new Promise((resolve) => setTimeout(resolve, 100));
    expect(document.activeElement).toBe(outside);
});

test('a step says whether it is done, also after it changed elsewhere', () => {
    const label = ({ container }: { container: Element }) =>
        container.querySelector('[role=img]')?.getAttribute('aria-label');

    const before = mount(<StepStatus step="header" done={false} />);
    expect(label(before)).toBe('To do');
    before.unmount();

    expect(label(mount(<StepStatus step="header" done />))).toBe('Done');
});

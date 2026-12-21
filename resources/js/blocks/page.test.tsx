// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, expect, test, vi } from 'vite-plus/test';
import Page from '@/pages/site/page';

vi.mock('@inertiajs/react', () => ({ Head: () => null }));
vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

afterEach(() => vi.restoreAllMocks());

test('a block that fails to render leaves the others on the page', () => {
    const log = vi.spyOn(console, 'error').mockImplementation(() => {});
    const container = document.createElement('div');

    act(() =>
        createRoot(container).render(
            <Page
                title="About"
                description={null}
                blocks={[
                    { type: 'site/missing', props: {}, children: [] },
                    {
                        type: 'core/heading',
                        props: { text: 'Still here', level: 1 },
                        children: [],
                    },
                ]}
            />,
        ),
    );

    expect(container.textContent).toBe('Still here');
    expect(log.mock.calls.flat().map(String).join()).toContain('site/missing');
});

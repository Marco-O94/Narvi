// @vitest-environment jsdom
import { act } from 'react';
import type { ReactElement } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import BesidePage from '@/pages/modules/measurement/builder/results';
import type { Source } from '@/pages/modules/measurement/builder/results';
import Results from '@/pages/modules/measurement/results';

vi.hoisted(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
    vi.stubGlobal('scrollTo', () => {});
});

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: string }) => (
        <a href={href}>{children}</a>
    ),
    router: { on: () => () => {} },
    usePage: () => ({ props: {} }),
}));

const source: Source = {
    tool: 'measurement/plausible',
    title: 'Plausible',
    counts: 'agreed',
    gaps: 'Something is missing.',
    from: '2026-11-26',
    to: '2026-12-23',
    compared: true,
    error: null,
    events: [
        { event: 'page_view', count: 1200, before: 900, change: 'more' },
        { event: 'form_sent', count: 4, before: 1, change: 'no clear change' },
    ],
};

let root: Root;

beforeEach(() => {
    document.body.innerHTML = '<main></main>';
    root = createRoot(document.querySelector('main')!);
});

afterEach(async () => act(async () => root.unmount()));

async function show(element: ReactElement): Promise<string> {
    await act(async () => root.render(element));

    return document.body.textContent ?? '';
}

test('the page says which tool counted, whom, and what small numbers mean', async () => {
    const text = await show(
        <Results
            note="Counts, not people."
            sources={[
                {
                    ...source,
                    error: 'Plausible refused the key.',
                    pages: [
                        {
                            path: '/about',
                            events: { form_sent: 4, page_view: 1100 },
                        },
                    ],
                },
            ]}
            silent={[{ title: 'Umami', error: null }]}
            changes={[
                {
                    day: '2026-12-10',
                    page_id: 1,
                    path: '/about',
                    title: 'About us',
                    summaries: ['Shorter title', 'New photo'],
                    numbers: [
                        {
                            tool: source.tool,
                            title: 'Plausible',
                            events: [
                                {
                                    event: 'page_view',
                                    count: 10,
                                    before: 40,
                                    change: 'less',
                                },
                            ],
                        },
                    ],
                },
                {
                    day: '2026-12-22',
                    page_id: null,
                    path: null,
                    title: null,
                    summaries: ['name changed'],
                    numbers: [
                        { tool: source.tool, title: 'Plausible', events: null },
                    ],
                },
            ]}
            connectUrl={null}
        />,
    );

    for (const part of [
        'Counts, not people.',
        'Nov 26, 2026 to Dec 23, 2026. Only visitors who agreed are counted. Compared with the 28 days before. Something is missing.',
        'Page views1,200 more, 900 before',
        'Forms sent4 no clear change, 1 before',
        'Plausible refused the key.',
        '/aboutPage views: 1,100, Forms sent: 4',
        'Dec 10, 2026: Shorter title; New photo',
        'Page views 40 before, 10 after (less)',
        'The whole site',
        'not all the days around it have numbers',
        'Umami is connected with a key and has given no numbers yet. The first ones come the next morning.',
    ]) {
        expect(text).toContain(part);
    }
});

test('without numbers the page says how to get them, and links only who can', async () => {
    const empty = { note: '', sources: [], silent: [], changes: [] };
    expect(await show(<Results {...empty} connectUrl={null} />)).toContain(
        'No numbers yet',
    );
    expect(document.querySelector('a')).toBeNull();
    await show(<Results {...empty} connectUrl="/admin/integrations" />);
    expect(document.querySelector('a')?.getAttribute('href')).toBe(
        '/admin/integrations',
    );

    const refused = [{ title: 'Umami', error: 'Umami refused the key.' }];
    const text = await show(
        <Results {...empty} silent={refused} connectUrl={null} />,
    );
    expect(text).toContain('no numbers yet. Umami refused the key.');
    expect(text).not.toContain('add the key');
});

test('beside a page there is nothing until a tool gives its numbers', async () => {
    const props = { note: '', resultsUrl: '/admin/measurement/results' };
    expect(await show(<BesidePage {...props} sources={[]} />)).toBe('');
    expect(
        await show(
            <BesidePage
                {...props}
                sources={[
                    {
                        ...source,
                        compared: false,
                        events: [
                            {
                                event: 'page_view',
                                count: 3,
                                before: null,
                                change: null,
                            },
                        ],
                    },
                ]}
            />,
        ),
    ).toContain('Page views3');
});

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

const open = async (element: ReactElement) => {
    await show(element);
    await act(async () => document.querySelector('button')!.click());

    return document.body.textContent ?? '';
};

test('the page shows what a tool counted, whose visits, and the change that is chosen', async () => {
    const text = await show(
        <Results
            note="Counts, not people."
            sources={[
                {
                    ...source,
                    error: 'Plausible refused the key.',
                    days: Array.from({ length: 56 }, (_, index) => ({
                        day: new Date(Date.UTC(2026, 9, 29 + index))
                            .toISOString()
                            .slice(0, 10),
                        count: index,
                    })),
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
                    day: '2026-12-22',
                    page_id: null,
                    path: null,
                    title: null,
                    summaries: ['name changed'],
                    numbers: [
                        { tool: source.tool, title: 'Plausible', events: null },
                    ],
                },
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
            ]}
            connectUrl={null}
        />,
    );

    for (const part of [
        'The last reading of Plausible failed',
        'Plausible refused the key. The numbers below end on Dec 23, 2026.',
        'Nov 26 to Dec 23, 2026. Only visitors who agreed are counted.',
        'Page views 1,200 More 900 before',
        'The 28 days before, 378',
        'Last 28 days, 1,162',
        'Forms sent4 1 beforeNo clear change',
        '1. Dec 10, About us',
        'Shorter title; New photo. 40 page views in the 7 days before, 10 in the 7 days after.',
        'Shorter title; New photo, /about',
        '4010Less',
        'The whole site',
        'Days without numbers',
        '/about1,1004',
        'Umami is connected with a key and has given no numbers yet. The first ones come the next morning.',
    ]) {
        expect(text).toContain(part);
    }

    // Another change, from the list or from the chart.
    const marks = [
        ...document.querySelectorAll<HTMLElement>(
            '[aria-label$="Dec 22, The whole site: show it in the chart"]',
        ),
    ];
    expect(marks).toHaveLength(2);
    await act(async () => marks[0].click());
    expect(marks.map((mark) => mark.getAttribute('aria-pressed'))).toEqual([
        'true',
        'true',
    ]);
    expect(document.querySelector('[aria-live]')?.textContent).toBe(
        '2. Dec 22, The whole siteName changed. Not all the days around it have numbers yet.',
    );

    const rows = async (name: string) => {
        await act(async () =>
            [...document.querySelectorAll('button')]
                .find(({ textContent }) => textContent === name)!
                .click(),
        );

        return document.body.textContent;
    };
    expect(await rows('How this is counted')).toContain(
        'Counts, not people.Something is missing.Each tool counts in its own way',
    );
    expect(await rows('The numbers of each day')).toContain(
        'Dec 23, 202655Nov 25, 202627Dec 22, 202654',
    );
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
    ).toBe('Results3 page views');
    const text = await open(<BesidePage {...props} sources={[source]} />);
    expect(text).toContain('More, 900 in the 28 days before');
    expect(text).toContain('Forms sent4 no clear change, 1 before');
});

// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import { components } from '@/blocks/components';
import { RenderBlock } from '@/blocks/render';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

test('the map loads only when the visitor asks for it', () => {
    const container = document.createElement('div');

    act(() =>
        createRoot(container).render(
            <RenderBlock
                node={{
                    type: 'core/map',
                    props: {
                        title: 'The workshop',
                        address: 'Piazza Maggiore 6',
                        latitude: 44.49381,
                        longitude: -11.34325,
                    },
                    children: [],
                }}
                components={components}
            />,
        ),
    );

    // Nothing that a browser loads by itself.
    expect(
        container.querySelector('iframe, img, script, link, [style], [src]'),
    ).toBeNull();
    expect(container.textContent).toContain('Piazza Maggiore 6');
    expect(container.querySelector('a')!.href).toBe(
        'https://www.openstreetmap.org/?mlat=44.493810&mlon=-11.343250#map=17/44.493810/-11.343250',
    );

    act(() => container.querySelector('button')!.click());

    const frame = container.querySelector('iframe')!;
    expect(frame.title).toBe('The workshop');
    expect(frame.src).toBe(
        'https://www.openstreetmap.org/export/embed.html?bbox=-11.347250%2C44.491810%2C-11.339250%2C44.495810&layer=mapnik&marker=44.493810%2C-11.343250',
    );
    expect(container.textContent).toContain('Piazza Maggiore 6');
});

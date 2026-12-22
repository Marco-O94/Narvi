// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import { components } from '@/blocks/components';
import { RenderBlock } from '@/blocks/render';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

// narvi:verify cannot audit an iframe, so this covers what the block shows once played.
test.each([
    [
        'youtube',
        'aqz-KE-bpKQ',
        'https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ?autoplay=1',
    ],
    [
        'vimeo',
        '76979871',
        'https://player.vimeo.com/video/76979871?dnt=1&autoplay=1',
    ],
])('a video from %s loads only when played', (provider, videoId, src) => {
    const container = document.createElement('div');
    const node = {
        type: 'core/video',
        props: { provider, videoId, title: 'The workshop' },
        children: [],
    };

    act(() =>
        createRoot(container).render(
            <RenderBlock node={node} components={components} />,
        ),
    );

    expect(container.querySelector('iframe')).toBeNull();
    const button = container.querySelector('button');
    expect(button?.textContent).toContain('The workshop');

    act(() => button?.click());

    const frame = container.querySelector('iframe');
    expect(frame?.src).toBe(src);
    expect(frame?.title).toBe('The workshop');
});

test('a provider that is not one of the list shows nothing', () => {
    const container = document.createElement('div');
    const node = {
        type: 'core/video',
        props: { provider: 'constructor', videoId: 'x', title: 'x' },
        children: [],
    };

    act(() =>
        createRoot(container).render(
            <RenderBlock node={node} components={components} />,
        ),
    );

    expect(container.innerHTML).toBe('');
});

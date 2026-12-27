// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import { CodePreview, previewDocument } from '@/components/blocks/code-preview';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.mock('virtual:narvi-preview', () => ({ default: "'</script><b>'" }));

const preview = {
    type: 'site/a',
    built: "'</script><img src=x>'",
    examples: [],
    theme: ':root{--primary:red}</style><script>',
    isDark: true,
};

test('the document of the frame asks nobody for anything, and nothing in it ends a tag early', async () => {
    const page = new DOMParser().parseFromString(
        await previewDocument(preview),
        'text/html',
    );
    const policy = page
        .querySelector('meta[http-equiv]')!
        .getAttribute('content')!;

    expect(policy).toContain("default-src 'none'");
    expect(policy).not.toMatch(/connect-src|https?:|\*|'self'|'unsafe-eval'/);
    expect(page.querySelectorAll('script')).toHaveLength(3);
    expect(page.querySelectorAll('style')).toHaveLength(2);
    expect(page.querySelector('b, img')).toBeNull();
    expect(page.documentElement.className).toBe('dark');
    expect(JSON.parse(page.getElementById('work')!.textContent)).toEqual({
        type: 'site/a',
        built: preview.built,
        examples: [],
    });
});

test('the frame has no origin, and only what it says itself counts', async () => {
    const root = createRoot(
        document.body.appendChild(document.createElement('div')),
    );
    const reports = vi.fn();
    await act(async () =>
        root.render(
            <CodePreview {...preview} width={390} onReport={reports} />,
        ),
    );
    const frame = document.querySelector('iframe')!;
    expect(frame.getAttribute('sandbox')).toBe('allow-scripts');

    const say = (source: Window | null, data: unknown) =>
        act(() =>
            window.dispatchEvent(new MessageEvent('message', { source, data })),
        );
    void say(window, { narvi: 'preview', height: 10, failures: [] });
    void say(frame.contentWindow, null);
    expect(reports).not.toHaveBeenCalled();

    void say(frame.contentWindow, {
        narvi: 'preview',
        height: 99,
        failures: [],
    });
    expect(reports).toHaveBeenCalledWith([]);
    expect(frame.style.height).toBe('99px');
    act(() => root.unmount());
});

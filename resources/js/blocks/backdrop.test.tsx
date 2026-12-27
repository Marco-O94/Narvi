// @vitest-environment jsdom
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import { components } from '@/blocks/components';
import { RenderBlock } from '@/blocks/render';

function draw(type: string, props: Record<string, unknown>) {
    const page = document.createElement('div');
    page.innerHTML = renderToStaticMarkup(
        <RenderBlock
            node={{ type, props, children: [] }}
            components={components}
        />,
    );

    return page.firstElementChild!;
}

test.each(['core/section', 'core/box'])(
    'a photo behind %s is a decoration under a veil with its own text colour',
    (type) => {
        const photo = { backgroundImage: '/a.jpg', background: 'muted' };
        const block = draw(type, photo);
        const image = block.querySelector('img')!;

        expect(image.alt).toBe('');
        expect(image.closest('[aria-hidden=true]')).not.toBeNull();
        expect(image.getAttribute('loading')).toBe('lazy');
        // The veil is the background: that of the block would give the text another colour.
        expect(block.classList).toContain('veil-dark');
        expect(block.classList).not.toContain('bg-muted');
        expect(draw(type, { ...photo, overlay: 'none' }).classList).toContain(
            'bg-muted',
        );

        const plain = draw(type, { background: 'muted', overlay: 'dark' });
        expect(plain.querySelector('img')).toBeNull();
        expect(plain.classList).toContain('bg-muted');
        expect(plain.classList).not.toContain('veil-dark');
    },
);

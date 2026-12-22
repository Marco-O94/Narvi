// @vitest-environment jsdom
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import Page from '@/pages/site/page';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    usePage: () => ({ url: '/' }),
}));

/** The <img> that the public site shows for core/image. */
function show(props: Record<string, unknown>) {
    const container = document.createElement('div');

    container.innerHTML = renderToStaticMarkup(
        <Page
            title="About"
            description={null}
            header={[]}
            blocks={[
                {
                    type: 'core/image',
                    props: { alt: 'A chair', ...props },
                    children: [],
                },
            ]}
            footer={[]}
            images={{
                '/storage/media/chair.jpg': {
                    width: 3000,
                    height: 2000,
                    variants: [
                        { src: '/storage/media/chair-480.webp', width: 480 },
                        { src: '/storage/media/chair-960.webp', width: 960 },
                    ],
                },
                '/storage/media/logo.png': {
                    width: 300,
                    height: 100,
                    variants: [],
                },
            }}
        />,
    );

    const image = container.querySelector('img');

    return Object.fromEntries(
        [
            'src',
            'srcset',
            'sizes',
            'width',
            'height',
            'loading',
            'decoding',
        ].map((name) => [name, image?.getAttribute(name)]),
    );
}

const lazy = { loading: 'lazy', decoding: 'async' };

test('an image of the library offers its smaller copies and its size', () => {
    expect(
        show({ src: '/storage/media/chair.jpg', aspect: 'original' }),
    ).toEqual({
        src: '/storage/media/chair.jpg',
        srcset: '/storage/media/chair-480.webp 480w, /storage/media/chair-960.webp 960w',
        sizes: 'auto, 100vw',
        width: '3000',
        height: '2000',
        ...lazy,
    });
});

test('a cropped image counts only the width that is shown', () => {
    // 3:2 in a square: two thirds of the width.
    expect(
        show({ src: '/storage/media/chair.jpg', aspect: 'square' }).srcset,
    ).toBe(
        '/storage/media/chair-480.webp 320w, /storage/media/chair-960.webp 640w',
    );
    // 3:2 in 16:9 is cropped above and below.
    expect(
        show({ src: '/storage/media/chair.jpg', aspect: 'wide' }).srcset,
    ).toContain('chair-480.webp 480w');
});

test('any other image is loaded from its own address', () => {
    expect(show({ src: '/storage/media/logo.png' })).toEqual({
        src: '/storage/media/logo.png',
        srcset: null,
        sizes: null,
        width: '300',
        height: '100',
        ...lazy,
    });

    for (const src of [
        'https://example.com/storage/media/chair.jpg',
        '/images/chair.jpg',
    ]) {
        expect(show({ src })).toEqual({
            src,
            srcset: null,
            sizes: null,
            width: null,
            height: null,
            ...lazy,
        });
    }
});

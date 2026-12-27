// @vitest-environment jsdom
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import { BlockImage, BlockImagesContext } from '@/lib/block-image';
import Page from '@/pages/site/page';
import Image from '../../../blocks/core/image/index';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    usePage: () => ({ url: '/', props: { errors: {} }, flash: {} }),
}));

/** The <img> that the public site shows for core/image. */
function show(props: Record<string, unknown>, lead?: string) {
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
            lead={lead}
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
            'fetchpriority',
            'decoding',
        ].map((name) => [name, image?.getAttribute(name)]),
    );
}

const lazy = { fetchpriority: null, loading: 'lazy', decoding: 'async' };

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

test('the image at the top of the page is loaded at once, with the widths that the server preloads', () => {
    const src = '/storage/media/chair.jpg';

    expect(show({ src, aspect: 'square' }, src)).toMatchObject({
        srcset: '/storage/media/chair-480.webp 480w, /storage/media/chair-960.webp 960w',
        sizes: '100vw',
        loading: null,
        fetchpriority: 'high',
    });
    expect(show({ src }, '/storage/media/logo.png')).toMatchObject(lazy);
});

test('an image opened in a window takes its width from the window, up to its own', () => {
    const src = '/storage/media/chair.jpg';
    const html = renderToStaticMarkup(
        <BlockImagesContext
            value={{
                [src]: {
                    width: 700,
                    height: 500,
                    variants: [
                        { src: '/storage/media/chair-480.webp', width: 480 },
                    ],
                },
            }}
        >
            <BlockImage src={src} alt="" opened />
        </BlockImagesContext>,
    );

    expect(html).toContain('sizes="min(100vw, 700px)"');
    expect(html).not.toContain('lazy');
});

test('a zoom stays in the frame of the image, and is only for who did not ask for less movement', () => {
    const html = (props: Record<string, unknown>) =>
        renderToStaticMarkup(
            <Image src="/a.jpg" alt="A chair" rounded="md" {...props} />,
        );

    expect(html({})).not.toContain('scale');

    const container = document.createElement('div');
    container.innerHTML = html({ hover: 'zoom' });
    const image = container.querySelector('img')!;

    expect(image.className).toContain('motion-safe:hover:scale-105');
    expect(image.className).not.toMatch(/(^| )hover:scale/);
    expect(image.parentElement!.className).toContain(
        'overflow-hidden rounded-lg',
    );
});

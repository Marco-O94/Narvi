// @vitest-environment jsdom
import type { ReactNode } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import { BlockImagesContext } from '@/lib/block-image';
import Gallery from '../../../blocks/core/gallery';
import Image from '../../../blocks/core/image';
import Quote from '../../../blocks/core/quote';

const src = '/storage/media/chair.jpg';
const plain = { width: 300, height: 200, variants: [] };
const credit = {
    text: 'Studio Oak',
    creator: 'Anna Rossi',
    date: '2025-06-01',
    day: '1 giugno 2025',
    license: 'https://oak.example/license',
};

function show(block: ReactNode, images = {}) {
    const container = document.createElement('div');
    container.innerHTML = renderToStaticMarkup(
        <BlockImagesContext value={images}>{block}</BlockImagesContext>,
    );

    return container;
}

test('an image shows who made it, for people and for search engines, only when the block says so', () => {
    const images = { [src]: { ...plain, credit } };

    for (const block of [
        <Image src={src} alt="" showCredit />,
        <Gallery images={[{ src, alt: '' }]} showCredit />,
        <Gallery images={[{ src, alt: '' }]} enlarge showCredit />,
    ]) {
        const line = show(block, images).querySelector('[itemscope]')!;
        const item = (name: string) =>
            line.querySelector(`[itemprop="${name}"]`);

        expect(line.textContent).toBe('Anna Rossi / Studio Oak, 1 giugno 2025');
        expect(line.closest('button')).toBeNull();
        expect(item('contentUrl')?.getAttribute('href')).toBe(src);
        expect(item('creator')?.textContent).toBe('Anna Rossi');
        expect(item('creditText')?.textContent).toBe('Studio Oak');
        expect(item('license')?.getAttribute('href')).toBe(credit.license);
        expect(item('license')?.getAttribute('rel')).toBe('license noopener');
        expect(item('dateCreated')?.getAttribute('datetime')).toBe(credit.date);
    }

    expect(show(<Image src={src} alt="" />, images).textContent).toBe('');
});

test('an image without a credit prints nothing', () => {
    for (const images of [{ [src]: plain }, {}]) {
        const { textContent, innerHTML } = show(
            <Image src={src} alt="" showCredit />,
            images,
        );

        expect(textContent).toBe('');
        expect(innerHTML).not.toContain('schema.org');
    }
});

test('a quotation links to where its words can be checked', () => {
    const link = (source: string) =>
        show(<Quote text="Great." source={source} />).querySelector('a');

    expect(link('https://www.example.com/reviews?id=1')?.textContent).toBe(
        'example.com',
    );
    expect(link('/press/oak')?.textContent).toBe('/press/oak');
    expect(link('javascript:alert(1)')?.hasAttribute('href')).toBe(false);
});

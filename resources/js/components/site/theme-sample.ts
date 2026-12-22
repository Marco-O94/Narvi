import type { BlockNode } from '@/blocks/render';

const node = (
    type: string,
    props: BlockNode['props'],
    children: BlockNode[] = [],
): BlockNode => ({ type, props, children });

const card = (title: string, text: string) =>
    node('core/card', { title }, [node('core/text', { text })]);

/** A page with everything that a theme changes. */
export const themeSample: BlockNode[] = [
    node('core/section', {}, [
        node('core/heading', { text: 'Made to be used every day', level: 1 }),
        node('core/text', {
            text: 'This is an example page. It shows how titles, texts and buttons look with the theme.',
            size: 'lg',
            tone: 'muted',
        }),
        node('core/button', { label: 'Main button', href: '/' }),
        node('core/button', {
            label: 'Second button',
            href: '/',
            variant: 'outline',
        }),
    ]),
    node('core/section', { background: 'muted' }, [
        node('core/heading', { text: 'Three cards', level: 2 }),
        node('core/columns', { count: 3 }, [
            card('Corners', 'The radius changes how round they are.'),
            card('Space', 'The density changes what is around the text.'),
            card('Fonts', 'One is for titles and one for the rest.'),
        ]),
    ]),
    node('core/section', { background: 'primary' }, [
        node('core/heading', { text: 'A section with the band', level: 2 }),
        node('core/text', {
            text: 'Its text and its button follow the colour of the band.',
            tone: 'muted',
        }),
        node('core/button', { label: 'Main button', href: '/' }),
    ]),
    node('core/section', {}, [
        node('core/heading', { text: 'A list', level: 2 }),
        node('core/list', {
            items: ['A first point', 'A second point', 'A third point'],
            style: 'check',
        }),
    ]),
];

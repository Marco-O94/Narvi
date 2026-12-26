import type { BlockNode } from '@/blocks/render';
import { t } from '@/lib/t';

const node = (
    type: string,
    props: BlockNode['props'],
    children: BlockNode[] = [],
): BlockNode => ({ type, props, children });

const card = (title: string, text: string) =>
    node('core/card', { title }, [node('core/text', { text })]);

/** A page with everything that a theme changes. */
export const themeSample = (): BlockNode[] => [
    node('core/section', {}, [
        node('core/heading', {
            text: t('Made to be used every day'),
            level: 1,
        }),
        node('core/text', {
            text: t(
                'This is an example page. It shows how titles, texts and buttons look with the theme.',
            ),
            size: 'lg',
            tone: 'muted',
        }),
        node('core/button', { label: t('Main button'), href: '/' }),
        node('core/button', {
            label: t('Second button'),
            href: '/',
            variant: 'outline',
        }),
    ]),
    node('core/section', { background: 'muted' }, [
        node('core/heading', { text: t('Three cards'), level: 2 }),
        node('core/columns', { count: 3 }, [
            card(t('Corners'), t('The radius changes how round they are.')),
            card(t('Space'), t('The density changes what is around the text.')),
            card(t('Fonts'), t('One is for titles and one for the rest.')),
        ]),
    ]),
    node('core/section', { background: 'primary' }, [
        node('core/heading', { text: t('A section with the band'), level: 2 }),
        node('core/text', {
            text: t('Its text and its button follow the colour of the band.'),
            tone: 'muted',
        }),
        node('core/button', { label: t('Main button'), href: '/' }),
    ]),
    node('core/section', {}, [
        node('core/heading', { text: t('A list'), level: 2 }),
        node('core/list', {
            items: [
                t('A first point'),
                t('A second point'),
                t('A third point'),
            ],
            style: 'check',
        }),
    ]),
];

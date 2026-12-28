import {
    AlignLeft,
    AppWindow,
    BadgeCheck,
    Blocks,
    CircleHelp,
    CirclePause,
    Columns2,
    FileText,
    Frame,
    GalleryHorizontal,
    Grid2x2,
    Heading,
    Image,
    Images,
    Languages,
    LayoutGrid,
    LayoutTemplate,
    List,
    MapPin,
    Megaphone,
    Menu,
    MousePointerClick,
    PanelRight,
    PanelTop,
    Quote,
    RectangleHorizontal,
    SeparatorHorizontal,
    Shapes,
    Square,
    StretchHorizontal,
    Timer,
    Type,
    UnfoldVertical,
    Video,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { msg, t } from '@/lib/t';

/** The groups of blocks, in the order in which the panel lists them. */
export const blockGroups = [
    'Ready-made sections',
    'Layout',
    'Text',
    'Media',
    'Links and forms',
    'Modules and this site',
] as const;

export type BlockGroup = (typeof blockGroups)[number];

/** How the panel shows a type of block that it knows nothing else about. */
type BlockLook = {
    group: BlockGroup;
    icon: LucideIcon;
    /** How wide a page usually shows it, in pixels: an example is drawn at this width. */
    width: number;
    /** Not a section: its example needs some space around it. */
    padded: boolean;
};

/** In the order in which the panel lists the blocks of a group. */
const looks: Record<
    string,
    [group: BlockGroup, icon: LucideIcon, width: number, padded?: true]
> = {
    'core/hero': ['Ready-made sections', LayoutTemplate, 1152],
    'core/hero-with-image': ['Ready-made sections', PanelRight, 1152],
    'core/feature-grid': ['Ready-made sections', LayoutGrid, 1152],
    'core/call-to-action': ['Ready-made sections', Megaphone, 1152],
    'core/section': ['Layout', RectangleHorizontal, 1152],
    'core/columns': ['Layout', Columns2, 960, true],
    'core/card': ['Layout', Square, 480, true],
    'core/box': ['Layout', Frame, 560, true],
    'core/stack': ['Layout', StretchHorizontal, 560, true],
    'core/grid': ['Layout', Grid2x2, 1152, true],
    'core/tabs': ['Layout', PanelTop, 640, true],
    'core/carousel': ['Layout', GalleryHorizontal, 1152, true],
    'core/dialog': ['Layout', AppWindow, 640, true],
    'core/divider': ['Layout', SeparatorHorizontal, 560, true],
    'core/spacer': ['Layout', UnfoldVertical, 560, true],
    'core/page-content': ['Layout', FileText, 560, true],
    'core/heading': ['Text', Heading, 560, true],
    'core/text': ['Text', AlignLeft, 560, true],
    'core/styled-text': ['Text', Type, 480, true],
    'core/badge': ['Text', BadgeCheck, 400, true],
    'core/list': ['Text', List, 560, true],
    'core/quote': ['Text', Quote, 560, true],
    'core/faq': ['Text', CircleHelp, 560, true],
    'core/countdown': ['Text', Timer, 560, true],
    'core/image': ['Media', Image, 640, true],
    'core/gallery': ['Media', Images, 960, true],
    'core/video': ['Media', Video, 640, true],
    'core/icon': ['Media', Shapes, 400, true],
    'core/map': ['Media', MapPin, 640, true],
    'core/button': ['Links and forms', MousePointerClick, 400, true],
    'core/nav': ['Links and forms', Menu, 640, true],
    'core/motion-toggle': ['Links and forms', CirclePause, 400, true],
    'core/language-switch': ['Links and forms', Languages, 400, true],
};

export function blockLook(type: string): BlockLook {
    const [group, icon, width, padded = false] = Object.hasOwn(looks, type)
        ? looks[type]
        : (['Modules and this site', Blocks, 1152] as const);

    return { group, icon, width, padded };
}

const order = Object.keys(looks);

/** The blocks under the group each is in, in the order of the groups, without the empty ones. */
export const groupBlocks = <T extends { type: string }>(blocks: T[]) =>
    blockGroups
        .map((title) => ({
            title,
            blocks: blocks
                .filter(({ type }) => blockLook(type).group === title)
                .sort((a, b) => order.indexOf(a.type) - order.indexOf(b.type)),
        }))
        .filter(({ blocks }) => blocks.length > 0);

const wordsOf = (text: string): string[] =>
    text.toLowerCase().match(/[\p{L}\p{N}]+/gu) ?? [];

/**
 * The groups of what a search finds: first the blocks with the text in their name, then those that say its words in their
 * description. Only whole words there: "test" is not in "latest".
 */
export function findBlocks<
    T extends { type: string; title: string; description: string },
>(blocks: T[], search: string) {
    const text = search.trim().toLowerCase();
    const words = wordsOf(text);
    const isNamed = ({ type, title }: T) =>
        // The namespace only for who writes it: every block of Narvi is of "core".
        `${t(title)} ${text.includes('/') ? type : type.split('/')[1]}`
            .toLowerCase()
            .includes(text);
    const isTold = ({ description }: T) => {
        const said = wordsOf(inSentences(description));

        return words.length > 0 && words.every((word) => said.includes(word));
    };
    const told = groupBlocks(
        blocks.filter((block) => !isNamed(block) && isTold(block)),
    ).flatMap(({ blocks }) => blocks);

    return [
        ...groupBlocks(blocks.filter(isNamed)),
        ...(told.length > 0
            ? [{ title: msg('In the description'), blocks: told }]
            : []),
    ];
}

const startOf = (text: string) => /^.*?[.!?](?=\s|$)/s.exec(text)?.[0] ?? text;

/** What a block is, without how to use it, in the language of the panel. Its text is translated whole or sentence by sentence: see inSentences(). */
export function firstSentence(text: string) {
    const whole = t(text);

    return whole === text ? t(startOf(text)) : startOf(whole);
}

/** A description of a block or of a setting, in the language of the panel: translated whole, or else each sentence as a text of its own. */
export function inSentences(text: string) {
    const whole = t(text);

    return whole === text ? text.replace(sentences, (one) => t(one)) : whole;
}

const sentences = /\S.*?(?:[.!?](?=\s|$)|$)/gs;

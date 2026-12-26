import {
    AlignLeft,
    BadgeCheck,
    Blocks,
    CircleHelp,
    Columns2,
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

/** The groups of blocks, in the order in which the panel lists them. */
export const blockGroups = [
    {
        title: 'Ready-made sections',
        description: 'Whole parts of a page. Add one and change its text.',
    },
    {
        title: 'Layout',
        description: 'What holds other blocks and gives them their place.',
    },
    { title: 'Text', description: 'What visitors read.' },
    { title: 'Media', description: 'Pictures, films and maps.' },
    { title: 'Links and forms', description: 'What visitors press.' },
    {
        title: 'Modules and this site',
        description: 'What the modules add, and what is made for this site.',
    },
] as const;

export type BlockGroup = (typeof blockGroups)[number]['title'];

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
    'core/divider': ['Layout', SeparatorHorizontal, 560, true],
    'core/spacer': ['Layout', UnfoldVertical, 560, true],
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
        .map((group) => ({
            ...group,
            blocks: blocks
                .filter(({ type }) => blockLook(type).group === group.title)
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
        `${title} ${text.includes('/') ? type : type.split('/')[1]}`
            .toLowerCase()
            .includes(text);
    const isTold = ({ description }: T) => {
        const said = wordsOf(description);

        return words.length > 0 && words.every((word) => said.includes(word));
    };
    const told = groupBlocks(
        blocks.filter((block) => !isNamed(block) && isTold(block)),
    ).flatMap(({ blocks }) => blocks);

    return [
        ...groupBlocks(blocks.filter(isNamed)),
        ...(told.length > 0
            ? [
                  {
                      title: 'In the description',
                      description: `Other blocks that speak of “${search.trim()}”.`,
                      blocks: told,
                  },
              ]
            : []),
    ];
}

/** What a block is, without how to use it. */
export const firstSentence = (text: string) =>
    /^.*?[.!?](?=\s|$)/s.exec(text)?.[0] ?? text;

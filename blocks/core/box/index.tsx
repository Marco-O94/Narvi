import type { ReactNode } from 'react';
import { Reveal } from '@/blocks/movement';
import { Backdrop } from '@/components/ui/backdrop';
import { own } from '@/lib/own';

const backgrounds = {
    none: '',
    card: 'bg-card',
    muted: 'bg-muted',
    primary: 'band',
};

// Each is a surface with its own text colours, in resources/css/app.css.
const overlays = {
    none: '',
    light: 'veil-light',
    dark: 'veil-dark',
    primary: 'veil-primary',
};

// The content stays over the photo, and an open menu over the next block that has one.
const photo = 'relative isolate has-[nav_details[open]]:z-10';

const heights = {
    none: '',
    half: 'min-h-[50svh]',
    most: 'min-h-[80svh]',
    screen: 'min-h-svh',
};

const contentPositions = {
    start: '',
    center: 'justify-center',
    end: 'justify-end',
};

const borders = {
    none: '',
    // Of the colour of the text: the usual border hardly shows on a muted background.
    default: 'border border-current/20',
    // As wide as the other one, so that the content of the boxes beside it stays in line.
    highlight: 'border border-highlight inset-ring inset-ring-highlight',
};

const corners = {
    none: '',
    sm: 'rounded-sm',
    md: 'rounded-md',
    lg: 'rounded-lg',
};

const shadows = { none: '', sm: 'shadow-card', md: 'shadow-raised' };

const paddings = {
    none: '',
    xs: 'p-[calc(--spacing(2)*var(--density))]',
    sm: 'p-[calc(--spacing(4)*var(--density))]',
    md: 'p-[calc(--spacing(7)*var(--density))]',
    lg: 'p-[calc(--spacing(9)*var(--density))]',
    xl: 'p-[calc(--spacing(9)*var(--density))] @2xl:p-[calc(--spacing(14)*var(--density))]',
};

const gaps = {
    none: '',
    xs: 'gap-[calc(--spacing(1)*var(--density))]',
    sm: 'gap-[calc(--spacing(2)*var(--density))]',
    md: 'gap-[calc(--spacing(4)*var(--density))]',
    lg: 'gap-[calc(--spacing(8)*var(--density))]',
    xl: 'gap-[calc(--spacing(14)*var(--density))]',
};

const widths = {
    auto: '',
    xs: 'w-full max-w-32',
    sm: 'w-full max-w-64',
    md: 'w-full max-w-96',
    lg: 'w-full max-w-xl',
    xl: 'w-full max-w-3xl',
};

const positions = { start: '', center: 'mx-auto', end: 'ms-auto' };

const columns = {
    one: '',
    two: '@2xl:col-span-2',
    three: '@2xl:col-span-2 @5xl:col-span-3',
    all: 'col-span-full',
};

const rows = { 1: '', 2: '@2xl:row-span-2' };

type Props = {
    background?: keyof typeof backgrounds;
    backgroundImage?: string;
    overlay?: keyof typeof overlays;
    minHeight?: keyof typeof heights;
    contentPosition?: keyof typeof contentPositions;
    border?: keyof typeof borders;
    rounded?: keyof typeof corners;
    shadow?: keyof typeof shadows;
    padding?: keyof typeof paddings;
    gap?: keyof typeof gaps;
    width?: keyof typeof widths;
    position?: keyof typeof positions;
    columnSpan?: keyof typeof columns;
    rowSpan?: keyof typeof rows;
    anchor?: string;
    reveal?: 'none' | 'fade' | 'rise';
    children?: ReactNode;
};

export default function Box({
    background = 'none',
    backgroundImage,
    overlay = 'dark',
    minHeight = 'none',
    contentPosition = 'start',
    border = 'none',
    rounded = 'none',
    shadow = 'none',
    padding = 'none',
    gap = 'md',
    width = 'auto',
    position = 'start',
    columnSpan = 'one',
    rowSpan = 1,
    anchor,
    reveal = 'none',
    children,
}: Props) {
    return (
        // The gap is the only space between the children: their own margins go. A last button stays at the bottom of boxes
        // that a row makes equally high.
        <Reveal
            effect={reveal}
            id={anchor}
            className={`flex min-w-0 scroll-mt-12 flex-col *:my-0! ${minHeight === 'none' && contentPosition === 'start' ? '[&>:is(a,[data-action]):last-child]:mt-auto!' : ''} ${backgroundImage && overlay !== 'none' ? own(overlays, overlay) : own(backgrounds, background)} ${backgroundImage ? photo : ''} ${own(borders, border)} ${own(corners, rounded)} ${rounded !== 'none' && padding === 'none' ? 'overflow-hidden' : ''} ${own(shadows, shadow)} ${own(paddings, padding)} ${own(gaps, gap)} ${own(widths, width)} ${own(positions, position)} ${own(columns, columnSpan)} ${own(rows, rowSpan)} ${own(heights, minHeight)} ${own(contentPositions, contentPosition)}`}
        >
            {backgroundImage && (
                <Backdrop image={backgroundImage} overlay={overlay} />
            )}
            {children}
        </Reveal>
    );
}

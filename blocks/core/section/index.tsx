import type { ReactNode } from 'react';
import { Reveal } from '@/blocks/movement';
import { Backdrop } from '@/components/ui/backdrop';
import { own } from '@/lib/own';

const widths = {
    narrow: 'max-w-2xl',
    wide: 'max-w-6xl',
    full: 'max-w-none',
    bleed: 'max-w-none',
};

// Above the first section of a page there is only the header, so a spacious theme adds nothing there.
const paddings = {
    none: '',
    sm: 'px-5 py-[calc(--spacing(5)*var(--density))] @2xl:px-8',
    md: 'px-5 py-[calc(--spacing(14)*var(--density))] @2xl:px-8 @2xl:py-[calc(--spacing(20)*var(--density))] [main>&:first-child]:pt-[calc(--spacing(14)*min(1,var(--density)))] @2xl:[main>&:first-child]:pt-[calc(--spacing(20)*min(1,var(--density)))]',
    lg: 'px-5 py-[calc(--spacing(20)*var(--density))] @2xl:px-8 @2xl:py-[calc(--spacing(28)*var(--density))] [main>&:first-child]:pt-[calc(--spacing(20)*min(1,var(--density)))] @2xl:[main>&:first-child]:pt-[calc(--spacing(28)*min(1,var(--density)))]',
};

const backgrounds = {
    none: '',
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

type Props = {
    width?: keyof typeof widths;
    padding?: keyof typeof paddings;
    background?: keyof typeof backgrounds;
    backgroundImage?: string;
    overlay?: keyof typeof overlays;
    minHeight?: keyof typeof heights;
    contentPosition?: keyof typeof contentPositions;
    reveal?: 'none' | 'fade' | 'rise';
    children?: ReactNode;
};

export default function Section({
    width = 'wide',
    padding = 'md',
    background = 'none',
    backgroundImage,
    overlay: veil,
    minHeight = 'none',
    contentPosition = 'start',
    reveal = 'none',
    children,
}: Props) {
    // The blocks inside draw all of it, so nothing is added that they did not ask for.
    const isBleed = width === 'bleed';
    const overlay = veil ?? (isBleed ? 'none' : 'dark');

    return (
        <section
            className={`${own(paddings, isBleed ? 'none' : padding)} ${backgroundImage && overlay !== 'none' ? own(overlays, overlay) : own(backgrounds, background)} ${backgroundImage ? photo : ''} ${minHeight !== 'none' ? 'flex flex-col' : ''} ${own(heights, minHeight)} ${own(contentPositions, contentPosition)}`}
        >
            {backgroundImage && (
                <Backdrop image={backgroundImage} overlay={overlay} />
            )}
            <Reveal
                effect={reveal}
                className={`mx-auto flex w-full flex-col ${isBleed ? '' : 'gap-[calc(--spacing(5)*var(--density))]'} ${own(widths, width)}`}
            >
                {children}
            </Reveal>
        </section>
    );
}

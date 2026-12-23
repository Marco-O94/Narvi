import type { ReactNode } from 'react';
import { Carousel as Slides } from '@/components/ui/carousel';
import { own } from '@/lib/own';

// A slide counts the space beside it in its width, so that whole slides fill the row.
const gaps = {
    // No room for the focus outlines either: the edge of the next slide would show in it.
    none: '[--slide-gap:0rem] m-0 p-0 scroll-px-0',
    sm: '[--slide-gap:calc(--spacing(4)*var(--density))]',
    md: '[--slide-gap:calc(--spacing(6)*var(--density))]',
    lg: '[--slide-gap:calc(--spacing(10)*var(--density))]',
};

// On a phone the edge of the next slide says that there is more.
const widths = {
    one: 'basis-full',
    two: 'basis-[85%] @2xl:basis-[calc((100%-var(--slide-gap))/2)]',
    three: 'basis-[85%] @2xl:basis-[calc((100%-var(--slide-gap))/2)] @5xl:basis-[calc((100%-2*var(--slide-gap))/3)]',
};

type Props = {
    label: string;
    show?: keyof typeof widths;
    gap?: keyof typeof gaps;
    previousLabel?: string;
    nextLabel?: string;
    children?: ReactNode;
};

export default function Carousel({
    label,
    show = 'one',
    gap = 'md',
    previousLabel = 'Previous',
    nextLabel = 'Next',
    children,
}: Props) {
    return (
        <Slides
            label={label}
            previousLabel={previousLabel}
            nextLabel={nextLabel}
            className={`gap-(--slide-gap) ${own(gaps, gap)}`}
            slideClassName={own(widths, show)}
        >
            {children}
        </Slides>
    );
}

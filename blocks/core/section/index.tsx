import type { ReactNode } from 'react';
import { own } from '@/lib/own';

const widths = {
    narrow: 'max-w-2xl',
    wide: 'max-w-6xl',
    full: 'max-w-none',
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

type Props = {
    width?: keyof typeof widths;
    padding?: keyof typeof paddings;
    background?: keyof typeof backgrounds;
    children?: ReactNode;
};

export default function Section({
    width = 'wide',
    padding = 'md',
    background = 'none',
    children,
}: Props) {
    return (
        <section
            className={`${own(paddings, padding)} ${own(backgrounds, background)}`}
        >
            <div
                className={`mx-auto flex flex-col gap-[calc(--spacing(5)*var(--density))] ${own(widths, width)}`}
            >
                {children}
            </div>
        </section>
    );
}

import type { ReactNode } from 'react';
import { own } from '@/lib/own';

const gaps = {
    none: '',
    xs: 'gap-[calc(--spacing(1)*var(--density))]',
    sm: 'gap-[calc(--spacing(2)*var(--density))]',
    md: 'gap-[calc(--spacing(4)*var(--density))]',
    lg: 'gap-[calc(--spacing(8)*var(--density))]',
    xl: 'gap-[calc(--spacing(14)*var(--density))]',
};

// The lines of a row that wraps are one group, so they are closer than its blocks.
const rowGaps = {
    none: '',
    xs: 'gap-[calc(--spacing(1)*var(--density))]',
    sm: 'gap-[calc(--spacing(2)*var(--density))]',
    md: 'gap-[calc(--spacing(4)*var(--density))]',
    lg: 'gap-x-[calc(--spacing(8)*var(--density))] gap-y-[calc(--spacing(4)*var(--density))]',
    xl: 'gap-x-[calc(--spacing(14)*var(--density))] gap-y-[calc(--spacing(5)*var(--density))]',
};

const aligns = {
    start: 'items-start',
    center: 'items-center',
    end: 'items-end',
    stretch: 'items-stretch',
    baseline: 'items-baseline',
};

const justifies = {
    start: '',
    center: 'justify-center',
    end: 'justify-end',
    between: 'justify-between',
};

// With less room than the minimum, the others go to the next line.
const grows = {
    none: '',
    first: '[&>*:first-child]:min-w-32 [&>*:first-child]:flex-1',
    last: '[&>*:last-child]:min-w-32 [&>*:last-child]:flex-1',
    all: '*:flex-1',
};

type Props = {
    direction?: 'column' | 'row';
    gap?: keyof typeof gaps;
    align?: keyof typeof aligns;
    justify?: keyof typeof justifies;
    grow?: keyof typeof grows;
    collapse?: boolean;
    children?: ReactNode;
};

export default function Stack({
    direction = 'column',
    gap = 'md',
    align,
    justify = 'start',
    grow = 'none',
    collapse = false,
    children,
}: Props) {
    const row = direction === 'row';
    const unaligned = !row
        ? 'items-stretch'
        : collapse
          ? 'items-stretch @2xl:items-center'
          : 'items-center';
    // A text is as wide as the space there is, and in a row that would push the others to the next line.
    const flow = !row
        ? 'flex-col'
        : collapse
          ? 'flex-col @2xl:flex-row @2xl:flex-wrap @2xl:*:w-auto'
          : 'flex-wrap *:w-auto';

    return (
        // The gap is the only space between the children: their own margins go.
        <div
            className={`flex min-w-0 *:my-0! *:min-w-0 ${flow} ${row && !collapse ? own(rowGaps, gap) : own(gaps, gap)} ${align ? own(aligns, align) : unaligned} ${own(justifies, justify)} ${row ? own(grows, grow) : ''}`}
        >
            {children}
        </div>
    );
}

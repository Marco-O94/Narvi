import type { ReactNode } from 'react';
import { own } from '@/lib/own';

// Two columns would leave the third of three blocks alone beside an empty half.
const threeInOneColumn =
    '@2xl:@max-5xl:has-[>:nth-child(3):last-child]:grid-cols-1 @2xl:@max-5xl:has-[>:nth-child(3):last-child]:*:col-span-full';

const columnCounts = {
    halves: '@2xl:grid-cols-2',
    thirds: `@2xl:grid-cols-2 @5xl:grid-cols-3 ${threeInOneColumn}`,
    quarters: '@2xl:grid-cols-2 @5xl:grid-cols-4',
    sixths: '@2xl:grid-cols-3 @5xl:grid-cols-6',
    'one-two': '@2xl:grid-cols-[1fr_2fr]',
    'two-one': '@2xl:grid-cols-[2fr_1fr]',
    'two-three': '@2xl:grid-cols-[2fr_3fr]',
    'three-two': '@2xl:grid-cols-[3fr_2fr]',
};

const largeCounts = {
    halves: '@5xl:grid-cols-2',
    thirds: '@5xl:grid-cols-3',
    quarters: '@5xl:grid-cols-4',
    sixths: '@5xl:grid-cols-6',
    'one-two': '@5xl:grid-cols-[1fr_2fr]',
    'two-one': '@5xl:grid-cols-[2fr_1fr]',
    'two-three': '@5xl:grid-cols-[2fr_3fr]',
    'three-two': '@5xl:grid-cols-[3fr_2fr]',
};

const tabletCounts = {
    // A box that takes two columns would add one.
    1: '@2xl:grid-cols-1 @2xl:@max-5xl:*:col-span-full',
    2: '@2xl:grid-cols-2',
    3: '@2xl:grid-cols-3',
};

const phoneCounts = { 1: '', 2: 'grid-cols-2' };

const gaps = {
    none: '',
    xs: 'gap-[calc(--spacing(1)*var(--density))]',
    sm: 'gap-[calc(--spacing(4)*var(--density))]',
    md: 'gap-[calc(--spacing(6)*var(--density))]',
    lg: 'gap-[calc(--spacing(10)*var(--density))]',
    xl: 'gap-[calc(--spacing(10)*var(--density))] @5xl:gap-[calc(--spacing(16)*var(--density))]',
};

const aligns = {
    stretch: 'items-stretch',
    start: 'items-start',
    center: 'items-center',
    end: 'items-end',
};

type Props = {
    columns?: keyof typeof columnCounts;
    phoneColumns?: keyof typeof phoneCounts;
    tabletColumns?: keyof typeof tabletCounts;
    gap?: keyof typeof gaps;
    align?: keyof typeof aligns;
    children?: ReactNode;
};

export default function Grid({
    columns = 'halves',
    phoneColumns = 1,
    tabletColumns,
    gap = 'md',
    align = 'stretch',
    children,
}: Props) {
    return (
        // Without min-w-0 a wide child would stretch its column out of the page. The gap is the only space between the
        // children: their own margins go.
        <div
            className={`grid *:my-0! *:min-w-0 not-first:mt-5 ${own(phoneCounts, phoneColumns)} ${tabletColumns ? `${own(tabletCounts, tabletColumns)} ${own(largeCounts, columns)}` : own(columnCounts, columns)} ${own(gaps, gap)} ${own(aligns, align)}`}
        >
            {children}
        </div>
    );
}

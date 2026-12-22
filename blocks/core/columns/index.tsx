import type { ReactNode } from 'react';
import { own } from '@/lib/own';

const counts = {
    // Text beside an image, a menu or a button is centred against it. A menu that comes last, as in the header of a site,
    // and a button after a group of text go to the end of the row.
    2: 'has-[>:is(figure,nav,a,button)]:items-center @2xl:grid-cols-2 @2xl:[&>nav:last-child]:justify-self-end @2xl:[&>section+a]:justify-self-end',
    3: '@2xl:grid-cols-2 @5xl:grid-cols-3',
    4: '@2xl:grid-cols-2 @5xl:grid-cols-4',
};

const gaps = {
    sm: 'gap-[calc(--spacing(4)*var(--density))]',
    md: 'gap-[calc(--spacing(6)*var(--density))]',
    lg: 'gap-[calc(--spacing(10)*var(--density))] @5xl:gap-[calc(--spacing(16)*var(--density))]',
};

type Props = {
    count?: keyof typeof counts;
    gap?: keyof typeof gaps;
    children?: ReactNode;
};

export default function Columns({ count = 2, gap = 'md', children }: Props) {
    return (
        // Without min-w-0 a wide child would stretch its column out of the page. The top margin that a child has when it
        // follows another would push it down in its row.
        <div
            className={`grid *:mt-0! *:min-w-0 not-first:mt-5 ${own(counts, count)} ${own(gaps, gap)}`}
        >
            {children}
        </div>
    );
}

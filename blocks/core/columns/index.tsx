import type { ReactNode } from 'react';
import { own } from '@/lib/own';

const counts = {
    2: 'sm:grid-cols-2',
    3: 'sm:grid-cols-2 lg:grid-cols-3',
    4: 'sm:grid-cols-2 lg:grid-cols-4',
};

const gaps = {
    sm: 'gap-4',
    md: 'gap-8',
    lg: 'gap-12',
};

type Props = {
    count?: keyof typeof counts;
    gap?: keyof typeof gaps;
    children?: ReactNode;
};

export default function Columns({ count = 2, gap = 'md', children }: Props) {
    return (
        // Without min-w-0 a wide child would stretch its column out of the page.
        <div
            className={`grid *:min-w-0 ${own(counts, count)} ${own(gaps, gap)}`}
        >
            {children}
        </div>
    );
}

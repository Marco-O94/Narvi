import type { ReactNode } from 'react';
import { BlockText } from '@/lib/block-text';
import { own } from '@/lib/own';

const tones = {
    default: 'border bg-card',
    muted: 'bg-muted',
    primary: 'band',
};

const paddings = {
    sm: 'gap-[calc(--spacing(2)*var(--density))] p-[calc(--spacing(5)*var(--density))]',
    md: 'gap-[calc(--spacing(3)*var(--density))] p-[calc(--spacing(7)*var(--density))]',
    lg: 'gap-[calc(--spacing(4)*var(--density))] p-[calc(--spacing(9)*var(--density))]',
};

type Props = {
    title?: string;
    tone?: keyof typeof tones;
    padding?: keyof typeof paddings;
    children?: ReactNode;
};

export default function Card({
    title,
    tone = 'default',
    padding = 'md',
    children,
}: Props) {
    return (
        // A row makes its cards equally high: a last button stays at the bottom of each.
        <div
            className={`flex flex-col rounded-lg [&>:is(a,[data-action]):last-child]:mt-auto ${own(tones, tone)} ${own(paddings, padding)}`}
        >
            {title && (
                <h3 className="text-xl/7 font-semibold text-balance wrap-break-word">
                    <BlockText at="title" value={title} />
                </h3>
            )}
            {children}
        </div>
    );
}

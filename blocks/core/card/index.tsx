import type { ReactNode } from 'react';
import { own } from '@/lib/own';

const tones = {
    default: 'border bg-card',
    muted: 'bg-muted',
    primary: 'band',
};

const paddings = {
    sm: 'gap-2 p-5',
    md: 'gap-3 p-7',
    lg: 'gap-4 p-9',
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
            className={`flex flex-col rounded-lg [&>a:last-child]:mt-auto ${own(tones, tone)} ${own(paddings, padding)}`}
        >
            {title && (
                <h3 className="text-xl/7 font-semibold text-balance wrap-break-word">
                    {title}
                </h3>
            )}
            {children}
        </div>
    );
}

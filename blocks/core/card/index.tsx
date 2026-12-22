import type { ReactNode } from 'react';
import { own } from '@/lib/own';

const tones = {
    default: 'border bg-card text-card-foreground',
    muted: 'bg-muted text-foreground',
    primary: 'bg-primary text-primary-foreground',
};

const paddings = {
    sm: 'gap-2 p-4',
    md: 'gap-3 p-6',
    lg: 'gap-4 p-8',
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
        <div
            className={`flex flex-col rounded-lg ${own(tones, tone)} ${own(paddings, padding)}`}
        >
            {title && (
                <h3 className="text-xl font-semibold text-balance wrap-break-word">
                    {title}
                </h3>
            )}
            {children}
        </div>
    );
}

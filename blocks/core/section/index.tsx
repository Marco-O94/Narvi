import type { ReactNode } from 'react';
import { own } from '@/lib/own';

const widths = {
    narrow: 'max-w-2xl',
    wide: 'max-w-6xl',
    full: 'max-w-none',
};

const paddings = {
    none: '',
    sm: 'px-4 py-6 sm:px-6',
    md: 'px-4 py-12 sm:px-6',
    lg: 'px-4 py-16 sm:px-6 sm:py-24',
};

const backgrounds = {
    none: '',
    muted: 'bg-muted text-foreground',
    primary: 'bg-primary text-primary-foreground',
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
                className={`mx-auto flex flex-col gap-6 ${own(widths, width)}`}
            >
                {children}
            </div>
        </section>
    );
}

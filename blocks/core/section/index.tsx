import type { ReactNode } from 'react';
import { own } from '@/lib/own';

const widths = {
    narrow: 'max-w-2xl',
    wide: 'max-w-6xl',
    full: 'max-w-none',
};

const paddings = {
    none: '',
    sm: 'px-5 py-5 @2xl:px-8',
    md: 'px-5 py-14 @2xl:px-8 @2xl:py-20',
    lg: 'px-5 py-20 @2xl:px-8 @2xl:py-28',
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
                className={`mx-auto flex flex-col gap-5 ${own(widths, width)}`}
            >
                {children}
            </div>
        </section>
    );
}

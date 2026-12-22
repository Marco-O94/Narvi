import { own } from '@/lib/own';

const sizes = {
    1: 'text-4xl font-semibold tracking-tight sm:text-5xl',
    2: 'text-3xl font-semibold tracking-tight',
    3: 'text-2xl font-semibold',
    4: 'text-xl font-semibold',
    5: 'text-lg font-semibold',
    6: 'text-base font-semibold',
};

const aligns = {
    start: 'text-start',
    center: 'text-center',
    end: 'text-end',
};

type Props = {
    text: string;
    level: keyof typeof sizes;
    align?: keyof typeof aligns;
};

export default function Heading({ text, level, align = 'start' }: Props) {
    const Tag = `h${level}` as const;

    return (
        <Tag
            className={`text-balance wrap-break-word ${own(sizes, level)} ${own(aligns, align)}`}
        >
            {text}
        </Tag>
    );
}

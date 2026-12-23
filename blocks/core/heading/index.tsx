import { BlockText } from '@/lib/block-text';
import { own } from '@/lib/own';

const sizes = {
    1: 'max-w-[20ch] text-4xl/[1.1] tracking-[-0.03em] @2xl:text-5xl/[1.08] @5xl:text-6xl/[1.05]',
    2: 'max-w-[28ch] text-3xl/[1.15] tracking-tight @5xl:text-4xl/[1.15]',
    3: 'text-xl/7',
    4: 'text-lg/7',
    5: 'text-base/6',
    6: 'text-base/6',
};

const aligns = {
    start: 'text-start',
    center: 'mx-auto text-center',
    end: 'ms-auto text-end',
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
            className={`w-full font-semibold text-balance wrap-break-word not-first:mt-6 ${own(sizes, level)} ${own(aligns, align)}`}
        >
            <BlockText at="text" value={text} />
        </Tag>
    );
}

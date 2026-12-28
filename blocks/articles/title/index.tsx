type Props = {
    level?: 1 | 2;
    align?: 'start' | 'center';
    data: { level: number; text: string };
};

// The title is the outermost element: a byline above it looks for the h1 that follows.
export default function Title({ level = 1, align = 'start', data }: Props) {
    const Tag = `h${level}` as const;

    return (
        <Tag
            className={`w-full font-semibold text-balance wrap-break-word not-first:mt-6 ${
                level === 1
                    ? 'max-w-[20ch] text-4xl/[1.1] tracking-[-0.03em] @2xl:text-5xl/[1.08] @5xl:text-6xl/[1.05]'
                    : 'max-w-[28ch] text-3xl/[1.15] tracking-tight @5xl:text-4xl/[1.15]'
            } ${align === 'center' ? 'mx-auto text-center' : 'text-start'}`}
        >
            {data.text}
        </Tag>
    );
}

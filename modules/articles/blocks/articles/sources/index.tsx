import { BlockText } from '@/lib/block-text';
import { safeUrl } from '@/lib/safe-url';

type Props = {
    title?: string;
    level?: 2 | 3 | 4;
    data: { sources: { title: string; url?: string; address?: string }[] };
};

export default function Sources({ title = 'Sources', level = 2, data }: Props) {
    const Title = `h${level}` as const;

    return (
        <div className="wrap-break-word">
            <Title className="text-xl/7 font-semibold text-balance">
                <BlockText at="title" value={title} />
            </Title>
            <ol className="mt-3 list-decimal space-y-2 ps-7 text-base/7">
                {data.sources.map(({ title, url, address }, index) => (
                    // The same source may be named twice, for two of its parts.
                    // eslint-disable-next-line react/no-array-index-key
                    <li key={index}>
                        {url ? (
                            <a
                                href={safeUrl(url)}
                                className="underline underline-offset-4"
                            >
                                {title}
                            </a>
                        ) : (
                            `${title}, ${address}`
                        )}
                    </li>
                ))}
            </ol>
        </div>
    );
}

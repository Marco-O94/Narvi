import { BlockText } from '@/lib/block-text';
import { safeUrl } from '@/lib/safe-url';

type Props = {
    title?: string;
    level?: 2 | 3 | 4;
    data: {
        sources: {
            title: string;
            url?: string;
            host?: string;
            address?: string;
        }[];
    };
};

export default function Sources({ title = 'Sources', level = 2, data }: Props) {
    const Title = `h${level}` as const;

    return (
        <div className="wrap-break-word not-first:mt-6">
            <Title className="border-b pb-2 text-lg/7 font-semibold tracking-tight text-balance">
                <BlockText at="title" value={title} />
            </Title>
            <ol role="list">
                {data.sources.map(({ title, url, host, address }, index) => (
                    // The same source may be named twice, for two of its parts.
                    // eslint-disable-next-line react/no-array-index-key
                    <li key={index} className="flex gap-3 border-b py-3">
                        <span
                            aria-hidden="true"
                            className="min-w-5 shrink-0 text-sm/6 text-current/80 tabular-nums"
                        >
                            {index + 1}
                        </span>
                        <div className="min-w-0 flex-1">
                            <p className="text-base/6 font-medium">
                                {url ? (
                                    <a
                                        href={safeUrl(url)}
                                        className="underline underline-offset-4"
                                    >
                                        {title}
                                    </a>
                                ) : (
                                    title
                                )}
                            </p>
                            <p className="text-sm/5 text-current/80">
                                {host ?? address}
                            </p>
                        </div>
                    </li>
                ))}
            </ol>
        </div>
    );
}

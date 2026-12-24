import { BlockImage } from '@/lib/block-image';
import { own } from '@/lib/own';
import { safeUrl } from '@/lib/safe-url';

const layouts = {
    list: 'gap-10',
    grid: 'gap-x-8 gap-y-12 @2xl:grid-cols-2 @5xl:grid-cols-3',
};

type Article = {
    title: string;
    href: string;
    description?: string;
    image?: string;
    author?: string;
    date?: string;
    day?: string;
};

type Part = { label: string; href: string };

type Props = {
    category?: string;
    language?: string;
    order?: 'newest' | 'updated' | 'oldest';
    count?: number;
    paging?: boolean;
    layout?: keyof typeof layouts;
    showImages?: boolean;
    level?: 2 | 3 | 4;
    emptyText?: string;
    previousLabel?: string;
    nextLabel?: string;
    pagesLabel?: string;
    data: {
        articles: Article[];
        page: number;
        pages: number;
        previous?: Part;
        next?: Part;
    };
};

const link =
    'inline-flex min-h-11 items-center font-semibold underline underline-offset-4';

// The labels of the two links come back with the answer, next to where they lead.
export default function Articles({
    layout = 'list',
    level = 3,
    emptyText = 'No articles yet.',
    pagesLabel = 'Pages of the list',
    data,
}: Props) {
    const Title = `h${level}` as const;

    if (data.articles.length === 0) {
        return <p className="text-current/80">{emptyText}</p>;
    }

    return (
        <div>
            <ul role="list" className={`grid ${own(layouts, layout)}`}>
                {data.articles.map(
                    ({
                        title,
                        href,
                        description,
                        image,
                        author,
                        date,
                        day,
                    }) => (
                        <li key={href} className="min-w-0 wrap-break-word">
                            {image && (
                                <BlockImage
                                    src={image}
                                    alt=""
                                    frame={1.91}
                                    className="mb-4 aspect-[1.91] w-full rounded-lg object-cover"
                                />
                            )}
                            <Title className="text-xl/7 font-semibold text-balance">
                                <a
                                    href={safeUrl(href)}
                                    className="underline-offset-4 hover:underline"
                                >
                                    {title}
                                </a>
                            </Title>
                            {description && (
                                <p className="mt-2 text-base/7">
                                    {description}
                                </p>
                            )}
                            {(day || author) && (
                                <p className="mt-2 text-sm/6 text-current/80">
                                    {day && <time dateTime={date}>{day}</time>}
                                    {day && author && ' · '}
                                    {author}
                                </p>
                            )}
                        </li>
                    ),
                )}
            </ul>
            {data.pages > 1 && (
                <nav
                    aria-label={pagesLabel}
                    className="mt-10 flex flex-wrap items-center gap-x-6 gap-y-2"
                >
                    {data.previous && (
                        <a href={safeUrl(data.previous.href)} className={link}>
                            {data.previous.label}
                        </a>
                    )}
                    <span>
                        {data.page} / {data.pages}
                    </span>
                    {data.next && (
                        <a href={safeUrl(data.next.href)} className={link}>
                            {data.next.label}
                        </a>
                    )}
                </nav>
            )}
        </div>
    );
}

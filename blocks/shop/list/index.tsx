import { BlockImage } from '@/lib/block-image';
import { safeUrl } from '@/lib/safe-url';

type Part = { label: string; href: string };

type Props = {
    category?: string;
    order?: 'newest' | 'name' | 'cheapest' | 'dearest';
    count?: number;
    paging?: boolean;
    level?: 2 | 3 | 4;
    data: {
        products: {
            title: string;
            href: string;
            image?: string;
            price: string;
            availability?: string;
        }[];
        empty: string;
        page: number;
        pages: number;
        pagesLabel: string;
        previous?: Part;
        next?: Part;
    };
};

const link =
    'inline-flex min-h-11 items-center font-semibold underline underline-offset-4';

export default function Products({ level = 3, data }: Props) {
    const Title = `h${level}` as const;

    if (data.products.length === 0) {
        return <p className="text-current/80">{data.empty}</p>;
    }

    return (
        <div>
            <ul
                role="list"
                className="grid grid-cols-2 gap-x-6 gap-y-10 @2xl:grid-cols-3 @5xl:grid-cols-4"
            >
                {data.products.map(
                    ({ title, href, image, price, availability }) => (
                        <li
                            key={href}
                            className="relative min-w-0 wrap-break-word"
                        >
                            {image ? (
                                <BlockImage
                                    src={image}
                                    alt=""
                                    frame={1}
                                    className="aspect-square w-full rounded-lg object-cover"
                                />
                            ) : (
                                // So that the titles of a row stay on one line.
                                <div className="aspect-square rounded-lg bg-muted" />
                            )}
                            <Title className="mt-3 text-base/6 font-semibold">
                                {/* The picture leads there too, with one link for the keyboard. */}
                                <a
                                    href={safeUrl(href)}
                                    className="underline-offset-4 after:absolute after:inset-0 hover:underline"
                                >
                                    {title}
                                </a>
                            </Title>
                            <p className="mt-1 text-sm/6">{price}</p>
                            {availability && (
                                <p className="text-sm/6 text-current/80">
                                    {availability}
                                </p>
                            )}
                        </li>
                    ),
                )}
            </ul>
            {data.pages > 1 && (
                <nav
                    aria-label={data.pagesLabel}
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

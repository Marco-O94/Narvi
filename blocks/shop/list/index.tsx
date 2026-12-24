import { CircleX, Tag } from 'lucide-react';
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
            before?: string;
            beforeLabel?: string;
            reduced?: string;
            availability?: string;
            later?: string;
            colors?: { src: string; alt: string; isSoldOut: boolean }[];
            more?: string;
            choices?: string;
        }[];
        categories?: {
            label: string;
            links: { name: string; href: string; isCurrent: boolean }[];
        };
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

const badge =
    'absolute top-3 left-3 inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-xs/4 font-semibold whitespace-nowrap';

export default function Products({ level = 3, data }: Props) {
    const { categories, products } = data;

    return (
        <div>
            {categories && (
                <nav
                    aria-label={categories.label}
                    className="mb-8 flex flex-wrap gap-x-7 border-b"
                >
                    {categories.links.map(({ name, href, isCurrent }) => (
                        <a
                            key={href}
                            href={safeUrl(href)}
                            aria-current={isCurrent ? 'page' : undefined}
                            className={`-mb-px inline-flex min-h-11 min-w-0 items-center border-b-2 text-base/6 transition-colors duration-180 ${isCurrent ? 'border-foreground font-semibold' : 'border-transparent font-medium hover:border-input'}`}
                        >
                            {name}
                        </a>
                    ))}
                </nav>
            )}
            {products.length === 0 && (
                <p className="text-current/80">{data.empty}</p>
            )}
            {products.length > 0 && (
                <ul
                    role="list"
                    className="grid grid-cols-[repeat(auto-fill,minmax(min(15rem,calc(50%-0.75rem)),1fr))] gap-x-6 gap-y-10"
                >
                    {products.map((product) => (
                        <li
                            key={product.href}
                            className="relative min-w-0 wrap-break-word"
                        >
                            <Product {...product} level={level} />
                        </li>
                    ))}
                </ul>
            )}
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

function Product({
    level,
    title,
    href,
    image,
    price,
    before,
    beforeLabel,
    reduced,
    availability,
    later,
    colors = [],
    more,
    choices,
}: Props['data']['products'][number] & { level: 2 | 3 | 4 }) {
    const Title = `h${level}` as const;

    return (
        <>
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
            <p className="text-base/6 tabular-nums">
                {price}
                {before && (
                    <>
                        <span className="sr-only"> {beforeLabel}</span>
                        <s
                            aria-hidden="true"
                            className="ml-2 text-sm/6 text-current/80"
                        >
                            {before}
                        </s>
                    </>
                )}
            </p>
            {/* Only the exception is on the picture, and one of the two: what cannot be had matters more. */}
            {availability ? (
                <p className={`bg-card text-card-foreground ${badge}`}>
                    <CircleX aria-hidden="true" className="size-3 shrink-0" />
                    {availability}
                </p>
            ) : (
                reduced && (
                    <p className={`bg-warning-soft text-warning ${badge}`}>
                        <Tag aria-hidden="true" className="size-3 shrink-0" />
                        {reduced}
                    </p>
                )
            )}
            {(later || choices || colors.length > 0) && (
                <div className="mt-2 flex flex-wrap items-center gap-x-2.5 gap-y-1 text-sm/5">
                    {later && <p className="text-current/80">{later}</p>}
                    {colors.length > 0 && (
                        <div className="flex flex-wrap gap-1.5">
                            {colors.map(({ src, alt, isSoldOut }) => (
                                <span
                                    key={alt}
                                    // Crossed out when nothing is left: paler alone could be the picture.
                                    className={`relative flex ${isSoldOut ? 'after:absolute after:inset-x-0 after:top-1/2 after:h-0.5 after:-translate-y-1/2 after:-rotate-45 after:bg-current' : ''}`}
                                >
                                    <BlockImage
                                        src={src}
                                        alt={alt}
                                        frame={1}
                                        className={`size-7 rounded-full border border-input object-cover ${isSoldOut ? 'opacity-40' : ''}`}
                                    />
                                </span>
                            ))}
                        </div>
                    )}
                    {more && <p className="text-current/80">{more}</p>}
                    {choices && <p className="text-current/80">{choices}</p>}
                </div>
            )}
        </>
    );
}

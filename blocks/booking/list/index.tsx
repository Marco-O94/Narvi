import { BlockImage } from '@/lib/block-image';
import { own } from '@/lib/own';
import { safeUrl } from '@/lib/safe-url';

const widths = {
    2: '@2xl:grid-cols-2',
    3: '@2xl:grid-cols-2 @5xl:grid-cols-3',
    4: '@2xl:grid-cols-2 @5xl:grid-cols-4',
};

type Props = {
    offers?: string[];
    columns?: keyof typeof widths;
    level?: 2 | 3 | 4;
    empty?: string;
    data: {
        offers: {
            title: string;
            href: string;
            image?: string;
            summary?: string;
            price?: string;
            facts?: string;
            see: string;
        }[];
        empty: string;
    };
};

export default function Offers({ columns = 3, level = 3, empty, data }: Props) {
    const Title = `h${level}` as const;

    // So that the titles of a row stay on one line.
    const hasImages = data.offers.some(({ image }) => image);

    if (data.offers.length === 0) {
        return <p className="text-current/80">{empty ?? data.empty}</p>;
    }

    return (
        <ul
            role="list"
            className={`grid gap-x-8 gap-y-10 ${own(widths, columns)}`}
        >
            {data.offers.map((offer) => (
                <li
                    key={offer.href}
                    className="relative min-w-0 wrap-break-word"
                >
                    {offer.image ? (
                        <BlockImage
                            src={offer.image}
                            alt=""
                            frame={3 / 2}
                            className="mb-4 aspect-3/2 w-full rounded-lg object-cover"
                        />
                    ) : (
                        hasImages && (
                            <div className="mb-4 hidden aspect-3/2 rounded-lg bg-muted @2xl:block" />
                        )
                    )}
                    <Title className="text-lg/7 font-semibold">
                        {/* The picture leads there too, with one link for the keyboard. */}
                        <a
                            href={safeUrl(offer.href)}
                            className="underline-offset-4 after:absolute after:inset-0 hover:underline"
                        >
                            {offer.title}
                        </a>
                    </Title>
                    {offer.facts && (
                        <p className="text-sm/6 text-current/80">
                            {offer.facts}
                        </p>
                    )}
                    {offer.summary && (
                        <p className="mt-1 text-base/7">{offer.summary}</p>
                    )}
                    {offer.price && (
                        <p className="mt-2 font-semibold tabular-nums">
                            {offer.price}
                        </p>
                    )}
                    <p
                        aria-hidden="true"
                        className="mt-3 font-semibold underline underline-offset-4"
                    >
                        {offer.see}
                    </p>
                </li>
            ))}
        </ul>
    );
}

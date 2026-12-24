import { BlockImage } from '@/lib/block-image';
import { safeUrl } from '@/lib/safe-url';

type Fact = {
    label: string;
    text?: string;
    href?: string;
    detail?: string;
    day?: string;
    date?: string;
};

type Props = {
    showPicture?: boolean;
    authorLabel?: string;
    publishedLabel?: string;
    updatedLabel?: string;
    reviewedLabel?: string;
    data: {
        picture?: string;
        facts: Fact[];
        categories: { name: string; href: string }[];
    };
};

const link = 'underline underline-offset-4';

// The labels come back with the answer, next to what they name.
export default function Byline({ data }: Props) {
    return (
        <div className="flex items-start gap-4 text-sm/6 wrap-break-word">
            {data.picture && (
                <BlockImage
                    src={data.picture}
                    alt=""
                    frame={1}
                    className="size-12 shrink-0 rounded-full object-cover"
                />
            )}
            <div className="min-w-0 space-y-1">
                {data.facts.length > 0 && (
                    <ul role="list" className="flex flex-wrap gap-x-5 gap-y-1">
                        {data.facts.map(
                            (
                                { label, text, href, detail, day, date },
                                index,
                            ) => (
                                // Two labels may be the same.
                                // eslint-disable-next-line react/no-array-index-key
                                <li key={index}>
                                    <span className="text-current/80">
                                        {label}
                                    </span>{' '}
                                    {text && (
                                        <span className="font-semibold">
                                            {href ? (
                                                <a
                                                    href={safeUrl(href)}
                                                    className={link}
                                                >
                                                    {text}
                                                </a>
                                            ) : (
                                                text
                                            )}
                                        </span>
                                    )}
                                    {detail && `, ${detail}`}
                                    {text && day && ', '}
                                    {day && <time dateTime={date}>{day}</time>}
                                </li>
                            ),
                        )}
                    </ul>
                )}
                {data.categories.length > 0 && (
                    <ul role="list" className="flex flex-wrap gap-x-4 gap-y-1">
                        {data.categories.map(({ name, href }) => (
                            <li key={href}>
                                <a href={safeUrl(href)} className={link}>
                                    {name}
                                </a>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </div>
    );
}

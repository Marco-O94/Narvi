import { BadgeCheck } from 'lucide-react';
import { BlockImage } from '@/lib/block-image';
import { safeUrl } from '@/lib/safe-url';

type Fact = {
    kind: 'author' | 'published' | 'updated' | 'reviewer';
    label: string;
    text?: string;
    href?: string;
    detail?: string;
    day?: string;
    date?: string;
};

type Props = {
    part?: 'all' | 'people' | 'categories';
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
export default function Byline({ part = 'all', data }: Props) {
    const { picture, facts, categories } = data;
    const author = facts.find(({ kind }) => kind === 'author');
    const reviewer = facts.find(({ kind }) => kind === 'reviewer');
    // The last change first: it says how fresh the article is.
    const days = [
        ...facts.filter(({ kind }) => kind === 'updated'),
        ...facts.filter(({ kind }) => kind === 'published'),
    ];
    const names = categories.length > 0 && (
        <ul
            role="list"
            className="flex flex-wrap gap-x-4 gap-y-1 text-sm/6 font-semibold wrap-break-word"
        >
            {categories.map(({ name, href }) => (
                <li key={href} className="min-w-0">
                    <a href={safeUrl(href)} className={link}>
                        {name}
                    </a>
                </li>
            ))}
        </ul>
    );

    if (facts.length === 0) {
        // 8 px above the title that follows: without the space of the section and that of the heading.
        return (
            names && (
                <div
                    className={
                        part === 'categories'
                            ? 'has-[+h1]:-mb-[calc(--spacing(5)*var(--density)+--spacing(4))]'
                            : 'not-first:mt-3'
                    }
                >
                    {names}
                </div>
            )
        );
    }

    return (
        <div className="divide-y border-y text-sm/5 wrap-break-word not-first:mt-3">
            {(author || days.length > 0) && (
                <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 py-4">
                    {author && (
                        <div className="flex min-w-0 items-center gap-3">
                            {picture && (
                                <BlockImage
                                    src={picture}
                                    alt=""
                                    frame={1}
                                    className="size-12 shrink-0 rounded-full object-cover"
                                />
                            )}
                            <div className="min-w-0">
                                <p className="text-base/6">
                                    <span className="text-current/80">
                                        {author.label}
                                    </span>{' '}
                                    <Name {...author} />
                                </p>
                                {author.detail && (
                                    <p className="text-current/80">
                                        {author.detail}
                                    </p>
                                )}
                            </div>
                        </div>
                    )}
                    {days.length > 0 && (
                        <ul
                            role="list"
                            className={`flex gap-y-1 ${author ? 'flex-col' : 'flex-wrap gap-x-6'}`}
                        >
                            {days.map(({ kind, label, day, date }) => (
                                <li key={kind}>
                                    <span className="text-current/80">
                                        {label}
                                    </span>{' '}
                                    <time dateTime={date}>{day}</time>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}
            {reviewer && (
                <div className="flex items-start gap-2 py-3">
                    <BadgeCheck
                        aria-hidden="true"
                        className="h-lh w-4 shrink-0 text-success"
                    />
                    <p className="min-w-0">
                        <span className="text-current/80">
                            {reviewer.label}
                        </span>{' '}
                        <Name {...reviewer} />
                        {reviewer.detail && `, ${reviewer.detail}`}
                        {reviewer.day && (
                            <>
                                {', '}
                                <time dateTime={reviewer.date}>
                                    {reviewer.day}
                                </time>
                            </>
                        )}
                    </p>
                </div>
            )}
            {names && <div className="py-3">{names}</div>}
        </div>
    );
}

function Name({ text, href }: Fact) {
    return (
        <span className="font-semibold">
            {href ? (
                <a href={safeUrl(href)} className={link}>
                    {text}
                </a>
            ) : (
                text
            )}
        </span>
    );
}

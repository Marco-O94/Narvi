import { Fragment } from 'react';
import { BlockImage } from '@/lib/block-image';
import { safeUrl } from '@/lib/safe-url';

type Author = {
    /** The same as the prop. */
    level: number;
    name: string;
    href?: string;
    role?: string;
    about?: string;
    picture?: string;
    lists: { title: string; items: { text: string; href?: string }[] }[];
};

type Props = {
    level?: 1 | 2 | 3 | 4;
    qualificationsLabel?: string;
    subjectsLabel?: string;
    profilesLabel?: string;
    data: { authors: Author[] };
};

const link = 'underline underline-offset-4';

// The labels come back with the answer, next to what they name.
export default function Authors({ level = 2, data }: Props) {
    const Name = `h${level}` as const;

    return (
        <div className="space-y-6 not-first:mt-5">
            {data.authors.map(
                ({ name, href, role, about, picture, lists }, index) => (
                    <div
                        // Two authors may have the same name.
                        // eslint-disable-next-line react/no-array-index-key
                        key={index}
                        className="rounded-lg bg-muted p-5 wrap-break-word text-foreground @lg:p-6"
                    >
                        <div className="flex items-center gap-4">
                            {picture && (
                                <BlockImage
                                    src={picture}
                                    alt=""
                                    frame={1}
                                    className="size-18 shrink-0 rounded-full object-cover"
                                />
                            )}
                            <div className="min-w-0">
                                <Name
                                    className={`font-semibold tracking-tight text-balance ${level === 1 ? 'text-3xl/9' : 'text-xl/7'}`}
                                >
                                    {href ? (
                                        <a
                                            href={safeUrl(href)}
                                            className={link}
                                        >
                                            {name}
                                        </a>
                                    ) : (
                                        name
                                    )}
                                </Name>
                                {role && (
                                    <p className="text-sm/5 text-muted-foreground">
                                        {role}
                                    </p>
                                )}
                            </div>
                        </div>
                        {about && (
                            <p className="mt-4 max-w-[72ch] text-base/7 whitespace-pre-line">
                                {about}
                            </p>
                        )}
                        {lists.length > 0 && (
                            <dl className="mt-4 grid grid-cols-[repeat(auto-fit,minmax(min(11rem,100%),1fr))] gap-x-3 gap-y-4 text-sm/6">
                                {lists.map(({ title, items }) => (
                                    <div key={title} className="min-w-0">
                                        <dt className="text-muted-foreground">
                                            {title}
                                        </dt>
                                        <dd>
                                            {items.map((item, index) => (
                                                <Fragment
                                                    key={item.href ?? item.text}
                                                >
                                                    {index > 0 && ', '}
                                                    {item.href ? (
                                                        <a
                                                            href={safeUrl(
                                                                item.href,
                                                            )}
                                                            className={link}
                                                        >
                                                            {item.text}
                                                        </a>
                                                    ) : (
                                                        item.text
                                                    )}
                                                </Fragment>
                                            ))}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        )}
                    </div>
                ),
            )}
        </div>
    );
}

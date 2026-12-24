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
        <div className="space-y-12">
            {data.authors.map(
                ({ name, href, role, about, picture, lists }, index) => (
                    <div
                        // Two authors may have the same name.
                        // eslint-disable-next-line react/no-array-index-key
                        key={index}
                        className="flex flex-col gap-5 wrap-break-word @2xl:flex-row @2xl:gap-8"
                    >
                        {picture && (
                            <BlockImage
                                src={picture}
                                alt=""
                                frame={1}
                                className="size-24 shrink-0 rounded-full object-cover"
                            />
                        )}
                        <div className="min-w-0">
                            <Name className="text-2xl/8 font-semibold text-balance">
                                {href ? (
                                    <a href={safeUrl(href)} className={link}>
                                        {name}
                                    </a>
                                ) : (
                                    name
                                )}
                            </Name>
                            {role && (
                                <p className="mt-1 text-current/80">{role}</p>
                            )}
                            {about && (
                                <p className="mt-4 text-base/7 whitespace-pre-line">
                                    {about}
                                </p>
                            )}
                            {lists.length > 0 && (
                                <dl className="mt-5 space-y-4 text-base/7">
                                    {lists.map(({ title, items }) => (
                                        <div key={title}>
                                            <dt className="font-semibold">
                                                {title}
                                            </dt>
                                            {items.map((item) => (
                                                <dd
                                                    key={item.href ?? item.text}
                                                >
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
                                                </dd>
                                            ))}
                                        </div>
                                    ))}
                                </dl>
                            )}
                        </div>
                    </div>
                ),
            )}
        </div>
    );
}

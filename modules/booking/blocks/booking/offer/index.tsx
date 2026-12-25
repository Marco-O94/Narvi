import { BlockImage } from '@/lib/block-image';
import { safeUrl } from '@/lib/safe-url';

type Data = {
    level: 1 | 2 | 3 | 4;
    title: string;
    href: string;
    image?: string;
    summary?: string;
    price?: string;
    facts?: string;
    see: string;
    description?: string;
    answer?: string;
    childrenTitle?: string;
    children?: string[];
    rulesTitle?: string;
    rules?: string[];
    free?: {
        title: string;
        zone?: string;
        none: string;
        starts: { text: string; href: string }[];
    };
};

type Props = {
    offer: string;
    layout?: 'card' | 'whole';
    level?: 1 | 2 | 3 | 4;
    data: Data;
};

const part = 'text-lg/7 font-semibold tracking-tight';

// A block books nothing: it leads to the page of the offer, where the visitor chooses a day.
export default function Offer({ data }: Props) {
    const {
        level,
        title,
        href,
        image,
        summary,
        price,
        facts,
        see,
        description,
        answer,
        childrenTitle,
        children = [],
        rulesTitle,
        rules = [],
        free,
    } = data;
    const Title = `h${level}` as const;
    const Part = level === 1 ? 'h2' : level === 2 ? 'h3' : 'h4';

    return (
        <article className="wrap-break-word">
            <div className="grid items-center gap-x-10 gap-y-6 @2xl:grid-cols-2">
                {image && (
                    <BlockImage
                        src={image}
                        alt=""
                        frame={3 / 2}
                        className="aspect-3/2 w-full rounded-lg object-cover"
                    />
                )}
                <div className="min-w-0">
                    <Title className="text-2xl/8 font-semibold tracking-tight text-balance">
                        {title}
                    </Title>
                    {facts && (
                        <p className="mt-1 text-sm/6 text-current/80">
                            {facts}
                        </p>
                    )}
                    {summary && <p className="mt-3 text-base/7">{summary}</p>}
                    {price && (
                        <p className="mt-3 text-lg/7 font-semibold tabular-nums">
                            {price}
                        </p>
                    )}
                    <p className="mt-4">
                        <a
                            href={safeUrl(href)}
                            className="inline-flex min-h-11 items-center rounded-md bg-primary px-5 py-2 font-semibold text-primary-foreground transition-colors outline-none hover:bg-primary-hover focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        >
                            {see}
                            <span className="sr-only">: {title}</span>
                        </a>
                    </p>
                </div>
            </div>

            {description && (
                <p className="mt-10 max-w-[62ch] text-base/7 whitespace-pre-line">
                    {description}
                </p>
            )}

            {answer && (
                <p className="mt-10 max-w-[62ch] text-base/7 font-medium">
                    {answer}
                </p>
            )}

            {(free || rules.length > 0 || children.length > 0) && (
                <div className="mt-10 grid items-start gap-x-10 gap-y-8 @2xl:grid-cols-2">
                    {free && (
                        <section className="min-w-0">
                            <Part className={part}>{free.title}</Part>
                            {free.zone && (
                                <p className="text-sm/6 text-current/80">
                                    {free.zone}
                                </p>
                            )}
                            {free.starts.length === 0 && (
                                <p className="mt-2 text-base/7">{free.none}</p>
                            )}
                            {free.starts.length > 0 && (
                                <ul role="list" className="mt-2">
                                    {free.starts.map((start) => (
                                        <li key={start.text}>
                                            <a
                                                href={safeUrl(start.href)}
                                                className="inline-flex min-h-11 items-center tabular-nums underline underline-offset-4"
                                            >
                                                {start.text}
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    )}
                    {(rules.length > 0 || children.length > 0) && (
                        <div className="min-w-0 space-y-8">
                            {children.length > 0 && (
                                <section>
                                    <Part className={part}>
                                        {childrenTitle}
                                    </Part>
                                    {children.map((child) => (
                                        <p
                                            key={child}
                                            className="mt-2 text-base/7"
                                        >
                                            {child}
                                        </p>
                                    ))}
                                </section>
                            )}
                            {rules.length > 0 && (
                                <section>
                                    <Part className={part}>{rulesTitle}</Part>
                                    {rules.map((rule) => (
                                        <p
                                            key={rule}
                                            className="mt-2 text-base/7"
                                        >
                                            {rule}
                                        </p>
                                    ))}
                                </section>
                            )}
                        </div>
                    )}
                </div>
            )}
        </article>
    );
}

import { useEffect } from 'react';
import { BlockImage } from '@/lib/block-image';
import { measure } from '@/lib/measure';
import { safeUrl } from '@/lib/safe-url';

type Option = {
    name: string;
    values: { text: string; href: string; note?: string; isChosen: boolean }[];
};

type Variant = {
    title: string;
    href: string;
    price: string;
    availability: string;
    codes: string;
};

type Data = {
    level: 1 | 2 | 3 | 4;
    title: string;
    href?: string;
    image?: string;
    pictures?: { src: string; alt: string }[];
    category?: { title: string; name: string; href: string };
    price?: string;
    before?: string;
    beforeLabel?: string;
    notes?: string[];
    availability?: string;
    options?: Option[];
    description?: string;
    variantsTitle?: string;
    variants?: Variant[];
    factsTitle?: string;
    facts?: { name: string; text: string }[];
    event?: { sku: string; value: number; currency: string };
};

type Props = {
    product: string;
    layout?: 'card' | 'whole';
    level?: 1 | 2 | 3 | 4;
    data: Data;
};

const link = 'underline-offset-4 hover:underline';

// The words come with the answer, in the language of the page: nobody writes them on each one.
export default function Product({ layout = 'card', data }: Props) {
    return layout === 'whole' ? <Whole data={data} /> : <Card data={data} />;
}

function Card({ data }: { data: Data }) {
    const { level, title, href, image, price, availability, description } =
        data;
    const Title = `h${level}` as const;

    return (
        <div className="relative grid items-center gap-6 @2xl:grid-cols-2">
            {image && (
                <BlockImage
                    src={image}
                    alt=""
                    frame={1}
                    className="aspect-square w-full rounded-lg object-cover"
                />
            )}
            <div className="min-w-0 wrap-break-word">
                <Title className="text-2xl/8 font-semibold text-balance">
                    {/* The whole card leads there, with one link for the keyboard. */}
                    <a
                        href={safeUrl(href ?? '')}
                        className={`${link} after:absolute after:inset-0`}
                    >
                        {title}
                    </a>
                </Title>
                {description && (
                    <p className="mt-3 text-base/7">{description}</p>
                )}
                <p className="mt-3 text-lg/7 font-semibold">{price}</p>
                {availability && (
                    <p className="text-sm/6 text-current/80">{availability}</p>
                )}
            </div>
        </div>
    );
}

function Whole({ data }: { data: Data }) {
    const {
        level,
        title,
        href,
        pictures = [],
        category,
        price,
        before,
        beforeLabel,
        notes = [],
        availability,
        options = [],
        description,
        variantsTitle,
        variants = [],
        factsTitle,
        facts = [],
        event,
    } = data;
    const Title = `h${level}` as const;
    const { sku, value, currency } = event ?? {};
    const [main, ...others] = pictures;

    useEffect(() => {
        if (sku !== undefined && value !== undefined && currency) {
            measure('product_view', { sku, value, currency });
        }
    }, [sku, value, currency]);

    return (
        <article className="grid items-start gap-x-12 gap-y-8 @2xl:grid-cols-2">
            {main && (
                <div className="grid min-w-0 grid-cols-2 gap-3">
                    <BlockImage
                        src={main.src}
                        alt={main.alt}
                        className="col-span-2 h-auto w-full rounded-lg"
                    />
                    {others.map(({ src, alt }) => (
                        <BlockImage
                            key={src}
                            src={src}
                            alt={alt}
                            frame={1}
                            className="aspect-square w-full rounded-lg object-cover"
                        />
                    ))}
                </div>
            )}

            <div className="min-w-0 wrap-break-word">
                {category && (
                    <p className="mb-2 text-sm/6">
                        <span className="sr-only">{category.title}: </span>
                        <a
                            href={safeUrl(category.href)}
                            className="underline underline-offset-4"
                        >
                            {category.name}
                        </a>
                    </p>
                )}
                <Title className="text-3xl/9 font-semibold text-balance">
                    {href ? (
                        <a href={safeUrl(href)} className={link}>
                            {title}
                        </a>
                    ) : (
                        title
                    )}
                </Title>

                <p className="mt-4 text-2xl/8 font-semibold">
                    {price}
                    {before && (
                        <>
                            {/* Few screen readers say that a price is struck through. */}
                            <span className="sr-only"> {beforeLabel} </span>
                            <s className="ml-3 text-lg/8 font-normal text-current/80">
                                {before}
                            </s>
                        </>
                    )}
                </p>
                {notes.map((note) => (
                    <p key={note} className="text-sm/6 text-current/80">
                        {note}
                    </p>
                ))}
                <p className="mt-3 font-medium">{availability}</p>

                {options.map(({ name, values }) => (
                    <nav key={name} aria-label={name} className="mt-6">
                        <p className="text-sm/6 font-medium">{name}</p>
                        <ul role="list" className="mt-2 flex flex-wrap gap-2">
                            {values.map(({ text, href, note, isChosen }) => (
                                <li key={href + text} className="min-w-0">
                                    <a
                                        href={safeUrl(href)}
                                        aria-current={
                                            isChosen ? 'true' : undefined
                                        }
                                        className={`flex min-h-11 min-w-11 flex-col items-center justify-center rounded-md border px-4 py-1.5 text-center text-sm/5 hover:border-current ${isChosen ? 'border-current font-semibold ring-1 ring-current' : ''}`}
                                    >
                                        {text}
                                        {note && (
                                            <span className="text-xs/4 font-normal text-current/80">
                                                {note}
                                            </span>
                                        )}
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </nav>
                ))}

                {description && (
                    <p className="mt-8 text-base/7 whitespace-pre-line">
                        {description}
                    </p>
                )}
            </div>

            <div className="min-w-0 space-y-8 wrap-break-word @2xl:col-span-2">
                {facts.length > 0 && (
                    <section>
                        <p className="border-b pb-2 font-semibold">
                            {factsTitle}
                        </p>
                        <dl>
                            {facts.map(({ name, text }) => (
                                <div
                                    key={name + text}
                                    className="grid gap-x-6 border-b py-3 text-sm/6 @2xl:grid-cols-3"
                                >
                                    <dt className="text-current/80">{name}</dt>
                                    <dd className="whitespace-pre-line @2xl:col-span-2">
                                        {text}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </section>
                )}

                {variants.length > 0 && (
                    <details open={variants.length <= 12}>
                        <summary className="cursor-pointer border-b pb-2 font-semibold">
                            {variantsTitle}
                        </summary>
                        <ul role="list">
                            {variants.map((variant) => (
                                <li
                                    key={variant.href}
                                    className="grid grid-cols-2 gap-x-6 border-b py-3 text-sm/6 @2xl:grid-cols-4"
                                >
                                    <a
                                        href={safeUrl(variant.href)}
                                        className="font-medium underline underline-offset-4"
                                    >
                                        {variant.title}
                                    </a>
                                    <span>{variant.price}</span>
                                    <span>{variant.availability}</span>
                                    <span className="text-current/80">
                                        {variant.codes}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </details>
                )}
            </div>
        </article>
    );
}

import {
    Check,
    ChevronRight,
    CircleCheck,
    CircleX,
    Clock,
    Tag,
} from 'lucide-react';
import { useEffect, useId, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { BlockForm } from '@/lib/block-form';
import { BlockImage } from '@/lib/block-image';
import { measure } from '@/lib/measure';
import { own } from '@/lib/own';
import { safeUrl } from '@/lib/safe-url';

const signs = {
    in_stock: { Icon: CircleCheck, look: '', icon: 'text-success' },
    out_of_stock: { Icon: CircleX, look: 'text-current/80', icon: '' },
    preorder: { Icon: Clock, look: '', icon: '' },
    backorder: { Icon: CircleX, look: 'text-current/80', icon: '' },
};

type State = keyof typeof signs;

type Option = {
    name: string;
    values: {
        text: string;
        href: string;
        image?: string;
        note?: string;
        isChosen: boolean;
    }[];
};

type Variant = {
    title: string;
    href: string;
    image?: string;
    price: string;
    availability: string;
    state: State;
    code: string;
    gtin?: string;
    isChosen: boolean;
};

type Fact = { name: string; text: string };

type Buy = {
    sku: string;
    language: string;
    max: number;
    cart: string;
    words: { add: string; quantity: string; added: string; see: string };
};

type Data = {
    level: 1 | 2 | 3 | 4;
    title: string;
    href?: string;
    image?: string;
    pictures?: { src: string; alt: string }[];
    picturesLabel?: string;
    category?: { title: string; name: string; href: string };
    price?: string;
    before?: string;
    beforeLabel?: string;
    reduced?: string;
    notes?: string[];
    availability?: string;
    state?: State;
    later?: string;
    colors?: { src: string; alt: string; isSoldOut: boolean }[];
    more?: string;
    choices?: string;
    options?: Option[];
    description?: string;
    warnings?: { title: string; text: string };
    factsTitle?: string;
    facts?: Fact[];
    makerTitle?: string;
    maker?: Fact[];
    variantsTitle?: string;
    columns?: Record<
        'variant' | 'price' | 'availability' | 'code' | 'gtin',
        string
    >;
    variants?: Variant[];
    buy?: Buy;
    event?: { sku: string; value: number; currency: string };
};

type Props = {
    product: string;
    layout?: 'card' | 'whole';
    level?: 1 | 2 | 3 | 4;
    data: Data;
};

const link = 'underline-offset-4 hover:underline';
const line = 'mt-6 border-t pt-6';
const cell = 'border-b py-2 pr-4';

// The words come with the answer, in the language of the page: nobody writes them on each one.
export default function Product({ layout = 'card', data }: Props) {
    return layout === 'whole' ? <Whole data={data} /> : <Card data={data} />;
}

function Reduced({ word }: { word: string }) {
    return (
        <span className="inline-flex h-6 items-center gap-1.5 rounded-full bg-warning-soft px-2.5 text-xs/4 font-semibold text-warning">
            <Tag aria-hidden="true" className="size-3 shrink-0" />
            {word}
        </span>
    );
}

function Availability({ state, text }: { state: State; text: string }) {
    const { Icon, look, icon } = own(signs, state) ?? signs.out_of_stock;

    return (
        <span className={`inline-flex items-start gap-2 align-middle ${look}`}>
            {/* As tall as the first line. */}
            <Icon aria-hidden="true" className={`h-lh w-4 shrink-0 ${icon}`} />
            {text}
        </span>
    );
}

function Card({ data }: { data: Data }) {
    const {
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
        description,
    } = data;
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
                <Title className="text-2xl/8 font-semibold tracking-tight text-balance">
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
                <div className="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 tabular-nums">
                    <p className="text-lg/7 font-semibold">
                        {price}
                        {before && (
                            <>
                                <span className="sr-only"> {beforeLabel}</span>
                                <s
                                    aria-hidden="true"
                                    className="ml-2 text-sm/7 font-normal text-current/80"
                                >
                                    {before}
                                </s>
                            </>
                        )}
                    </p>
                    {reduced && <Reduced word={reduced} />}
                </div>
                {availability && (
                    <p className="mt-1 text-sm/6">
                        <Availability
                            state="out_of_stock"
                            text={availability}
                        />
                    </p>
                )}
                {later && (
                    <p className="mt-1 text-sm/6 text-current/80">{later}</p>
                )}
                {(colors.length > 0 || choices) && (
                    <div className="mt-2 flex flex-wrap items-center gap-x-2.5 gap-y-1 text-sm/5">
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
                        {more && (
                            <span className="text-current/80">{more}</span>
                        )}
                        {choices && (
                            <span className="text-current/80">{choices}</span>
                        )}
                    </div>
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
        picturesLabel,
        category,
        price,
        before,
        beforeLabel,
        reduced,
        notes = [],
        availability,
        state = 'in_stock',
        options = [],
        description = '',
        warnings,
        factsTitle = '',
        facts = [],
        makerTitle = '',
        maker = [],
        variantsTitle,
        columns,
        variants = [],
        buy,
        event,
    } = data;
    const Title = `h${level}` as const;
    const { sku, value, currency } = event ?? {};
    const [seen, setSeen] = useState('');
    const main = pictures.find(({ src }) => src === seen) ?? pictures[0];
    const hasGtin = variants.some(({ gtin }) => gtin);

    useEffect(() => {
        if (sku !== undefined && value !== undefined && currency) {
            measure('product_view', { sku, value, currency });
        }
    }, [sku, value, currency]);

    return (
        <article className="wrap-break-word">
            <div className="grid items-start gap-x-14 gap-y-8 @4xl:grid-cols-2">
                {main && (
                    <div className="min-w-0">
                        <BlockImage
                            src={main.src}
                            alt={main.alt}
                            frame={1}
                            className="aspect-square w-full rounded-lg object-cover"
                        />
                        {pictures.length > 1 && (
                            <div
                                role="group"
                                aria-label={picturesLabel}
                                className="mt-3 flex flex-wrap gap-3"
                            >
                                {pictures.map(({ src, alt }) => (
                                    <button
                                        key={src}
                                        type="button"
                                        aria-label={alt}
                                        aria-pressed={src === main.src}
                                        onClick={() => setSeen(src)}
                                        className={`cursor-pointer rounded-md ring-offset-2 ring-offset-background outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 ${src === main.src ? 'ring-2 ring-foreground' : ''}`}
                                    >
                                        <BlockImage
                                            src={src}
                                            alt=""
                                            frame={1}
                                            className="size-20 rounded-md object-cover"
                                        />
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>
                )}

                <div className="min-w-0">
                    {category && (
                        <p className="mb-1 text-sm/6">
                            <span className="sr-only">{category.title}: </span>
                            <a
                                href={safeUrl(category.href)}
                                className="underline underline-offset-4"
                            >
                                {category.name}
                            </a>
                        </p>
                    )}
                    <Title className="text-4xl/11 font-semibold tracking-tight text-balance">
                        {href ? (
                            <a href={safeUrl(href)} className={link}>
                                {title}
                            </a>
                        ) : (
                            title
                        )}
                    </Title>

                    <div className="mt-5 flex flex-wrap items-center gap-x-3 gap-y-1 tabular-nums">
                        <p className="text-3xl/9 font-semibold tracking-tight">
                            {price}
                            {before && (
                                <>
                                    {/* Few screen readers say that a price is struck through. */}
                                    <span className="sr-only">
                                        {' '}
                                        {beforeLabel}
                                    </span>
                                    <s
                                        aria-hidden="true"
                                        className="ml-3 text-lg/7 font-normal tracking-normal text-current/80"
                                    >
                                        {before}
                                    </s>
                                </>
                            )}
                        </p>
                        {reduced && <Reduced word={reduced} />}
                    </div>
                    <div className="mt-1 text-sm/6 text-current/80">
                        {notes.map((note) => (
                            <p key={note}>{note}</p>
                        ))}
                    </div>

                    <div className={`grid gap-5 ${line}`}>
                        {options.map(({ name, values }) => (
                            <nav key={name} aria-label={name}>
                                <p className="text-sm/5">
                                    <span className="text-current/80">
                                        {name}
                                    </span>{' '}
                                    <span className="font-semibold">
                                        {
                                            values.find(
                                                ({ isChosen }) => isChosen,
                                            )?.text
                                        }
                                    </span>
                                </p>
                                <ul
                                    role="list"
                                    className="mt-2 flex flex-wrap gap-3"
                                >
                                    {values.map((value) => (
                                        <li
                                            key={value.href + value.text}
                                            className="flex max-w-full min-w-0"
                                        >
                                            <a
                                                href={safeUrl(value.href)}
                                                aria-current={
                                                    value.isChosen
                                                        ? 'true'
                                                        : undefined
                                                }
                                                className={`flex min-h-12 min-w-22 items-center gap-3 rounded-md border border-input bg-card py-1 text-sm/5 font-medium text-card-foreground transition-colors duration-180 hover:border-foreground ${value.image ? 'pr-4 pl-1' : 'justify-center px-4 text-center'} ${value.note ? 'border-dashed' : ''} ${value.isChosen ? 'ring-2 ring-foreground' : ''}`}
                                            >
                                                {value.image && (
                                                    <BlockImage
                                                        src={value.image}
                                                        alt=""
                                                        frame={1}
                                                        className="size-12 shrink-0 rounded-sm object-cover"
                                                    />
                                                )}
                                                <span className="min-w-0">
                                                    {value.text}
                                                    {value.note && (
                                                        <span className="block text-xs/4 font-normal text-current/80">
                                                            {value.note}
                                                        </span>
                                                    )}
                                                </span>
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            </nav>
                        ))}
                        {availability && (
                            <p className="text-base/6 font-semibold">
                                <Availability
                                    state={state}
                                    text={availability}
                                />
                            </p>
                        )}
                        {buy && <AddToCart key={buy.sku} {...buy} />}
                        {!buy && (
                            // The last piece went to somebody else, and the form that asked for it is gone. An empty one knows what the server said.
                            <BlockForm
                                action="/shop/cart/add"
                                className="empty:hidden"
                            >
                                {({ errors }) =>
                                    errors.form && (
                                        <p
                                            role="alert"
                                            className="text-sm text-danger"
                                        >
                                            {errors.form}
                                        </p>
                                    )
                                }
                            </BlockForm>
                        )}
                    </div>

                    {(description || warnings) && (
                        <div
                            className={`max-w-[62ch] space-y-3 text-base/7 ${line}`}
                        >
                            {description &&
                                description.split('\n\n').map((part) => (
                                    <p
                                        key={part}
                                        className="whitespace-pre-line"
                                    >
                                        {part}
                                    </p>
                                ))}
                            {warnings && (
                                <p className="text-sm/6 whitespace-pre-line">
                                    <span className="font-semibold">
                                        {warnings.title}:
                                    </span>{' '}
                                    {warnings.text}
                                </p>
                            )}
                        </div>
                    )}
                </div>
            </div>

            {(facts.length > 0 || maker.length > 0) && (
                <div className="mt-14 grid items-start gap-x-14 gap-y-10 @4xl:grid-cols-2">
                    <Facts title={factsTitle} level={level} facts={facts} />
                    <Facts title={makerTitle} level={level} facts={maker} />
                </div>
            )}

            {columns && variants.length > 0 && (
                <details open={variants.length <= 12} className="group mt-12">
                    <summary className="flex min-h-11 cursor-pointer list-none items-center gap-2 text-lg/7 font-semibold tracking-tight [&::-webkit-details-marker]:hidden">
                        <ChevronRight
                            aria-hidden="true"
                            className="size-4 shrink-0 transition-transform duration-180 group-open:rotate-90"
                        />
                        {variantsTitle}
                    </summary>
                    {/* Positioned, or what only a screen reader sees makes the page wider. */}
                    <div className="relative overflow-x-auto">
                        <table className="w-full min-w-180 border-separate border-spacing-0 text-left text-sm/5 tabular-nums">
                            <thead className="text-xs/4 text-current/80">
                                <tr>
                                    <th
                                        scope="col"
                                        className={`w-[30%] font-medium ${cell}`}
                                    >
                                        {columns.variant}
                                    </th>
                                    <th
                                        scope="col"
                                        className={`w-[12%] text-right font-medium ${cell}`}
                                    >
                                        {columns.price}
                                    </th>
                                    <th
                                        scope="col"
                                        className={`pl-8 font-medium ${cell}`}
                                    >
                                        {columns.availability}
                                    </th>
                                    <th
                                        scope="col"
                                        className={`w-[20%] font-medium ${cell}`}
                                    >
                                        {columns.code}
                                    </th>
                                    {hasGtin && (
                                        <th
                                            scope="col"
                                            className={`w-[16%] font-medium ${cell}`}
                                        >
                                            {columns.gtin}
                                        </th>
                                    )}
                                </tr>
                            </thead>
                            <tbody>
                                {variants.map((variant) => (
                                    <tr key={variant.href}>
                                        <th
                                            scope="row"
                                            className={`font-medium ${cell}`}
                                        >
                                            <span className="flex min-h-10 items-center gap-3">
                                                {variant.image && (
                                                    <BlockImage
                                                        src={variant.image}
                                                        alt=""
                                                        frame={1}
                                                        className="size-10 shrink-0 rounded-sm object-cover"
                                                    />
                                                )}
                                                <a
                                                    href={safeUrl(variant.href)}
                                                    aria-current={
                                                        variant.isChosen
                                                            ? 'true'
                                                            : undefined
                                                    }
                                                    className="py-2.5 underline underline-offset-4"
                                                >
                                                    {variant.title}
                                                </a>
                                                {variant.isChosen && (
                                                    <Check
                                                        aria-hidden="true"
                                                        className="size-4 shrink-0"
                                                    />
                                                )}
                                            </span>
                                        </th>
                                        <td
                                            className={`text-right font-semibold ${cell}`}
                                        >
                                            {variant.price}
                                        </td>
                                        <td className={`pl-8 ${cell}`}>
                                            <Availability
                                                state={variant.state}
                                                text={variant.availability}
                                            />
                                        </td>
                                        <td
                                            className={`text-current/80 ${cell}`}
                                        >
                                            {variant.code}
                                        </td>
                                        {hasGtin && (
                                            <td
                                                className={`text-current/80 ${cell}`}
                                            >
                                                {variant.gtin}
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </details>
            )}
        </article>
    );
}

function Facts({
    title,
    level,
    facts,
}: {
    title: string;
    level: 1 | 2 | 3 | 4;
    facts: Fact[];
}) {
    const Title = level === 1 ? 'h2' : level === 2 ? 'h3' : 'h4';

    return (
        facts.length > 0 && (
            <section className="min-w-0">
                <Title className="border-b pb-2 text-lg/7 font-semibold tracking-tight">
                    {title}
                </Title>
                <table className="w-full table-fixed border-separate border-spacing-0 text-left text-sm/6 tabular-nums">
                    <tbody>
                        {facts.map(({ name, text }) => (
                            <tr key={name + text} className="align-top">
                                <th
                                    scope="row"
                                    className="w-[38%] border-b py-2.5 pr-4 font-normal text-current/80"
                                >
                                    {name}
                                </th>
                                <td className="border-b py-2.5 whitespace-pre-line">
                                    {text}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </section>
        )
    );
}

function AddToCart({ sku, language, max, cart, words }: Buy) {
    const id = useId();

    return (
        <BlockForm action="/shop/cart/add">
            {({ processing, sent, errors }) => {
                const error = errors.form ?? errors.quantity ?? errors.sku;

                return (
                    <>
                        <input type="hidden" name="sku" value={sku} />
                        <input type="hidden" name="language" value={language} />
                        <div className="flex flex-wrap items-end gap-3">
                            <div className="grid gap-2">
                                <label
                                    htmlFor={id}
                                    className="text-sm/6 font-medium"
                                >
                                    {words.quantity}
                                </label>
                                <Input
                                    id={id}
                                    name="quantity"
                                    type="number"
                                    inputMode="numeric"
                                    min={1}
                                    max={max}
                                    defaultValue={1}
                                    required
                                    aria-invalid={Boolean(error)}
                                    aria-describedby={
                                        error ? `${id}-error` : undefined
                                    }
                                    className="h-12 w-24 text-base md:h-12 md:text-base"
                                />
                            </div>
                            <Button
                                disabled={processing}
                                className="h-12 flex-1 px-6 text-base font-semibold"
                            >
                                {words.add}
                            </Button>
                        </div>
                        {error && (
                            <p
                                id={`${id}-error`}
                                role="alert"
                                className="mt-2 text-sm text-danger"
                            >
                                {error}
                            </p>
                        )}
                        <p role="status" className="text-base/7 not-empty:mt-3">
                            {sent && (
                                <>
                                    {words.added}{' '}
                                    <a
                                        href={safeUrl(cart)}
                                        className="font-medium underline underline-offset-4"
                                    >
                                        {words.see}
                                    </a>
                                </>
                            )}
                        </p>
                    </>
                );
            }}
        </BlockForm>
    );
}

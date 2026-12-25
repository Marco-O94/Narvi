import { CircleX } from 'lucide-react';
import type { ReactNode } from 'react';
import { BlockImage } from '@/lib/block-image';
import { safeUrl } from '@/lib/safe-url';
import { fill, signs } from '@/lib/site-parts';

export * from '@/lib/site-parts';

/** What the cart, the checkout and the page of an order share. Every price comes from the server, written out. */
export type Line = {
    id: number;
    title: string;
    options: { name: string; value: string }[];
    image: string | null;
    href?: string | null;
    quantity: number;
    price: string | null;
    before?: string | null;
    total: string | null;
    /** Such as the day on which it is sent. */
    note: string | null;
    /** Why it cannot be bought. */
    problem?: string | null;
};

export type Amounts = {
    discount: string | null;
    shipping: string | null;
    total: string;
    vat: string[];
};

/** How an order reaches who bought it. */
export type Way = {
    name: string;
    days: string | null;
    /** The address and the hours of a pickup. */
    place: string | null;
};

export type Country = { code: string; name: string };

export const Options = ({ countries }: { countries: Country[] }) =>
    countries.map(({ code, name }) => (
        <option key={code} value={code}>
            {name}
        </option>
    ));

/** The sign beside each state of an order. */
export const signOf = {
    pending: 'unpaid',
    waiting: 'waiting',
    processing: 'waiting',
    failed: 'failed',
    review: 'look',
    paid: 'done',
    shipped: 'done',
    collected: 'done',
    expired: 'over',
    cancelled: 'over',
} as const;

/** In a list, where nothing reads it out. */
export function OrderState({
    state,
    text,
}: {
    state: keyof typeof signOf;
    text: string;
}) {
    const { Icon, look } = signs[signOf[state]];

    return (
        <span className="inline-flex items-start gap-1.5">
            <Icon aria-hidden="true" className={`h-lh w-4 shrink-0 ${look}`} />
            {text}
        </span>
    );
}

export function LineList({
    lines,
    count,
    children,
}: {
    lines: Line[];
    /** How a quantity is said, with ":count". Left out where the visitor can change it. */
    count?: string;
    children?: (line: Line) => ReactNode;
}) {
    return (
        <ul role="list" className="divide-y border-b">
            {lines.map((line) => (
                <li key={line.id} className="flex gap-4 py-5">
                    {line.image && (
                        <BlockImage
                            src={line.image}
                            alt=""
                            frame={1}
                            className="size-20 shrink-0 rounded-md object-cover"
                        />
                    )}
                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap justify-between gap-x-6 gap-y-1">
                            <p className="text-base/6 font-semibold">
                                {line.href ? (
                                    <a
                                        href={safeUrl(line.href)}
                                        className="underline-offset-4 hover:underline"
                                    >
                                        {line.title}
                                    </a>
                                ) : (
                                    line.title
                                )}
                            </p>
                            {line.total && !line.problem && (
                                <p className="text-base/6 font-semibold tabular-nums">
                                    {line.total}
                                </p>
                            )}
                        </div>
                        {line.options.map(({ name, value }) => (
                            <p key={name} className="text-sm/6 text-current/80">
                                {name}: {value}
                            </p>
                        ))}
                        {count && (
                            <p className="text-sm/6 text-current/80">
                                {fill(count, { count: line.quantity })}
                            </p>
                        )}
                        {line.note && (
                            <p className="text-sm/6 text-current/80">
                                {line.note}
                            </p>
                        )}
                        {line.problem && (
                            <p className="mt-1 flex items-start gap-2 text-sm/6 font-medium text-danger">
                                <CircleX
                                    aria-hidden="true"
                                    className="h-lh w-4 shrink-0"
                                />
                                {line.problem}
                            </p>
                        )}
                        {children?.(line)}
                    </div>
                </li>
            ))}
        </ul>
    );
}

export function AmountList({
    amounts,
    words,
}: {
    amounts: Amounts;
    words: { discount: string; shipping: string; total: string };
}) {
    return (
        <div className="text-base/7 tabular-nums">
            <dl className="space-y-1">
                {(['discount', 'shipping', 'total'] as const).map(
                    (name) =>
                        amounts[name] && (
                            <div
                                key={name}
                                className={`flex justify-between gap-6 ${name === 'total' ? 'border-t pt-3 text-xl/8 font-semibold not-first:mt-3 first:border-0 first:pt-0' : ''}`}
                            >
                                <dt>{words[name]}</dt>
                                <dd>{amounts[name]}</dd>
                            </div>
                        ),
                )}
            </dl>
            {amounts.vat.map((text) => (
                <p key={text} className="text-sm/6 text-current/80">
                    {text}
                </p>
            ))}
        </div>
    );
}

export const WayText = ({ way }: { way: Way }) => (
    <>
        {way.days && (
            <span className="block text-sm/6 text-current/80">{way.days}</span>
        )}
        {way.place && (
            <span className="block text-sm/6 whitespace-pre-line text-current/80">
                {way.place}
            </span>
        )}
    </>
);

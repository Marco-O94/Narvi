import {
    CircleCheck,
    CircleX,
    Clock,
    Hourglass,
    OctagonAlert,
} from 'lucide-react';
import type { ComponentProps, ReactNode } from 'react';
import { Input } from '@/components/ui/input';
import { BlockImage } from '@/lib/block-image';
import { safeUrl } from '@/lib/safe-url';
import { cn } from '@/lib/utils';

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

export const control = 'h-11 text-base md:h-11 md:text-base';
export const select =
    'h-11 w-full rounded-md border border-input bg-card px-3 text-base outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-danger';
export const link = 'font-medium underline underline-offset-4';
/** The one action of a page, and the others. */
export const main = 'h-12 px-8 text-base font-semibold';
export const other = 'h-11 border-input px-5 text-base';
/** One of some answers, marked like the chosen variant of a product. */
export const choice =
    'flex min-h-12 cursor-pointer items-start gap-3 rounded-md border border-input bg-card px-4 py-2.5 text-base/6 text-card-foreground transition-colors duration-180 hover:border-foreground has-checked:ring-2 has-checked:ring-foreground';
/** Its radio button, or a checkbox. */
export const mark = 'mt-0.5 size-5 shrink-0 accent-foreground';

export type Country = { code: string; name: string };

export const Options = ({ countries }: { countries: Country[] }) =>
    countries.map(({ code, name }) => (
        <option key={code} value={code}>
            {name}
        </option>
    ));

/** "Only :count left" with the values in it. */
export const fill = (text: string, values: Record<string, string | number>) =>
    text.replace(/:([a-z]+)/g, (all, name: string) =>
        String(values[name] ?? all),
    );

export function Sheet({
    title,
    isNarrow = false,
    children,
}: {
    title: string;
    /** For what is read and filled in from top to bottom. */
    isNarrow?: boolean;
    children: ReactNode;
}) {
    return (
        <div className="px-5 pt-8 pb-18 wrap-break-word @2xl:px-8">
            <div className="mx-auto w-full max-w-6xl">
                <div className={isNarrow ? 'max-w-3xl' : undefined}>
                    <h1 className="text-4xl/11 font-semibold tracking-tight text-balance">
                        {title}
                    </h1>
                    {children}
                </div>
            </div>
        </div>
    );
}

export function Part({
    title,
    children,
    className,
}: {
    title: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section className={cn('mt-12 min-w-0', className)}>
            <h2 className="border-b pb-2 text-lg/7 font-semibold tracking-tight">
                {title}
            </h2>
            {children}
        </section>
    );
}

/** What stands beside the articles: the total and what belongs to it. */
export const Aside = ({ children }: { children: ReactNode }) => (
    <div className="min-w-0 rounded-lg border bg-card p-5 text-card-foreground @lg:p-6">
        {children}
    </div>
);

const signs = {
    done: { Icon: CircleCheck, look: 'text-success' },
    unpaid: { Icon: Clock, look: 'text-warning' },
    waiting: { Icon: Hourglass, look: '' },
    look: { Icon: OctagonAlert, look: 'text-warning' },
    failed: { Icon: CircleX, look: 'text-danger' },
    over: { Icon: CircleX, look: 'text-current/80' },
};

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

/** How something stands, read out when it changes. */
export function Status({
    sign = 'done',
    children,
}: {
    sign?: keyof typeof signs;
    children: ReactNode;
}) {
    const { Icon, look } = signs[sign];

    return (
        <p
            role="status"
            className="mt-6 flex max-w-3xl items-start gap-3 rounded-lg border bg-card px-5 py-4 text-base/7 font-medium text-card-foreground"
        >
            <Icon aria-hidden="true" className={`h-lh w-5 shrink-0 ${look}`} />
            <span className="min-w-0">{children}</span>
        </p>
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

export function Field({
    id,
    label,
    hint,
    error,
    children,
    ...input
}: {
    id: string;
    label: string;
    hint?: string;
    error?: string;
    /** Another control than a line of text. */
    children?: (control: {
        id: string;
        'aria-invalid': boolean;
        'aria-describedby': string | undefined;
    }) => ReactNode;
} & Omit<ComponentProps<'input'>, 'children'>) {
    const described =
        [hint && `${id}-hint`, error && `${id}-error`]
            .filter(Boolean)
            .join(' ') || undefined;
    const props = {
        id,
        'aria-invalid': Boolean(error),
        'aria-describedby': described,
    };

    return (
        <div className="grid min-w-0 content-start gap-2">
            <label htmlFor={id} className="text-base font-medium">
                {label}
            </label>
            {children ? (
                children(props)
            ) : (
                <Input {...props} {...input} className={control} />
            )}
            {hint && (
                <p id={`${id}-hint`} className="text-sm/6 text-current/80">
                    {hint}
                </p>
            )}
            <FieldError id={`${id}-error`} message={error} />
        </div>
    );
}

export function FieldError({ id, message }: { id: string; message?: string }) {
    return message ? (
        <p id={id} role="alert" className="text-sm/6 text-danger">
            {message}
        </p>
    ) : null;
}

/** One provider alone is not asked, only said. */
export function ProviderChoice({
    providers,
    label,
    isTitled = false,
    chosen,
    error,
    onChoose,
}: {
    providers: { name: string; label: string }[];
    label: string;
    /** The heading above says the label already. */
    isTitled?: boolean;
    chosen: string;
    error?: string;
    onChoose: (name: string) => void;
}) {
    if (providers.length === 1) {
        return (
            <>
                <input type="hidden" name="provider" value={chosen} />
                <p className="text-base/7">{providers[0].label}</p>
            </>
        );
    }

    return (
        <fieldset
            aria-describedby={error ? 'provider-error' : undefined}
            className="space-y-3"
        >
            <legend
                className={isTitled ? 'sr-only' : 'mb-3 text-base font-medium'}
            >
                {label}
            </legend>
            {providers.map(({ name, label }) => (
                <label key={name} className={choice}>
                    <input
                        type="radio"
                        name="provider"
                        value={name}
                        checked={name === chosen}
                        onChange={() => onChoose(name)}
                        className={mark}
                    />
                    {label}
                </label>
            ))}
            <FieldError id="provider-error" message={error} />
        </fieldset>
    );
}

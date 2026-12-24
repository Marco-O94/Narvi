import type { ComponentProps, ReactNode } from 'react';
import { Input } from '@/components/ui/input';
import { BlockImage } from '@/lib/block-image';
import { safeUrl } from '@/lib/safe-url';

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
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <div className="mx-auto w-full max-w-5xl px-5 py-10 wrap-break-word @2xl:py-14">
            <h1 className="text-3xl/9 font-semibold text-balance">{title}</h1>
            {children}
        </div>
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
        <ul role="list" className="divide-y border-y">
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
                            <p className="font-medium">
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
                                <p className="font-medium">{line.total}</p>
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
                            <p className="mt-1 text-sm/6 font-medium text-danger">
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
        <div className="mt-5 text-base/7">
            <dl>
                {(['discount', 'shipping', 'total'] as const).map(
                    (name) =>
                        amounts[name] && (
                            <div
                                key={name}
                                className={`flex justify-between gap-6 ${name === 'total' ? 'text-xl/8 font-semibold' : ''}`}
                            >
                                <dt>{words[name]}</dt>
                                <dd>{amounts[name]}</dd>
                            </div>
                        ),
                )}
            </dl>
            {amounts.vat.map((text) => (
                <p key={text} className="text-right text-sm/6 text-current/80">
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
    chosen,
    error,
    onChoose,
}: {
    providers: { name: string; label: string }[];
    label: string;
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
            className="space-y-2"
        >
            <legend className="mb-2 text-base font-medium">{label}</legend>
            {providers.map(({ name, label }) => (
                <label
                    key={name}
                    className="flex min-h-11 items-center gap-3 rounded-md border px-4"
                >
                    <input
                        type="radio"
                        name="provider"
                        value={name}
                        checked={name === chosen}
                        onChange={() => onChoose(name)}
                        className="size-4"
                    />
                    {label}
                </label>
            ))}
            <FieldError id="provider-error" message={error} />
        </fieldset>
    );
}

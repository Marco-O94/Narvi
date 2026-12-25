import {
    CircleCheck,
    CircleX,
    Clock,
    Hourglass,
    OctagonAlert,
} from 'lucide-react';
import type { ComponentProps, ReactNode } from 'react';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

/** What the public pages share on which a module sells something: their form, their fields and how something stands. */
export const control = 'h-11 text-base md:h-11 md:text-base';
export const select =
    'h-11 w-full rounded-md border border-input bg-card px-3 text-base outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-danger';
export const link = 'font-medium underline underline-offset-4';
/** The one action of a page, and the others. */
export const main = 'h-12 px-8 text-base font-semibold';
export const other = 'h-11 border-input px-5 text-base';
/** One of some answers. */
export const choice =
    'flex min-h-12 cursor-pointer items-start gap-3 rounded-md border border-input bg-card px-4 py-2.5 text-base/6 text-card-foreground transition-colors duration-180 hover:border-foreground has-checked:ring-2 has-checked:ring-foreground';
/** Its radio button, or a checkbox. */
export const mark = 'mt-0.5 size-5 shrink-0 accent-foreground';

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

/** What stands beside the rest: the total and what belongs to it. */
export const Aside = ({ children }: { children: ReactNode }) => (
    <div className="min-w-0 rounded-lg border bg-card p-5 text-card-foreground @lg:p-6">
        {children}
    </div>
);

export const signs = {
    done: { Icon: CircleCheck, look: 'text-success' },
    unpaid: { Icon: Clock, look: 'text-warning' },
    waiting: { Icon: Hourglass, look: '' },
    look: { Icon: OctagonAlert, look: 'text-warning' },
    failed: { Icon: CircleX, look: 'text-danger' },
    over: { Icon: CircleX, look: 'text-current/80' },
};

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
                <input
                    type="hidden"
                    name="provider"
                    value={providers[0].name}
                />
                <p className="text-base/7">{providers[0].label}</p>
                <FieldError id="provider-error" message={error} />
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
                        required
                        data-refused={error ? '' : undefined}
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

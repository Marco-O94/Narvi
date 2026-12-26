import { useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { flushSync } from 'react-dom';
import { DateField } from '@/components/date-field';
import { FieldRow } from '@/components/field-row';
import { StatusBadge } from '@/components/status-badge';
import type { State } from '@/components/status-badge';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { language, t, tn } from '@/lib/t';
import { cn } from '@/lib/utils';

export { Picture } from '@/components/picture';
export { textLink } from '@/components/text-link';

export type BookingRow = {
    id: number;
    /** Null until it is confirmed, and for a test. */
    code: string | null;
    status:
        | 'requested'
        | 'pending'
        | 'confirmed'
        | 'completed'
        | 'cancelled'
        | 'refused'
        | 'expired';
    is_test: boolean;
    title: string;
    /** Who takes a place. */
    people: number;
    /** "2 adults, 1 × Children 3 to 12". Null when the offer counts nobody apart. */
    party: string | null;
    /** Nights, or slots in a row. */
    units: number;
    unit: 'night' | 'slot';
    /** Local dates of the place. For nights the last one is the day of departure. */
    first_date: string;
    last_date: string;
    /** Local times, with the offset when one comes twice on that day. */
    starts: string;
    ends: string;
    resources: string[];
    currency: string;
    /** Whole cents, as every amount here. */
    total: number;
    money: keyof ReturnType<typeof moneys>;
    problem: string | null;
    no_show: boolean;
    name: string | null;
    hold_until: string | null;
    /** Somebody asked for it, and nobody answered in time. */
    is_unanswered: boolean;
    revision: number;
    url: string;
};

export const grid = {
    four: 'grid items-start gap-x-5 gap-y-4 grid-cols-[repeat(auto-fit,minmax(min(100%,9.75rem),1fr))]',
    two: 'grid items-start gap-x-5 gap-y-4 grid-cols-[repeat(auto-fit,minmax(min(100%,16rem),1fr))]',
};

/** A local date is no moment: another time zone must not move it. */
const inUtc = (date: string, format: Intl.DateTimeFormatOptions) =>
    new Date(`${date}T00:00:00Z`).toLocaleDateString(language(), {
        ...format,
        timeZone: 'UTC',
    });

export const dateText = (date: string) => inUtc(date, { dateStyle: 'medium' });

/** "Sat, Jun 19". */
export const dayText = (date: string) =>
    inUtc(date, { weekday: 'short', month: 'short', day: 'numeric' });

export const dayName = (date: string) => inUtc(date, { dateStyle: 'full' });

/** In the time of the place, as all that stands beside it. */
export const momentAt = (moment: string, timeZone: string) =>
    new Date(moment).toLocaleString(language(), {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone,
    });

/** Take a row away or move it. Its button goes or is off after that, so the focus goes to another one. */
export const thenFocus = (change: () => void, id: string) => {
    flushSync(change);
    document.getElementById(id)?.focus();
};

/** What is typed in a field until it counts, or what the server says once that is something else. */
export function useTyped(value: string) {
    const [own, setOwn] = useState({ value, typed: value });

    if (own.value !== value) {
        setOwn({ value, typed: value });
    }

    return [
        own.value === value ? own.typed : value,
        (typed: string) => setOwn({ value, typed }),
    ] as const;
}

export const nameOf = ({ code, is_test }: BookingRow) =>
    is_test ? t('Test booking') : (code ?? t('Not confirmed'));

type Times = Pick<BookingRow, 'first_date' | 'last_date' | 'starts' | 'ends'>;

/** From one time to another, in the time of the place. */
export const spanOf = ({ first_date, last_date, starts, ends }: Times) =>
    first_date === last_date
        ? t(':day, :from to :until', {
              day: dateText(first_date),
              from: starts,
              until: ends,
          })
        : t(':day, :from to :last, :until', {
              day: dayText(first_date),
              from: starts,
              last: dateText(last_date),
              until: ends,
          });

/** What another calendar has at the time of a booking. */
export type Clash = Times & {
    place: number;
    calendar: string;
    resource: string;
};

/** When it is, in the time of the place. */
export const whenOf = (booking: BookingRow) =>
    booking.unit === 'night'
        ? t(':from to :until', {
              from: dayText(booking.first_date),
              until: dateText(booking.last_date),
          })
        : t(':day, :from to :until', {
              day: dateText(booking.first_date),
              from: booking.starts,
              until: booking.ends,
          });

/** Who comes, with the children by their kind when they are counted apart. */
export const partyOf = ({ party, people }: BookingRow) =>
    party ?? tn(':count person|:count people', people);

const states = () =>
    ({
        requested: ['waits', t('Waits for your answer')],
        pending: ['draft', t('Waits for the payment')],
        confirmed: ['done', t('Confirmed', {}, 'booking')],
        completed: ['off', t('Completed', {}, 'booking')],
        cancelled: ['off', t('Cancelled', {}, 'booking')],
        refused: ['off', t('Refused', {}, 'booking')],
        expired: ['off', t('Not paid in time')],
    }) as const;

export const moneys = () => ({
    none: t('Nothing to pay'),
    on_arrival: t('Pays on arrival'),
    waiting: t('Not paid yet'),
    on_its_way: t('Money on its way'),
    part: t('Partly paid'),
    paid: t('Paid'),
    part_refunded: t('Partly refunded'),
    refunded: t('Refunded'),
});

/** What is wrong, then what waits for a person, then how it stands. */
export const statesOf = (
    booking: BookingRow & { gives_back?: boolean },
): [State, string][] => [
    ...(booking.problem ? [['error', t('Problem')] as [State, string]] : []),
    ...(booking.gives_back
        ? [['waits', t('To give back')] as [State, string]]
        : []),
    ...(booking.no_show ? [['off', t('Did not come')] as [State, string]] : []),
    booking.is_unanswered
        ? ['off', t('Not answered in time')]
        : [...states()[booking.status]],
];

export const StateOf = ({ booking }: { booking: BookingRow }) =>
    statesOf(booking).map(([state, text]) => (
        <StatusBadge key={text} state={state}>
            {text}
        </StatusBadge>
    ));

export function Line({
    id,
    label,
    hint,
    error,
    required,
    value,
    onChange,
    ...input
}: Omit<ComponentProps<typeof Input>, 'value' | 'onChange'> & {
    id: string;
    label: string;
    hint?: ReactNode;
    error?: string;
    value: string;
    onChange: (value: string) => void;
}) {
    return (
        <FieldRow
            id={id}
            label={label}
            hint={hint}
            error={error}
            required={required}
        >
            {(control) =>
                input.type === 'date' ? (
                    <DateField {...control} value={value} onChange={onChange} />
                ) : (
                    <Input
                        {...control}
                        {...input}
                        value={value}
                        onChange={({ target }) => onChange(target.value)}
                    />
                )
            }
        </FieldRow>
    );
}

/** A list to choose from. With "none" it can be left empty. */
export function Choice({
    id,
    label,
    hint,
    error,
    none,
    value,
    options,
    disabled,
    onChange,
}: {
    id: string;
    label: string;
    hint?: ReactNode;
    error?: string;
    none?: string;
    value: string;
    options: [string, string][];
    disabled?: boolean;
    onChange: (value: string) => void;
}) {
    return (
        <FieldRow id={id} label={label} hint={hint} error={error}>
            {(control) => (
                <Select
                    value={value || '-'}
                    disabled={disabled}
                    onValueChange={(value) =>
                        onChange(value === '-' ? '' : value)
                    }
                >
                    <SelectTrigger {...control} className="w-full min-w-0">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {none && <SelectItem value="-">{none}</SelectItem>}
                        {options.map(([option, text]) => (
                            <SelectItem key={option} value={option}>
                                {text}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            )}
        </FieldRow>
    );
}

const weekdays = () => [
    t('Monday'),
    t('Tuesday'),
    t('Wednesday'),
    t('Thursday'),
    t('Friday'),
    t('Saturday'),
    t('Sunday'),
];

/** On which days of the week a row counts. None pressed is all of them. */
export const Weekdays = ({
    value,
    onChange,
}: {
    value: number[];
    onChange: (value: number[]) => void;
}) => (
    <fieldset className="grid gap-2">
        <legend className="mb-2 text-sm leading-none font-medium">
            {t('Days of the week')}
        </legend>
        <div className="flex flex-wrap gap-1">
            {weekdays().map((name, index) => {
                const day = index + 1;
                const isOn = value.includes(day);

                return (
                    <button
                        key={name}
                        type="button"
                        aria-pressed={isOn}
                        aria-label={name}
                        onClick={() =>
                            onChange(
                                isOn
                                    ? value.filter((other) => other !== day)
                                    : [...value, day].sort((a, b) => a - b),
                            )
                        }
                        className="h-9 min-w-9 rounded-md border border-input bg-card px-1.5 text-xs font-medium outline-none hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50 aria-pressed:border-foreground aria-pressed:bg-foreground aria-pressed:text-background max-md:h-10 max-md:min-w-10"
                    >
                        {name.slice(0, 2)}
                    </button>
                );
            })}
            {value.length === 0 && (
                <p className="ml-2 self-center text-xs/5 text-muted-foreground">
                    {t('None chosen: every day.')}
                </p>
            )}
        </div>
    </fieldset>
);

/** A checkbox in a list of them. */
export const Tick = ({
    checked,
    onChange,
    className,
    children,
}: {
    checked: boolean;
    onChange: (checked: boolean) => void;
    className?: string;
    children: ReactNode;
}) => (
    <label className={cn('flex items-start gap-3 text-sm/6', className)}>
        <input
            type="checkbox"
            className="mt-1.5 accent-foreground"
            checked={checked}
            onChange={({ target }) => onChange(target.checked)}
        />
        <span className="min-w-0">{children}</span>
    </label>
);

/** A row of a form: a new one has no id yet that could name it. */
let made = 0;
export const keyed = <Row extends object>(row: Row) => ({
    ...row,
    key: ++made,
});

export const withoutKey = <Row extends { key: number }>(
    row: Row,
): Omit<Row, 'key'> => {
    const { key: _, ...sent } = row;

    return sent;
};

/** Only the errors that no field of the form shows. */
export const otherErrors = (
    errors: Record<string, string>,
    shown: string[],
): Record<string, string> =>
    Object.fromEntries(
        Object.entries(errors).filter(([name]) => !shown.includes(name)),
    );

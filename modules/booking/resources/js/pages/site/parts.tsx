import type { Status } from '@/lib/site-parts';
import type { ComponentProps } from 'react';

/** What the pages of a booking share. Every time and every price comes from the server, written out. */
export type Amounts = {
    /** How the total is made up. */
    lines: { text: string; total: string }[];
    total: string;
    vat: string | null;
    /** What is paid now, came in, goes back or is still to pay. */
    rows: { name: string; amount: string }[];
};

/** The sign beside each state of a booking. */
export const signOf = {
    requested: 'waiting',
    refused: 'over',
    unanswered: 'over',
    pending: 'unpaid',
    waiting: 'waiting',
    processing: 'waiting',
    failed: 'failed',
    review: 'look',
    confirmed: 'done',
    completed: 'done',
    expired: 'over',
    no_place: 'look',
    cancelled: 'over',
    taken_back: 'over',
    withdrawn: 'look',
} satisfies Record<string, ComponentProps<typeof Status>['sign']>;

export function AmountList({
    amounts,
    total,
}: {
    amounts: Amounts;
    /** The word for it. */
    total: string;
}) {
    return (
        <dl className="space-y-1 text-base/7 tabular-nums">
            {amounts.lines.map(({ text, total }) => (
                <Row key={text} name={text} amount={total} />
            ))}
            <div className="flex justify-between gap-6 border-t pt-3 text-xl/8 font-semibold not-first:mt-3 first:border-0 first:pt-0">
                <dt>{total}</dt>
                <dd>{amounts.total}</dd>
            </div>
            {amounts.vat && (
                <div className="text-sm/6 text-current/80">{amounts.vat}</div>
            )}
            {amounts.rows.map(({ name, amount }) => (
                <Row key={name} name={name} amount={amount} />
            ))}
        </dl>
    );
}

const Row = ({ name, amount }: { name: string; amount: string }) => (
    <div className="flex justify-between gap-6">
        <dt className="min-w-0">{name}</dt>
        <dd className="shrink-0">{amount}</dd>
    </div>
);

/** What is booked: when, for how many and with whom. */
export function What({
    booking,
}: {
    booking: {
        title: string;
        when: string[];
        people: string;
        resource: string | null;
    };
}) {
    return (
        <div className="mt-4 text-base/7">
            <p className="text-lg/7 font-semibold">{booking.title}</p>
            {booking.when.map((line, index) => (
                <p
                    key={line}
                    className={
                        // The last one says by which clock.
                        index === booking.when.length - 1
                            ? 'text-sm/6 text-current/80'
                            : undefined
                    }
                >
                    {line}
                </p>
            ))}
            <p className="mt-2">{booking.people}</p>
            {booking.resource && <p>{booking.resource}</p>}
        </div>
    );
}

/** What comes back to whoever cancels, and whether they can withdraw. */
export const Rules = ({ title, lines }: { title: string; lines: string[] }) => (
    <div className="mt-6 text-base/7">
        <h3 className="font-semibold">{title}</h3>
        <ul className="mt-1 list-disc space-y-1 pl-5">
            {lines.map((line) => (
                <li key={line}>{line}</li>
            ))}
        </ul>
    </div>
);

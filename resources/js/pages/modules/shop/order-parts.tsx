import { StatusBadge } from '@/components/status-badge';

export type OrderRow = {
    id: number;
    /** Null until it is paid, and for a test. */
    number: number | null;
    status: 'pending' | 'paid' | 'shipped' | 'expired' | 'cancelled';
    is_test: boolean;
    country: string;
    currency: string;
    /** Whole cents, as every amount here. */
    total: number;
    refunded_total: number;
    problem: string | null;
    placed_at: string;
};

export const nameOf = ({ number, is_test }: OrderRow) =>
    is_test ? 'Test' : number === null ? 'Not paid' : `Order ${number}`;

const states = {
    pending: ['off', 'Not paid yet'],
    paid: ['waits', 'To send'],
    shipped: ['done', 'Sent'],
    expired: ['off', 'Not paid in time'],
    cancelled: ['off', 'Cancelled'],
} as const;

/** Each with its shape: what went back, then how it stands. */
export const statesOf = (order: OrderRow) => [
    ...(order.refunded_total > 0
        ? [
              [
                  'off',
                  order.refunded_total < order.total
                      ? 'Partly refunded'
                      : 'Refunded',
              ] as const,
          ]
        : []),
    states[order.status],
];

export const State = ({ order }: { order: OrderRow }) =>
    statesOf(order).map(([state, text]) => (
        <StatusBadge key={text} state={state}>
            {text}
        </StatusBadge>
    ));

export const Elsewhere = ({
    checked,
    onChange,
}: {
    checked: boolean;
    onChange: (checked: boolean) => void;
}) => (
    <label className="flex items-start gap-3 text-sm/6">
        <input
            type="checkbox"
            className="mt-1.5 accent-foreground"
            checked={checked}
            onChange={({ target }) => onChange(target.checked)}
        />
        <span>
            I gave the money back already in another way. The provider is not
            asked, and this only writes it down.
        </span>
    </label>
);

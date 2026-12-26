import { StatusBadge } from '@/components/status-badge';
import { msg, t } from '@/lib/t';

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
    is_test
        ? t('Test')
        : number === null
          ? t('Order without number')
          : t('Order :number', { number });

const states = {
    pending: ['off', msg('Not paid yet', 'order')],
    paid: ['waits', msg('To send', 'order')],
    shipped: ['done', msg('Sent', 'order')],
    expired: ['off', msg('Not paid in time', 'order')],
    cancelled: ['off', msg('Cancelled', 'order')],
} as const;

/** Each with its shape: what went back, then how it stands. In English. */
export const statesOf = (order: OrderRow) => [
    ...(order.refunded_total > 0
        ? [
              [
                  'off',
                  order.refunded_total < order.total
                      ? msg('Partly refunded', 'order')
                      : msg('Refunded', 'order'),
              ] as const,
          ]
        : []),
    states[order.status],
];

export const State = ({ order }: { order: OrderRow }) =>
    statesOf(order).map(([state, text]) => (
        <StatusBadge key={text} state={state}>
            {t(text, {}, 'order')}
        </StatusBadge>
    ));

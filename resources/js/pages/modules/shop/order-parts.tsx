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

export const day = (moment: string) =>
    new Date(moment).toLocaleString('en', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });

export const nameOf = ({ number, is_test }: OrderRow) =>
    is_test ? 'Test' : number === null ? 'Not paid' : `Order ${number}`;

const states = {
    pending: ['neutral', 'Not paid yet'],
    paid: ['warning', 'To send'],
    shipped: ['positive', 'Sent'],
    expired: ['neutral', 'Not paid in time'],
    cancelled: ['neutral', 'Cancelled'],
} as const;

export function State({ order }: { order: OrderRow }) {
    const [tone, text] = states[order.status];

    return (
        <>
            {order.refunded_total > 0 && (
                <StatusBadge tone="neutral">
                    {order.refunded_total < order.total
                        ? 'Partly refunded'
                        : 'Refunded'}
                </StatusBadge>
            )}
            <StatusBadge tone={tone}>{text}</StatusBadge>
        </>
    );
}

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
            className="mt-1.5 accent-primary"
            checked={checked}
            onChange={({ target }) => onChange(target.checked)}
        />
        <span>
            I gave the money back already in another way. The provider is not
            asked, and this only writes it down.
        </span>
    </label>
);

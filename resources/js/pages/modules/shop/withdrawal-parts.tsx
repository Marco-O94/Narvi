import { ConfirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import { day } from '@/pages/modules/shop/amounts';
import { t } from '@/lib/t';

export type WithdrawalRow = {
    id: number;
    /** Of the order, as it was typed. */
    number: string;
    name: string;
    email: string;
    lines: { line: number; quantity: number }[] | null;
    /** What it is about, a line each. None for the whole order. */
    what: string[];
    sent_at: string;
    is_handled: boolean;
    /** The page of the order. Null when none has this number and this email. */
    order: string | null;
    url: string;
};

export const WithdrawalText = ({
    withdrawal,
}: {
    withdrawal: WithdrawalRow;
}) => (
    <div className="text-sm/6 wrap-anywhere">
        <p>
            {day(withdrawal.sent_at)}, {withdrawal.name}, {withdrawal.email}
        </p>
        <p className="whitespace-pre-line">
            {withdrawal.what.join('\n') || t('The whole order')}
        </p>
    </div>
);

export const Handled = ({ url }: { url: string }) => (
    <ConfirmDialog
        trigger={
            <Button size="sm" variant="outline">
                {t('Mark as settled', {}, 'withdrawal')}
            </Button>
        }
        title={t('Is the withdrawal settled?')}
        description={t(
            'It leaves the list of those that wait. No money moves, and the buyer is not told.',
        )}
        confirmLabel={t('Mark as settled', {}, 'withdrawal')}
        tone="default"
        form={{ action: url, method: 'post' }}
    />
);

import { useState } from 'react';
import type { ReactNode } from 'react';
import { CheckboxField } from '@/components/checkbox-field';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Form } from '@/components/form';
import { Button } from '@/components/ui/button';
import { Violations } from '@/components/violations';
import { msg, t } from '@/lib/t';

/** One of a list in a card: what, its state, and under it the rest. */
export const Row = ({
    badge,
    children,
}: {
    badge: ReactNode;
    children: ReactNode;
}) => (
    <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-1">
        <p className="tabular-nums">{children}</p>
        {badge}
    </div>
);

export const Amount = ({
    label,
    isStrong,
    children,
}: {
    label: string;
    isStrong?: boolean;
    children: ReactNode;
}) => (
    <div
        className={`flex justify-between gap-6 ${isStrong ? 'font-semibold' : ''}`}
    >
        <dt>{label}</dt>
        <dd>{children}</dd>
    </div>
);

export const AskAgain = ({ action }: { action: string }) => (
    <Form action={action} method="post" options={{ preserveScroll: true }}>
        {({ processing, errors }) => (
            <>
                <Button size="sm" variant="outline" disabled={processing}>
                    {t('Ask the provider again')}
                </Button>
                <Violations errors={errors} />
            </>
        )}
    </Form>
);

const allOf = {
    events: [msg('Show all events'), msg('Show fewer events')],
    mails: [msg('Show all mails'), msg('Show fewer mails')],
};

/** The last ones of a list that grows with an order or a booking, and the button that shows the others too. */
export function useLast<Item>(
    items: Item[],
    name: keyof typeof allOf,
    /** Whether a person must see it, however old it is. */
    isUrgent: (item: Item) => boolean = () => false,
) {
    const [isWhole, setWhole] = useState(false);
    const last = items.filter(
        (item, index) => index >= items.length - 5 || isUrgent(item),
    );

    return [
        isWhole ? items : last,
        last.length < items.length && (
            <Button
                size="sm"
                variant="ghost"
                className="-my-1 max-sm:-ml-3 sm:-mr-3"
                aria-expanded={isWhole}
                onClick={() => setWhole(!isWhole)}
            >
                {t(allOf[name][isWhole ? 1 : 0])}
            </Button>
        ),
    ] as const;
}

/** For a mail that was sent or failed, named after it. */
export const SendAgain = ({
    action,
    title,
}: {
    action: string;
    title: string;
}) => (
    <Form action={action} method="post" options={{ preserveScroll: true }}>
        {({ processing, errors }) => (
            <>
                <Button
                    size="sm"
                    variant="ghost"
                    className="max-sm:-ml-3 sm:-mr-3"
                    aria-label={t('Send again: :title', { title })}
                    disabled={processing}
                >
                    {t('Send again')}
                </Button>
                <Violations errors={errors} />
            </>
        )}
    </Form>
);

export const Elsewhere = ({
    checked,
    onChange,
}: {
    checked: boolean;
    onChange: (checked: boolean) => void;
}) => (
    <CheckboxField
        label={t('I already gave the money back in another way')}
        hint={t('The provider is not asked.')}
        checked={checked}
        onChange={onChange}
    />
);

/** For a payment that is no part of what was sold, such as a second one. */
export function GiveBack({
    of,
    url,
    amount,
    seen,
}: {
    of: 'order' | 'booking';
    url: string;
    amount: string;
    seen: number;
}) {
    const [elsewhere, setElsewhere] = useState(false);

    return (
        <ConfirmDialog
            trigger={
                <Button size="sm" variant="outline">
                    {t('Give :amount back', { amount })}
                </Button>
            }
            title={t('Give :amount back?', { amount })}
            description={t(
                of === 'order'
                    ? 'This payment is no part of the order, so all of it goes back. The order does not change.'
                    : 'This payment is no part of the booking, so all of it goes back. The booking does not change.',
            )}
            confirmLabel={t('Give it back')}
            data={{ seen, elsewhere }}
            form={{ action: url, method: 'post' }}
        >
            <Elsewhere checked={elsewhere} onChange={setElsewhere} />
        </ConfirmDialog>
    );
}

import { useState } from 'react';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Form } from '@/components/form';
import { Button } from '@/components/ui/button';
import { Violations } from '@/components/violations';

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

export const AskAgain = ({
    action,
    label = 'Ask the provider again',
}: {
    action: string;
    label?: string;
}) => (
    <Form action={action} method="post" options={{ preserveScroll: true }}>
        {({ processing, errors }) => (
            <>
                <Button size="sm" variant="outline" disabled={processing}>
                    {label}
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
                    Give {amount} back
                </Button>
            }
            title={`Give ${amount} back?`}
            description={`This payment is no part of the ${of}, so all of it goes back. The ${of} does not change.`}
            confirmLabel="Give it back"
            data={{ seen, elsewhere }}
            form={{ action: url, method: 'post' }}
        >
            <Elsewhere checked={elsewhere} onChange={setElsewhere} />
        </ConfirmDialog>
    );
}

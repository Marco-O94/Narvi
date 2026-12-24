import { Head, Link } from '@inertiajs/react';
import { Undo2 } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { Page, PageHeader } from '@/components/page';
import { Pagination } from '@/components/pagination';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Handled, WithdrawalText } from '@/pages/modules/shop/withdrawal-parts';
import type { WithdrawalRow } from '@/pages/modules/shop/withdrawal-parts';
import type { Paginated } from '@/types';

const address = '/admin/shop/withdrawals';

export default function Withdrawals({
    withdrawals,
}: {
    withdrawals: Paginated<WithdrawalRow>;
}) {
    return (
        <>
            <Head title="Withdrawals" />

            <Page>
                <PageHeader
                    title="Withdrawals"
                    description="Buyers who withdrew from the contract. Each got a receipt by mail. The money is due within 14 days."
                />
                {withdrawals.data.map((withdrawal) => (
                    <SectionCard
                        key={withdrawal.id}
                        title={`Order ${withdrawal.number}`}
                        description={
                            withdrawal.order === null
                                ? 'No order has this number and this email. Look for it, and write to the buyer when you do not find it.'
                                : undefined
                        }
                        action={
                            <div className="flex flex-wrap items-center gap-2">
                                {withdrawal.order && (
                                    <Button size="sm" variant="outline" asChild>
                                        <Link href={withdrawal.order}>
                                            See the order
                                        </Link>
                                    </Button>
                                )}
                                {withdrawal.is_handled ? (
                                    <StatusBadge tone="positive">
                                        Settled
                                    </StatusBadge>
                                ) : (
                                    <Handled url={withdrawal.url} />
                                )}
                            </div>
                        }
                    >
                        <WithdrawalText withdrawal={withdrawal} />
                    </SectionCard>
                ))}
                {withdrawals.data.length === 0 && (
                    <EmptyState icon={Undo2} title="Nobody withdrew" />
                )}
                <Pagination list={withdrawals} label="Withdrawals" />
            </Page>
        </>
    );
}

Withdrawals.layout = {
    breadcrumbs: [{ title: 'Withdrawals', href: address }],
};

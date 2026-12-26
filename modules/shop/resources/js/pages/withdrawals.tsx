import { Head, Link } from '@inertiajs/react';
import { Undo2 } from 'lucide-react';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
} from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { Page, PageHeader } from '@/components/page';
import { Pagination } from '@/components/pagination';
import { StatusBadge } from '@/components/status-badge';
import { day } from '@/pages/modules/shop/amounts';
import { Handled } from '@/pages/modules/shop/withdrawal-parts';
import type { WithdrawalRow } from '@/pages/modules/shop/withdrawal-parts';
import type { Paginated } from '@/types';
import { t } from '@/lib/t';

const address = '/admin/shop/withdrawals';

export default function Withdrawals({
    withdrawals,
}: {
    withdrawals: Paginated<WithdrawalRow>;
}) {
    return (
        <>
            <Head title={t('Withdrawals')} />

            <Page>
                <PageHeader
                    title={t('Withdrawals')}
                    description={t('The money is due within 14 days.')}
                />
                <ListCard label={t('Withdrawals')}>
                    {withdrawals.data.length > 0 ? (
                        <DataTable
                            columns={[
                                { title: t('Order'), width: '30%' },
                                { title: t('From what'), width: '30%' },
                                { title: t('When'), width: '18%' },
                                { title: t('State') },
                            ]}
                        >
                            {withdrawals.data.map((withdrawal) => (
                                <DataTableRow key={withdrawal.id}>
                                    <NameCell
                                        title={
                                            withdrawal.order ? (
                                                <Link href={withdrawal.order}>
                                                    {t('Order :number', {
                                                        number: withdrawal.number,
                                                    })}
                                                </Link>
                                            ) : (
                                                t('Order :number', {
                                                    number: withdrawal.number,
                                                })
                                            )
                                        }
                                        meta={`${withdrawal.name}, ${withdrawal.email}`}
                                    />
                                    <DataCell className="wrap-anywhere">
                                        <p className="whitespace-pre-line">
                                            {withdrawal.what.join('\n') ||
                                                t('The whole order')}
                                        </p>
                                        {withdrawal.order === null &&
                                            !withdrawal.is_handled && (
                                                <p className="mt-1 text-xs/4 text-warning">
                                                    {t(
                                                        'No order has this number and this email. Look for it, and write to the buyer when you do not find it.',
                                                    )}
                                                </p>
                                            )}
                                    </DataCell>
                                    <DataCell quiet>
                                        {day(withdrawal.sent_at)}
                                    </DataCell>
                                    <DataCell>
                                        {withdrawal.is_handled ? (
                                            <StatusBadge state="done">
                                                {t('Settled', {}, 'withdrawal')}
                                            </StatusBadge>
                                        ) : (
                                            <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                                                <StatusBadge state="waits">
                                                    {t(
                                                        'To settle',
                                                        {},
                                                        'withdrawal',
                                                    )}
                                                </StatusBadge>
                                                <Handled url={withdrawal.url} />
                                            </div>
                                        )}
                                    </DataCell>
                                </DataTableRow>
                            ))}
                        </DataTable>
                    ) : (
                        <EmptyState icon={Undo2} title={t('Nobody withdrew')}>
                            {t(
                                'A buyer who withdraws from an order appears here.',
                            )}
                        </EmptyState>
                    )}
                </ListCard>
                <Pagination list={withdrawals} label={t('Withdrawals')} />
            </Page>
        </>
    );
}

Withdrawals.layout = () => ({
    breadcrumbs: [{ title: t('Withdrawals'), href: address }],
});

import { Head, Link } from '@inertiajs/react';
import { Pencil, SearchX, TicketPercent, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import type { RefObject } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
} from '@/components/data-table';
import { MomentField } from '@/components/date-field';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { RowMenu } from '@/components/row-menu';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DialogClose, DialogFooter } from '@/components/ui/dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    day,
    digitsOf,
    priced,
    rateOf,
    typed,
    written,
} from '@/pages/modules/shop/amounts';
import { FormDialog, useDialogs } from '@/components/form-dialog';
import { local, moment } from '@/pages/modules/shop/prices';
import type { Paginated } from '@/types';
import { msg, t } from '@/lib/t';

type Kind = 'percent' | 'amount' | 'shipping';

export type Discount = {
    id: number;
    code: string;
    kind: Kind;
    /** Hundredths of a percent, or cents. */
    value: number | null;
    minimum: number | null;
    starts_at: string | null;
    ends_at: string | null;
    max_uses: number | null;
    max_uses_each: number | null;
    is_active: boolean;
    /** Orders that are paid or being paid. */
    uses: number;
    url: string;
};

const address = '/admin/shop/discounts';
const kinds: Record<Kind, string> = {
    percent: msg('A percentage off the products'),
    amount: msg('An amount off the products'),
    shipping: msg('Free delivery'),
};
const percent = (value: number) => String(Number(written(value, 2)));
const worth = ({ kind, value }: Discount, currency: string) =>
    kind === 'percent'
        ? `${rateOf(value!)}%`
        : kind === 'amount'
          ? priced(value!, currency)
          : t('Free delivery');

export default function Discounts({
    discounts,
    currency,
}: {
    discounts: Paginated<Discount>;
    currency: string;
}) {
    const add = useRef<HTMLButtonElement>(null);
    const { show, dialog } = useDialogs<'add'>();

    return (
        <>
            <Head title={t('Discount codes')} />

            <Page>
                <PageHeader
                    title={t('Discount codes')}
                    description={t(
                        'An order takes one code. A code for everybody can count as an announced reduction, for which the lowest price of the last 30 days matters: ask whoever advises you.',
                    )}
                    actions={
                        <Button ref={add} onClick={() => show('add')}>
                            {t('Add code')}
                        </Button>
                    }
                />

                <div className="space-y-4">
                    <ListCard
                        label={t('Discount codes')}
                        search={
                            <ListSearch
                                list={discounts}
                                label={t('Search by code')}
                            />
                        }
                    >
                        {discounts.data.length > 0 ? (
                            <DataTable
                                className="min-w-170"
                                columns={[
                                    { title: t('Code'), width: '22%' },
                                    { title: t('It gives'), width: '22%' },
                                    { title: t('When'), width: '24%' },
                                    {
                                        title: t('Used'),
                                        width: '12%',
                                        numeric: true,
                                    },
                                    { title: t('State'), width: '14%' },
                                    {
                                        title: t('Actions'),
                                        width: '6%',
                                        hidden: true,
                                    },
                                ]}
                            >
                                {discounts.data.map((discount) => (
                                    <DiscountRow
                                        key={discount.id}
                                        discount={discount}
                                        currency={currency}
                                        addButton={add}
                                    />
                                ))}
                            </DataTable>
                        ) : discounts.search ? (
                            <EmptyState
                                icon={SearchX}
                                title={t('No code matches “:search”', {
                                    search: discounts.search,
                                })}
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={address}>
                                            {t('Clear search')}
                                        </Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={TicketPercent}
                                title={t('No codes yet')}
                            >
                                {t(
                                    'Visitors type one in the cart to pay less.',
                                )}
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={discounts} label={t('Discount codes')} />
                </div>
            </Page>

            <DiscountDialog currency={currency} {...dialog('add')} />
        </>
    );
}

function DiscountRow({
    discount,
    currency,
    addButton,
}: {
    discount: Discount;
    currency: string;
    /** Where the keyboard goes once this row is gone. */
    addButton: RefObject<HTMLButtonElement | null>;
}) {
    const { show, dialog } = useDialogs<'edit' | 'delete'>();

    return (
        <DataTableRow>
            <NameCell
                title={
                    <button
                        type="button"
                        className="text-left"
                        onClick={() => show('edit')}
                    >
                        {discount.code}
                    </button>
                }
            />
            <DataCell>
                {worth(discount, currency)}
                {discount.minimum !== null && (
                    <span className="block text-xs/4 text-muted-foreground">
                        {t('from :price', {
                            price: priced(discount.minimum, currency),
                        })}
                    </span>
                )}
            </DataCell>
            <DataCell quiet>
                {[
                    discount.starts_at &&
                        t('from :date', { date: day(discount.starts_at) }),
                    discount.ends_at &&
                        t('until :date', { date: day(discount.ends_at) }),
                ]
                    .filter(Boolean)
                    .join(', ') || t('Always')}
            </DataCell>
            <DataCell numeric>
                {discount.max_uses === null
                    ? discount.uses
                    : t(':uses of :max_uses', {
                          uses: discount.uses,
                          max_uses: discount.max_uses,
                      })}
            </DataCell>
            <DataCell>
                <State discount={discount} />
            </DataCell>
            <DataCell className="px-2">
                <RowMenu
                    label={t('Actions for :code', { code: discount.code })}
                >
                    <DropdownMenuItem onSelect={() => show('edit')}>
                        <Pencil aria-hidden="true" />
                        {t('Edit')}
                    </DropdownMenuItem>
                    {discount.uses === 0 && (
                        <DropdownMenuItem
                            variant="destructive"
                            onSelect={() => show('delete')}
                        >
                            <Trash2 aria-hidden="true" />
                            {t('Delete code')}
                        </DropdownMenuItem>
                    )}
                </RowMenu>
                <DiscountDialog
                    discount={discount}
                    currency={currency}
                    {...dialog('edit')}
                />
                <ConfirmDialog
                    {...dialog('delete')}
                    title={t('Delete :code?', { code: discount.code })}
                    description={t('No order used it.')}
                    confirmLabel={t('Delete code')}
                    form={{ action: discount.url, method: 'delete' }}
                    fallbackFocus={addButton}
                />
            </DataCell>
        </DataTableRow>
    );
}

function State({ discount }: { discount: Discount }) {
    const now = new Date();
    const [state, text] = !discount.is_active
        ? (['off', t('Off')] as const)
        : discount.ends_at && new Date(discount.ends_at) <= now
          ? (['off', t('Ended', {}, 'code')] as const)
          : discount.max_uses !== null && discount.uses >= discount.max_uses
            ? (['off', t('Used up', {}, 'code')] as const)
            : discount.starts_at && new Date(discount.starts_at) > now
              ? (['off', t('Later', {}, 'code')] as const)
              : (['done', t('On')] as const);

    return <StatusBadge state={state}>{text}</StatusBadge>;
}

/** Adds a code, or changes the one it is given. */
function DiscountDialog({
    discount,
    currency,
    ...dialog
}: {
    discount?: Discount;
    currency: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const [kind, setKind] = useState<Kind>(discount?.kind ?? 'percent');
    const digits = digitsOf(currency);

    return (
        <FormDialog
            {...dialog}
            title={
                discount
                    ? t('Edit :code', { code: discount.code })
                    : t('Add a code')
            }
            description={t(
                discount
                    ? 'The code and its kind stay. Orders that were placed keep their discount.'
                    : 'The code and its kind cannot change later.',
            )}
        >
            <Form
                action={discount?.url ?? address}
                method={discount ? 'put' : 'post'}
                options={{ preserveScroll: true }}
                transform={(data) => ({
                    code: discount?.code ?? data.code,
                    kind,
                    value:
                        kind === 'shipping'
                            ? null
                            : typed(
                                  String(data.value),
                                  kind === 'percent' ? 2 : digits,
                              ),
                    minimum: typed(String(data.minimum), digits),
                    starts_at: moment(
                        String(data.starts_at),
                        discount?.starts_at ?? null,
                    ),
                    ends_at: moment(
                        String(data.ends_at),
                        discount?.ends_at ?? null,
                    ),
                    max_uses: typed(String(data.max_uses), 0),
                    max_uses_each: typed(String(data.max_uses_each), 0),
                    is_active: 'is_active' in data,
                })}
                onSuccess={() => dialog.onOpenChange(false)}
                noValidate
                className="space-y-5"
            >
                {({ processing, errors }) => {
                    const field = (
                        name:
                            | 'value'
                            | 'minimum'
                            | 'starts_at'
                            | 'ends_at'
                            | 'max_uses'
                            | 'max_uses_each',
                        label: string,
                        value: string,
                        hint?: string,
                    ) => (
                        <FieldRow
                            id={name}
                            label={label}
                            hint={hint}
                            required={name === 'value'}
                            error={errors[name]}
                        >
                            {(control) =>
                                name.endsWith('_at') ? (
                                    <MomentField
                                        {...control}
                                        name={name}
                                        defaultValue={value}
                                    />
                                ) : (
                                    <Input
                                        {...control}
                                        name={name}
                                        inputMode="decimal"
                                        defaultValue={value}
                                    />
                                )
                            }
                        </FieldRow>
                    );

                    return (
                        <>
                            <FieldRow
                                id="code"
                                label={t('Code')}
                                hint={t(
                                    'Letters, digits and hyphens. Capital letters or not makes no difference.',
                                )}
                                required
                                error={errors.code}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        name="code"
                                        maxLength={40}
                                        autoCapitalize="characters"
                                        spellCheck={false}
                                        disabled={discount !== undefined}
                                        defaultValue={discount?.code}
                                    />
                                )}
                            </FieldRow>
                            <FieldRow
                                id="kind"
                                label={t('What it gives')}
                                error={errors.kind}
                            >
                                {(control) => (
                                    <Select
                                        value={kind}
                                        disabled={discount !== undefined}
                                        onValueChange={(kind) =>
                                            setKind(kind as Kind)
                                        }
                                    >
                                        <SelectTrigger
                                            {...control}
                                            className="w-full"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {Object.entries(kinds).map(
                                                ([name, text]) => (
                                                    <SelectItem
                                                        key={name}
                                                        value={name}
                                                    >
                                                        {t(text)}
                                                    </SelectItem>
                                                ),
                                            )}
                                        </SelectContent>
                                    </Select>
                                )}
                            </FieldRow>
                            <p className="text-sm/6 text-muted-foreground">
                                {t('Leave empty what has no limit.')}
                            </p>
                            <div className="grid items-start gap-5 sm:grid-cols-2">
                                {kind !== 'shipping' &&
                                    field(
                                        'value',
                                        kind === 'percent'
                                            ? t('Percentage')
                                            : t('Amount in :currency', {
                                                  currency,
                                              }),
                                        discount?.value == null
                                            ? ''
                                            : kind === 'percent'
                                              ? percent(discount.value)
                                              : written(discount.value, digits),
                                    )}
                                {field(
                                    'minimum',
                                    t('Minimum spent on products, :currency', {
                                        currency,
                                    }),
                                    written(discount?.minimum ?? null, digits),
                                )}
                                {field(
                                    'starts_at',
                                    t('From', {}, 'day'),
                                    local(discount?.starts_at ?? null),
                                )}
                                {field(
                                    'ends_at',
                                    t('Until', {}, 'day'),
                                    local(discount?.ends_at ?? null),
                                )}
                                {field(
                                    'max_uses',
                                    t('Orders in all'),
                                    String(discount?.max_uses ?? ''),
                                )}
                                {field(
                                    'max_uses_each',
                                    t('Orders for each email'),
                                    String(discount?.max_uses_each ?? ''),
                                    t('Somebody can use another email.'),
                                )}
                            </div>
                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="is_active"
                                    name="is_active"
                                    value="1"
                                    defaultChecked={discount?.is_active ?? true}
                                />
                                <Label htmlFor="is_active">{t('On')}</Label>
                            </div>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        {t('Cancel')}
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing}>
                                    {t(discount ? 'Save' : 'Add code')}
                                </Button>
                            </DialogFooter>
                        </>
                    );
                }}
            </Form>
        </FormDialog>
    );
}

Discounts.layout = () => ({
    breadcrumbs: [{ title: t('Discount codes'), href: address }],
});

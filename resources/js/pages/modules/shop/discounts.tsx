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
    typed,
    written,
} from '@/pages/modules/shop/amounts';
import { FormDialog, useDialogs } from '@/components/form-dialog';
import { local, moment } from '@/pages/modules/shop/prices';
import type { Paginated } from '@/types';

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
    percent: 'A percentage of the articles',
    amount: 'An amount off the articles',
    shipping: 'Free delivery',
};
const percent = (value: number) => String(Number(written(value, 2)));
const worth = ({ kind, value }: Discount, currency: string) =>
    kind === 'percent'
        ? `${percent(value!)}%`
        : kind === 'amount'
          ? priced(value!, currency)
          : 'Free delivery';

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
            <Head title="Discount codes" />

            <Page>
                <PageHeader
                    title="Discount codes"
                    description="Visitors type one in the cart, and one counts for each order. A code that you give to everybody can be an announced reduction, for which the lowest price of the last 30 days matters: ask whoever advises you."
                    actions={
                        <Button ref={add} onClick={() => show('add')}>
                            Add code
                        </Button>
                    }
                />

                <div className="space-y-4">
                    <ListCard
                        label="Discount codes"
                        search={
                            <ListSearch
                                list={discounts}
                                label="Search by code"
                            />
                        }
                    >
                        {discounts.data.length > 0 ? (
                            <DataTable
                                className="min-w-170"
                                columns={[
                                    { title: 'Code', width: '22%' },
                                    { title: 'It gives', width: '22%' },
                                    { title: 'When', width: '24%' },
                                    {
                                        title: 'Used',
                                        width: '12%',
                                        numeric: true,
                                    },
                                    { title: 'State', width: '14%' },
                                    {
                                        title: 'Actions',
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
                                title={`No code matches “${discounts.search}”`}
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={address}>Clear search</Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={TicketPercent}
                                title="No codes yet"
                            >
                                Visitors type one in the cart to pay less.
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={discounts} label="Discount codes" />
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
                        from {priced(discount.minimum, currency)}
                    </span>
                )}
            </DataCell>
            <DataCell quiet>
                {[
                    discount.starts_at && `from ${day(discount.starts_at)}`,
                    discount.ends_at && `until ${day(discount.ends_at)}`,
                ]
                    .filter(Boolean)
                    .join(', ') || 'Always'}
            </DataCell>
            <DataCell numeric>
                {discount.max_uses === null
                    ? discount.uses
                    : `${discount.uses} of ${discount.max_uses}`}
            </DataCell>
            <DataCell>
                <State discount={discount} />
            </DataCell>
            <DataCell className="px-2">
                <RowMenu label={`Actions for ${discount.code}`}>
                    <DropdownMenuItem onSelect={() => show('edit')}>
                        <Pencil aria-hidden="true" />
                        Edit
                    </DropdownMenuItem>
                    {discount.uses === 0 && (
                        <DropdownMenuItem
                            variant="destructive"
                            onSelect={() => show('delete')}
                        >
                            <Trash2 aria-hidden="true" />
                            Delete code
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
                    title={`Delete ${discount.code}?`}
                    description="No order used it."
                    confirmLabel="Delete code"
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
        ? (['off', 'Off'] as const)
        : discount.ends_at && new Date(discount.ends_at) <= now
          ? (['off', 'Ended'] as const)
          : discount.max_uses !== null && discount.uses >= discount.max_uses
            ? (['off', 'Used up'] as const)
            : discount.starts_at && new Date(discount.starts_at) > now
              ? (['off', 'Later'] as const)
              : (['done', 'On'] as const);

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
            title={discount ? `Edit ${discount.code}` : 'Add a code'}
            description={
                discount
                    ? 'The code and its kind stay. Orders that were placed keep their discount.'
                    : 'The code and its kind cannot change later.'
            }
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
                            {(control) => (
                                <Input
                                    {...control}
                                    name={name}
                                    type={
                                        name.endsWith('_at')
                                            ? 'datetime-local'
                                            : 'text'
                                    }
                                    inputMode="decimal"
                                    defaultValue={value}
                                />
                            )}
                        </FieldRow>
                    );

                    return (
                        <>
                            <FieldRow
                                id="code"
                                label="Code"
                                hint="Letters, digits and hyphens. Capital letters or not makes no difference."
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
                                label="What it gives"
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
                                                        {text}
                                                    </SelectItem>
                                                ),
                                            )}
                                        </SelectContent>
                                    </Select>
                                )}
                            </FieldRow>
                            <div className="grid items-start gap-5 sm:grid-cols-2">
                                {kind !== 'shipping' &&
                                    field(
                                        'value',
                                        kind === 'percent'
                                            ? 'Percentage'
                                            : `Amount in ${currency}`,
                                        discount?.value == null
                                            ? ''
                                            : kind === 'percent'
                                              ? percent(discount.value)
                                              : written(discount.value, digits),
                                    )}
                                {field(
                                    'minimum',
                                    'Only from',
                                    written(discount?.minimum ?? null, digits),
                                    `What the articles cost, in ${currency}. Empty for any.`,
                                )}
                                {field(
                                    'starts_at',
                                    'From',
                                    local(discount?.starts_at ?? null),
                                    'Empty for at once.',
                                )}
                                {field(
                                    'ends_at',
                                    'Until',
                                    local(discount?.ends_at ?? null),
                                    'Empty for no end.',
                                )}
                                {field(
                                    'max_uses',
                                    'Orders in all',
                                    String(discount?.max_uses ?? ''),
                                    'Empty for no limit.',
                                )}
                                {field(
                                    'max_uses_each',
                                    'Orders for each email',
                                    String(discount?.max_uses_each ?? ''),
                                    'Empty for no limit. Somebody can use another email.',
                                )}
                            </div>
                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="is_active"
                                    name="is_active"
                                    value="1"
                                    defaultChecked={discount?.is_active ?? true}
                                />
                                <Label htmlFor="is_active">On</Label>
                            </div>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing}>
                                    {discount ? 'Save' : 'Add code'}
                                </Button>
                            </DialogFooter>
                        </>
                    );
                }}
            </Form>
        </FormDialog>
    );
}

Discounts.layout = {
    breadcrumbs: [{ title: 'Discount codes', href: address }],
};

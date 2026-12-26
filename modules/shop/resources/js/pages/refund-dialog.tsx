import { useState } from 'react';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Violations } from '@/components/violations';
import { digitsOf, priced, typed, written } from '@/pages/modules/shop/amounts';
import { Elsewhere } from '@/components/money-parts';
import type { Order, Refund } from '@/pages/modules/shop/order';
import { msg, t, tn } from '@/lib/t';

const reasons = {
    withdrawal: msg('The buyer withdraws'),
    defect: msg('A defect'),
    agreement: msg('Agreed with the buyer'),
    other: msg('Another reason'),
};

/** What some pieces of a line cost, as the server divides it: all of them together are exactly the line. */
const upTo = (paid: number, pieces: number, quantity: number) =>
    Math.floor((2 * paid * pieces + quantity) / (2 * quantity));

type Given = { line: number; quantity: number }[];

export function RefundDialog({
    order,
    refunds,
    url,
    given,
}: {
    order: Order;
    refunds: Refund[];
    url: string;
    /** What the buyer gives back in a withdrawal. The pieces are filled in. */
    given?: Given;
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button size={given ? 'sm' : 'default'} variant="outline">
                    {given ? t('Refund these') : t('Refund', {}, 'verb')}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogTitle>{t('Give money back')}</DialogTitle>
                <DialogDescription>
                    {t(
                        'It goes back the way it was paid. This cannot be undone.',
                    )}
                </DialogDescription>
                <RefundForm
                    order={order}
                    refunds={refunds}
                    url={url}
                    given={given}
                    onDone={() => setOpen(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

function RefundForm({
    order,
    refunds,
    url,
    given = [],
    onDone,
}: {
    order: Order;
    refunds: Refund[];
    url: string;
    given?: Given;
    onDone: () => void;
}) {
    const digits = digitsOf(order.currency);
    const price = (amount: number) => priced(amount, order.currency);
    const earlier = refunds.filter(
        ({ is_of_order, status }) => is_of_order && status !== 'failed',
    );
    const had = (line: number) =>
        earlier
            .flatMap(({ lines }) => lines)
            .filter((row) => row.line === line)
            .reduce((sum, { quantity }) => sum + quantity, 0);
    const lines = order.lines
        .map((line) => ({ ...line, had: had(line.id) }))
        .filter((line) => line.quantity > line.had);
    const delivery =
        order.shipping_total -
        earlier.reduce((sum, { shipping }) => sum + shipping, 0);
    // What goes back of it with the whole order.
    const standard = Math.min(delivery, order.standard_shipping);
    // An earlier refund can have given back an amount that belongs to no piece.
    const left =
        order.total - earlier.reduce((sum, { amount }) => sum + amount, 0);
    const costOf = (line: (typeof lines)[number], pieces: number) =>
        upTo(line.paid, line.had + pieces, line.quantity) -
        upTo(line.paid, line.had, line.quantity);
    /** These pieces, and the delivery with all of them, as far as the money that is left reaches. */
    const filled = (wanted: (line: (typeof lines)[number]) => number) => {
        let rest = left;
        const quantities: Record<number, number> = {};

        for (const line of lines) {
            let pieces = Math.min(line.quantity - line.had, wanted(line));

            while (pieces > 0 && costOf(line, pieces) > rest) {
                pieces--;
            }

            quantities[line.id] = pieces;
            rest -= costOf(line, pieces);
        }

        const isShort = lines.some(
            (line) =>
                quantities[line.id] <
                Math.min(line.quantity - line.had, wanted(line)),
        );
        const isAll =
            lines.length > 0 &&
            lines.every(
                (line) => quantities[line.id] === line.quantity - line.had,
            );

        return {
            quantities,
            shipping:
                isAll && Math.min(standard, rest) > 0
                    ? written(Math.min(standard, rest), digits)
                    : '',
            free: isShort && rest > 0 ? written(rest, digits) : '',
        };
    };
    const [start] = useState(() =>
        filled(
            ({ id }) => given.find(({ line }) => line === id)?.quantity ?? 0,
        ),
    );
    const [quantities, setQuantities] = useState(start.quantities);
    const [restock, setRestock] = useState<Record<number, boolean>>({});
    const [reason, setReason] = useState('withdrawal');
    const [shipping, setShipping] = useState(start.shipping);
    const [free, setFree] = useState(start.free);
    const [elsewhere, setElsewhere] = useState(false);

    const amounts = [typed(shipping, digits) ?? 0, typed(free, digits) ?? 0];
    const total = amounts.every((amount) => typeof amount === 'number')
        ? lines.reduce(
              (sum, line) => sum + costOf(line, quantities[line.id] ?? 0),
              amounts[0] + amounts[1],
          )
        : 0;

    return (
        <Form
            action={`${url}/refunds`}
            method="post"
            options={{ preserveScroll: true }}
            transform={() => ({
                seen: refunds.length,
                reason,
                pieces: lines
                    .filter(({ id }) => quantities[id])
                    .map(({ id }) => ({
                        line: id,
                        quantity: quantities[id],
                        restock: restock[id] ?? false,
                    })),
                shipping: typed(shipping, digits),
                free: typed(free, digits),
                elsewhere,
            })}
            onSuccess={onDone}
            noValidate
            className="space-y-5"
        >
            {({ processing, errors }) => (
                <>
                    <FieldRow
                        id="reason"
                        label={t('Why')}
                        error={errors.reason}
                    >
                        {(control) => (
                            <Select value={reason} onValueChange={setReason}>
                                <SelectTrigger {...control} className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {Object.entries(reasons).map(
                                        ([name, text]) => (
                                            <SelectItem key={name} value={name}>
                                                {t(text)}
                                            </SelectItem>
                                        ),
                                    )}
                                </SelectContent>
                            </Select>
                        )}
                    </FieldRow>
                    {lines.length > 0 && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => {
                                const all = filled(({ quantity }) => quantity);
                                setQuantities(all.quantities);
                                setShipping(all.shipping);
                                setFree(all.free);
                            }}
                        >
                            {t('Choose all that is left')}
                        </Button>
                    )}
                    {lines.map((line) => (
                        <div key={line.id} className="space-y-2">
                            <FieldRow
                                id={`pieces-${line.id}`}
                                label={t('Pieces of :title, :sku', {
                                    title: line.title,
                                    sku: line.sku,
                                })}
                                hint={tn(
                                    line.withdrawal
                                        ? ':count left|:count left'
                                        : ':count left. No right of withdrawal|:count left. No right of withdrawal',
                                    line.quantity - line.had,
                                )}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        type="number"
                                        min={0}
                                        max={line.quantity - line.had}
                                        value={quantities[line.id] ?? 0}
                                        onChange={({ target }) =>
                                            setQuantities({
                                                ...quantities,
                                                [line.id]: Math.max(
                                                    0,
                                                    Math.trunc(
                                                        Number(target.value),
                                                    ),
                                                ),
                                            })
                                        }
                                    />
                                )}
                            </FieldRow>
                            {(quantities[line.id] ?? 0) > 0 &&
                                line.taken > line.restocked && (
                                    <div className="flex items-center gap-2">
                                        <Checkbox
                                            id={`restock-${line.id}`}
                                            checked={restock[line.id] ?? false}
                                            onCheckedChange={(checked) =>
                                                setRestock({
                                                    ...restock,
                                                    [line.id]: checked === true,
                                                })
                                            }
                                        />
                                        <Label htmlFor={`restock-${line.id}`}>
                                            {t('Put them back into the stock')}
                                        </Label>
                                    </div>
                                )}
                        </div>
                    ))}
                    {delivery > 0 && (
                        <FieldRow
                            id="shipping"
                            label={t('Of the delivery, in :currency', {
                                currency: order.currency,
                            })}
                            hint={t(
                                ':left left. The cheapest delivery that was offered cost :price: when somebody withdraws from the whole order, that much goes back too.',
                                {
                                    left: price(delivery),
                                    price: price(order.standard_shipping),
                                },
                            )}
                            error={errors.shipping}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    inputMode="decimal"
                                    value={shipping}
                                    onChange={({ target }) =>
                                        setShipping(target.value)
                                    }
                                />
                            )}
                        </FieldRow>
                    )}
                    <FieldRow
                        id="free"
                        label={t('Another amount, in :currency', {
                            currency: order.currency,
                        })}
                        hint={t(
                            'Such as a reduction after a complaint. It belongs to no product.',
                        )}
                        error={errors.free}
                    >
                        {(control) => (
                            <Input
                                {...control}
                                inputMode="decimal"
                                value={free}
                                onChange={({ target }) => setFree(target.value)}
                            />
                        )}
                    </FieldRow>
                    <Elsewhere checked={elsewhere} onChange={setElsewhere} />
                    <Violations
                        errors={Object.fromEntries(
                            Object.entries(errors).filter(
                                ([name]) =>
                                    !['reason', 'shipping', 'free'].includes(
                                        name,
                                    ),
                            ),
                        )}
                    />
                    <p
                        role="status"
                        className={
                            total > left
                                ? 'text-sm/6 font-medium text-danger'
                                : 'text-sm/6 text-muted-foreground'
                        }
                    >
                        {t(
                            total > left
                                ? 'This is more than what is left of the order: :price.'
                                : 'Left of the order: :price.',
                            { price: price(left) },
                        )}
                    </p>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                {t('Cancel')}
                            </Button>
                        </DialogClose>
                        <Button
                            variant="destructive"
                            disabled={processing || total < 1 || total > left}
                        >
                            {t(
                                elsewhere
                                    ? 'Write down :price'
                                    : 'Give back :price',
                                { price: price(total) },
                            )}
                        </Button>
                    </DialogFooter>
                </>
            )}
        </Form>
    );
}

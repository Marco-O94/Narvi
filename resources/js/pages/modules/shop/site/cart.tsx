import { Form, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { safeUrl } from '@/lib/safe-url';
import {
    Aside,
    control,
    FieldError,
    LineList,
    main,
    other,
    Sheet,
} from './parts';
import type { Line } from './parts';

type Words = Record<
    | 'title'
    | 'empty'
    | 'quantity'
    | 'change'
    | 'remove'
    | 'each'
    | 'before'
    | 'subtotal'
    | 'delivery'
    | 'checkout'
    | 'blocked'
    | 'code'
    | 'use_code'
    | 'no_code'
    | 'discount'
    | 'rest',
    string
>;

/** What is typed, until the server stored another value. The field itself stays, and so does the focus. */
function useStored(stored: string) {
    const [last, setLast] = useState(stored);
    const [value, setValue] = useState(stored);

    if (last !== stored) {
        setLast(stored);
        setValue(stored);
    }

    return [value, setValue] as const;
}

export default function Cart({
    lines,
    total,
    discount,
    code,
    codeProblem,
    words,
    action,
    codeAction,
    checkout,
}: {
    lines: Line[];
    total: string | null;
    /** Null while no code counts. A code can also make the delivery free: then nothing is left to say. */
    discount: { amount: string; rest: string | null } | null;
    code: string | null;
    /** Why the code does not count now. */
    codeProblem: string | null;
    words: Words;
    /** Where a changed quantity goes. */
    action: string;
    codeAction: string;
    /** Null while something in the cart cannot be bought. */
    checkout: string | null;
}) {
    const { errors } = usePage().props;
    const empty = useRef<HTMLDivElement>(null);
    const totals = useRef<HTMLDivElement>(null);
    /** The button that was pressed can be gone with its line. */
    const keepFocus = () =>
        // Once the answer is there.
        setTimeout(() => {
            if (
                document.activeElement === null ||
                document.activeElement === document.body
            ) {
                (totals.current ?? empty.current)?.focus();
            }
        });

    return (
        <Sheet title={words.title}>
            <div
                ref={empty}
                role="status"
                tabIndex={-1}
                className="outline-none"
            >
                {lines.length === 0 && (
                    <p className="mt-6 text-base/7">{words.empty}</p>
                )}
            </div>
            <FieldError id="cart-error" message={errors.form} />
            {lines.length > 0 && (
                <div className="mt-6 grid items-start gap-x-14 gap-y-8 @4xl:grid-cols-[minmax(0,1fr)_22rem]">
                    <div className="min-w-0 border-t">
                        <LineList lines={lines}>
                            {(line) => (
                                <Change
                                    line={line}
                                    words={words}
                                    action={action}
                                    onDone={keepFocus}
                                    error={errors[`lines.${line.id}`]}
                                />
                            )}
                        </LineList>
                    </div>
                    <Aside>
                        {/* Said each time that it changes. */}
                        <div
                            ref={totals}
                            role="status"
                            tabIndex={-1}
                            className="tabular-nums outline-none"
                        >
                            <p className="flex justify-between gap-6 text-xl/8 font-semibold">
                                <span>{words.subtotal}</span>
                                <span>{total}</span>
                            </p>
                            {discount && (
                                <p className="mt-1 flex justify-between gap-6 text-base/7">
                                    <span>{words.discount}</span>
                                    <span>{discount.amount}</span>
                                </p>
                            )}
                            {discount?.rest && (
                                <p className="mt-1 flex justify-between gap-6 text-base/7 font-medium">
                                    <span>{words.rest}</span>
                                    <span>{discount.rest}</span>
                                </p>
                            )}
                        </div>
                        <p className="mt-2 text-sm/6 text-current/80">
                            {words.delivery}
                        </p>
                        {checkout ? (
                            <Button
                                asChild
                                className={`${main} mt-5 w-full whitespace-normal`}
                            >
                                <a href={safeUrl(checkout)}>{words.checkout}</a>
                            </Button>
                        ) : (
                            <p className="mt-5 text-base/7 font-medium">
                                {words.blocked}
                            </p>
                        )}
                        <Code
                            code={code}
                            error={errors.code ?? codeProblem ?? undefined}
                            words={words}
                            action={codeAction}
                            onDone={keepFocus}
                        />
                    </Aside>
                </div>
            )}
        </Sheet>
    );
}

function Code({
    code,
    error,
    words,
    action,
    onDone,
}: {
    code: string | null;
    error?: string;
    words: Words;
    action: string;
    onDone: () => void;
}) {
    const [typed, setTyped] = useStored(code ?? '');

    return (
        <div className="mt-6 border-t pt-5">
            <Form
                action={action}
                method="post"
                options={{ preserveScroll: true }}
                className="mb-2 flex items-end gap-3"
            >
                <div className="grid min-w-0 flex-1 gap-1">
                    <label htmlFor="code" className="text-sm/6">
                        {words.code}
                    </label>
                    <Input
                        id="code"
                        name="code"
                        maxLength={40}
                        required
                        autoComplete="off"
                        autoCapitalize="characters"
                        spellCheck={false}
                        value={typed}
                        onChange={({ target }) => setTyped(target.value)}
                        aria-invalid={Boolean(error)}
                        aria-describedby={error ? 'code-error' : undefined}
                        className={control}
                    />
                </div>
                <Button variant="outline" className={`${other} px-4`}>
                    {words.use_code}
                </Button>
            </Form>
            <FieldError id="code-error" message={error} />
            {code && (
                <Form
                    action={action}
                    method="post"
                    options={{ preserveScroll: true }}
                    onSuccess={onDone}
                >
                    <input type="hidden" name="code" value="" />
                    <Button
                        variant="ghost"
                        className="mt-1 -ml-4 h-11 px-4 text-base"
                    >
                        {words.no_code}
                    </Button>
                </Form>
            )}
        </div>
    );
}

function Change({
    line,
    words,
    action,
    onDone,
    error,
}: {
    line: Line;
    words: Words;
    action: string;
    onDone: () => void;
    error?: string;
}) {
    const [quantity, setQuantity] = useStored(String(line.quantity));
    const id = `quantity-${line.id}`;
    const isGone = line.price === null;

    return (
        <>
            {!isGone && (
                <p className="text-sm/6 text-current/80 tabular-nums">
                    {line.price} {words.each}
                    {line.before && (
                        <>
                            <span className="sr-only"> {words.before} </span>
                            <s className="ml-2">{line.before}</s>
                        </>
                    )}
                </p>
            )}
            <div className="mt-3 flex flex-wrap items-end gap-2">
                {!isGone && (
                    <Form
                        action={action}
                        method="post"
                        options={{ preserveScroll: true }}
                        onSuccess={onDone}
                        className="flex items-end gap-2"
                    >
                        <input type="hidden" name="line" value={line.id} />
                        <div className="grid gap-1">
                            <label htmlFor={id} className="text-sm/6">
                                {words.quantity}
                                <span className="sr-only">: {line.title}</span>
                            </label>
                            <Input
                                id={id}
                                name="quantity"
                                type="number"
                                inputMode="numeric"
                                min={0}
                                max={99}
                                required
                                value={quantity}
                                onChange={({ target }) =>
                                    setQuantity(target.value)
                                }
                                aria-invalid={Boolean(error)}
                                aria-describedby={
                                    error ? `${id}-error` : undefined
                                }
                                className={`${control} w-16`}
                            />
                        </div>
                        <Button variant="outline" className={`${other} px-4`}>
                            {words.change}
                        </Button>
                    </Form>
                )}
                <Form
                    action={action}
                    method="post"
                    options={{ preserveScroll: true }}
                    onSuccess={onDone}
                >
                    <input type="hidden" name="line" value={line.id} />
                    <input type="hidden" name="quantity" value={0} />
                    <Button variant="ghost" className="h-11 px-2 text-base">
                        {words.remove}
                        <span className="sr-only">{line.title}</span>
                    </Button>
                </Form>
            </div>
            <FieldError id={`${id}-error`} message={error} />
        </>
    );
}

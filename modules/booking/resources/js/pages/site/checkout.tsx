import { Form, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { BlockImage } from '@/lib/block-image';
import { measureCheckout } from '@/lib/measure-once';
import type { Sold } from '@/lib/measure-once';
import { safeUrl } from '@/lib/safe-url';
import {
    Aside,
    Field,
    FieldError,
    fill,
    link,
    main,
    mark,
    Part,
    ProviderChoice,
    Sheet,
} from '@/lib/site-parts';
import { AmountList, Rules, What } from './parts';

type Words = Record<
    | 'title'
    | 'what'
    | 'who'
    | 'name'
    | 'email'
    | 'email_hint'
    | 'phone'
    | 'note'
    | 'note_hint'
    | 'payment'
    | 'total'
    | 'now'
    | 'rest'
    | 'last'
    | 'back'
    | 'new_tab'
    | 'place'
    | 'place_free'
    | 'then'
    | 'then_arrival'
    | 'test',
    string
> & {
    /** That a person answers first: then the button books nothing yet. */
    answer?: string;
};

export default function Checkout({
    booking,
    amounts,
    rules,
    accept,
    begin,
    pages,
    providers,
    minutes,
    isTest,
    sent,
    address,
    back,
    event,
    old,
    words,
}: {
    booking: {
        title: string;
        image: string | null;
        when: string[];
        people: string;
        resource: string | null;
    };
    /** Null when nothing is to pay. */
    amounts: {
        lines: { text: string; total: string }[];
        total: string;
        vat: string | null;
        /** A part of it that is paid online, or null. */
        now: string | null;
        /** What is paid at the place, or null. */
        rest: string | null;
    } | null;
    rules: { title: string; lines: string[] };
    accept: string;
    /** What the visitor asks for when it begins while they can still withdraw. */
    begin: string | null;
    pages: { name: string; href: string }[];
    /** None when nothing is paid online. */
    providers: { name: string; label: string }[];
    /** How long the place is held for whoever pays. */
    minutes: number;
    isTest: boolean;
    /** What was chosen, and what this page shows of it in few characters: the server refuses it when that is no longer true. */
    sent: Record<string, string | number | null>;
    address: string;
    back: string;
    event: Sold | null;
    /** What was typed, after the browser sent the form by itself and the server refused it. */
    old: Record<string, string>;
    words: Words;
}) {
    const page = usePage();
    const area = useRef<HTMLDivElement>(null);
    const [provider, setProvider] = useState(
        old.provider ?? providers[0]?.name ?? '',
    );
    const paysWith =
        providers.length === 1
            ? providers[0]
            : providers.find(({ name }) => name === provider);
    // As text: each answer of the server brings another object with the same booking.
    const sold = event && JSON.stringify(event);

    useEffect(() => {
        if (sold) {
            measureCheckout(sold);
        }
    }, [sold]);

    const list = amounts && (
        <AmountList
            total={words.total}
            amounts={{
                ...amounts,
                rows: [
                    { name: words.now, amount: amounts.now },
                    { name: words.rest, amount: amounts.rest },
                ].filter((row): row is { name: string; amount: string } =>
                    Boolean(row.amount),
                ),
            }}
        />
    );
    const text = (
        errors: Record<string, string>,
        name: string,
        label: string,
        autoComplete: string,
        input: { maxLength: number; required?: boolean; type?: string },
        hint?: string,
    ) => (
        <Field
            id={name}
            name={name}
            label={label}
            hint={hint}
            error={errors[name]}
            defaultValue={old[name]}
            autoComplete={autoComplete}
            {...input}
        />
    );
    const tick = (
        errors: Record<string, string>,
        name: string,
        label: string,
    ) => (
        <div className="mt-5">
            <label className="flex items-start gap-3 text-base/7">
                <input
                    type="checkbox"
                    name={name}
                    value="1"
                    required
                    aria-invalid={Boolean(errors[name])}
                    aria-describedby={
                        errors[name] ? `${name}-error` : undefined
                    }
                    className={`${mark} mt-1`}
                />
                {label}
            </label>
            <FieldError id={`${name}-error`} message={errors[name]} />
        </div>
    );

    return (
        <Sheet title={words.title}>
            {isTest && <p className="mt-3 font-medium">{words.test}</p>}
            <div className="mt-6 grid items-start gap-x-14 gap-y-8 @4xl:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="min-w-0">
                    <Part title={words.what} className="mt-0">
                        <div className="flex items-start gap-5">
                            <div className="min-w-0 flex-1">
                                <What booking={booking} />
                                <p className="mt-3 text-base/7">
                                    <a href={safeUrl(back)} className={link}>
                                        {words.back}
                                    </a>
                                </p>
                            </div>
                            {booking.image && (
                                <BlockImage
                                    src={booking.image}
                                    alt=""
                                    frame={1}
                                    className="mt-5 size-24 shrink-0 rounded-md object-cover"
                                />
                            )}
                        </div>
                    </Part>
                    <Form
                        action={address}
                        method="post"
                        options={{ preserveScroll: 'errors' }}
                        onError={() =>
                            // Once the messages are there.
                            setTimeout(() =>
                                area.current
                                    ?.querySelector<HTMLElement>(
                                        '[aria-invalid=true], [data-refused]',
                                    )
                                    ?.focus(),
                            )
                        }
                    >
                        {({ processing, errors: refused }) => {
                            const errors = { ...page.props.errors, ...refused };

                            return (
                                <div ref={area}>
                                    {Object.entries(sent).map(
                                        ([name, value]) =>
                                            value !== null && (
                                                <input
                                                    key={name}
                                                    type="hidden"
                                                    name={name}
                                                    value={value}
                                                />
                                            ),
                                    )}

                                    <Part title={words.who}>
                                        <div className="mt-5 grid gap-5 @2xl:grid-cols-2">
                                            {text(
                                                errors,
                                                'name',
                                                words.name,
                                                'name',
                                                {
                                                    maxLength: 200,
                                                    required: true,
                                                },
                                            )}
                                            {text(
                                                errors,
                                                'phone',
                                                words.phone,
                                                'tel',
                                                { maxLength: 50, type: 'tel' },
                                            )}
                                            {text(
                                                errors,
                                                'email',
                                                words.email,
                                                'email',
                                                {
                                                    maxLength: 254,
                                                    required: true,
                                                    type: 'email',
                                                },
                                                words.email_hint,
                                            )}
                                        </div>
                                        <div className="mt-5">
                                            <Field
                                                id="note"
                                                label={words.note}
                                                hint={words.note_hint}
                                                error={errors.note}
                                            >
                                                {(control) => (
                                                    <Textarea
                                                        {...control}
                                                        name="note"
                                                        maxLength={2000}
                                                        defaultValue={old.note}
                                                        className="min-h-24 md:text-base/6"
                                                    />
                                                )}
                                            </Field>
                                        </div>
                                    </Part>

                                    {amounts && (
                                        <Part title={words.payment}>
                                            <div className="mt-5">
                                                {providers.length > 0 ? (
                                                    <ProviderChoice
                                                        providers={providers}
                                                        label={words.payment}
                                                        isTitled
                                                        chosen={
                                                            paysWith?.name ?? ''
                                                        }
                                                        error={errors.provider}
                                                        onChoose={setProvider}
                                                    />
                                                ) : (
                                                    <p className="text-base/7">
                                                        {words.then_arrival}
                                                    </p>
                                                )}
                                            </div>
                                            {/* Beside the fields when there is room for it. */}
                                            <div className="mt-6 @4xl:hidden">
                                                {list}
                                            </div>
                                        </Part>
                                    )}

                                    <Part title={words.last}>
                                        <Rules {...rules} />
                                        {tick(errors, 'accept', accept)}
                                        <p className="mt-2 flex flex-wrap gap-x-4 gap-y-1 pl-8 text-sm/6">
                                            {pages.map(({ name, href }) => (
                                                <a
                                                    key={href}
                                                    href={safeUrl(href)}
                                                    target="_blank"
                                                    rel="noopener"
                                                    className={link}
                                                >
                                                    {name}{' '}
                                                    <span className="sr-only">
                                                        {words.new_tab}
                                                    </span>
                                                </a>
                                            ))}
                                        </p>
                                        {begin && tick(errors, 'begin', begin)}
                                        {errors.form && (
                                            <p
                                                role="alert"
                                                data-refused
                                                tabIndex={-1}
                                                className="mt-5 rounded-lg border border-danger p-4 text-base/7 font-medium text-danger outline-none"
                                            >
                                                {errors.form}
                                            </p>
                                        )}
                                        <Button
                                            disabled={processing}
                                            className={`${main} mt-6 w-full whitespace-normal @2xl:w-fit`}
                                        >
                                            {amounts
                                                ? words.place
                                                : words.place_free}
                                        </Button>
                                        {words.answer && (
                                            <p className="mt-3 max-w-prose text-base/7">
                                                {words.answer}
                                            </p>
                                        )}
                                        {paysWith && (
                                            <p className="mt-2 text-sm/6 text-current/80">
                                                {fill(words.then, {
                                                    provider: paysWith.label,
                                                    minutes,
                                                })}
                                            </p>
                                        )}
                                    </Part>
                                </div>
                            );
                        }}
                    </Form>
                </div>
                {list && (
                    <div className="sticky top-6 hidden @4xl:block">
                        <Aside>{list}</Aside>
                    </div>
                )}
            </div>
        </Sheet>
    );
}

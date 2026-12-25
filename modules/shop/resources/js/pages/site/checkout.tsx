import { Form, router, usePage } from '@inertiajs/react';
import { CircleX } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { safeUrl } from '@/lib/safe-url';
import { measureCheckout } from '@/lib/measure-once';
import type { Sold } from '@/lib/measure-once';
import {
    AmountList,
    Aside,
    choice,
    Field,
    FieldError,
    fill,
    LineList,
    link,
    main,
    mark,
    Options,
    other,
    Part,
    ProviderChoice,
    select,
    Sheet,
    WayText,
} from './parts';
import type { Amounts, Country, Line, Way } from './parts';

type Words = Record<
    | 'title'
    | 'where'
    | 'offer'
    | 'country'
    | 'choose'
    | 'update'
    | 'how'
    | 'your_address'
    | 'new_tab'
    | 'who'
    | 'sign_in'
    | 'email'
    | 'email_hint'
    | 'phone'
    | 'address'
    | 'billing'
    | 'other_billing'
    | 'name'
    | 'company'
    | 'line1'
    | 'line2'
    | 'postcode'
    | 'city'
    | 'region'
    | 'province'
    | 'note'
    | 'note_hint'
    | 'payment'
    | 'order'
    | 'back'
    | 'accept'
    | 'place'
    | 'then'
    | 'klarna_company',
    string
>;

export default function Checkout({
    lines,
    amounts,
    countries,
    country,
    delivers,
    ways,
    way,
    refused,
    codeProblem,
    billingCountries,
    pages,
    providers,
    seen,
    address,
    cart,
    account,
    event,
    words,
    old,
}: {
    lines: Line[];
    amounts: Amounts;
    countries: Country[];
    /** Where it goes. Null until the visitor chose it: the rest of the page needs it. */
    country: string | null;
    delivers: string | null;
    /** How it can get there, each with its price. */
    ways: (Way & { id: number; isPickup: boolean; price: string })[];
    /** The chosen one. Null when nothing can go there. */
    way: number | null;
    /** Why some or all of it cannot go there. */
    refused: string | null;
    /** Why the discount code of the cart does not count any more. */
    codeProblem: string | null;
    billingCountries: Country[];
    /** The conditions and what else the buyer accepts. */
    pages: { name: string; href: string }[];
    providers: { name: string; label: string }[];
    /** What this page shows, in few characters: the server refuses the order when it is no longer true. */
    seen: string;
    address: string;
    cart: string;
    words: Words & { discount: string; shipping: string; total: string };
    /** Where somebody signs in. Null for who did. */
    account: string | null;
    event: Sold;
    /** What was typed, after the browser sent the form by itself and the server refused it. */
    old: Record<string, string>;
}) {
    const page = usePage();
    const area = useRef<HTMLDivElement>(null);
    const [hasOther, setHasOther] = useState('other_billing' in old);
    const [provider, setProvider] = useState(
        old.provider ?? providers[0]?.name ?? '',
    );
    const [companies, setCompanies] = useState({
        shipping: old['shipping.company'] ?? '',
        billing: old['billing.company'] ?? '',
    });
    // As text: each answer of the server brings another object with the same cart.
    const sold = JSON.stringify(event);

    useEffect(() => {
        measureCheckout(sold);
    }, [sold]);

    // What the visitor chose, until the server has the total of it.
    const [asked, setAsked] = useState<{
        country: string;
        way?: number;
    } | null>(null);
    const chosen = asked ?? { country, way };
    const isPickup = ways.find(({ id }) => id === way)?.isPickup === true;
    // Klarna is for persons. The server looks again.
    const isCompany =
        companies[isPickup || hasOther ? 'billing' : 'shipping'].trim() !== '';
    const choices = providers.filter(
        ({ name }) => name !== 'klarna' || !isCompany,
    );
    const paysWith =
        choices.length === 1
            ? choices[0]
            : choices.find(({ name }) => name === provider);
    const isOpen = country !== null && way !== null;
    // From then on it is only hidden, with what was typed, while nothing goes to the chosen country.
    const [wasOpen, setWasOpen] = useState(isOpen);

    if (isOpen && !wasOpen) {
        setWasOpen(true);
    }

    const choose = (next: { country: string; way?: number }) => {
        setAsked(next);
        // The page stays, with what was typed.
        router.get(address, next, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onFinish: () => setAsked(null),
        });
    };
    const text = (
        errors: Record<string, string>,
        name: string,
        label: string,
        autoComplete: string,
        input: {
            maxLength: number;
            required?: boolean;
            type?: string;
            onChange?: (event: { target: { value: string } }) => void;
        },
        hint?: string,
    ) => (
        <Field
            id={name}
            name={name.replace(/\.(\w+)/, '[$1]')}
            label={label}
            hint={hint}
            error={errors[name]}
            defaultValue={old[name]}
            autoComplete={autoComplete}
            {...input}
        />
    );
    const addressFields = (
        errors: Record<string, string>,
        kind: 'shipping' | 'billing',
        isItaly: boolean,
    ) => (
        <div className="mt-5 grid gap-5 @2xl:grid-cols-2">
            {text(errors, `${kind}.name`, words.name, `${kind} name`, {
                maxLength: 100,
                required: true,
            })}
            {text(
                errors,
                `${kind}.company`,
                words.company,
                `${kind} organization`,
                {
                    maxLength: 100,
                    onChange: ({ target }) =>
                        setCompanies((all) => ({
                            ...all,
                            [kind]: target.value,
                        })),
                },
            )}
            {text(
                errors,
                `${kind}.line1`,
                words.line1,
                `${kind} address-line1`,
                { maxLength: 100, required: true },
            )}
            {text(
                errors,
                `${kind}.line2`,
                words.line2,
                `${kind} address-line2`,
                { maxLength: 100 },
            )}
            {text(
                errors,
                `${kind}.postcode`,
                words.postcode,
                `${kind} postal-code`,
                { maxLength: 16, required: true },
            )}
            {text(
                errors,
                `${kind}.city`,
                words.city,
                `${kind} address-level2`,
                { maxLength: 100, required: true },
            )}
            {text(
                errors,
                `${kind}.region`,
                isItaly ? words.province : words.region,
                `${kind} address-level1`,
                { maxLength: isItaly ? 2 : 100, required: isItaly },
            )}
        </div>
    );

    return (
        <Sheet title={words.title}>
            <div className="mt-6 grid items-start gap-x-14 gap-y-8 @4xl:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="min-w-0">
                    <Part title={words.where} className="mt-0">
                        <p className="mt-5 mb-5 text-base/7">
                            {fill(words.offer, {
                                // A label can have a comma.
                                providers: choices
                                    .map(({ label }) => label)
                                    .join('; '),
                            })}{' '}
                            {delivers}
                        </p>
                        {/* Its own form, so that the total is right before anything else is typed, also without JavaScript. */}
                        <form
                            action={address}
                            method="get"
                            className="space-y-5"
                        >
                            <div className="@2xl:max-w-80">
                                <Field
                                    id="country"
                                    label={words.country}
                                    error={page.props.errors.country}
                                >
                                    {(control) => (
                                        <select
                                            {...control}
                                            name="country"
                                            required
                                            value={chosen.country ?? ''}
                                            onChange={({ target }) =>
                                                choose({
                                                    country: target.value,
                                                })
                                            }
                                            autoComplete="shipping country"
                                            className={select}
                                        >
                                            <option value="" disabled>
                                                {words.choose}
                                            </option>
                                            <Options countries={countries} />
                                        </select>
                                    )}
                                </Field>
                            </div>
                            {refused && (
                                <p
                                    role="alert"
                                    className="flex items-start gap-2 text-base/7 font-medium"
                                >
                                    <CircleX
                                        aria-hidden="true"
                                        className="h-lh w-4 shrink-0 text-danger"
                                    />
                                    {refused}
                                </p>
                            )}
                            {country && ways.length > 0 && (
                                <fieldset className="space-y-3">
                                    <legend className="mb-3 text-base font-medium">
                                        {words.how}
                                    </legend>
                                    {ways.map((one) => (
                                        <label key={one.id} className={choice}>
                                            <input
                                                type="radio"
                                                name="way"
                                                value={one.id}
                                                checked={one.id === chosen.way}
                                                onChange={() =>
                                                    choose({
                                                        country,
                                                        way: one.id,
                                                    })
                                                }
                                                className={mark}
                                            />
                                            <span className="min-w-0 flex-1">
                                                {one.name}
                                                <WayText way={one} />
                                            </span>
                                            <span className="font-semibold tabular-nums">
                                                {one.price}
                                            </span>
                                        </label>
                                    ))}
                                </fieldset>
                            )}
                            <Button variant="outline" className={other}>
                                {words.update}
                            </Button>
                        </form>
                        {/* Said each time that a choice changes it. */}
                        <p role="status" className="sr-only">
                            {isOpen && `${words.total}: ${amounts.total}`}
                        </p>
                    </Part>

                    {wasOpen && (
                        <Form
                            hidden={!isOpen}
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
                                const errors = {
                                    ...page.props.errors,
                                    ...refused,
                                };

                                return (
                                    <div ref={area}>
                                        <input
                                            type="hidden"
                                            name="country"
                                            value={country ?? ''}
                                        />
                                        <input
                                            type="hidden"
                                            name="way"
                                            value={way ?? ''}
                                        />
                                        <input
                                            type="hidden"
                                            name="seen"
                                            value={seen}
                                        />

                                        <Part title={words.who}>
                                            {account && (
                                                <p className="mt-5 text-base/7">
                                                    <a
                                                        href={safeUrl(account)}
                                                        className={link}
                                                    >
                                                        {words.sign_in}
                                                    </a>
                                                </p>
                                            )}
                                            <div className="mt-5 grid gap-5 @2xl:grid-cols-2">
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
                                                {text(
                                                    errors,
                                                    'phone',
                                                    words.phone,
                                                    'tel',
                                                    {
                                                        maxLength: 30,
                                                        type: 'tel',
                                                    },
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
                                                            maxLength={500}
                                                            defaultValue={
                                                                old.note
                                                            }
                                                            className="min-h-24 md:text-base/6"
                                                        />
                                                    )}
                                                </Field>
                                            </div>
                                        </Part>

                                        {/* Hidden and not taken away: what was typed is there again with another way. */}
                                        <fieldset
                                            disabled={isPickup}
                                            hidden={isPickup}
                                            className="min-w-0"
                                        >
                                            <Part title={words.address}>
                                                {addressFields(
                                                    errors,
                                                    'shipping',
                                                    country === 'IT',
                                                )}
                                                <label className="mt-5 flex min-h-11 items-center gap-3">
                                                    <input
                                                        type="checkbox"
                                                        name="other_billing"
                                                        value="1"
                                                        checked={hasOther}
                                                        onChange={({
                                                            target,
                                                        }) =>
                                                            setHasOther(
                                                                target.checked,
                                                            )
                                                        }
                                                        className={`${mark} mt-0`}
                                                    />
                                                    {words.other_billing}
                                                </label>
                                            </Part>
                                        </fieldset>

                                        <fieldset
                                            disabled={!isPickup && !hasOther}
                                            hidden={!isPickup && !hasOther}
                                            className="min-w-0"
                                        >
                                            <Billing
                                                title={
                                                    isPickup
                                                        ? words.your_address
                                                        : words.billing
                                                }
                                                label={words.country}
                                                choose={words.choose}
                                                countries={billingCountries}
                                                first={
                                                    old['billing.country'] ??
                                                    country ??
                                                    ''
                                                }
                                                error={
                                                    errors['billing.country']
                                                }
                                            >
                                                {(isItaly) =>
                                                    addressFields(
                                                        errors,
                                                        'billing',
                                                        isItaly,
                                                    )
                                                }
                                            </Billing>
                                        </fieldset>

                                        <Part title={words.payment}>
                                            <div className="mt-5">
                                                <ProviderChoice
                                                    providers={choices}
                                                    label={words.payment}
                                                    isTitled
                                                    chosen={
                                                        paysWith?.name ?? ''
                                                    }
                                                    error={errors.provider}
                                                    onChoose={setProvider}
                                                />
                                                {/* Always there: many readers say nothing of one that appears with its text. */}
                                                <div role="status">
                                                    {choices.length <
                                                        providers.length && (
                                                        <p className="mt-3 text-sm/6 text-current/80">
                                                            {
                                                                words.klarna_company
                                                            }
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        </Part>

                                        <Part title={words.order}>
                                            <LineList
                                                lines={lines}
                                                count="× :count"
                                            />
                                            {codeProblem && (
                                                <p className="mt-4 text-base/7 font-medium">
                                                    {codeProblem}
                                                </p>
                                            )}
                                            <div className="mt-5">
                                                <AmountList
                                                    amounts={amounts}
                                                    words={words}
                                                />
                                            </div>
                                            <p className="mt-3 text-sm/6">
                                                <a
                                                    href={safeUrl(cart)}
                                                    className={link}
                                                >
                                                    {words.back}
                                                </a>
                                            </p>

                                            <label className="mt-8 flex items-start gap-3 text-base/7">
                                                <input
                                                    type="checkbox"
                                                    name="accept"
                                                    value="1"
                                                    required
                                                    aria-invalid={Boolean(
                                                        errors.accept,
                                                    )}
                                                    aria-describedby={
                                                        errors.accept
                                                            ? 'accept-error'
                                                            : undefined
                                                    }
                                                    className={`${mark} mt-1`}
                                                />
                                                {words.accept}
                                            </label>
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
                                            <FieldError
                                                id="accept-error"
                                                message={errors.accept}
                                            />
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
                                                // The total of another choice is on its way.
                                                disabled={
                                                    processing || asked !== null
                                                }
                                                className={`${main} mt-5 w-full whitespace-normal @2xl:w-fit`}
                                            >
                                                {words.place}
                                            </Button>
                                            {paysWith && (
                                                <p className="mt-2 text-sm/6 text-current/80">
                                                    {fill(words.then, {
                                                        provider:
                                                            paysWith.label,
                                                    })}
                                                </p>
                                            )}
                                        </Part>
                                    </div>
                                );
                            }}
                        </Form>
                    )}
                </div>
                {/* Beside the fields. In one column the same is above the button. */}
                {isOpen && (
                    <div className="sticky top-6 hidden @4xl:block">
                        <Aside>
                            <AmountList amounts={amounts} words={words} />
                        </Aside>
                    </div>
                )}
            </div>
        </Sheet>
    );
}

function Billing({
    title,
    label,
    choose,
    countries,
    first,
    error,
    children,
}: {
    title: string;
    label: string;
    choose: string;
    countries: Country[];
    first: string;
    error?: string;
    children: (isItaly: boolean) => ReactNode;
}) {
    const [country, setCountry] = useState(first);

    return (
        <Part title={title}>
            <div className="mt-5 @2xl:max-w-80">
                <Field id="billing.country" label={label} error={error}>
                    {(control) => (
                        <select
                            {...control}
                            name="billing[country]"
                            required
                            value={country}
                            onChange={({ target }) => setCountry(target.value)}
                            autoComplete="billing country"
                            className={select}
                        >
                            <option value="" disabled>
                                {choose}
                            </option>
                            <Options countries={countries} />
                        </select>
                    )}
                </Field>
            </div>
            {children(country === 'IT')}
        </Part>
    );
}

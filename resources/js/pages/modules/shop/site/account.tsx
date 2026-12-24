import { Form, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { safeUrl } from '@/lib/safe-url';
import { Field, link, Options, select, Sheet } from './parts';
import type { Country } from './parts';

const fields = [
    ['name', 'name', 100],
    ['company', 'organization', 100],
    ['line1', 'address-line1', 100],
    ['line2', 'address-line2', 100],
    ['postcode', 'postal-code', 16],
    ['city', 'address-level2', 100],
] as const;

type Words = Record<
    | (typeof fields)[number][0]
    | 'title'
    | 'orders'
    | 'none'
    | 'details'
    | 'details_hint'
    | 'country'
    | 'choose'
    | 'region'
    | 'province'
    | 'save'
    | 'saved'
    | 'data'
    | 'download'
    | 'leave'
    | 'everywhere'
    | 'delete'
    | 'delete_text'
    | 'delete_sure',
    string
>;

export default function Account({
    email,
    orders,
    countries,
    values,
    address,
    isSaved,
    words,
}: {
    email: string;
    orders: {
        href: string;
        name: string;
        day: string;
        state: string;
        total: string;
    }[];
    countries: Country[];
    /** "address.name" and so on. */
    values: Record<string, string>;
    address: string;
    isSaved: boolean;
    words: Words;
}) {
    const page = usePage();
    const [country, setCountry] = useState(values['address.country'] ?? '');

    return (
        <Sheet title={words.title}>
            <p className="mt-2 text-base/7 text-current/80">{email}</p>

            <section className="mt-10">
                <h2 className="mb-4 border-b pb-2 text-xl/8 font-semibold">
                    {words.orders}
                </h2>
                {orders.length === 0 && (
                    <p className="text-base/7">{words.none}</p>
                )}
                <ul role="list" className="divide-y">
                    {orders.map((order) => (
                        <li key={order.href} className="py-4 text-base/7">
                            <p className="flex flex-wrap justify-between gap-x-6">
                                <a href={safeUrl(order.href)} className={link}>
                                    {order.name}
                                </a>
                                <span>{order.total}</span>
                            </p>
                            <p className="text-sm/6 text-current/80">
                                {order.day}. {order.state}
                            </p>
                        </li>
                    ))}
                </ul>
            </section>

            <section className="mt-10">
                <h2 className="mb-4 border-b pb-2 text-xl/8 font-semibold">
                    {words.details}
                </h2>
                <p className="mb-5 text-base/7">{words.details_hint}</p>
                <Form
                    action={`${address}/details`}
                    method="post"
                    options={{ preserveScroll: true }}
                    noValidate
                >
                    {({ processing, errors: refused }) => {
                        const errors = { ...page.props.errors, ...refused };

                        return (
                            <>
                                <div className="grid gap-5 @2xl:grid-cols-2">
                                    {fields.map(
                                        ([name, autoComplete, maxLength]) => (
                                            <Field
                                                key={name}
                                                id={name}
                                                name={`address[${name}]`}
                                                label={words[name]}
                                                error={
                                                    errors[`address.${name}`]
                                                }
                                                defaultValue={
                                                    values[`address.${name}`]
                                                }
                                                autoComplete={autoComplete}
                                                maxLength={maxLength}
                                            />
                                        ),
                                    )}
                                    <Field
                                        id="region"
                                        name="address[region]"
                                        label={
                                            country === 'IT'
                                                ? words.province
                                                : words.region
                                        }
                                        error={errors['address.region']}
                                        defaultValue={values['address.region']}
                                        autoComplete="address-level1"
                                        maxLength={country === 'IT' ? 2 : 100}
                                    />
                                    <Field
                                        id="country"
                                        label={words.country}
                                        error={errors['address.country']}
                                    >
                                        {(control) => (
                                            <select
                                                {...control}
                                                name="address[country]"
                                                value={country}
                                                onChange={({ target }) =>
                                                    setCountry(target.value)
                                                }
                                                autoComplete="country"
                                                className={select}
                                            >
                                                <option value="">
                                                    {words.choose}
                                                </option>
                                                <Options
                                                    countries={countries}
                                                />
                                            </select>
                                        )}
                                    </Field>
                                </div>
                                <div className="mt-5 flex flex-wrap items-center gap-4">
                                    <Button
                                        disabled={processing}
                                        className="h-11 px-6 text-base"
                                    >
                                        {words.save}
                                    </Button>
                                    {isSaved && (
                                        <p role="status">{words.saved}</p>
                                    )}
                                </div>
                            </>
                        );
                    }}
                </Form>
            </section>

            <section className="mt-10">
                <h2 className="mb-4 border-b pb-2 text-xl/8 font-semibold">
                    {words.data}
                </h2>
                <p>
                    <a href={safeUrl(`${address}/data`)} className={link}>
                        {words.download}
                    </a>
                </p>
                <div className="mt-6 flex flex-wrap gap-3">
                    <Form action={`${address}/leave`} method="post">
                        <Button variant="outline" className="h-11 px-5">
                            {words.leave}
                        </Button>
                    </Form>
                    <Form action={`${address}/leave`} method="post">
                        <input type="hidden" name="everywhere" value="1" />
                        <Button variant="outline" className="h-11 px-5">
                            {words.everywhere}
                        </Button>
                    </Form>
                </div>
                {/* The second click, also without JavaScript. */}
                <details className="mt-6">
                    <summary className="w-fit cursor-pointer text-base/7 font-medium">
                        {words.delete}
                    </summary>
                    <Form
                        action={`${address}/delete`}
                        method="post"
                        className="mt-3 space-y-4"
                    >
                        <p className="text-base/7">{words.delete_text}</p>
                        <Button variant="destructive" className="h-11 px-5">
                            {words.delete_sure}
                        </Button>
                    </Form>
                </details>
            </section>
        </Sheet>
    );
}

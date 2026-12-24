import { Form, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { safeUrl } from '@/lib/safe-url';
import { Field, FieldError, link, Sheet } from './parts';

/** Who and what, then a second page with one button, as the law wants it. */
export default function Withdraw({
    address,
    confirm,
    isDone,
    number,
    isKnown,
    lines,
    old,
    words,
}: {
    address: string;
    /** What the first page said. Null on the first page. */
    confirm: {
        number: string;
        name: string;
        email: string;
        what: string[];
    } | null;
    isDone: boolean;
    number: number | null;
    /** Whether the address says which order it is. */
    isKnown: boolean;
    lines: {
        id: number;
        title: string;
        quantity: number;
        may: boolean;
        /** What was chosen before, or 0. */
        chosen: number;
    }[];
    old: Record<'number' | 'name' | 'email' | 'articles', string>;
    words: Record<
        | 'title'
        | 'text'
        | 'number'
        | 'name'
        | 'email'
        | 'articles'
        | 'articles_hint'
        | 'pieces'
        | 'pieces_hint'
        | 'excepted'
        | 'next'
        | 'check'
        | 'all'
        | 'confirm'
        | 'change'
        | 'done'
        | 'then',
        string
    >;
}) {
    const page = usePage();

    if (isDone) {
        return (
            <Sheet title={words.title}>
                <p role="status" className="mt-5 text-lg/8">
                    {words.done}
                </p>
                <p className="mt-2 text-base/7">{words.then}</p>
            </Sheet>
        );
    }

    if (confirm) {
        return (
            <Sheet title={words.title}>
                <p role="status" className="mt-5 text-base/7">
                    {words.check}
                </p>
                <dl className="mt-6 space-y-4 text-base/7">
                    {(['number', 'name', 'email'] as const).map((name) => (
                        <div key={name}>
                            <dt className="font-semibold">{words[name]}</dt>
                            <dd>{confirm[name]}</dd>
                        </div>
                    ))}
                    <div>
                        <dt className="font-semibold">{words.pieces}</dt>
                        <dd className="whitespace-pre-line">
                            {confirm.what.join('\n') || words.all}
                        </dd>
                    </div>
                </dl>
                <Form
                    action={`${address}/confirm`}
                    method="post"
                    className="mt-8 space-y-4"
                >
                    {({ processing, errors: refused }) => (
                        <>
                            <input
                                type="hidden"
                                name="email"
                                value={confirm.email}
                            />
                            <FieldError
                                id="form-error"
                                message={refused.form ?? page.props.errors.form}
                            />
                            <Button
                                disabled={processing}
                                className="h-12 px-8 text-base font-semibold"
                            >
                                {words.confirm}
                            </Button>
                        </>
                    )}
                </Form>
                <p className="mt-6">
                    <a href={safeUrl(`${address}?change=1`)} className={link}>
                        {words.change}
                    </a>
                </p>
            </Sheet>
        );
    }

    return (
        <Sheet title={words.title}>
            <p className="mt-5 text-base/7">{words.text}</p>
            <Form
                action={address}
                method="post"
                className="mt-6 max-w-lg space-y-5"
            >
                {({ processing, errors: refused }) => {
                    const errors = { ...page.props.errors, ...refused };

                    return (
                        <>
                            {isKnown ? (
                                number !== null && (
                                    <p className="text-base/7">
                                        <span className="font-semibold">
                                            {words.number}:
                                        </span>{' '}
                                        {number}
                                    </p>
                                )
                            ) : (
                                <Field
                                    id="number"
                                    name="number"
                                    label={words.number}
                                    error={errors.number}
                                    defaultValue={old.number}
                                    maxLength={40}
                                    required
                                />
                            )}
                            <Field
                                id="name"
                                name="name"
                                label={words.name}
                                error={errors.name}
                                defaultValue={old.name}
                                autoComplete="name"
                                maxLength={100}
                                required
                            />
                            <Field
                                id="email"
                                name="email"
                                type="email"
                                label={words.email}
                                error={errors.email}
                                defaultValue={old.email}
                                autoComplete="email"
                                maxLength={254}
                                required
                            />
                            {isKnown ? (
                                <fieldset className="space-y-4">
                                    <legend className="text-base font-medium">
                                        {words.pieces}
                                    </legend>
                                    <p className="text-sm/6 text-current/80">
                                        {words.pieces_hint}
                                    </p>
                                    {lines.map((line) =>
                                        line.may ? (
                                            <Field
                                                key={line.id}
                                                id={`piece-${line.id}`}
                                                name={`pieces[${line.id}]`}
                                                type="number"
                                                min={0}
                                                max={line.quantity}
                                                label={`${line.title} (${line.quantity})`}
                                                error={
                                                    errors[`pieces.${line.id}`]
                                                }
                                                defaultValue={line.chosen}
                                            />
                                        ) : (
                                            <p
                                                key={line.id}
                                                className="text-base/7"
                                            >
                                                {line.title}: {words.excepted}
                                            </p>
                                        ),
                                    )}
                                </fieldset>
                            ) : (
                                <Field
                                    id="articles"
                                    label={words.articles}
                                    hint={words.articles_hint}
                                    error={errors.articles}
                                >
                                    {(control) => (
                                        <Textarea
                                            {...control}
                                            name="articles"
                                            maxLength={500}
                                            defaultValue={old.articles}
                                            className="min-h-24 md:text-base/6"
                                        />
                                    )}
                                </Field>
                            )}
                            <FieldError id="form-error" message={errors.form} />
                            <Button
                                disabled={processing}
                                className="h-12 px-8 text-base font-semibold"
                            >
                                {words.next}
                            </Button>
                        </>
                    );
                }}
            </Form>
        </Sheet>
    );
}

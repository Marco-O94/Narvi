import { Form, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { safeUrl } from '@/lib/safe-url';
import { Field, FieldError, link, Sheet } from './parts';

/** One field for an email, to sign in or to find an order. */
export default function Ask({
    action,
    other,
    isSent,
    words,
}: {
    action: string;
    other: string;
    isSent: boolean;
    words: Record<
        'title' | 'text' | 'email' | 'send' | 'sent' | 'other',
        string
    >;
}) {
    const page = usePage();

    return (
        <Sheet title={words.title}>
            {isSent ? (
                <p role="status" className="mt-5 text-lg/8">
                    {words.sent}
                </p>
            ) : (
                <>
                    <p className="mt-5 max-w-prose text-base/7">{words.text}</p>
                    <Form
                        action={action}
                        method="post"
                        className="mt-6 max-w-96 space-y-5"
                    >
                        {({ processing, errors: refused }) => {
                            const errors = { ...page.props.errors, ...refused };

                            return (
                                <>
                                    <Field
                                        id="email"
                                        name="email"
                                        type="email"
                                        label={words.email}
                                        error={errors.email}
                                        autoComplete="email"
                                        maxLength={254}
                                        required
                                    />
                                    <FieldError
                                        id="form-error"
                                        message={errors.form}
                                    />
                                    <Button
                                        disabled={processing}
                                        className="h-12 px-8 text-base font-semibold"
                                    >
                                        {words.send}
                                    </Button>
                                </>
                            );
                        }}
                    </Form>
                </>
            )}
            <p className="mt-10">
                <a href={safeUrl(other)} className={link}>
                    {words.other}
                </a>
            </p>
        </Sheet>
    );
}

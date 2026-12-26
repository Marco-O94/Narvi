import { Head } from '@inertiajs/react';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/t';
import { login } from '@/routes';
import { email } from '@/routes/password';

export default function ForgotPassword({ status }: { status?: string }) {
    return (
        <>
            <Head title={t('Forgot password')} />

            {status && (
                <p
                    role="status"
                    className="mb-6 text-center text-sm/6 font-medium text-success"
                >
                    {status}
                </p>
            )}

            <Form {...email.form()} className="space-y-5">
                {({ processing, errors }) => (
                    <>
                        <FieldRow
                            id="email"
                            label={t('Email address')}
                            error={errors.email}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    type="email"
                                    name="email"
                                    autoComplete="off"
                                    autoFocus
                                    className="md:h-10"
                                />
                            )}
                        </FieldRow>

                        <Button
                            size="lg"
                            className="w-full"
                            disabled={processing}
                            data-test="email-password-reset-link-button"
                        >
                            {processing && <Spinner />}
                            {t('Send the link')}
                        </Button>
                    </>
                )}
            </Form>

            <p className="mt-6 text-center text-sm">
                <TextLink href={login()}>{t('Back to log in')}</TextLink>
            </p>
        </>
    );
}

ForgotPassword.layout = () => ({
    title: t('Forgot your password?'),
    description: t('We send you a link to choose a new one.'),
});

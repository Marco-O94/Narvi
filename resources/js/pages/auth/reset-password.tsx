import { Head } from '@inertiajs/react';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/t';
import { update } from '@/routes/password';

type Props = {
    token: string;
    email: string;
    passwordRules: string;
};

export default function ResetPassword({ token, email, passwordRules }: Props) {
    return (
        <>
            <Head title={t('Reset password')} />

            <Form
                {...update.form()}
                transform={(data) => ({ ...data, token, email })}
                resetOnSuccess={['password', 'password_confirmation']}
                className="space-y-5"
            >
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
                                    autoComplete="email"
                                    value={email}
                                    readOnly
                                    className="md:h-10"
                                />
                            )}
                        </FieldRow>

                        <FieldRow
                            id="password"
                            label={t('New password')}
                            error={errors.password}
                        >
                            {(control) => (
                                <PasswordInput
                                    {...control}
                                    name="password"
                                    autoComplete="new-password"
                                    autoFocus
                                    passwordrules={passwordRules}
                                    className="md:h-10"
                                />
                            )}
                        </FieldRow>

                        <FieldRow
                            id="password_confirmation"
                            label={t('New password, again')}
                            error={errors.password_confirmation}
                        >
                            {(control) => (
                                <PasswordInput
                                    {...control}
                                    name="password_confirmation"
                                    autoComplete="new-password"
                                    passwordrules={passwordRules}
                                    className="md:h-10"
                                />
                            )}
                        </FieldRow>

                        <Button
                            size="lg"
                            className="w-full"
                            disabled={processing}
                            data-test="reset-password-button"
                        >
                            {processing && <Spinner />}
                            {t('Reset password')}
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

ResetPassword.layout = () => ({
    title: t('Reset password'),
});

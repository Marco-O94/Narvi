import { Head } from '@inertiajs/react';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import PasskeyVerify from '@/components/passkey-verify';
import PasswordInput from '@/components/password-input';
import ProviderIcon from '@/components/provider-icon';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { t, tx } from '@/lib/t';
import { register } from '@/routes';
import { redirect } from '@/routes/auth/provider';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
    canRegister: boolean;
    providers: { driver: string; label: string }[];
};

export default function Login({
    status,
    canResetPassword,
    canRegister,
    providers,
}: Props) {
    return (
        <>
            <Head title={t('Log in')} />

            {status && (
                <p
                    role="status"
                    className="mb-6 text-center text-sm/6 font-medium text-success"
                >
                    {status}
                </p>
            )}

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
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
                                    required
                                    autoFocus
                                    autoComplete="email"
                                    className="md:h-10"
                                />
                            )}
                        </FieldRow>

                        <div className="relative">
                            <FieldRow
                                id="password"
                                label={t('Password')}
                                error={errors.password}
                            >
                                {(control) => (
                                    <PasswordInput
                                        {...control}
                                        name="password"
                                        required
                                        autoComplete="current-password"
                                        className="md:h-10"
                                    />
                                )}
                            </FieldRow>
                            {canResetPassword && (
                                <TextLink
                                    href={request()}
                                    className="absolute top-0 right-0 text-xs/5"
                                >
                                    {t('Forgot your password?')}
                                </TextLink>
                            )}
                        </div>

                        <div className="flex items-center gap-3">
                            <Checkbox id="remember" name="remember" />
                            <Label htmlFor="remember">{t('Remember me')}</Label>
                        </div>

                        <Button
                            size="lg"
                            className="w-full"
                            disabled={processing}
                            data-test="login-button"
                        >
                            {processing && <Spinner />}
                            {t('Log in')}
                        </Button>
                    </>
                )}
            </Form>

            <PasskeyVerify label={t('Log in with a passkey')}>
                {providers.length > 0 &&
                    providers.map((provider) => (
                        <Button
                            key={provider.driver}
                            variant="outline"
                            size="lg"
                            className="w-full"
                            asChild
                        >
                            {/* A full page load: the provider's consent screen is another site. */}
                            <a href={redirect.url(provider.driver)}>
                                <ProviderIcon driver={provider.driver} />
                                {t('Continue with :provider', {
                                    provider: provider.label,
                                })}
                            </a>
                        </Button>
                    ))}
            </PasskeyVerify>

            {canRegister && (
                <p className="mt-6 text-center text-sm text-muted-foreground">
                    {tx('No account yet? <a>Create one</a>', {
                        a: (words) => (
                            <TextLink href={register()}>{words}</TextLink>
                        ),
                    })}
                </p>
            )}
        </>
    );
}

Login.layout = () => ({
    title: t('Log in to Narvi'),
});

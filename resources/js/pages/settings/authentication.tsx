import { Form, Head } from '@inertiajs/react';
import AuthenticationController from '@/actions/App/Http/Controllers/Settings/AuthenticationController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import ProviderIcon from '@/components/provider-icon';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/authentication';

type Provider = {
    driver: string;
    label: string;
    enabled: boolean;
    clientId: string | null;
    hasSecret: boolean;
    allowedDomains: string[];
    callbackUrl: string;
};

export default function Authentication({
    providers,
}: {
    providers: Provider[];
}) {
    return (
        <>
            <Head title="Authentication settings" />

            <h1 className="sr-only">Authentication settings</h1>

            <Heading
                variant="small"
                title="Sign-in providers"
                description="Let people sign in with an external account. Only email addresses from the allowed domains get in, and a new address gets an account on first sign-in."
            />

            {providers.map((provider) => (
                <ProviderForm key={provider.driver} provider={provider} />
            ))}
        </>
    );
}

function ProviderForm({ provider }: { provider: Provider }) {
    const id = (field: string) => `${provider.driver}-${field}`;

    return (
        <Form
            {...AuthenticationController.update.form(provider.driver)}
            options={{ preserveScroll: true }}
            resetOnSuccess={['client_secret']}
            className="space-y-5 rounded-lg border p-5"
        >
            {({ processing, errors }) => (
                <>
                    <h2 className="flex items-center gap-2 font-medium">
                        <ProviderIcon driver={provider.driver} />
                        {provider.label}
                    </h2>

                    <div className="grid gap-2">
                        <Label htmlFor={id('callback')}>Callback URL</Label>
                        <Input
                            id={id('callback')}
                            value={provider.callbackUrl}
                            readOnly
                            aria-describedby={id('callback-hint')}
                        />
                        <p
                            id={id('callback-hint')}
                            className="text-sm text-muted-foreground"
                        >
                            Register this address as the redirect URI in{' '}
                            {provider.label}.
                        </p>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor={id('client_id')}>Client ID</Label>
                        <Input
                            id={id('client_id')}
                            name="client_id"
                            defaultValue={provider.clientId ?? ''}
                            autoComplete="off"
                        />
                        <InputError message={errors.client_id} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor={id('client_secret')}>
                            Client secret
                        </Label>
                        <PasswordInput
                            id={id('client_secret')}
                            name="client_secret"
                            autoComplete="off"
                            placeholder={
                                provider.hasSecret
                                    ? 'Saved. Leave empty to keep it.'
                                    : undefined
                            }
                        />
                        <InputError message={errors.client_secret} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor={id('allowed_domains')}>
                            Allowed email domains
                        </Label>
                        <Input
                            id={id('allowed_domains')}
                            name="allowed_domains"
                            defaultValue={provider.allowedDomains.join(', ')}
                            placeholder="example.com, example.org"
                            autoComplete="off"
                            aria-describedby={id('allowed_domains-hint')}
                        />
                        <p
                            id={id('allowed_domains-hint')}
                            className="text-sm text-muted-foreground"
                        >
                            Separated by commas. Subdomains are not included.
                        </p>
                        <InputError
                            message={
                                errors.allowed_domains ??
                                Object.entries(errors).find(([key]) =>
                                    key.startsWith('allowed_domains.'),
                                )?.[1]
                            }
                        />
                    </div>

                    <div className="flex items-center gap-3">
                        <Checkbox
                            id={id('enabled')}
                            name="enabled"
                            defaultChecked={provider.enabled}
                        />
                        <Label htmlFor={id('enabled')}>
                            Show “Continue with {provider.label}” on the login
                            page
                        </Label>
                    </div>
                    <InputError message={errors.enabled} />

                    <Button disabled={processing}>Save</Button>
                </>
            )}
        </Form>
    );
}

Authentication.layout = {
    breadcrumbs: [
        {
            title: 'Authentication settings',
            href: edit(),
        },
    ],
};

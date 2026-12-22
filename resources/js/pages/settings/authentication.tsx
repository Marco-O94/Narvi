import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import AuthenticationController from '@/actions/App/Http/Controllers/Settings/AuthenticationController';
import { CopyField } from '@/components/copy-field';
import { DataList, DataRow } from '@/components/data-list';
import { DetailSheet } from '@/components/detail-sheet';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { Page, PageHeader } from '@/components/page';
import PasswordInput from '@/components/password-input';
import ProviderIcon from '@/components/provider-icon';
import { StatusBadge } from '@/components/status-badge';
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
            <Head title="Sign-in" />

            <Page>
                <PageHeader
                    title="Sign-in"
                    description="Let people log in with an account they already have elsewhere. Only email addresses from the domains you allow get in, and a new address gets an account the first time."
                />

                <div className="max-w-5xl">
                    <DataList>
                        {providers.map((provider) => (
                            <ProviderRow
                                key={provider.driver}
                                provider={provider}
                            />
                        ))}
                    </DataList>
                </div>
            </Page>
        </>
    );
}

function ProviderRow({ provider }: { provider: Provider }) {
    const [open, setOpen] = useState(false);
    const isSetUp = provider.clientId !== null;

    return (
        <DataRow
            leading={<ProviderIcon driver={provider.driver} />}
            title={
                <span className="flex items-center gap-2">
                    {provider.label}
                    <StatusBadge
                        tone={provider.enabled ? 'positive' : 'neutral'}
                    >
                        {provider.enabled ? 'On' : 'Off'}
                    </StatusBadge>
                </span>
            }
            meta={
                isSetUp
                    ? provider.allowedDomains.length > 0
                        ? `For ${provider.allowedDomains.join(', ')}`
                        : 'No domain is allowed yet'
                    : 'Not set up'
            }
            actions={
                <DetailSheet
                    open={open}
                    onOpenChange={setOpen}
                    title={`Log in with ${provider.label}`}
                    description={`Register this site as an application at ${provider.label}, then copy here what it gives you.`}
                    trigger={
                        <Button
                            size="sm"
                            variant="outline"
                            aria-label={`${isSetUp ? 'Edit' : 'Set up'} ${provider.label}`}
                        >
                            {isSetUp ? 'Edit' : 'Set up'}
                        </Button>
                    }
                >
                    <ProviderForm
                        provider={provider}
                        onSaved={() => setOpen(false)}
                    />
                </DetailSheet>
            }
        />
    );
}

/** In the order of the work: first what the provider asks for, then what it gives. */
function ProviderForm({
    provider,
    onSaved,
}: {
    provider: Provider;
    onSaved: () => void;
}) {
    return (
        <Form
            {...AuthenticationController.update.form(provider.driver)}
            options={{ preserveScroll: true }}
            onSuccess={onSaved}
            className="space-y-5"
        >
            {({ processing, errors }) => (
                <>
                    <CopyField
                        label="Callback address"
                        value={provider.callbackUrl}
                    />

                    <FieldRow
                        id="client_id"
                        label="Client ID"
                        error={errors.client_id}
                    >
                        {(control) => (
                            <Input
                                {...control}
                                name="client_id"
                                defaultValue={provider.clientId ?? ''}
                                autoComplete="off"
                            />
                        )}
                    </FieldRow>

                    <FieldRow
                        id="client_secret"
                        label="Client secret"
                        hint={
                            provider.hasSecret
                                ? 'Saved. Leave it empty to keep it.'
                                : undefined
                        }
                        error={errors.client_secret}
                    >
                        {(control) => (
                            <PasswordInput
                                {...control}
                                name="client_secret"
                                autoComplete="off"
                            />
                        )}
                    </FieldRow>

                    <FieldRow
                        id="allowed_domains"
                        label="Allowed email domains"
                        hint="Such as example.com, example.org. Subdomains are not included."
                        error={
                            errors.allowed_domains ??
                            Object.entries(errors).find(([key]) =>
                                key.startsWith('allowed_domains.'),
                            )?.[1]
                        }
                    >
                        {(control) => (
                            <Input
                                {...control}
                                name="allowed_domains"
                                defaultValue={provider.allowedDomains.join(
                                    ', ',
                                )}
                                autoComplete="off"
                            />
                        )}
                    </FieldRow>

                    <div className="space-y-2">
                        <div className="flex items-start gap-3">
                            <Checkbox
                                id="enabled"
                                name="enabled"
                                defaultChecked={provider.enabled}
                                className="mt-0.5"
                            />
                            <Label htmlFor="enabled">
                                Show “Continue with {provider.label}” on the
                                login page
                            </Label>
                        </div>
                        <InputError message={errors.enabled} />
                    </div>

                    <Button disabled={processing}>Save</Button>
                </>
            )}
        </Form>
    );
}

Authentication.layout = {
    breadcrumbs: [
        {
            title: 'Sign-in',
            href: edit(),
        },
    ],
};

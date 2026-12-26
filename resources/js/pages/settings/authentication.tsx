import { Head } from '@inertiajs/react';
import { useState } from 'react';
import AuthenticationController from '@/actions/App/Http/Controllers/Settings/AuthenticationController';
import { CopyField } from '@/components/copy-field';
import { DataList, DataRow } from '@/components/data-list';
import { DetailSheet } from '@/components/detail-sheet';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import InputError from '@/components/input-error';
import { Page, PageHeader } from '@/components/page';
import PasswordInput from '@/components/password-input';
import ProviderIcon from '@/components/provider-icon';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/t';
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
            <Head title={t('Login')} />

            <Page>
                <PageHeader
                    title={t('Login')}
                    description={t(
                        'Anyone with an email address of a domain you allow can log in, and gets an account the first time.',
                    )}
                />

                <DataList>
                    {providers.map((provider) => (
                        <ProviderRow
                            key={provider.driver}
                            provider={provider}
                        />
                    ))}
                </DataList>
            </Page>
        </>
    );
}

function ProviderRow({ provider }: { provider: Provider }) {
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const isSetUp = provider.clientId !== null;

    return (
        <DataRow
            leading={<ProviderIcon driver={provider.driver} />}
            title={
                <DetailSheet
                    open={open}
                    onOpenChange={setOpen}
                    title={t('Log in with :provider', {
                        provider: provider.label,
                    })}
                    description={t(
                        'Register this site as an application at :provider, then copy here what it gives you.',
                        { provider: provider.label },
                    )}
                    footer={
                        <>
                            <Button
                                type="button"
                                variant="outline"
                                className="ml-auto"
                                onClick={() => setOpen(false)}
                            >
                                {t('Cancel')}
                            </Button>
                            <Button
                                form={`provider-${provider.driver}`}
                                disabled={busy}
                            >
                                {t('Save')}
                            </Button>
                        </>
                    }
                    trigger={
                        <button
                            type="button"
                            aria-label={t(
                                isSetUp ? 'Edit :name' : 'Set up :name',
                                { name: provider.label },
                            )}
                        >
                            {provider.label}
                        </button>
                    }
                >
                    <ProviderForm
                        provider={provider}
                        onSaved={() => setOpen(false)}
                        onBusy={setBusy}
                    />
                </DetailSheet>
            }
            meta={
                isSetUp &&
                (provider.allowedDomains.length > 0
                    ? t('For :domains', {
                          domains: provider.allowedDomains.join(', '),
                      })
                    : t('No domain is allowed yet'))
            }
            actions={
                isSetUp ? (
                    <StatusBadge state={provider.enabled ? 'done' : 'off'}>
                        {t(provider.enabled ? 'On' : 'Off')}
                    </StatusBadge>
                ) : (
                    <span className="text-sm text-muted-foreground">
                        {t('Set up')}
                    </span>
                )
            }
        />
    );
}

/** In the order of the work: first what the provider asks for, then what it gives. */
function ProviderForm({
    provider,
    onSaved,
    onBusy,
}: {
    provider: Provider;
    onSaved: () => void;
    /** The buttons are in the footer of the sheet. */
    onBusy: (busy: boolean) => void;
}) {
    return (
        <Form
            {...AuthenticationController.update.form(provider.driver)}
            options={{ preserveScroll: true }}
            onSuccess={onSaved}
            onStart={() => onBusy(true)}
            onFinish={() => onBusy(false)}
            id={`provider-${provider.driver}`}
            className="space-y-5"
        >
            {({ errors }) => (
                <>
                    <CopyField
                        label={t('Callback address')}
                        value={provider.callbackUrl}
                    />

                    <FieldRow
                        id="client_id"
                        label={t('Client ID')}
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
                        label={t('Client secret')}
                        hint={
                            provider.hasSecret
                                ? t('Saved. Leave it empty to keep it.')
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
                        label={t('Allowed email domains')}
                        hint={t(
                            'Such as example.com, example.org. Subdomains are not included.',
                        )}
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
                                {t(
                                    'Show “Continue with :provider” on the login page',
                                    {
                                        provider: provider.label,
                                    },
                                )}
                            </Label>
                        </div>
                        <InputError message={errors.enabled} />
                    </div>
                </>
            )}
        </Form>
    );
}

Authentication.layout = () => ({
    breadcrumbs: [
        {
            title: t('Login'),
            href: edit(),
        },
    ],
});

import type { FormDataConvertible } from '@inertiajs/core';
import { Form, Head, usePage } from '@inertiajs/react';
import { Plug } from 'lucide-react';
import { useRef, useState } from 'react';
import type { RefObject } from 'react';
import IntegrationController from '@/actions/App/Http/Controllers/Admin/IntegrationController';
import { ObjectFields } from '@/components/blocks/field';
import { humanise, initialValue } from '@/components/blocks/schema';
import type { Props, PropSchema } from '@/components/blocks/schema';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { CopyField } from '@/components/copy-field';
import { DetailSheet } from '@/components/detail-sheet';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { Appear } from '@/components/motion';
import { Page, PageHeader } from '@/components/page';
import PasswordInput from '@/components/password-input';
import { RelativeTime } from '@/components/relative-time';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/admin/integrations';

export type Integration = {
    /** "<module>/<name>". */
    name: string;
    group: string;
    title: string;
    description: string;
    /** Which data of visitors goes to whom, or null when none does. */
    visitor_data: string | null;
    schema: PropSchema;
    settings: Props | null;
    /** Never their values. */
    secrets: {
        name: string;
        label: string;
        hint: string | null;
        required: boolean;
        saved: boolean;
        /** The setting that says to whom it goes: with another value the saved one is forgotten. */
        for: string | null;
    }[];
    testable: boolean;
    /** Where the service sends its messages, and how to tell it. */
    messages: { address: string; hint: string } | null;
    connected_at: string | null;
    worked_at: string | null;
    failed_at: string | null;
    error: string | null;
    /** The settings that an agent proposes. */
    proposal: Props | null;
    proposed_at: string | null;
};

type Tested = { name: string; ok: boolean; sent: string; received: string };

const addressOf = ({ name }: Integration) => {
    const [module, own] = name.split('/');

    return { module, name: own };
};

export default function Integrations({
    integrations,
}: {
    integrations: Integration[];
}) {
    const groups = [...new Set(integrations.map(({ group }) => group))];

    return (
        <>
            <Head title="Integrations" />

            <Page>
                <PageHeader
                    title="Integrations"
                    description="The services that this site can talk to. Nothing is sent to one, or loaded from it, until you connect it."
                />

                {groups.length === 0 && (
                    <EmptyState icon={Plug} title="No integrations">
                        None of the modules that are on has a service to
                        connect.
                    </EmptyState>
                )}
                {groups.map((group) => (
                    <section
                        key={group}
                        aria-label={group}
                        className="space-y-4"
                    >
                        <h2 className="text-lg/7 font-semibold">{group}</h2>
                        <div className="grid items-start gap-6 lg:grid-cols-2">
                            {integrations
                                .filter((one) => one.group === group)
                                .map((integration) => (
                                    <IntegrationCard
                                        key={integration.name}
                                        integration={integration}
                                    />
                                ))}
                        </div>
                    </section>
                ))}
            </Page>
        </>
    );
}

function IntegrationCard({ integration }: { integration: Integration }) {
    const { title, connected_at, worked_at, failed_at, error, proposal } =
        integration;
    const [open, setOpen] = useState(false);
    // It stays when the card changes.
    const settings = useRef<HTMLButtonElement>(null);
    const tested = usePage().flash.tested as Tested | undefined;
    const isConnected = connected_at !== null;
    // Both are ISO dates in UTC.
    const fails = failed_at !== null && failed_at > (worked_at ?? '');
    const [tone, state] = !isConnected
        ? (['neutral', 'Not connected'] as const)
        : fails
          ? (['danger', 'Not working'] as const)
          : (['positive', 'Connected'] as const);

    return (
        <SectionCard
            title={title}
            description={integration.description}
            action={
                <Appear key={state}>
                    <StatusBadge tone={tone}>{state}</StatusBadge>
                </Appear>
            }
            footer={
                <>
                    {isConnected && (
                        <ConfirmDialog
                            trigger={
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    aria-label={`Disconnect ${title}`}
                                >
                                    Disconnect
                                </Button>
                            }
                            title={`Disconnect “${title}”?`}
                            description="The site stops using it at once and forgets its secrets. The other settings stay, for when you connect it again."
                            confirmLabel="Disconnect"
                            fallbackFocus={settings}
                            form={IntegrationController.destroy.form(
                                addressOf(integration),
                            )}
                        />
                    )}
                    {isConnected && integration.testable && (
                        <Form
                            {...IntegrationController.test.form(
                                addressOf(integration),
                            )}
                            options={{ preserveScroll: true }}
                        >
                            {({ processing }) => (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={processing}
                                    aria-label={`Send a test to ${title}`}
                                >
                                    {processing ? 'Sending…' : 'Send a test'}
                                </Button>
                            )}
                        </Form>
                    )}
                    <DetailSheet
                        open={open}
                        onOpenChange={setOpen}
                        title={title}
                        description={integration.description}
                        trigger={
                            <Button
                                ref={settings}
                                size="sm"
                                variant={isConnected ? 'outline' : 'default'}
                                aria-label={`${isConnected ? 'Settings of' : 'Connect'} ${title}`}
                            >
                                {isConnected ? 'Settings' : 'Connect'}
                            </Button>
                        }
                    >
                        <IntegrationForm
                            integration={integration}
                            onSaved={() => setOpen(false)}
                        />
                    </DetailSheet>
                </>
            }
        >
            {(isConnected || proposal !== null) && (
                <div className="space-y-3 text-sm/6 wrap-anywhere">
                    {isConnected && (
                        <p className="text-muted-foreground">
                            {worked_at ? (
                                <>
                                    Last worked{' '}
                                    <RelativeTime date={worked_at} />.
                                </>
                            ) : fails ? (
                                'It has not worked yet.'
                            ) : (
                                'It has not been used yet.'
                            )}
                        </p>
                    )}
                    {error !== null && failed_at !== null && (
                        <p className={fails ? 'text-danger' : undefined}>
                            Last error, <RelativeTime date={failed_at} />:{' '}
                            {error}
                        </p>
                    )}
                    {tested?.name === integration.name && (
                        <div role="status" className="rounded-lg border p-4">
                            <p className="font-medium">
                                {tested.ok
                                    ? 'The test worked'
                                    : 'The test did not work'}
                            </p>
                            <p>Sent: {tested.sent}</p>
                            <p>Came back: {tested.received}</p>
                        </div>
                    )}
                    {proposal !== null && (
                        <Proposed
                            integration={integration}
                            proposal={proposal}
                            fallbackFocus={settings}
                        />
                    )}
                </div>
            )}
        </SectionCard>
    );
}

const shown = (value: unknown) =>
    value === undefined
        ? 'not set'
        : typeof value === 'string'
          ? value
          : JSON.stringify(value);

function Proposed({
    integration,
    proposal,
    fallbackFocus,
}: {
    integration: Integration;
    proposal: Props;
    fallbackFocus: RefObject<HTMLElement | null>;
}) {
    const settings = integration.settings ?? {};
    const { properties = {} } = integration.schema;

    return (
        <div className="space-y-2 rounded-lg border p-4">
            <p className="font-medium">An AI agent proposes these settings</p>
            <dl>
                {Object.entries(properties)
                    .filter(
                        ([name]) =>
                            shown(proposal[name]) !== shown(settings[name]),
                    )
                    .map(([name, schema]) => (
                        <div key={name}>
                            <dt className="inline text-muted-foreground">
                                {schema.title ?? humanise(name)}:{' '}
                            </dt>
                            <dd className="inline">
                                {shown(proposal[name])}
                                {integration.settings &&
                                    `, now ${shown(settings[name])}`}
                            </dd>
                        </div>
                    ))}
            </dl>
            <p className="text-muted-foreground">
                Nothing changes until you save them. Under “
                {integration.connected_at === null ? 'Connect' : 'Settings'}”
                they are filled in.
            </p>
            <ConfirmDialog
                trigger={
                    <Button
                        variant="outline"
                        size="sm"
                        aria-label={`Refuse the settings proposed for ${integration.title}`}
                    >
                        Refuse
                    </Button>
                }
                title="Refuse the proposed settings?"
                description="They are removed, and nothing else changes. The agent is not told why."
                confirmLabel="Refuse"
                fallbackFocus={fallbackFocus}
                form={IntegrationController.refuse.form(addressOf(integration))}
            />
        </div>
    );
}

function IntegrationForm({
    integration,
    onSaved,
}: {
    integration: Integration;
    onSaved: () => void;
}) {
    const { schema, secrets, messages, visitor_data } = integration;
    const [settings, setSettings] = useState(
        integration.proposal ??
            integration.settings ??
            (initialValue(schema) as Props),
    );

    return (
        <Form
            {...IntegrationController.update.form(addressOf(integration))}
            options={{ preserveScroll: true }}
            transform={(fields) => ({
                ...fields,
                settings: settings as Record<string, FormDataConvertible>,
            })}
            onSuccess={onSaved}
            className="space-y-5"
        >
            {({ processing, errors }) => (
                <>
                    {integration.proposal && (
                        <p className="text-sm/6">
                            The settings below are those that an AI agent
                            proposes. Check them before you save.
                        </p>
                    )}
                    {messages && (
                        <div className="space-y-2">
                            <CopyField
                                label="Address for its messages"
                                value={messages.address}
                            />
                            <p className="text-sm/6 text-muted-foreground">
                                {messages.hint}
                            </p>
                        </div>
                    )}
                    <ObjectFields
                        schema={schema}
                        value={settings}
                        path="settings"
                        errors={errors}
                        onChange={(next) => setSettings(next)}
                    />
                    {secrets.map((secret) => {
                        const { name, label, hint, required, saved } = secret;
                        const isKept =
                            saved &&
                            (secret.for === null ||
                                settings[secret.for] ===
                                    integration.settings?.[secret.for]);

                        return (
                            <FieldRow
                                key={name}
                                id={`secret-${name}`}
                                label={label}
                                hint={[
                                    hint,
                                    isKept
                                        ? 'Saved. Leave it empty to keep it.'
                                        : saved &&
                                          `The saved one was for another “${schema.properties?.[secret.for ?? '']?.title ?? humanise(secret.for ?? '')}”, and is deleted when you save. Type one for the new.`,
                                ]
                                    .filter(Boolean)
                                    .join(' ')}
                                required={required && !isKept}
                                error={errors[`secrets.${name}`]}
                            >
                                {(control) => (
                                    <PasswordInput
                                        {...control}
                                        name={`secrets[${name}]`}
                                        autoComplete="off"
                                    />
                                )}
                            </FieldRow>
                        );
                    })}
                    {visitor_data !== null && (
                        <div className="space-y-2">
                            <div className="flex items-start gap-3">
                                <Checkbox
                                    id="confirmed"
                                    name="confirmed"
                                    className="mt-0.5"
                                    aria-invalid={
                                        errors.confirmed ? true : undefined
                                    }
                                    aria-describedby="confirmed-error"
                                />
                                <Label htmlFor="confirmed">
                                    {visitor_data} I confirm it.
                                </Label>
                            </div>
                            <InputError
                                id="confirmed-error"
                                message={errors.confirmed}
                            />
                        </div>
                    )}
                    <Button disabled={processing}>
                        {integration.connected_at === null ? 'Connect' : 'Save'}
                    </Button>
                </>
            )}
        </Form>
    );
}

Integrations.layout = {
    breadcrumbs: [
        {
            title: 'Integrations',
            href: index(),
        },
    ],
};

import type { FormDataConvertible } from '@inertiajs/core';
import { Head, usePage } from '@inertiajs/react';
import { Bot, CircleCheck, OctagonAlert, Plug, PlugZap } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import IntegrationController from '@/actions/App/Http/Controllers/Admin/IntegrationController';
import { ObjectFields } from '@/components/blocks/field';
import { initialValue, labelOf } from '@/components/blocks/schema';
import type { Props, PropSchema } from '@/components/blocks/schema';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { CopyField } from '@/components/copy-field';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
    stacked,
} from '@/components/data-table';
import { DetailSheet } from '@/components/detail-sheet';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import InputError from '@/components/input-error';
import { Page, PageHeader } from '@/components/page';
import PasswordInput from '@/components/password-input';
import { Change, ProposalBand } from '@/components/proposal-band';
import { Elapsed, RelativeTime } from '@/components/relative-time';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { t, tx } from '@/lib/t';
import { cn } from '@/lib/utils';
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

/** Both are ISO dates in UTC. */
const fails = ({ failed_at, worked_at }: Integration) =>
    failed_at !== null && failed_at > (worked_at ?? '');

/** The button in the row that opens the sheet, which is another one once the service is connected or no longer is. */
const openerOf = ({ name, connected_at }: Integration) =>
    document.getElementById(
        `${connected_at === null ? 'connect' : 'settings'}-${name}`,
    );

export default function Integrations({
    integrations,
}: {
    integrations: Integration[];
}) {
    const tested = usePage().flash.tested as Tested | undefined;
    const [open, setOpen] = useState(false);
    // It stays while the sheet closes.
    const [name, setName] = useState<string>();
    const shownOne = integrations.find((one) => one.name === name);
    const show = (integration: Integration) => {
        setName(integration.name);
        setOpen(true);
    };

    // What does not work comes first.
    const used = integrations
        .filter((one) => one.connected_at !== null)
        .sort((one, other) => Number(fails(other)) - Number(fails(one)));
    const others = integrations.filter((one) => one.connected_at === null);
    const groups = [...new Set(others.map(({ group }) => group))];
    const notes = used.filter((one) => fails(one) || tested?.name === one.name);

    return (
        <>
            <Head title={t('Integrations')} />

            <Page>
                <PageHeader
                    title={t('Integrations')}
                    description={t(
                        'Nothing is sent to a service, or loaded from it, until you connect it.',
                    )}
                />

                {integrations.length === 0 && (
                    <EmptyState icon={Plug} title={t('No integrations')}>
                        {t(
                            'None of the modules that are on has a service to connect.',
                        )}
                    </EmptyState>
                )}

                {integrations.map(
                    (integration) =>
                        integration.proposal !== null && (
                            <Proposed
                                key={integration.name}
                                integration={integration}
                                proposal={integration.proposal}
                                onLook={() => show(integration)}
                            />
                        ),
                )}

                {used.length > 0 && (
                    <ListCard heading icon={PlugZap} label={t('In use')}>
                        {notes.length > 0 && (
                            <div className="space-y-3 border-b p-4">
                                {notes.map((integration) => (
                                    <div
                                        key={integration.name}
                                        className="space-y-3"
                                    >
                                        {fails(integration) && (
                                            <Failure
                                                integration={integration}
                                                onOpen={() => show(integration)}
                                            />
                                        )}
                                        {tested?.name === integration.name && (
                                            <TestResult
                                                title={t(integration.title)}
                                                tested={tested}
                                            />
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                        <DataTable
                            className={stacked}
                            columns={[
                                { title: t('Service'), width: '34%' },
                                { title: t('Kind'), width: '14%' },
                                { title: t('State'), width: '14%' },
                                { title: t('Last worked'), width: '14%' },
                                {
                                    title: t('Actions'),
                                    width: '24%',
                                    hidden: true,
                                },
                            ]}
                        >
                            {used.map((integration) => (
                                <UsedRow
                                    key={integration.name}
                                    integration={integration}
                                    onOpen={() => show(integration)}
                                />
                            ))}
                        </DataTable>
                    </ListCard>
                )}

                {others.length > 0 && (
                    <ListCard
                        heading
                        icon={Plug}
                        label={t(
                            used.length > 0
                                ? 'You can also connect'
                                : 'You can connect',
                        )}
                    >
                        {groups.map((group, position) => (
                            <DataTable
                                key={group}
                                className={cn(
                                    stacked,
                                    '[&_thead_th:first-child]:text-foreground',
                                    position > 0 && 'border-t',
                                )}
                                columns={[
                                    { title: t(group), width: '20%' },
                                    {
                                        title: t('What you get'),
                                        width: '53%',
                                        hidden: position > 0,
                                    },
                                    {
                                        title: t('Data of visitors'),
                                        width: '15%',
                                        hidden: position > 0,
                                    },
                                    {
                                        title: t('Connect'),
                                        width: '12%',
                                        hidden: true,
                                    },
                                ]}
                            >
                                {others
                                    .filter((one) => one.group === group)
                                    .map((integration) => (
                                        <OtherRow
                                            key={integration.name}
                                            integration={integration}
                                            onOpen={() => show(integration)}
                                        />
                                    ))}
                            </DataTable>
                        ))}
                    </ListCard>
                )}
            </Page>

            {shownOne && (
                <IntegrationSheet
                    integration={shownOne}
                    open={open}
                    onOpenChange={setOpen}
                />
            )}
        </>
    );
}

function UsedRow({
    integration,
    onOpen,
}: {
    integration: Integration;
    onOpen: () => void;
}) {
    const { name, worked_at } = integration;
    const failing = fails(integration);

    return (
        <DataTableRow>
            <NameCell
                title={
                    <button
                        id={`settings-${name}`}
                        type="button"
                        onClick={onOpen}
                        className="text-left font-semibold"
                    >
                        {t(integration.title)}
                    </button>
                }
                meta={t(integration.description)}
            />
            <DataCell quiet>{t(integration.group)}</DataCell>
            <DataCell>
                <StatusBadge state={failing ? 'error' : 'done'}>
                    {t(
                        failing
                            ? 'Not working'
                            : worked_at === null
                              ? 'Connected'
                              : 'Works',
                    )}
                </StatusBadge>
            </DataCell>
            <DataCell quiet className="max-lg:mr-auto">
                {worked_at !== null
                    ? tx('<small>Last worked </small>:time', {
                          small: (words) => (
                              <span className="lg:hidden">{words}</span>
                          ),
                          time: <RelativeTime date={worked_at} />,
                      })
                    : !failing && t('Not used yet')}
            </DataCell>
            <DataCell className="lg:text-right">
                {integration.testable && <SendTest integration={integration} />}
            </DataCell>
        </DataTableRow>
    );
}

function OtherRow({
    integration,
    onOpen,
}: {
    integration: Integration;
    onOpen: () => void;
}) {
    const { name, visitor_data } = integration;
    const title = t(integration.title);

    return (
        <DataTableRow>
            <NameCell
                title={
                    <span className="flex flex-wrap items-center gap-2">
                        {title}
                        {integration.proposal !== null && (
                            <StatusBadge state="waits">
                                {t('Proposed', {}, 'service')}
                            </StatusBadge>
                        )}
                    </span>
                }
            />
            <DataCell quiet className="text-pretty max-lg:basis-full">
                {t(integration.description)}
            </DataCell>
            <DataCell quiet className="max-lg:mr-auto">
                <span className="lg:hidden">{t('Data of visitors:')} </span>
                {t(visitor_data === null ? 'None' : 'Sent to it')}
            </DataCell>
            <DataCell className="text-right">
                <Button
                    id={`connect-${name}`}
                    variant="outline"
                    size="sm"
                    aria-label={t('Connect :service', { service: title })}
                    onClick={onOpen}
                >
                    {t('Connect')}
                </Button>
            </DataCell>
        </DataTableRow>
    );
}

function Failure({
    integration: { title: name, worked_at, error },
    onOpen,
}: {
    integration: Integration;
    onOpen: () => void;
}) {
    const title = t(name);

    return (
        <Alert variant="destructive">
            <OctagonAlert aria-hidden="true" />
            <AlertTitle className="line-clamp-none">
                {worked_at === null
                    ? t(':service has not worked yet', { service: title })
                    : tx(':service has not worked for :time', {
                          service: title,
                          time: <Elapsed since={worked_at} />,
                      })}
            </AlertTitle>
            <AlertDescription className="block max-w-[72ch] wrap-anywhere">
                {error}{' '}
                <button
                    type="button"
                    onClick={onOpen}
                    className="rounded-sm font-medium underline underline-offset-4 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    {t('Open its settings')}
                </button>
            </AlertDescription>
        </Alert>
    );
}

function TestResult({ title, tested }: { title: string; tested: Tested }) {
    const Icon = tested.ok ? CircleCheck : OctagonAlert;

    return (
        <Alert
            role="status"
            variant={tested.ok ? 'default' : 'destructive'}
            className={cn(
                tested.ok && 'border-transparent bg-success-soft text-success',
            )}
        >
            <Icon aria-hidden="true" />
            <AlertTitle className="line-clamp-none font-semibold">
                {t(
                    tested.ok
                        ? 'The test of :service worked'
                        : 'The test of :service did not work',
                    { service: title },
                )}
            </AlertTitle>
            <AlertDescription className="block wrap-anywhere text-foreground">
                <p>{t('Sent: :text', { text: tested.sent })}</p>
                <p>{t('Came back: :text', { text: tested.received })}</p>
            </AlertDescription>
        </Alert>
    );
}

function SendTest({ integration }: { integration: Integration }) {
    return (
        <Form
            {...IntegrationController.test.form(addressOf(integration))}
            options={{ preserveScroll: true }}
        >
            {({ processing }) => (
                <Button
                    variant="outline"
                    size="sm"
                    disabled={processing}
                    aria-label={t('Send a test to :service', {
                        service: t(integration.title),
                    })}
                >
                    {t(processing ? 'Sending…' : 'Send a test')}
                </Button>
            )}
        </Form>
    );
}

const shown = (value: unknown) =>
    value === undefined
        ? t('not set')
        : typeof value === 'string'
          ? value
          : JSON.stringify(value);

/** The settings that an agent would change. */
const changed = ({ schema, settings, proposal }: Integration) =>
    proposal === null
        ? []
        : Object.keys(schema.properties ?? {}).filter(
              (name) => shown(proposal[name]) !== shown(settings?.[name]),
          );

function Proposed({
    integration,
    proposal,
    onLook,
}: {
    integration: Integration;
    proposal: Props;
    onLook: () => void;
}) {
    const { settings, schema } = integration;
    const title = t(integration.title);

    return (
        <ProposalBand
            title={t(
                integration.connected_at === null
                    ? 'An AI agent proposes to connect :service'
                    : 'An AI agent proposes new settings for :service',
                { service: title },
            )}
            change={
                <dl className="flex min-w-0 flex-wrap gap-x-6 gap-y-2">
                    {changed(integration).map((name) => (
                        <div key={name} className="min-w-0">
                            <dt className="text-xs/4 text-muted-foreground">
                                {labelOf(name, schema.properties?.[name])}
                            </dt>
                            <dd className="[&_strong]:text-sm/6">
                                <Change
                                    from={shown(settings?.[name])}
                                    to={shown(proposal[name])}
                                />
                            </dd>
                        </div>
                    ))}
                </dl>
            }
            actions={
                <>
                    <Refuse
                        integration={integration}
                        trigger={
                            <Button
                                variant="outline"
                                aria-label={t(
                                    'Refuse the settings proposed for :service',
                                    { service: title },
                                )}
                            >
                                {t('Refuse')}
                            </Button>
                        }
                    />
                    <Button
                        variant="secondary"
                        aria-label={t('Review settings proposed for :service', {
                            service: title,
                        })}
                        onClick={onLook}
                    >
                        {t('Review settings')}
                    </Button>
                </>
            }
        >
            {t('Nothing changes until you save these settings.')}
        </ProposalBand>
    );
}

const Refuse = ({
    integration,
    trigger,
    onRefused,
}: {
    integration: Integration;
    trigger: ReactNode;
    onRefused?: () => void;
}) => (
    <ConfirmDialog
        trigger={trigger}
        title={t('Refuse the proposed settings?')}
        description={t(
            'They are removed, and nothing else changes. The agent is not told why.',
        )}
        confirmLabel={t('Refuse')}
        fallbackFocus={{
            get current() {
                return openerOf(integration);
            },
        }}
        form={{
            ...IntegrationController.refuse.form(addressOf(integration)),
            onSuccess: onRefused,
        }}
    />
);

function IntegrationSheet({
    integration,
    open,
    onOpenChange,
}: {
    integration: Integration;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { connected_at, worked_at, failed_at, error } = integration;
    const title = t(integration.title);
    const [saving, setSaving] = useState(false);
    const isConnected = connected_at !== null;
    const close = () => onOpenChange(false);

    return (
        <DetailSheet
            open={open}
            onOpenChange={onOpenChange}
            title={
                isConnected ? title : t('Connect :service', { service: title })
            }
            description={t(integration.description)}
            onCloseAutoFocus={(event) => {
                event.preventDefault();
                openerOf(integration)?.focus();
            }}
            footer={
                <>
                    <div className="mr-auto flex flex-wrap gap-2">
                        {isConnected && (
                            <ConfirmDialog
                                trigger={
                                    <Button
                                        variant="ghost"
                                        className="-ml-3 px-3 text-danger hover:text-danger"
                                        aria-label={t('Disconnect :service', {
                                            service: title,
                                        })}
                                    >
                                        {t('Disconnect')}
                                    </Button>
                                }
                                title={t('Disconnect “:service”?', {
                                    service: title,
                                })}
                                description={t(
                                    'The site stops using it at once and forgets its secrets. The other settings stay, for when you connect it again.',
                                )}
                                confirmLabel={t('Disconnect')}
                                form={{
                                    ...IntegrationController.destroy.form(
                                        addressOf(integration),
                                    ),
                                    onSuccess: close,
                                }}
                            />
                        )}
                        {integration.proposal !== null && (
                            <Refuse
                                integration={integration}
                                trigger={
                                    <Button variant="outline">
                                        {t('Refuse the proposal')}
                                    </Button>
                                }
                                onRefused={close}
                            />
                        )}
                    </div>
                    <Button variant="outline" onClick={close}>
                        {t('Cancel')}
                    </Button>
                    <Button form="integration" disabled={saving}>
                        {t(isConnected ? 'Save' : 'Connect')}
                    </Button>
                </>
            }
        >
            {isConnected && error !== null && failed_at !== null && (
                <Alert variant={fails(integration) ? 'destructive' : 'default'}>
                    <OctagonAlert aria-hidden="true" />
                    <AlertTitle className="line-clamp-none wrap-anywhere">
                        {error}
                    </AlertTitle>
                    <AlertDescription className="block">
                        {tx('Last error :time.', {
                            time: <RelativeTime date={failed_at} />,
                        })}{' '}
                        {worked_at === null
                            ? t('It has not worked yet.')
                            : tx('It last worked :time.', {
                                  time: <RelativeTime date={worked_at} />,
                              })}
                    </AlertDescription>
                </Alert>
            )}
            <IntegrationForm
                integration={integration}
                onSaving={setSaving}
                onSaved={close}
            />
        </DetailSheet>
    );
}

function IntegrationForm({
    integration,
    onSaving,
    onSaved,
}: {
    integration: Integration;
    /** The button is in the footer of the sheet. */
    onSaving: (saving: boolean) => void;
    onSaved: () => void;
}) {
    const { title, schema, secrets, messages, visitor_data } = integration;
    const [settings, setSettings] = useState(
        integration.proposal ??
            integration.settings ??
            (initialValue(schema) as Props),
    );
    const proposed = changed(integration);

    return (
        <Form
            {...IntegrationController.update.form(addressOf(integration))}
            options={{ preserveScroll: true }}
            transform={(fields) => ({
                ...fields,
                settings: settings as Record<string, FormDataConvertible>,
            })}
            id="integration"
            onStart={() => onSaving(true)}
            onFinish={() => onSaving(false)}
            onSuccess={onSaved}
            className="space-y-5"
        >
            {({ errors }) => (
                <>
                    {messages && (
                        <div className="space-y-2">
                            <CopyField
                                label={t('Address for its messages')}
                                value={messages.address}
                            />
                            <p className="text-sm/6 text-muted-foreground">
                                {t(messages.hint)}
                            </p>
                        </div>
                    )}
                    <ObjectFields
                        schema={schema}
                        value={settings}
                        path="settings"
                        errors={errors}
                        mark={(name) =>
                            proposed.includes(name) && (
                                <span className="inline-flex items-center gap-1">
                                    <Bot
                                        aria-hidden="true"
                                        className="size-3.5"
                                    />
                                    {t('Filled in by the agent')}
                                </span>
                            )
                        }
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
                                label={t(label)}
                                hint={[
                                    hint && t(hint),
                                    isKept
                                        ? t('Saved. Leave it empty to keep it.')
                                        : saved &&
                                          t(
                                              'The saved one was for another “:setting”, and is deleted when you save. Type one for the new.',
                                              {
                                                  setting: labelOf(
                                                      secret.for ?? '',
                                                      schema.properties?.[
                                                          secret.for ?? ''
                                                      ],
                                                  ),
                                              },
                                          ),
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
                        <section className="space-y-3 border-t pt-5">
                            <h3 className="text-sm/5 font-semibold">
                                {t('What leaves this site')}
                            </h3>
                            <p
                                id="visitor-data"
                                className="text-sm/5 text-pretty"
                            >
                                {t(visitor_data)}
                            </p>
                            <div className="flex items-center gap-3">
                                <Checkbox
                                    id="confirmed"
                                    name="confirmed"
                                    aria-invalid={
                                        errors.confirmed ? true : undefined
                                    }
                                    aria-describedby="visitor-data confirmed-error"
                                />
                                <Label htmlFor="confirmed">
                                    {t(
                                        'I agree that this data is sent to :service',
                                        { service: t(title) },
                                    )}
                                </Label>
                            </div>
                            <InputError
                                id="confirmed-error"
                                message={errors.confirmed}
                            />
                        </section>
                    )}
                </>
            )}
        </Form>
    );
}

Integrations.layout = () => ({
    breadcrumbs: [
        {
            title: t('Integrations'),
            href: index(),
        },
    ],
});

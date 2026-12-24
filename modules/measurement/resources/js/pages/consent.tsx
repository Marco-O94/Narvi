import { Head, useForm, usePage } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useRef, useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataList } from '@/components/data-list';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { Appear } from '@/components/motion';
import { Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

const address = '/admin/measurement/consent';

/** Each word of the question, with its longest length. */
const fields = [
    ['title', 'Title', 100],
    ['text', 'Text', 1000],
    ['policy', 'Link to the policy page', 60],
    ['statistics', 'Name of the statistics', 60],
    ['statistics_text', 'What the statistics are for', 300],
    ['marketing', 'Name of the advertising', 60],
    ['marketing_text', 'What the advertising is for', 300],
    ['refuse', 'Button that refuses', 40],
    ['selected', 'Button that accepts what is ticked', 40],
    ['accept', 'Button that accepts', 40],
    ['saved', 'After the answer, for screen readers', 100],
    ['link', 'Button that opens the question again', 60],
] as const;

type Words = Partial<Record<(typeof fields)[number][0], string>>;

export type Tool = {
    /** "<module>/<script>". */
    name: string;
    title: string;
    purpose: 'statistics' | 'marketing';
    /** How the names start of what it leaves in the browser. */
    leaves: string[];
    /** What the browser of a visitor talks to. */
    hosts: string[];
    /** The statement that it needs no consent. It counts only for the settings that it was signed with. */
    signed: { by: string; at: string; counts: boolean } | null;
};

export default function Consent({
    version: current,
    languages,
    policyPage,
    tools,
    missingBlocks,
}: {
    version: number;
    languages: { language: string; words: Words; defaults: Words }[];
    policyPage: string | null;
    tools: Tool[];
    /** The types of the blocks that are nowhere on the site. */
    missingBlocks: string[];
}) {
    const form = useForm({
        policy_page: policyPage ?? '',
        words: Object.fromEntries(
            languages.map(({ language, words }) => [language, words]),
        ),
    });
    // Not the prop: a refused save brings the words as they are now, and what is open here is still based on the old ones.
    const [version, setVersion] = useState(current);
    const [saved, setSaved] = useState(form.data);
    const leaveDialog = useUnsavedChanges(
        JSON.stringify(form.data) !== JSON.stringify(saved),
    );
    const errors = form.errors as Record<string, string>;
    const asks = tools.some(({ signed }) => !signed?.counts);

    const save = () => {
        form.transform((data) => ({ ...data, version }));
        form.put(address, {
            preserveScroll: true,
            onSuccess: ({ flash }) => {
                if (flash.version !== undefined) {
                    setVersion(flash.version as number);
                    setSaved(form.data);
                }
            },
            // Where it says why.
            onError: () => window.scrollTo({ top: 0 }),
        });
    };

    return (
        <>
            <Head title="Consent" />
            {leaveDialog}

            <Page>
                <PageHeader
                    sticky
                    title="Consent"
                    description="What visitors are asked before a tool measures them."
                    actions={
                        <Button form="consent" disabled={form.processing}>
                            Save
                        </Button>
                    }
                />

                <SaveErrors errors={errors} />

                {asks && missingBlocks.length > 0 && (
                    <Alert>
                        <TriangleAlert aria-hidden="true" />
                        <AlertTitle>
                            {missingBlocks.includes('measurement/consent')
                                ? 'Nobody is asked yet'
                                : 'Nobody can change their choice yet'}
                        </AlertTitle>
                        <AlertDescription>
                            <p>
                                {missingBlocks.includes('measurement/consent')
                                    ? 'Put the block “Consent question” in the footer of the site. Until then the tools below that need consent measure nothing.'
                                    : 'Put the block “Consent choices” in the footer of the site: refusing later must be as easy as agreeing.'}
                            </p>
                        </AlertDescription>
                    </Alert>
                )}

                <div className="max-w-3xl space-y-6">
                    <Tools tools={tools} />

                    <form
                        id="consent"
                        noValidate
                        className="space-y-6"
                        onSubmit={(event) => {
                            event.preventDefault();
                            save();
                        }}
                    >
                        <SectionCard
                            title="Policy page"
                            description="The page that says which data is collected, by whom and why. The question links to it, in the language of the visitor where it is translated."
                        >
                            <FieldRow
                                id="policy_page"
                                label="Path"
                                hint="Visitors must find this information also when nobody is asked."
                                error={errors.policy_page}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        maxLength={255}
                                        autoCapitalize="none"
                                        spellCheck={false}
                                        placeholder="/privacy"
                                        value={form.data.policy_page}
                                        onChange={({ target }) =>
                                            form.setData(
                                                'policy_page',
                                                target.value,
                                            )
                                        }
                                    />
                                )}
                            </FieldRow>
                        </SectionCard>

                        {languages.map(({ language, defaults }) => (
                            <SectionCard
                                key={language}
                                title={`Words in “${language}”`}
                                description="An empty field shows the words of Narvi, which are in English and in Italian: for another language write your own. When you change something here, every visitor is asked again."
                            >
                                <div className="space-y-5">
                                    {fields.map(([name, label, maxLength]) => {
                                        const Control =
                                            maxLength > 100 ? Textarea : Input;

                                        return (
                                            <FieldRow
                                                key={name}
                                                id={`${language}-${name}`}
                                                label={label}
                                                error={
                                                    errors[
                                                        `words.${language}.${name}`
                                                    ]
                                                }
                                            >
                                                {(control) => (
                                                    <Control
                                                        {...control}
                                                        lang={language}
                                                        maxLength={maxLength}
                                                        placeholder={
                                                            defaults[name]
                                                        }
                                                        value={
                                                            form.data.words[
                                                                language
                                                            ][name] ?? ''
                                                        }
                                                        onChange={({
                                                            target,
                                                        }: {
                                                            target: {
                                                                value: string;
                                                            };
                                                        }) =>
                                                            form.setData(
                                                                'words',
                                                                {
                                                                    ...form.data
                                                                        .words,
                                                                    [language]:
                                                                        {
                                                                            ...form
                                                                                .data
                                                                                .words[
                                                                                language
                                                                            ],
                                                                            [name]: target.value,
                                                                        },
                                                                },
                                                            )
                                                        }
                                                    />
                                                )}
                                            </FieldRow>
                                        );
                                    })}
                                </div>
                            </SectionCard>
                        ))}
                    </form>
                </div>
            </Page>
        </>
    );
}

/** The connected tools, and the statements of the owner about those that need no consent. */
function Tools({ tools }: { tools: Tool[] }) {
    return (
        <SectionCard
            title="Connected tools"
            flush={tools.length > 0}
            description={
                tools.length === 0
                    ? 'None, so nothing is measured and the question does not appear. An administrator connects them under Integrations.'
                    : 'Each one waits for the visitor to agree, unless you state here that it needs no consent. That, and what to tell visitors, is a legal choice of whoever runs the site: nothing on this page is legal advice. When you connect another tool, visitors are asked again.'
            }
        >
            {tools.length > 0 && (
                <DataList>
                    {tools.map((tool) => (
                        <ToolRow key={tool.name} tool={tool} />
                    ))}
                </DataList>
            )}
        </SectionCard>
    );
}

function ToolRow({ tool }: { tool: Tool }) {
    const { name, title, purpose, leaves, hosts, signed } = tool;
    const user = usePage<{ auth: { user: { name: string } } }>().props.auth
        .user;
    const [isSigning, setIsSigning] = useState(false);
    const [isStated, setIsStated] = useState(false);
    const row = useRef<HTMLLIElement>(null);
    const isExempt = signed?.counts === true;

    return (
        <li
            ref={row}
            tabIndex={-1}
            className="space-y-2 py-4 text-sm/6 outline-none"
        >
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <p className="font-medium">{title}</p>
                <Appear key={String(isExempt)}>
                    <StatusBadge tone={isExempt ? 'neutral' : 'positive'}>
                        {isExempt ? 'Nobody is asked' : 'Waits for consent'}
                    </StatusBadge>
                </Appear>
            </div>
            <p className="text-muted-foreground">
                {purpose === 'marketing'
                    ? 'For advertising, which always needs consent.'
                    : 'For statistics.'}{' '}
                {leaves.length === 0
                    ? 'It says that it leaves nothing in the browser.'
                    : `What it leaves in the browser starts with ${leaves.map((start) => `“${start}”`).join(', ')}.`}
            </p>
            {hosts.length > 0 && (
                <p className="break-words text-muted-foreground">
                    It talks to {hosts.join(', ')}. A site that sends a
                    Content-Security-Policy must allow them.
                </p>
            )}
            {signed && (
                <p>
                    {signed.by} stated on{' '}
                    {new Date(signed.at).toLocaleDateString('en', {
                        dateStyle: 'long',
                    })}{' '}
                    that it needs no consent.
                    {!signed.counts &&
                        ' Its settings have changed since, so visitors are asked. Check them and sign again if it still holds.'}
                </p>
            )}
            <div className="flex flex-wrap gap-2">
                {purpose === 'statistics' && !isExempt && (
                    <ConfirmDialog
                        trigger={
                            <Button
                                variant="outline"
                                size="sm"
                                aria-label={`State that ${title} needs no consent`}
                            >
                                It needs no consent
                            </Button>
                        }
                        open={isSigning}
                        onOpenChange={(open) => {
                            setIsSigning(open);
                            setIsStated(false);
                        }}
                        title={`Measure with ${title} without asking?`}
                        description="Whether that is allowed depends on the country and on how the tool is set up. A tool without cookies can need consent too. Narvi cannot say it for you, and this is not legal advice."
                        confirmLabel="Sign"
                        tone="default"
                        disabled={!isStated}
                        fallbackFocus={row}
                        form={{
                            action: `${address}/exempt/${name}`,
                            method: 'put',
                        }}
                    >
                        {(errors) => (
                            <>
                                <div className="flex items-start gap-3">
                                    <Checkbox
                                        id="stated"
                                        name="stated"
                                        className="mt-0.5"
                                        checked={isStated}
                                        onCheckedChange={(on) =>
                                            setIsStated(on === true)
                                        }
                                    />
                                    <Label htmlFor="stated">
                                        I, {user.name}, state that {title}, as
                                        it is set up now, needs no consent from
                                        the visitors of this site, and that the
                                        policy page tells them about it.
                                    </Label>
                                </div>
                                <InputError message={errors.stated} />
                            </>
                        )}
                    </ConfirmDialog>
                )}
                {signed && (
                    <ConfirmDialog
                        trigger={
                            <Button
                                variant="ghost"
                                size="sm"
                                aria-label={`Withdraw the statement about ${title}`}
                            >
                                Withdraw the statement
                            </Button>
                        }
                        title="Withdraw the statement?"
                        description={`${title} then waits for the consent of each visitor.`}
                        confirmLabel="Withdraw"
                        fallbackFocus={row}
                        form={{
                            action: `${address}/exempt/${name}`,
                            method: 'delete',
                        }}
                    />
                )}
            </div>
        </li>
    );
}

Consent.layout = {
    breadcrumbs: [{ title: 'Consent', href: address }],
};

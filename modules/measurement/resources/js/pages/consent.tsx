import { Head, usePage } from '@inertiajs/react';
import {
    CircleAlert,
    Eye,
    FileText,
    MessageSquareText,
    Plug,
    TriangleAlert,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Disclosure } from '@/components/builder/group';
import { SegmentButton, Segments } from '@/components/builder/segments';
import { ConfirmDialog } from '@/components/confirm-dialog';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
    stacked,
} from '@/components/data-table';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { Appear } from '@/components/motion';
import { Columns, Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useForm } from '@/hooks/use-form';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { cn } from '@/lib/utils';
import { Question } from '../../../../../blocks/measurement/consent';

const address = '/admin/measurement/consent';

/** Each word of the question, with its longest length. */
const fields = {
    title: ['Title', 100],
    text: ['Text', 1000],
    policy: ['Link to the policy page', 60],
    statistics: ['Name', 60],
    statistics_text: ['What they are for', 300],
    marketing: ['Name', 60],
    marketing_text: ['What it is for', 300],
    refuse: ['Refuses', 40],
    selected: ['Accepts what is ticked', 40],
    accept: ['Accepts', 40],
    saved: ['For screen readers', 100],
    link: ['Button that asks again', 60],
} satisfies Record<string, [label: string, maxLength: number]>;

type Word = keyof typeof fields;
type Words = Partial<Record<Word, string>>;

/** "Italiano" for "it". */
function ownName(language: string) {
    try {
        const name =
            new Intl.DisplayNames([language], { type: 'language' }).of(
                language,
            ) ?? language;

        return name[0].toLocaleUpperCase(language) + name.slice(1);
    } catch {
        return language;
    }
}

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
    const usesMarketing = tools.some(({ purpose }) => purpose === 'marketing');
    const [language, setLanguage] = useState(languages[0].language);
    const { defaults } = languages.find((one) => one.language === language)!;
    const words = form.data.words[language];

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
            onError: (refused) => {
                // Where it says why.
                window.scrollTo({ top: 0 });
                setLanguage(
                    (current) =>
                        [
                            current,
                            ...languages.map(({ language }) => language),
                        ].find((one) => hasErrors(refused, one)) ?? current,
                );
            },
        });
    };

    const field = (name: Word) => {
        const [label, maxLength] = fields[name];
        const Control = maxLength > 100 ? Textarea : Input;

        return (
            <FieldRow
                // Another language is another field.
                key={`${language}-${name}`}
                id={`${language}-${name}`}
                label={
                    <span className="flex items-baseline justify-between gap-2">
                        {label}{' '}
                        {words[name] && (
                            <span className="text-xs/4 font-normal text-muted-foreground">
                                Yours
                            </span>
                        )}
                    </span>
                }
                error={errors[`words.${language}.${name}`]}
            >
                {(control) => (
                    <Control
                        {...control}
                        lang={language}
                        maxLength={maxLength}
                        placeholder={defaults[name]}
                        value={words[name] ?? ''}
                        onChange={({ target }: { target: { value: string } }) =>
                            form.setData('words', {
                                ...form.data.words,
                                [language]: { ...words, [name]: target.value },
                            })
                        }
                    />
                )}
            </FieldRow>
        );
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
                        <>
                            <p className="mr-2 text-sm/5 text-muted-foreground max-lg:hidden">
                                Saving a change asks every visitor again.
                            </p>
                            <Button form="consent" disabled={form.processing}>
                                Save
                            </Button>
                        </>
                    }
                />

                <SaveErrors errors={errors} />

                {asks && missingBlocks.length > 0 && (
                    <Alert variant="warning">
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

                <Tools tools={tools} />

                <Columns
                    wide
                    aside={
                        <Preview
                            language={language}
                            words={{ ...defaults, ...own(words) }}
                            policyPage={form.data.policy_page}
                            tools={tools}
                        />
                    }
                >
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
                            icon={MessageSquareText}
                            title="Words of the question"
                            description={
                                <>
                                    An empty field shows the words of Narvi, in
                                    English and Italian. For another language
                                    write your own.
                                    {/* Where the bar has no room for it. */}
                                    <span className="lg:hidden">
                                        {' '}
                                        Saving a change asks every visitor
                                        again.
                                    </span>
                                </>
                            }
                            action={
                                languages.length > 1 && (
                                    <Segments label="Language">
                                        {languages.map(({ language: one }) => (
                                            <SegmentButton
                                                key={one}
                                                active={one === language}
                                                onClick={() => setLanguage(one)}
                                            >
                                                <span
                                                    lang={one}
                                                    className="px-3"
                                                >
                                                    {ownName(one)}
                                                </span>
                                                {hasErrors(errors, one) && (
                                                    <>
                                                        <CircleAlert
                                                            aria-hidden="true"
                                                            className="mr-3 -ml-2 text-danger"
                                                        />
                                                        <span className="sr-only">
                                                            has problems
                                                        </span>
                                                    </>
                                                )}
                                            </SegmentButton>
                                        ))}
                                    </Segments>
                                )
                            }
                        >
                            <div className="-mx-5 -mb-5 md:-mx-6 md:-mb-6">
                                <Fields legend="The question">
                                    {field('title')}
                                    {field('text')}
                                    {field('policy')}
                                </Fields>
                                <Fields
                                    legend="Statistics"
                                    className="sm:grid-cols-[7fr_12fr]"
                                >
                                    {field('statistics')}
                                    {field('statistics_text')}
                                </Fields>
                                <Fields
                                    legend="Buttons"
                                    note="They always look the same"
                                    className="sm:grid-cols-3"
                                >
                                    {field('refuse')}
                                    {field('accept')}
                                    {field('selected')}
                                </Fields>
                                <Fields
                                    legend="After the answer"
                                    className="sm:grid-cols-2"
                                >
                                    {field('saved')}
                                    {field('link')}
                                </Fields>
                                <Disclosure
                                    label="Advertising"
                                    note={
                                        usesMarketing
                                            ? undefined
                                            : 'No connected tool uses it'
                                    }
                                    startsOpen={usesMarketing}
                                    problem={[
                                        errors[`words.${language}.marketing`],
                                        errors[
                                            `words.${language}.marketing_text`
                                        ],
                                    ]
                                        .filter(Boolean)
                                        .join(' ')}
                                >
                                    <div className="grid items-start gap-4 px-5 pt-1 pb-5 sm:grid-cols-[7fr_12fr] md:px-6">
                                        {field('marketing')}
                                        {field('marketing_text')}
                                    </div>
                                </Disclosure>
                            </div>
                        </SectionCard>

                        <SectionCard
                            icon={FileText}
                            title="Policy page"
                            description="It says which data is collected, by whom and why. The question links to it, in the language of the visitor where it is translated."
                            action={
                                <div className="min-w-0 flex-1 basis-60">
                                    <FieldRow
                                        id="policy_page"
                                        label="Path"
                                        hint="Visitors must find it also when nobody is asked."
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
                                </div>
                            }
                        />
                    </form>
                </Columns>
            </Page>
        </>
    );
}

const hasErrors = (errors: Record<string, string>, language: string) =>
    Object.keys(errors).some((name) => name.startsWith(`words.${language}.`));

/** The words that are not empty: the others show those of Narvi. */
const own = (words: Words): Words =>
    Object.fromEntries(Object.entries(words).filter(([, word]) => word));

function Fields({
    legend,
    note,
    className,
    children,
}: {
    legend: string;
    note?: string;
    className?: string;
    children: ReactNode;
}) {
    return (
        <fieldset className="border-t px-5 py-5 md:px-6">
            {/* Floated, or the line above goes through it. */}
            <legend className="float-left mb-4 w-full text-sm/5 font-semibold">
                {legend}
                {note && (
                    <span className="font-normal text-muted-foreground">
                        {' '}
                        {note}
                    </span>
                )}
            </legend>
            <div className={cn('clear-both grid items-start gap-4', className)}>
                {children}
            </div>
        </fieldset>
    );
}

/** The question of the public site with the words as they are written now. Its answers go nowhere. */
function Preview({
    language,
    words,
    policyPage,
    tools,
}: {
    language: string;
    words: Words;
    policyPage: string;
    tools: Tool[];
}) {
    const [isAdvertising, setIsAdvertising] = useState(false);
    const word = (name: Word) => words[name] ?? '';
    const purposes = (['statistics', 'marketing'] as const)
        .map((purpose) => ({
            purpose,
            tools: tools
                .filter((tool) => tool.purpose === purpose && !isExempt(tool))
                .map(({ title }) => title),
            agreed: false,
        }))
        .filter(
            ({ purpose, tools }) =>
                tools.length > 0 || (purpose === 'marketing' && isAdvertising),
        );

    return (
        <div className="xl:sticky xl:top-36">
            <SectionCard icon={Eye} title="What a visitor sees" flush>
                <div className="bg-muted p-4">
                    {purposes.length > 0 ? (
                        <div
                            lang={language}
                            className="@container rounded-lg border bg-card shadow-lg"
                            // Its link would leave what is being written.
                            onClickCapture={(event) => {
                                if (
                                    event.target instanceof Element &&
                                    event.target.closest('a')
                                ) {
                                    event.preventDefault();
                                }
                            }}
                        >
                            <Question
                                words={{
                                    title: word('title'),
                                    text: word('text'),
                                    statistics: word('statistics'),
                                    statisticsText: word('statistics_text'),
                                    marketing: word('marketing'),
                                    marketingText: word('marketing_text'),
                                    refuse: word('refuse'),
                                    selected: word('selected'),
                                    accept: word('accept'),
                                    saved: word('saved'),
                                    policy: policyPage
                                        ? {
                                              label: word('policy'),
                                              href: policyPage,
                                          }
                                        : undefined,
                                }}
                                purposes={purposes}
                                choose={() => {}}
                            />
                        </div>
                    ) : (
                        <p className="py-4 text-center text-sm/5 text-muted-foreground">
                            Nothing: no connected tool asks for consent.
                        </p>
                    )}
                </div>
                {!tools.some(({ purpose }) => purpose === 'marketing') && (
                    <div className="flex items-center gap-3 border-t px-5 py-3 md:px-6">
                        <Checkbox
                            id="as-if"
                            checked={isAdvertising}
                            onCheckedChange={(on) =>
                                setIsAdvertising(on === true)
                            }
                        />
                        <Label htmlFor="as-if" className="font-normal">
                            As if a tool for advertising were connected
                        </Label>
                    </div>
                )}
                <dl className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2 border-t px-5 py-4 text-sm/5 wrap-break-word md:px-6">
                    <dt className="text-muted-foreground">
                        Read out after the answer
                    </dt>
                    <dd lang={language}>{word('saved')}</dd>
                    <dt className="text-muted-foreground">In the footer</dt>
                    <dd lang={language}>
                        <span className="underline underline-offset-4">
                            {word('link')}
                        </span>
                    </dd>
                </dl>
            </SectionCard>
        </div>
    );
}

const isExempt = ({ signed }: Tool) => signed?.counts === true;

const written = (moment: string) =>
    new Date(moment).toLocaleDateString('en', { dateStyle: 'medium' });

/** The connected tools, and the statements of the owner about those that need no consent. */
function Tools({ tools }: { tools: Tool[] }) {
    if (tools.length === 0) {
        return (
            <SectionCard
                icon={Plug}
                title="Connected tools"
                description="None, so nothing is measured and the question does not appear. An administrator connects them under Integrations."
            />
        );
    }

    return (
        <ListCard
            icon={Plug}
            label="Connected tools"
            description="Each one waits for the visitor to agree, unless you state here that it needs no consent."
        >
            <DataTable
                className={cn('min-w-215', stacked, 'max-lg:min-w-0')}
                columns={[
                    { title: 'Tool', width: '14%' },
                    { title: 'Used for', width: '12%' },
                    { title: 'Leaves in the browser', width: '18%' },
                    { title: 'Talks to', width: '23%' },
                    { title: 'Visitors', width: '16%' },
                    { title: 'Actions', width: '17%', hidden: true },
                ]}
            >
                {tools.map((tool) => (
                    <ToolRow key={tool.name} tool={tool} />
                ))}
            </DataTable>
            <div className="space-y-1 border-t px-4 py-3 text-xs/4 text-pretty text-muted-foreground">
                {tools.map(
                    ({ name, title, signed }) =>
                        signed && (
                            <p key={name} className="max-w-[72ch]">
                                {signed.by} stated on {written(signed.at)} that{' '}
                                {title} needs no consent.
                                {!signed.counts &&
                                    ' Its settings have changed since, so visitors are asked. Check them and sign again if it still holds.'}
                            </p>
                        ),
                )}
                <p className="max-w-[72ch]">
                    When you connect another tool, visitors are asked again.
                    Whether a tool needs consent is a legal choice of whoever
                    runs the site: nothing on this page is legal advice. A site
                    that sends a Content-Security-Policy must allow what is
                    under “Talks to”.
                </p>
            </div>
        </ListCard>
    );
}

function ToolRow({ tool }: { tool: Tool }) {
    const { name, title, purpose, leaves, hosts, signed } = tool;
    const user = usePage<{ auth: { user: { name: string } } }>().props.auth
        .user;
    const [isSigning, setIsSigning] = useState(false);
    const [isStated, setIsStated] = useState(false);
    const row = useRef<HTMLSpanElement>(null);
    const exempt = isExempt(tool);

    return (
        <DataTableRow>
            <NameCell
                title={
                    <span ref={row} tabIndex={-1} className="outline-none">
                        {title}
                    </span>
                }
            />
            <DataCell>
                {purpose === 'marketing' ? 'Advertising' : 'Statistics'}
            </DataCell>
            <DataCell className="wrap-anywhere max-lg:basis-full">
                <span className="text-muted-foreground lg:hidden">
                    Leaves in the browser:{' '}
                </span>
                {leaves.length === 0
                    ? 'Nothing, it says'
                    : `Names starting with ${leaves.join(', ')}`}
            </DataCell>
            <DataCell className="wrap-anywhere max-lg:basis-full max-lg:empty:hidden">
                {hosts.length > 0 && (
                    <>
                        <span className="text-muted-foreground lg:hidden">
                            Talks to:{' '}
                        </span>
                        {hosts
                            .map((host) => host.replace('https://', ''))
                            .join(', ')}
                    </>
                )}
            </DataCell>
            <DataCell>
                <Appear key={String(exempt)}>
                    <StatusBadge state={exempt ? 'off' : 'waits'} quiet>
                        {exempt ? 'Nobody is asked' : 'Waits for consent'}
                    </StatusBadge>
                </Appear>
                {purpose === 'marketing' && (
                    <p className="text-xs/4 text-muted-foreground">
                        Advertising always needs it
                    </p>
                )}
            </DataCell>
            <DataCell className="text-right max-lg:ml-auto max-lg:empty:hidden">
                {(signed || purpose === 'statistics') && (
                    <div className="flex flex-wrap justify-end gap-2">
                        {purpose === 'statistics' && !exempt && (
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
                                                I, {user.name}, state that{' '}
                                                {title}, as it is set up now,
                                                needs no consent from the
                                                visitors of this site, and that
                                                the policy page tells them about
                                                it.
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
                                        variant="outline"
                                        size="sm"
                                        aria-label={`Withdraw the statement about ${title}`}
                                    >
                                        Withdraw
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
                )}
            </DataCell>
        </DataTableRow>
    );
}

Consent.layout = {
    breadcrumbs: [{ title: 'Consent', href: address }],
};

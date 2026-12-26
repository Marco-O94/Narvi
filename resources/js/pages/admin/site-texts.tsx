import { Head } from '@inertiajs/react';
import { Languages, PanelBottom, PanelTop } from 'lucide-react';
import SiteController from '@/actions/App/Http/Controllers/Admin/SiteController';
import { ChangedOutside } from '@/components/changed-outside';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import { CardGrid, Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useForm } from '@/hooks/use-form';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { languageName } from '@/lib/language';
import { edit } from '@/routes/admin/site';

type Text = {
    /** Where it comes first. */
    part: 'header' | 'footer';
    text: string;
    translation: string | null;
    /** It can hold bold, italic and links. */
    inline: boolean;
};

type Props = {
    language: string;
    /** That of the site. */
    main: string;
    texts: Text[];
    revision: number;
};

const parts = [
    { name: 'header', title: 'Header', icon: PanelTop },
    { name: 'footer', title: 'Footer', icon: PanelBottom },
] as const;

/** As save_site of the MCP server takes them: an empty one is no longer translated. */
const stored = ({ language, texts, revision }: Props) => ({
    // Of when the screen was opened: a refused save must not bring a later one.
    revision,
    texts: {
        [language]: Object.fromEntries(
            texts.map(({ text, translation }) => [text, translation ?? '']),
        ),
    },
});

/** The texts of the header and of the footer of the site in one of its other languages. */
export default function SiteTexts(props: Props) {
    const { language, main, texts } = props;
    const name = languageName(language);
    const form = useForm(stored(props));
    const { revision } = form.data;
    const translations = form.data.texts[language];
    const errors = form.errors as Record<string, string>;
    const leaveDialog = useUnsavedChanges(form.isDirty);

    const save = () =>
        form.submit(SiteController.updateTexts({ query: { language } }), {
            preserveScroll: true,
            onSuccess: ({ props }) => {
                const next = stored(props as unknown as Props);
                form.setDefaults(next);
                form.setData(next);
            },
        });

    return (
        <>
            <Head title={`Header and footer in ${name}`} />
            {leaveDialog}

            <Page>
                <PageHeader
                    sticky
                    title={`Header and footer in ${name}`}
                    description="Those of the site, with these texts in place of its own."
                    actions={
                        texts.length > 0 && (
                            <Button form="texts" disabled={form.processing}>
                                Save
                            </Button>
                        )
                    }
                />

                <SaveErrors
                    errors={
                        // No field is to blame for a language that the site no longer has: only a reload helps.
                        errors[`texts/${language}`]
                            ? { revision: errors[`texts/${language}`] }
                            : errors
                    }
                />
                <ChangedOutside
                    what="site"
                    url={SiteController.revision.url({ query: { revision } })}
                    revision={revision}
                    isDirty={form.isDirty}
                    isQuiet={form.processing || 'revision' in errors}
                />

                {texts.length === 0 ? (
                    <EmptyState icon={Languages} title="Nothing to translate">
                        The header and the footer of the site hold no text, or{' '}
                        {name} has its own.
                    </EmptyState>
                ) : (
                    <p className="max-w-[72ch] text-sm/6 text-pretty text-muted-foreground">
                        Leave a field empty when the text is the same in every
                        language, such as a name. Nothing to do for the links:
                        each leads to the page in {name} when that is public.
                    </p>
                )}

                <form
                    id="texts"
                    noValidate
                    onSubmit={(event) => {
                        event.preventDefault();
                        save();
                    }}
                >
                    <CardGrid>
                        {parts.map((part) => {
                            const own = texts.filter(
                                (text) => text.part === part.name,
                            );

                            return (
                                own.length > 0 && (
                                    <SectionCard
                                        key={part.name}
                                        icon={part.icon}
                                        title={part.title}
                                    >
                                        <div className="space-y-5">
                                            {own.map(({ text, inline }) => (
                                                <FieldRow
                                                    key={text}
                                                    id={`text-${texts.findIndex((one) => one.text === text)}`}
                                                    label={
                                                        <span
                                                            lang={main}
                                                            className="wrap-anywhere whitespace-pre-line"
                                                        >
                                                            {text}
                                                        </span>
                                                    }
                                                    hint={
                                                        inline &&
                                                        /[*[]/.test(text) &&
                                                        'Keep the marks: **bold**, *italic* and [link](/path).'
                                                    }
                                                    error={
                                                        errors[
                                                            // A JSON Pointer, as the server writes it.
                                                            `texts/${language}/${text.replaceAll('~', '~0').replaceAll('/', '~1')}`
                                                        ]
                                                    }
                                                >
                                                    {(control) => {
                                                        const field = {
                                                            ...control,
                                                            lang: language,
                                                            value:
                                                                translations[
                                                                    text
                                                                ] ?? '',
                                                            onChange: ({
                                                                target,
                                                            }: {
                                                                target: {
                                                                    value: string;
                                                                };
                                                            }) =>
                                                                form.setData(
                                                                    'texts',
                                                                    {
                                                                        [language]:
                                                                            {
                                                                                ...translations,
                                                                                [text]: target.value,
                                                                            },
                                                                    },
                                                                ),
                                                        };

                                                        return /.{80}|\n/.test(
                                                            text,
                                                        ) ? (
                                                            <Textarea
                                                                {...field}
                                                            />
                                                        ) : (
                                                            <Input {...field} />
                                                        );
                                                    }}
                                                </FieldRow>
                                            ))}
                                        </div>
                                    </SectionCard>
                                )
                            );
                        })}
                    </CardGrid>
                </form>
            </Page>
        </>
    );
}

SiteTexts.layout = {
    breadcrumbs: [{ title: 'Site', href: edit() }],
};

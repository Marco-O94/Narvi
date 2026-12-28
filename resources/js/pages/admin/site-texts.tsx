import { Head } from '@inertiajs/react';
import { Languages, LayoutTemplate, PanelBottom, PanelTop } from 'lucide-react';
import SiteController from '@/actions/App/Http/Controllers/Admin/SiteController';
import { ChangedOutside } from '@/components/changed-outside';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import { CardGrid, Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { inSentence } from '@/components/site/languages';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useForm } from '@/hooks/use-form';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

import { msg, t } from '@/lib/t';
import { edit } from '@/routes/admin/site';

type Text = {
    /** Where it comes first. */
    part: 'header' | 'footer' | 'template';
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
    { name: 'header', title: msg('Header'), icon: PanelTop },
    { name: 'footer', title: msg('Footer'), icon: PanelBottom },
    { name: 'template', title: msg('Template'), icon: LayoutTemplate },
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

/** The texts of the header, of the footer and of the templates of the site in one of its other languages. */
export default function SiteTexts(props: Props) {
    const { language, main, texts } = props;
    const name = inSentence(language);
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
            <Head title={t('Shared texts in :language', { language: name })} />
            {leaveDialog}

            <Page>
                <PageHeader
                    sticky
                    title={t('Shared texts in :language', {
                        language: name,
                    })}
                    actions={
                        texts.length > 0 && (
                            <Button form="texts" disabled={form.processing}>
                                {t('Save')}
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
                    <EmptyState
                        icon={Languages}
                        title={t('Nothing to translate')}
                    >
                        {t(
                            'The header, the footer and the saved templates of the site hold no text, or :language has a header and a footer of its own.',
                            { language: name },
                        )}
                    </EmptyState>
                ) : (
                    <p className="max-w-[72ch] text-sm/6 text-pretty text-muted-foreground">
                        {t(
                            'An empty field shows the text of the site. Links lead to the pages in :language that are public.',
                            { language: name },
                        )}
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
                                        title={t(part.title)}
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
                                                        t(
                                                            'Keep the marks: **bold**, *italic* and [link](/path).',
                                                        )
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

SiteTexts.layout = () => ({
    breadcrumbs: [{ title: t('Site'), href: edit() }],
});

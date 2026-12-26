import { Head } from '@inertiajs/react';
import { Info, Languages } from 'lucide-react';
import { FieldRow } from '@/components/field-row';
import { Columns, Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useForm } from '@/hooks/use-form';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { languageName } from '@/lib/language';

type Words = { base: string; word: string };

type Props = {
    /** Those of the site, its own first. */
    languages: (Words & {
        language: string;
        /** What every address in it begins with, empty for that of the site. */
        start: string;
    })[];
    revision: number;
};

const address = '/admin/articles/addresses';

const fields = {
    base: {
        label: 'Word for the articles',
        hint: 'Such as articles, blog or news.',
    },
    word: {
        label: 'Word for the categories',
        hint: 'It comes before the name of the category.',
    },
};

const stored = ({ languages, revision }: Props) => ({
    // Of when the screen was opened: a refused save must not bring a later one.
    revision,
    languages: Object.fromEntries(
        languages.map(({ language, base, word }) => [language, { base, word }]),
    ) as Partial<Record<string, Words>>,
});

export default function Addresses(props: Props) {
    const form = useForm(stored(props));
    const { data } = form;
    const errors = form.errors as Record<string, string>;
    const leaveDialog = useUnsavedChanges(form.isDirty);

    const save = () =>
        form.put(address, {
            preserveScroll: true,
            onSuccess: ({ props }) => {
                const next = stored(props as unknown as Props);
                form.setDefaults(next);
                form.setData(next);
            },
        });

    return (
        <>
            <Head title="Addresses" />
            {leaveDialog}

            <Page>
                <PageHeader
                    title="Addresses"
                    description="The words in the addresses of the articles, in each language of the site."
                    actions={
                        <Button form="addresses" disabled={form.processing}>
                            Save
                        </Button>
                    }
                />

                <SaveErrors
                    errors={
                        // No field is to blame for a language that the site no longer has: only a reload helps.
                        errors.languages
                            ? { revision: errors.languages }
                            : errors
                    }
                />

                <form
                    id="addresses"
                    noValidate
                    onSubmit={(event) => {
                        event.preventDefault();
                        save();
                    }}
                >
                    <Columns
                        aside={
                            <SectionCard
                                icon={Info}
                                title="When you change a word"
                            >
                                <ul className="space-y-3 text-sm/6 text-muted-foreground">
                                    <li>
                                        The old addresses of the categories and
                                        of the feed lead to the new ones.
                                    </li>
                                    <li>
                                        The articles you already have stay where
                                        they are, and so does the page that
                                        lists them: change the path of each in
                                        its builder, which offers a redirect
                                        from the old one.
                                    </li>
                                </ul>
                            </SectionCard>
                        }
                    >
                        {props.languages.map(({ language, start, ...now }) => {
                            // The site can get a language while the screen is open.
                            const words = data.languages[language] ?? now;
                            const base = `${start}/${words.base || '…'}`;

                            return (
                                <SectionCard
                                    key={language}
                                    icon={Languages}
                                    title={languageName(language)}
                                >
                                    <div className="space-y-5">
                                        <div className="grid items-start gap-5 sm:grid-cols-2">
                                            {(['base', 'word'] as const).map(
                                                (name) => (
                                                    <FieldRow
                                                        key={name}
                                                        id={`${language}-${name}`}
                                                        label={
                                                            fields[name].label
                                                        }
                                                        hint={fields[name].hint}
                                                        required
                                                        error={
                                                            errors[
                                                                `languages.${language}.${name}`
                                                            ]
                                                        }
                                                    >
                                                        {(control) => (
                                                            <Input
                                                                {...control}
                                                                maxLength={40}
                                                                autoCapitalize="none"
                                                                spellCheck={
                                                                    false
                                                                }
                                                                value={
                                                                    words[name]
                                                                }
                                                                onChange={({
                                                                    target,
                                                                }) =>
                                                                    form.setData(
                                                                        'languages',
                                                                        {
                                                                            ...data.languages,
                                                                            [language]:
                                                                                {
                                                                                    ...words,
                                                                                    [name]: target.value,
                                                                                },
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        )}
                                                    </FieldRow>
                                                ),
                                            )}
                                        </div>
                                        <dl className="grid gap-x-6 gap-y-1 text-sm/6 sm:grid-cols-[auto_minmax(0,1fr)]">
                                            {[
                                                [
                                                    'A new article',
                                                    `${base}/spring-roses`,
                                                ],
                                                [
                                                    'A category',
                                                    `${base}/${words.word || '…'}/garden-tips`,
                                                ],
                                                [
                                                    'The feed',
                                                    `${base}/feed.xml`,
                                                ],
                                            ].map(([name, path]) => (
                                                <div
                                                    key={name}
                                                    className="max-sm:pb-2 sm:contents"
                                                >
                                                    <dt className="text-muted-foreground">
                                                        {name}
                                                    </dt>
                                                    <dd className="wrap-anywhere">
                                                        {path}
                                                    </dd>
                                                </div>
                                            ))}
                                        </dl>
                                    </div>
                                </SectionCard>
                            );
                        })}
                    </Columns>
                </form>
            </Page>
        </>
    );
}

Addresses.layout = {
    breadcrumbs: [{ title: 'Addresses', href: address }],
};

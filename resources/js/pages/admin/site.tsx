import { Head, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import SiteController from '@/actions/App/Http/Controllers/Admin/SiteController';
import { BlockWorkspace } from '@/components/blocks/block-workspace';
import { usePreview } from '@/components/blocks/preview';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { CheckboxField } from '@/components/checkbox-field';
import { FieldRow } from '@/components/field-row';
import { History } from '@/components/history';
import type { HistoryEntry } from '@/components/history';
import { Appear } from '@/components/motion';
import { Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { SectionNav } from '@/components/section-nav';
import { ShareImageField } from '@/components/share-image-field';
import { LinkPreview } from '@/components/site/link-preview';
import { Redirects } from '@/components/site/redirects';
import type { Redirect } from '@/components/site/redirects';
import { ThemeEditor, useThemePreview } from '@/components/site/theme-editor';
import type { Theme, ThemeOptions } from '@/components/site/theme-editor';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { edit } from '@/routes/admin/site';
import type { Paginated } from '@/types';

type Props = {
    site: {
        name: string;
        description: string | null;
        language: string;
        share_image: string | null;
        discourage_search: boolean;
        header: BlockInstance[];
        footer: BlockInstance[];
        theme: Theme;
        revision: number;
    };
    redirects: Paginated<Redirect>;
    history: HistoryEntry[];
    catalogue: BlockType[];
    themeOptions: ThemeOptions;
    defaultTheme: Theme;
};

/** The sections of the screen, with the settings each one holds. The last two save on their own. */
const sections = [
    { id: 'identity', title: 'Identity', settings: ['name', 'language'] },
    { id: 'theme', title: 'Theme', settings: ['theme'] },
    { id: 'header', title: 'Header', settings: ['header'] },
    { id: 'footer', title: 'Footer', settings: ['footer'] },
    {
        id: 'search',
        title: 'Search and sharing',
        settings: ['description', 'share_image', 'discourage_search'],
    },
    { id: 'redirects', title: 'Redirects', settings: [] },
    { id: 'history', title: 'History', settings: [] },
];

const holdsErrorOf = (
    { settings }: (typeof sections)[number],
    errors: Record<string, string>,
) =>
    // The error of a block is at header/0/props/links.
    Object.keys(errors).some((key) => settings.includes(key.split('/')[0]));

export default function Site({
    site,
    redirects,
    history,
    catalogue,
    themeOptions,
    defaultTheme,
}: Props) {
    const form = useForm({
        name: site.name,
        description: site.description ?? '',
        language: site.language,
        share_image: site.share_image ?? '',
        discourage_search: site.discourage_search,
    });
    // Not the prop: a refused save brings the site as it is now, and what is open here is still based on the old one.
    const [revision, setRevision] = useState(site.revision);
    const header = useBlocks('header', site.header);
    const footer = useBlocks('footer', site.footer);
    const [theme, setTheme] = useState(site.theme);
    const themePreview = useThemePreview(theme);

    const values = {
        ...form.data,
        header: header.blocks,
        footer: footer.blocks,
        theme,
    };
    const [saved, setSaved] = useState(values);
    const dirty = JSON.stringify(values) !== JSON.stringify(saved);
    const leaveDialog = useUnsavedChanges(dirty);

    const [section, setSection] = useSection();
    const savesOnItsOwn = section === 'redirects' || section === 'history';

    const save = () => {
        if (form.processing) {
            return;
        }

        form.transform(() => ({ ...values, revision }));
        form.submit(SiteController.update(), {
            preserveScroll: true,
            onSuccess: ({ flash }) => {
                // Another request of this browser may have taken the answer, which may have been a refusal: then nothing
                // here counts as saved, and the next save tells.
                if (flash.revision === undefined) {
                    return;
                }

                setRevision(flash.revision as number);
                // What was sent, not what is open now: it may have changed since.
                setSaved(values);

                if (savesOnItsOwn) {
                    // The button goes away, and the focus would go with it.
                    document
                        .querySelector<HTMLElement>('main[tabindex]')
                        ?.focus({ preventScroll: true });
                }
            },
            onError: (errors) => {
                header.report(errors);
                footer.report(errors);
                themePreview.report(errors);

                const first = sections.find((section) =>
                    holdsErrorOf(section, errors),
                );

                if (first) {
                    setSection(first.id);
                }

                // Where it says why.
                window.scrollTo({ top: 0 });
            },
        });
    };

    return (
        <>
            <Head title="Site" />
            {leaveDialog}

            <Page wide>
                <PageHeader
                    sticky
                    title="Site"
                    description="What every page shares."
                    actions={
                        <>
                            <p
                                role="status"
                                // As high as the button, which is not always there.
                                className="flex items-center text-sm/6 text-muted-foreground max-md:min-h-10"
                            >
                                {dirty && (
                                    // On a phone there is no room for both words beside the button.
                                    <span>
                                        Unsaved
                                        <span className="max-sm:sr-only">
                                            {' '}
                                            changes
                                        </span>
                                    </span>
                                )}
                            </p>
                            {(dirty || !savesOnItsOwn) && (
                                <Button form="site" disabled={form.processing}>
                                    Save
                                </Button>
                            )}
                        </>
                    }
                />

                <SaveErrors errors={form.errors} />

                <SectionNav
                    label="Sections of the site settings"
                    items={sections.map((section) => ({
                        id: section.id,
                        title: section.title,
                        invalid:
                            section.id === 'header'
                                ? header.preview.invalid
                                : section.id === 'footer'
                                  ? footer.preview.invalid
                                  : section.id === 'theme'
                                    ? themePreview.invalid
                                    : holdsErrorOf(section, form.errors),
                    }))}
                    value={section}
                    onSelect={setSection}
                />

                <Appear
                    key={section}
                    // The sections are above the preview too, so it has less of the window.
                    className="[--above-preview:16.25rem]"
                >
                    {/* The button is outside, because other sections and their dialogs hold forms of their own. */}
                    <form
                        id="site"
                        noValidate
                        onSubmit={(event) => {
                            event.preventDefault();
                            save();
                        }}
                    >
                        {section === 'identity' && (
                            <div className="max-w-2xl">
                                <SectionCard
                                    title="Identity"
                                    footer={
                                        <p className="mr-auto text-sm/6 text-muted-foreground">
                                            Saving changes the public site at
                                            once.
                                        </p>
                                    }
                                >
                                    <div className="space-y-5">
                                        <FieldRow
                                            id="name"
                                            label="Name"
                                            hint="Shown in the browser tab after the title of each page."
                                            error={form.errors.name}
                                            required
                                        >
                                            {(control) => (
                                                <Input
                                                    {...control}
                                                    maxLength={255}
                                                    value={form.data.name}
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'name',
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                            )}
                                        </FieldRow>
                                        <FieldRow
                                            id="language"
                                            label="Language"
                                            hint="The language of the content, as a tag such as en, it or pt-BR."
                                            error={form.errors.language}
                                            required
                                        >
                                            {(control) => (
                                                <Input
                                                    {...control}
                                                    maxLength={35}
                                                    autoCapitalize="none"
                                                    spellCheck={false}
                                                    value={form.data.language}
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'language',
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                            )}
                                        </FieldRow>
                                    </div>
                                </SectionCard>
                            </div>
                        )}

                        {section === 'theme' && (
                            <ThemeEditor
                                theme={theme}
                                options={themeOptions}
                                defaults={defaultTheme}
                                preview={themePreview}
                                onChange={setTheme}
                            />
                        )}

                        {section === 'search' && (
                            <div className="grid items-start gap-8 xl:grid-cols-[minmax(0,42rem)_minmax(0,28rem)]">
                                <div className="max-w-2xl min-w-0">
                                    <SectionCard
                                        title="Search and sharing"
                                        description="For the pages that have no description or share image of their own."
                                    >
                                        <div className="space-y-5">
                                            <FieldRow
                                                id="description"
                                                label="Description"
                                                hint="One or two sentences about the site, for search engines and shared links."
                                                error={form.errors.description}
                                            >
                                                {(control) => (
                                                    <Textarea
                                                        {...control}
                                                        rows={3}
                                                        maxLength={500}
                                                        value={
                                                            form.data
                                                                .description
                                                        }
                                                        onChange={(event) =>
                                                            form.setData(
                                                                'description',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                )}
                                            </FieldRow>
                                            <ShareImageField
                                                value={form.data.share_image}
                                                hint="Used by the pages that have none of their own."
                                                error={form.errors.share_image}
                                                onChange={(src) =>
                                                    form.setData(
                                                        'share_image',
                                                        src,
                                                    )
                                                }
                                            />
                                            <CheckboxField
                                                label="Hide the whole site from search engines"
                                                hint="Asks them to leave every page out of their results: for a site that is not ready. Visitors still see it."
                                                checked={
                                                    form.data.discourage_search
                                                }
                                                onChange={(checked) =>
                                                    form.setData(
                                                        'discourage_search',
                                                        checked,
                                                    )
                                                }
                                            />
                                        </div>
                                    </SectionCard>
                                </div>
                                <div className="max-w-md min-w-0 xl:sticky xl:top-40">
                                    <LinkPreview
                                        name={form.data.name}
                                        description={form.data.description}
                                        image={form.data.share_image}
                                        hidden={form.data.discourage_search}
                                    />
                                </div>
                            </div>
                        )}
                    </form>

                    {section === 'header' && (
                        <BlockWorkspace
                            title="Header"
                            blocks={header.blocks}
                            catalogue={catalogue}
                            preview={header.preview}
                            onChange={header.setBlocks}
                        />
                    )}
                    {section === 'footer' && (
                        <BlockWorkspace
                            title="Footer"
                            blocks={footer.blocks}
                            catalogue={catalogue}
                            preview={footer.preview}
                            onChange={footer.setBlocks}
                        />
                    )}
                    {section === 'redirects' && (
                        <Redirects redirects={redirects} />
                    )}
                    {section === 'history' && (
                        <section
                            aria-labelledby="history-title"
                            className="max-w-5xl space-y-4"
                        >
                            <div className="space-y-1">
                                <h2
                                    id="history-title"
                                    className="text-base/6 font-semibold"
                                >
                                    History
                                </h2>
                                <p className="max-w-prose text-sm/6 text-muted-foreground">
                                    The last changes of these settings, with the
                                    theme, the header and the footer. Redirects
                                    have none.
                                </p>
                            </div>
                            <History
                                entries={history}
                                revision={revision}
                                restore={(restore) =>
                                    SiteController.restore(restore)
                                }
                            />
                        </section>
                    )}
                </Appear>
            </Page>
        </>
    );
}

/** The section on screen, kept in the address so that a reload or a link opens it again. */
function useSection() {
    const [chosen, setChosen] = useState<string>();

    // Not the first state: the server does not get this part of the address.
    useEffect(() => {
        const id = window.location.hash.slice(1);

        if (sections.some((section) => section.id === id)) {
            setChosen(id);
        }
    }, []);

    // After every render: a visit of this screen, such as a save or a search, takes it out of the address.
    useEffect(() => {
        if (chosen && window.location.hash !== `#${chosen}`) {
            window.history.replaceState(window.history.state, '', `#${chosen}`);
        }
    });

    return [chosen ?? sections[0].id, setChosen] as const;
}

/** One list of blocks of the site, with the check and the preview the page editor uses. */
function useBlocks(name: 'header' | 'footer', initial: BlockInstance[]) {
    const [blocks, setBlocks] = useState(initial);
    const preview = usePreview(blocks);

    return {
        blocks,
        setBlocks,
        preview,
        /** Show the errors of a refused save that belong to this list. */
        report: (errors: Record<string, string>) =>
            preview.report({
                blocks,
                errors: Object.fromEntries(
                    Object.entries(errors)
                        .filter(([key]) => key.split('/')[0] === name)
                        // The editor expects the keys that the preview gives.
                        .map(([key, message]) => [
                            `blocks${key.slice(name.length)}`,
                            message,
                        ]),
                ),
            }),
    };
}

Site.layout = {
    breadcrumbs: [
        {
            title: 'Site',
            href: edit(),
        },
    ],
};

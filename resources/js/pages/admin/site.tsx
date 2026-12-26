import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    BadgeCheck,
    Bot,
    CornerDownRight,
    History as HistoryIcon,
    IdCard,
    Palette,
    PanelBottom,
    PanelTop,
    ScanSearch,
    Share2,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import SiteController from '@/actions/App/Http/Controllers/Admin/SiteController';
import { ImageInput } from '@/components/blocks/image-input';
import { ChangedOutside } from '@/components/changed-outside';
import { CheckboxField } from '@/components/checkbox-field';
import { FieldRow } from '@/components/field-row';
import { History } from '@/components/history';
import type { HistoryList } from '@/components/history';
import { LanguageSelect } from '@/components/language-select';
import { Appear } from '@/components/motion';
import { CardGrid, Page, PageHeader } from '@/components/page';
import { RenderingAlert } from '@/components/rendering-alert';
import type { Rendering } from '@/components/rendering-alert';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { SectionNav } from '@/components/section-nav';
import type { SectionNavItem } from '@/components/section-nav';
import { ShareImageField } from '@/components/share-image-field';
import {
    changeOf,
    LanguagesCard,
    withSaved,
} from '@/components/site/languages';
import type { SiteLanguages, SiteTexts } from '@/components/site/languages';
import { LinkPreview } from '@/components/site/link-preview';
import { Redirects } from '@/components/site/redirects';
import type { Redirect } from '@/components/site/redirects';
import { ThemeEditor, useThemePreview } from '@/components/site/theme-editor';
import type { Theme, ThemeOptions } from '@/components/site/theme-editor';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useFreshErrors } from '@/hooks/use-form';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { languageTags } from '@/lib/language';
import { edit } from '@/routes/admin/site';
import { edit as editPart } from '@/routes/admin/site/part';
import type { Paginated } from '@/types';

type Props = {
    site: {
        name: string;
        description: string | null;
        language: string;
        languages: SiteLanguages;
        share_image: string | null;
        discourage_search: boolean;
        icon: string | null;
        google_verification: string | null;
        bing_verification: string | null;
        allow_ai_search: boolean;
        allow_ai_training: boolean;
        person_publishes: boolean;
        theme: Theme;
        revision: number;
    };
    texts: SiteTexts;
    redirects: Paginated<Redirect>;
    history: HistoryList;
    /** The names in /robots.txt, by the setting that lets them in. */
    crawlers: Record<'allow_ai_search' | 'allow_ai_training', string[]>;
    rendering: Rendering | null;
    themeOptions: ThemeOptions;
    defaultTheme: Theme;
};

type Section = SectionNavItem & { settings: string[] };

/** The sections of the screen, with the settings each one holds. Header and Footer open the builder, and the last two save on their own. */
const sections: Section[] = [
    {
        id: 'identity',
        title: 'Identity',
        icon: IdCard,
        settings: [
            'name',
            'language',
            'languages',
            'texts',
            'icon',
            'person_publishes',
        ],
    },
    { id: 'theme', title: 'Theme', icon: Palette, settings: ['theme'] },
    {
        id: 'header',
        title: 'Header',
        icon: PanelTop,
        settings: [],
        href: editPart('header'),
    },
    {
        id: 'footer',
        title: 'Footer',
        icon: PanelBottom,
        settings: [],
        href: editPart('footer'),
    },
    {
        id: 'search',
        title: 'Search and sharing',
        icon: Share2,
        settings: [
            'description',
            'share_image',
            'discourage_search',
            'google_verification',
            'bing_verification',
            'allow_ai_search',
            'allow_ai_training',
        ],
    },
    {
        id: 'redirects',
        title: 'Redirects',
        icon: CornerDownRight,
        settings: [],
    },
    { id: 'history', title: 'History', icon: HistoryIcon, settings: [] },
];

const holdsErrorOf = ({ settings }: Section, errors: Record<string, string>) =>
    // The error of a colour is at theme/band/light.
    Object.keys(errors).some((key) => settings.includes(key.split('/')[0]));

export default function Site({
    site,
    texts,
    redirects,
    history,
    crawlers,
    rendering,
    themeOptions,
    defaultTheme,
}: Props) {
    const form = useForm({
        name: site.name,
        description: site.description ?? '',
        language: site.language,
        languages: site.languages,
        share_image: site.share_image ?? '',
        discourage_search: site.discourage_search,
        icon: site.icon ?? '',
        google_verification: site.google_verification ?? '',
        bing_verification: site.bing_verification ?? '',
        allow_ai_search: site.allow_ai_search,
        allow_ai_training: site.allow_ai_training,
        person_publishes: site.person_publishes,
    });
    // Not the prop: a refused save brings the site as it is now, and what is open here is still based on the old one.
    const [revision, setRevision] = useState(site.revision);
    const [theme, setTheme] = useState(site.theme);
    const themePreview = useThemePreview(theme);

    const values = { ...form.data, theme };
    const errors = useFreshErrors(form.errors, values);
    const [saved, setSaved] = useState(values);
    const dirty = JSON.stringify(values) !== JSON.stringify(saved);
    const leaveDialog = useUnsavedChanges(dirty);

    // One that the site has from before there was a list stays among them.
    const tags = [
        ...new Set([
            ...languageTags,
            site.language,
            ...Object.keys(site.languages),
        ]),
    ];

    const [section, openSection] = useSection();
    const savesOnItsOwn = section === 'redirects' || section === 'history';

    const save = () => {
        if (form.processing) {
            return;
        }

        form.transform(() => ({
            ...values,
            languages: changeOf(saved.languages, values.languages),
            revision,
        }));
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
                themePreview.report(errors);
                // One that the site must keep comes back, with why next to it.
                form.setData(
                    'languages',
                    withSaved(
                        saved.languages,
                        values.languages,
                        Object.keys(saved.languages).filter(
                            (tag) => `languages/${tag}` in errors,
                        ),
                    ),
                );

                const first = sections.find((section) =>
                    holdsErrorOf(section, errors),
                );

                if (first) {
                    openSection(first.id);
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

            <Page>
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

                <SaveErrors errors={errors} />
                <ChangedOutside
                    what="site"
                    url={SiteController.revision.url({ query: { revision } })}
                    revision={revision}
                    isDirty={dirty}
                    // The refusal of a save says it too.
                    isQuiet={form.processing || 'revision' in errors}
                />

                <div className="gap-8 lg:grid lg:grid-cols-[12rem_minmax(0,1fr)]">
                    <SectionNav
                        column
                        label="Sections of the site settings"
                        items={sections.map((section) => ({
                            ...section,
                            invalid:
                                section.id === 'theme'
                                    ? themePreview.invalid
                                    : holdsErrorOf(section, errors),
                            badge: section.href && (
                                <span className="ml-auto flex items-center gap-1 text-xs text-muted-foreground">
                                    <span className="sr-only"> opens the </span>
                                    Builder
                                    <ArrowRight
                                        aria-hidden="true"
                                        className="size-3.5"
                                    />
                                </span>
                            ),
                        }))}
                        value={section}
                        onSelect={openSection}
                    />

                    <Appear key={section} className="@container min-w-0">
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
                                <CardGrid>
                                    <SectionCard
                                        icon={IdCard}
                                        title="Identity"
                                        footer={
                                            <p className="mr-auto text-sm/6 text-muted-foreground">
                                                Saving changes the public site
                                                at once.
                                            </p>
                                        }
                                    >
                                        <div className="space-y-5">
                                            <FieldRow
                                                id="name"
                                                label="Name"
                                                hint="Shown in the browser tab after the title of each page."
                                                error={errors.name}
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
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                )}
                                            </FieldRow>
                                            <FieldRow
                                                id="language"
                                                label="Language"
                                                hint="The language of the content."
                                                error={errors.language}
                                                required
                                            >
                                                {(control) => (
                                                    <LanguageSelect
                                                        {...control}
                                                        tags={tags}
                                                        value={
                                                            form.data.language
                                                        }
                                                        onChange={(language) =>
                                                            form.setData(
                                                                'language',
                                                                language,
                                                            )
                                                        }
                                                    />
                                                )}
                                            </FieldRow>
                                            <FieldRow
                                                id="icon"
                                                label="Icon"
                                                hint="Shown in browser tabs, in search results and on the home screen of a phone. Choose a square image from the library, best a PNG of 512 × 512 pixels."
                                                error={errors.icon}
                                            >
                                                {(control) => (
                                                    <ImageInput
                                                        {...control}
                                                        label="the icon"
                                                        spellCheck={false}
                                                        value={form.data.icon}
                                                        onChange={(event) =>
                                                            form.setData(
                                                                'icon',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        onPick={(src) =>
                                                            form.setData(
                                                                'icon',
                                                                src,
                                                            )
                                                        }
                                                    />
                                                )}
                                            </FieldRow>
                                        </div>
                                    </SectionCard>
                                    <div className="min-w-0 space-y-6">
                                        <LanguagesCard
                                            main={form.data.language}
                                            tags={tags}
                                            saved={saved.languages}
                                            languages={form.data.languages}
                                            texts={texts}
                                            errors={errors}
                                            onChange={(languages) =>
                                                form.setData(
                                                    'languages',
                                                    languages,
                                                )
                                            }
                                        />
                                        <SectionCard
                                            icon={Bot}
                                            title="AI agents"
                                        >
                                            <CheckboxField
                                                label="Only a person changes what visitors see"
                                                hint="An agent can still save drafts, and propose a new version of a public page that you accept or refuse. Publishing, the header, the theme and the rest are left to people, in this panel."
                                                checked={
                                                    form.data.person_publishes
                                                }
                                                onChange={(checked) =>
                                                    form.setData(
                                                        'person_publishes',
                                                        checked,
                                                    )
                                                }
                                            />
                                        </SectionCard>
                                    </div>
                                </CardGrid>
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
                                <div className="grid items-start gap-8 @[52rem]:grid-cols-[minmax(0,1fr)_min(28rem,42%)]">
                                    <div className="min-w-0 space-y-6">
                                        <SectionCard
                                            icon={Share2}
                                            title="Search and sharing"
                                            description="For the pages that have no description or share image of their own."
                                        >
                                            <div className="space-y-5">
                                                <FieldRow
                                                    id="description"
                                                    label="Description"
                                                    hint="One or two sentences about the site, for search engines and shared links."
                                                    error={errors.description}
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
                                                    value={
                                                        form.data.share_image
                                                    }
                                                    hint="Shown with a link on social networks and in chats. Choose an image from the library, about 1200 × 630 pixels. Used by the pages that have none of their own."
                                                    error={errors.share_image}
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
                                                        form.data
                                                            .discourage_search
                                                    }
                                                    onChange={(checked) =>
                                                        form.setData(
                                                            'discourage_search',
                                                            checked,
                                                        )
                                                    }
                                                />
                                                {rendering && (
                                                    <RenderingAlert
                                                        {...rendering}
                                                    />
                                                )}
                                            </div>
                                        </SectionCard>
                                        <CardGrid>
                                            <SectionCard
                                                icon={ScanSearch}
                                                title="AI crawlers"
                                                description="What /robots.txt asks of the crawlers of AI services. A page that a person asks an assistant to open is not affected."
                                            >
                                                <div className="space-y-5">
                                                    <CheckboxField
                                                        label="Let AI search read the site"
                                                        hint={`Without it, these are asked to stay out: ${crawlers.allow_ai_search.join(', ')}. The site is then less visible, or absent, in the answers of AI assistants, and /llms.txt is not there.`}
                                                        checked={
                                                            form.data
                                                                .allow_ai_search
                                                        }
                                                        onChange={(checked) =>
                                                            form.setData(
                                                                'allow_ai_search',
                                                                checked,
                                                            )
                                                        }
                                                    />
                                                    <CheckboxField
                                                        label="Let the content train AI models"
                                                        hint={`Without it, those that collect text for future models are asked to stay out: ${crawlers.allow_ai_training.join(', ')}. Search engines still list the site.`}
                                                        checked={
                                                            form.data
                                                                .allow_ai_training
                                                        }
                                                        onChange={(checked) =>
                                                            form.setData(
                                                                'allow_ai_training',
                                                                checked,
                                                            )
                                                        }
                                                    />
                                                </div>
                                            </SectionCard>
                                            <SectionCard
                                                icon={BadgeCheck}
                                                title="Ownership of the site"
                                                description="Proves to a search engine that the site is yours. From the tag it gives you, copy only what is between the quotes of content."
                                            >
                                                <div className="space-y-5">
                                                    {(
                                                        [
                                                            [
                                                                'google_verification',
                                                                'Google Search Console code',
                                                                'From the method called HTML tag.',
                                                            ],
                                                            [
                                                                'bing_verification',
                                                                'Bing Webmaster Tools code',
                                                                'From the method called HTML meta tag.',
                                                            ],
                                                        ] as const
                                                    ).map(
                                                        ([
                                                            name,
                                                            label,
                                                            hint,
                                                        ]) => (
                                                            <FieldRow
                                                                key={name}
                                                                id={name}
                                                                label={label}
                                                                hint={hint}
                                                                error={
                                                                    errors[name]
                                                                }
                                                            >
                                                                {(control) => (
                                                                    <Input
                                                                        {...control}
                                                                        autoCapitalize="none"
                                                                        autoComplete="off"
                                                                        spellCheck={
                                                                            false
                                                                        }
                                                                        value={
                                                                            form
                                                                                .data[
                                                                                name
                                                                            ]
                                                                        }
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            form.setData(
                                                                                name,
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                            )
                                                                        }
                                                                    />
                                                                )}
                                                            </FieldRow>
                                                        ),
                                                    )}
                                                </div>
                                            </SectionCard>
                                        </CardGrid>
                                    </div>
                                    <div className="max-w-md min-w-0 @[52rem]:sticky @[52rem]:top-40">
                                        <LinkPreview
                                            // Never drawn on the server: the screen opens on another section.
                                            address={window.location.host}
                                            name={form.data.name}
                                            description={form.data.description}
                                            image={form.data.share_image}
                                            hidden={form.data.discourage_search}
                                        />
                                    </div>
                                </div>
                            )}
                        </form>

                        {section === 'redirects' && (
                            <Redirects redirects={redirects} />
                        )}
                        {section === 'history' && (
                            <History
                                list={history}
                                description="The last changes of these settings, with the theme, the header, the footer and the dashboard. Redirects have none."
                                revision={revision}
                                restore={(restore) =>
                                    SiteController.restore(restore)
                                }
                            />
                        )}
                    </Appear>
                </div>
            </Page>
        </>
    );
}

const sectionAt = (address: string) =>
    sections.find(({ id }) => id === new URL(address).hash.slice(1));

/** The section on screen, kept in the address so that a reload or a link opens it again. */
function useSection() {
    const { flash } = usePage();
    // After a restore the server says where the change was: a setting, or a section by its id.
    const [chosen, setChosen] = useState(
        sections.find(({ id, settings }) =>
            [id, ...settings].includes(flash.section as string),
        )?.id,
    );
    const section = chosen ?? sections[0].id;

    // Not the first state: the server does not get this part of the address.
    useEffect(() => {
        const first = sectionAt(window.location.href);

        if (first) {
            setChosen(first.id);

            if (first.href) {
                router.visit(first.href, { replace: true });
            }
        }
    }, []);

    // An address that somebody types.
    useEffect(() => {
        const follow = ({ newURL }: HashChangeEvent) => {
            const typed = sectionAt(newURL);

            if (typed?.href) {
                // Where Back leads from the builder, and what stays when somebody does not leave what is not saved.
                keepInAddress(section);
                router.visit(typed.href);
            } else if (typed) {
                setChosen(typed.id);
            }
        };
        window.addEventListener('hashchange', follow);

        return () => window.removeEventListener('hashchange', follow);
    }, [section]);

    // After every render: a visit of this screen, such as a save or a search, takes it out of the address.
    useEffect(() => {
        if (chosen) {
            keepInAddress(chosen);
        }
    });

    return [
        section,
        (id: string) => {
            setChosen(id);
            // The sections are at hand also far down in a long one.
            window.scrollTo({ top: 0 });
        },
    ] as const;
}

function keepInAddress(section: string) {
    if (window.location.hash !== `#${section}`) {
        window.history.replaceState(window.history.state, '', `#${section}`);
    }
}

Site.layout = {
    breadcrumbs: [
        {
            title: 'Site',
            href: edit(),
        },
    ],
};

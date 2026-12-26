import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronDown,
    CircleCheck,
    ExternalLink,
    FileText,
    GitCompare,
    Globe,
    GlobeLock,
    Pencil,
    Plus,
    SearchX,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import PageController from '@/actions/App/Http/Controllers/Admin/PageController';
import { languageInText } from '@/components/builder/in-words';
import { ConfirmDialog } from '@/components/confirm-dialog';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
} from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { Leave } from '@/components/motion';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { ProposalBand } from '@/components/proposal-band';
import { Refusal } from '@/components/refusal';
import { RelativeTime } from '@/components/relative-time';
import { RowMenu } from '@/components/row-menu';
import { SectionNav } from '@/components/section-nav';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useLastResult } from '@/hooks/use-last-result';
import { languageName } from '@/lib/language';
import { create, edit, index, trash } from '@/routes/admin/pages';
import { show as proposal } from '@/routes/admin/pages/proposal';
import type { Paginated } from '@/types';
import { msg, t, tn, tx } from '@/lib/t';

type Version = {
    id: number;
    title: string;
    path: string;
    language: string;
    published: boolean;
    /** An agent left a version of it for a person to accept. */
    proposed: boolean;
    revision: number;
    updatedAt: string;
};

/** The version in the language of the site, or another one when there is none, with those in the other languages. */
type PageItem = Version & { versions: Version[] };

type Refused = { title: string; errors: Record<string, string> };

/** More languages than these share one column. */
const COLUMNS = 3;

/** After a conflict, which can be with a change of one's own: Back shows the list as it was before it. */
const refreshed = msg(
    'The list is now up to date: check the page, then try again.',
);

/** The server names the places of the blocks as an agent does. Checks of the builder says them for people. */
const unfinished = (count: number) =>
    tn(
        ':count thing is left to fix in its blocks. Open the page: Checks lists what.|:count things are left to fix in its blocks. Open the page: Checks lists what.',
        count,
    );

export default function Pages({
    pages,
    view,
    counts,
    languages,
    proposed,
}: {
    pages: Paginated<PageItem>;
    view: string;
    /** By view. */
    counts: Record<string, number>;
    /** Those of the site, its own first. */
    languages: string[];
    /** The first pages with a proposed version. */
    proposed: { id: number; title: string }[];
}) {
    const [refused, setRefused] = useLastResult<Refused>();
    const [main, ...others] = languages;
    const filters: Record<string, string> = view === 'all' ? {} : { view };
    const see = (view: string) =>
        router.get(
            index(),
            {
                ...(pages.search && { search: pages.search }),
                ...(view !== 'all' && { view }),
            },
            { preserveScroll: true, preserveState: true },
        );

    const share = others.length === 1 ? 31 : 22;

    return (
        <>
            <Head title={t('Pages')} />

            <Page>
                <PageHeader
                    title={t('Pages')}
                    actions={
                        <>
                            <Button variant="ghost" asChild>
                                <Link href={trash()}>
                                    <Trash2 aria-hidden="true" />
                                    {t('Trash')}
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href={create()}>{t('New page')}</Link>
                            </Button>
                        </>
                    }
                />

                <Leave>
                    {/* The view of them is the list itself. */}
                    {proposed.length > 0 && view !== 'check' && (
                        <Waiting pages={proposed} onSee={() => see('check')} />
                    )}
                </Leave>

                <div className="space-y-4">
                    {refused && <Refusal {...refused} />}

                    <ListCard
                        label={t('Pages')}
                        views={
                            counts.all > 0 && (
                                <SectionNav
                                    label={t('Views of the pages')}
                                    value={view}
                                    items={[
                                        ['all', t('All')],
                                        ['check', t('To check')],
                                        [
                                            'published',
                                            t('Published', {}, 'pages'),
                                        ],
                                        ['drafts', t('Drafts')],
                                        ...others.map((language) => [
                                            `without-${language}`,
                                            t('Without :language', {
                                                language:
                                                    languageInText(language),
                                            }),
                                        ]),
                                    ].map(([id, title]) => ({
                                        id,
                                        title,
                                        count: counts[id],
                                    }))}
                                    onSelect={see}
                                />
                            )
                        }
                        search={
                            counts.all > 0 && (
                                <ListSearch
                                    list={pages}
                                    label={t('Search by title or path')}
                                    filters={filters}
                                />
                            )
                        }
                    >
                        {pages.data.length > 0 ? (
                            <DataTable
                                className={
                                    others.length > 1
                                        ? 'min-w-260'
                                        : 'min-w-225'
                                }
                                columns={[
                                    {
                                        title:
                                            others.length > 0
                                                ? languageName(main)
                                                : t('Page'),
                                        width: `${others.length > 0 ? 65 - Math.min(others.length, COLUMNS - 1) * share : 60}%`,
                                    },
                                    ...(languages.length > COLUMNS
                                        ? [
                                              {
                                                  title: t('Languages'),
                                                  width: '43%',
                                              },
                                          ]
                                        : others.map((language) => ({
                                              title: languageName(language),
                                              width: `${share}%`,
                                          }))),
                                    { title: t('State'), width: '16%' },
                                    { title: t('Updated'), width: '14%' },
                                    {
                                        title: t('Actions'),
                                        width: '5%',
                                        hidden: true,
                                    },
                                ]}
                            >
                                {pages.data.map((page) => (
                                    <PageRow
                                        key={page.id}
                                        page={page}
                                        languages={languages}
                                        onRefused={setRefused}
                                    />
                                ))}
                            </DataTable>
                        ) : pages.search ? (
                            <EmptyState
                                icon={SearchX}
                                title={t('No page matches “:search”', {
                                    search: pages.search,
                                })}
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={index()} data={filters}>
                                            {t('Clear search')}
                                        </Link>
                                    </Button>
                                }
                            />
                        ) : counts.all > 0 ? (
                            <EmptyState
                                icon={CircleCheck}
                                title={
                                    view === 'check'
                                        ? t('Nothing to check')
                                        : view === 'published'
                                          ? t('Nothing is published yet')
                                          : view === 'drafts'
                                            ? t('No drafts')
                                            : t('Every page is in :language', {
                                                  language: languageInText(
                                                      view.replace(
                                                          'without-',
                                                          '',
                                                      ),
                                                  ),
                                              })
                                }
                                action={
                                    <Button
                                        variant="outline"
                                        onClick={() => see('all')}
                                    >
                                        {t('See all the pages')}
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={FileText}
                                title={t('No pages yet')}
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={create()}>
                                            {t('Create the first page')}
                                        </Link>
                                    </Button>
                                }
                            >
                                {t(
                                    'A new page is a draft until you publish it.',
                                )}
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={pages} label={t('Pages')} />
                </div>
            </Page>
        </>
    );
}

function Waiting({
    pages: [page, ...others],
    onSee,
}: {
    pages: { id: number; title: string }[];
    /** Show all of them. */
    onSee: () => void;
}) {
    return (
        <ProposalBand
            title={
                others.length === 0
                    ? t('An AI agent proposes a new version of “:title”', {
                          title: page.title,
                      })
                    : t('An AI agent proposes new versions of your pages')
            }
            actions={
                others.length === 0 ? (
                    <Button variant="secondary" asChild>
                        <Link href={proposal(page.id)}>
                            <GitCompare aria-hidden="true" />
                            {t('Review proposed version')}
                        </Link>
                    </Button>
                ) : (
                    <Button variant="secondary" onClick={onSee}>
                        <GitCompare aria-hidden="true" />
                        {t('See the pages to check')}
                    </Button>
                )
            }
        >
            {t(
                others.length === 0
                    ? 'Visitors see the page as now until you accept.'
                    : 'Visitors see the pages as now until you accept.',
            )}
        </ProposalBand>
    );
}

function PageRow({
    page,
    languages,
    onRefused,
}: {
    page: PageItem;
    languages: string[];
    onRefused: (refused: Refused) => void;
}) {
    const [asking, setAsking] = useState<'unpublish' | 'delete' | null>(null);
    // It stays while a dialog closes.
    const [asked, setAsked] = useState<Version>(page);
    const [main, ...others] = languages;
    const versions = [page, ...page.versions];
    const versionIn = (language: string) =>
        versions.find((version) => version.language === language);
    const waiting = versions.filter(({ proposed }) => proposed);
    const isAlone = languages.length === 1;

    const translate = (language: string) =>
        router.visit(PageController.translate(page.id), {
            data: { language },
            preserveState: 'errors',
            preserveScroll: 'errors',
            onError: (errors) =>
                onRefused({
                    title: t('“:title” has no translation yet', {
                        title: page.title,
                    }),
                    errors,
                }),
        });

    const publish = (version: Version) =>
        router.visit(PageController.publish(version.id), {
            data: { revision: version.revision },
            preserveScroll: true,
            preserveState: true,
            onError: ({ revision, ...errors }) => {
                const others = Object.entries(errors);
                // Its path or its language can be the reason too, which the server says for people.
                const ofPage = others.filter(
                    ([place]) => !place.startsWith('blocks'),
                );
                const count = others.length - ofPage.length;

                onRefused({
                    title: t('“:title” is still a draft', {
                        title: version.title,
                    }),
                    errors: revision
                        ? { revision: `${revision} ${t(refreshed)}` }
                        : {
                              ...Object.fromEntries(ofPage),
                              ...(count > 0 && { blocks: unfinished(count) }),
                          },
                });
            },
        });

    const ask = (name: typeof asking, version: Version) => {
        setAsked(version);
        setAsking(name);
    };

    const dialog = (name: typeof asking) => ({
        open: asking === name,
        onOpenChange: (open: boolean) => setAsking(open ? name : null),
        // As it is now: a conflict brings the new revision.
        data: {
            revision:
                versions.find(({ id }) => id === asked.id)?.revision ??
                asked.revision,
        },
        conflictHint: t(refreshed),
    });

    const name = (language: string) => {
        const version = versionIn(language);

        return version ? (
            <Link href={edit(version.id)}>{version.title}</Link>
        ) : (
            <Translate
                page={page}
                language={language}
                onSelect={() => translate(language)}
            />
        );
    };

    const first = versionIn(main);

    return (
        <DataTableRow>
            <NameCell title={name(main)} meta={first?.path} />
            {languages.length > COLUMNS ? (
                <DataCell>
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                variant="ghost"
                                size="sm"
                                className="-ml-3"
                                aria-label={t(
                                    'Languages of :title: :count of :total',
                                    {
                                        title: page.title,
                                        count: versions.length,
                                        total: languages.length,
                                    },
                                )}
                            >
                                {t(':count of :total', {
                                    count: versions.length,
                                    total: languages.length,
                                })}
                                <ChevronDown aria-hidden="true" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="start" className="min-w-56">
                            {languages.map((language) => {
                                const version = versionIn(language);

                                return version ? (
                                    <DropdownMenuItem key={language} asChild>
                                        <Link href={edit(version.id)}>
                                            <Pencil aria-hidden="true" />
                                            {languageName(language)}
                                            <span className="ml-auto text-xs text-muted-foreground">
                                                {t(
                                                    version.published
                                                        ? 'Published'
                                                        : 'Draft',
                                                )}
                                            </span>
                                        </Link>
                                    </DropdownMenuItem>
                                ) : (
                                    <DropdownMenuItem
                                        key={language}
                                        onSelect={() => translate(language)}
                                    >
                                        <Plus aria-hidden="true" />
                                        {t('Translate into :language', {
                                            language: languageInText(language),
                                        })}
                                    </DropdownMenuItem>
                                );
                            })}
                        </DropdownMenuContent>
                    </DropdownMenu>
                </DataCell>
            ) : (
                others.map((language) => {
                    const version = versionIn(language);

                    return (
                        <DataCell key={language}>
                            <div className="flex items-center gap-2">
                                <div className="min-w-0 wrap-anywhere [&>a]:rounded-sm [&>a]:outline-none [&>a]:hover:underline [&>a]:hover:underline-offset-4 [&>a]:focus-visible:ring-[3px] [&>a]:focus-visible:ring-ring/50">
                                    {name(language)}
                                    {version && (
                                        <div className="text-xs/4 text-muted-foreground">
                                            {version.path}
                                        </div>
                                    )}
                                </div>
                                {version && !version.published && (
                                    <StatusBadge state="draft">
                                        {t('Draft')}
                                    </StatusBadge>
                                )}
                            </div>
                        </DataCell>
                    );
                })
            )}
            <DataCell>
                {waiting.length > 0 ? (
                    waiting.map(({ id, title, language }) => (
                        <Link
                            key={id}
                            href={proposal(id)}
                            className="mr-1 inline-flex rounded-full outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        >
                            <StatusBadge state="waits">
                                {t('Proposed version')}
                                {waiting.length > 1 &&
                                    `, ${languageName(language)}`}
                            </StatusBadge>
                            <span className="sr-only">
                                {' '}
                                {t('of :title', { title })}
                            </span>
                        </Link>
                    ))
                ) : (
                    <StatusBadge state={page.published ? 'done' : 'draft'}>
                        {t(page.published ? 'Published' : 'Draft')}
                    </StatusBadge>
                )}
            </DataCell>
            <DataCell quiet>
                <RelativeTime date={page.updatedAt} />
            </DataCell>
            <DataCell className="text-right">
                <RowMenu label={t('Actions for :title', { title: page.title })}>
                    {languages
                        .flatMap((language) => versionIn(language) ?? [])
                        .map((version, position) => (
                            <VersionActions
                                key={version.id}
                                language={isAlone ? null : version.language}
                                isFirst={position === 0}
                            >
                                <Actions
                                    version={version}
                                    onPublish={() => publish(version)}
                                    onAsk={(name) => ask(name, version)}
                                />
                            </VersionActions>
                        ))}
                </RowMenu>
                <ConfirmDialog
                    {...dialog('unpublish')}
                    title={t('Unpublish “:title”?', { title: asked.title })}
                    description={t(
                        'Visitors who open :path get “not found”. The page stays here as a draft, and you can publish it again.',
                        { path: asked.path },
                    )}
                    confirmLabel={t('Unpublish page')}
                    tone="default"
                    form={PageController.unpublish.form(asked.id)}
                />
                <ConfirmDialog
                    {...dialog('delete')}
                    title={t('Delete “:title”?', { title: asked.title })}
                    description={t(
                        'The page at :path goes to the trash: visitors stop seeing it, and another page can take its path. You can restore it from there for 30 days.',
                        { path: asked.path },
                    )}
                    confirmLabel={t('Delete page')}
                    form={PageController.destroy.form(asked.id)}
                />
            </DataCell>
        </DataTableRow>
    );
}

const Translate = ({
    page,
    language,
    onSelect,
}: {
    page: PageItem;
    language: string;
    onSelect: () => void;
}) => (
    <Button
        variant="ghost"
        size="sm"
        className="-ml-3 font-normal text-muted-foreground"
        aria-label={t('Translate :title into :language', {
            title: page.title,
            language: languageInText(language),
        })}
        onClick={onSelect}
    >
        <Plus aria-hidden="true" />
        {t('Translate')}
    </Button>
);

/** The part of the menu for one language, with its name when the site has several. */
function VersionActions({
    language,
    isFirst,
    children,
}: {
    language: string | null;
    isFirst: boolean;
    children: ReactNode;
}) {
    return (
        <>
            {!isFirst && <DropdownMenuSeparator />}
            <DropdownMenuGroup
                aria-label={language ? languageName(language) : undefined}
            >
                {language && (
                    <DropdownMenuLabel className="text-xs text-muted-foreground">
                        {languageName(language)}
                    </DropdownMenuLabel>
                )}
                {children}
            </DropdownMenuGroup>
        </>
    );
}

function Actions({
    version,
    onPublish,
    onAsk,
}: {
    version: Version;
    onPublish: () => void;
    onAsk: (name: 'unpublish' | 'delete') => void;
}) {
    return (
        <>
            <DropdownMenuItem asChild>
                <Link href={edit(version.id)}>
                    <Pencil aria-hidden="true" />
                    {t('Edit')}
                </Link>
            </DropdownMenuItem>
            {version.proposed && (
                <DropdownMenuItem asChild>
                    <Link href={proposal(version.id)}>
                        <GitCompare aria-hidden="true" />
                        {t('Review proposed version')}
                    </Link>
                </DropdownMenuItem>
            )}
            {version.published ? (
                <>
                    <DropdownMenuItem asChild>
                        <a href={version.path} target="_blank" rel="noreferrer">
                            <ExternalLink aria-hidden="true" />
                            {tx('View<rest> (new tab)</rest>', {
                                rest: (words) => (
                                    <span className="sr-only">{words}</span>
                                ),
                            })}
                        </a>
                    </DropdownMenuItem>
                    <DropdownMenuItem onSelect={() => onAsk('unpublish')}>
                        <GlobeLock aria-hidden="true" />
                        {t('Unpublish')}
                    </DropdownMenuItem>
                </>
            ) : (
                <DropdownMenuItem onSelect={onPublish}>
                    <Globe aria-hidden="true" />
                    {t('Publish')}
                </DropdownMenuItem>
            )}
            <DropdownMenuItem
                variant="destructive"
                onSelect={() => onAsk('delete')}
            >
                <Trash2 aria-hidden="true" />
                {t('Delete')}
            </DropdownMenuItem>
        </>
    );
}

Pages.layout = () => ({
    breadcrumbs: [
        {
            title: t('Pages'),
            href: index(),
        },
    ],
});

import { Link } from '@inertiajs/react';
import {
    BellRing,
    Blocks,
    Bot,
    ChevronRight,
    FileText,
    Gauge,
    Images,
    ListChecks,
    MonitorCheck,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useId } from 'react';
import type { ComponentType } from 'react';
import { CopyField } from '@/components/copy-field';
import { DataList, DataRow } from '@/components/data-list';
import { EmptyState } from '@/components/empty-state';
import { moduleIcon } from '@/components/module-icon';
import { RelativeTime } from '@/components/relative-time';
import { RenderingAlert } from '@/components/rendering-alert';
import type { Rendering } from '@/components/rendering-alert';
import { SectionCard, TitleIcon } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { StepStatus } from '@/components/step-status';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { own } from '@/lib/own';
import { index as blocks } from '@/routes/admin/blocks';
import { index as media } from '@/routes/admin/media';
import { create, edit, index as pages } from '@/routes/admin/pages';
import { show as proposal } from '@/routes/admin/pages/proposal';
import { edit as editPart } from '@/routes/admin/site/part';
import { index as updates } from '@/routes/admin/updates';
import { index as users } from '@/routes/users';

type SetupStep = 'homePage' | 'header' | 'registrationClosed' | 'storageLink';

type ModuleStep = { label: string; href: string; done: boolean };

/** What the server sends for the components of the core. */
export type DashboardData = {
    counts: {
        published: number;
        drafts: number;
        /** The versions that agents propose, until a person answers. */
        proposals: number;
        shippedBlocks: number;
        installedBlocks: number;
        media: number;
    };
    /** The numbers that modules add. */
    moduleSummaries: {
        title: string;
        /** Of the module. */
        icon: string | null;
        href: string;
        total: number;
        detail: string;
    }[];
    recentPages: {
        id: number;
        title: string;
        path: string;
        published: boolean;
        updatedAt: string;
    }[];
    /** The first pages of which an agent left another version. */
    proposals: { id: number; title: string }[];
    /** Only for administrators. */
    administration: {
        pendingAccounts: number;
        setup: Record<SetupStep, boolean>;
        moduleSetup: ModuleStep[];
        /** Null when all is well. */
        rendering: Rendering | null;
        update: {
            version: string;
            state: 'available' | 'security' | 'failed';
        } | null;
    } | null;
};

type ComponentProps = DashboardData & {
    /** Takes the component off the dashboard. Only administrators can. */
    onClose: () => void;
};

/** What a module shows in a list of its own. */
export type ModuleListData = {
    title: string;
    icon: string | null;
    /** The screen with all of them. */
    href: string;
    rows: {
        title: string;
        detail: string;
        href: string | null;
        at: string | null;
    }[];
};

/** Without an address the step is a command to run on the server. */
type Step = {
    title: string;
    text?: string;
    href?: string;
    command?: string;
};

const setupSteps: Record<SetupStep, Step> = {
    homePage: {
        title: 'Publish a home page',
        text: 'The page at the path / is the first that visitors see.',
        href: pages.url(),
    },
    header: {
        title: 'Give the site a header',
        text: 'The links to your pages, at the top of each of them.',
        href: editPart.url('header'),
    },
    registrationClosed: {
        title: 'Close registration',
        text: 'Once everyone who needs an account has one.',
        href: users.url(),
    },
    storageLink: {
        title: 'Let visitors see the images',
        text: 'Run this command on the server.',
        command: 'php artisan storage:link --force',
    },
};

const CloseButton = ({
    title,
    onClose,
}: {
    title: string;
    onClose: () => void;
}) => (
    <Button
        variant="ghost"
        size="icon"
        className="size-8 shrink-0 text-foreground pointer-coarse:size-10"
        aria-label={`Close ${title}`}
        title="Close for everybody. Customise brings it back."
        onClick={onClose}
    >
        <X />
    </Button>
);

function NeedsAttention({
    moduleSummaries,
    proposals,
    administration,
}: DashboardData) {
    const pending = administration?.pendingAccounts ?? 0;
    const update = administration?.update;
    const waiting = [
        ...(update
            ? [
                  {
                      title: {
                          available: `Narvi ${update.version} is available`,
                          security: `Narvi ${update.version} fixes a security problem`,
                          failed: `The update to Narvi ${update.version} failed`,
                      }[update.state],
                      href: updates.url(),
                      action: 'Review',
                  },
              ]
            : []),
        ...(pending > 0
            ? [
                  {
                      title:
                          pending === 1
                              ? '1 account is waiting for approval'
                              : `${pending} accounts are waiting for approval`,
                      href: users.url(),
                      action: 'Review',
                  },
              ]
            : []),
        ...proposals.map(({ id, title }) => ({
            title: `“${title}” has a proposed version`,
            href: proposal.url(id),
            action: 'Review',
        })),
        // shortcut: the detail is all that a summary says about its number. Give it a flag when another module needs one.
        ...moduleSummaries
            .filter(({ total, detail }) => total > 0 && detail === 'unread')
            .map(({ title, href, total }) => ({
                title: `${title}: ${total} unread`,
                href,
                action: 'Read',
            })),
    ];

    if (waiting.length === 0) {
        return null;
    }

    return (
        <section aria-labelledby="needs-attention" className="space-y-3">
            <h2
                id="needs-attention"
                className="flex items-start gap-2 text-base/6 font-semibold"
            >
                <TitleIcon icon={BellRing} />
                Needs attention
            </h2>
            <DataList>
                {waiting.map(({ title, href, action }) => (
                    <DataRow
                        // Two of them can lead to the same screen, and two pages can have the same title.
                        key={`${title} ${href}`}
                        title={title}
                        actions={
                            <Button size="sm" variant="outline" asChild>
                                <Link href={href}>
                                    {action}
                                    <span className="sr-only">: {title}</span>
                                </Link>
                            </Button>
                        }
                    />
                ))}
            </DataList>
        </section>
    );
}

const ServerRendering = ({ administration, onClose }: ComponentProps) =>
    administration?.rendering && (
        <RenderingAlert
            {...administration.rendering}
            action={
                <CloseButton
                    title="the warning about pages without JavaScript"
                    onClose={onClose}
                />
            }
        />
    );

const Setup = ({ administration, onClose }: ComponentProps) =>
    administration && <SetupChecklist {...administration} onClose={onClose} />;

const RecentPages = ({ recentPages }: DashboardData) => (
    <SectionCard icon={FileText} title="Recent pages" flush>
        {recentPages.length > 0 ? (
            <DataList>
                {recentPages.map((page) => (
                    <DataRow
                        key={page.id}
                        title={<Link href={edit(page.id)}>{page.title}</Link>}
                        meta={
                            <>
                                <span className="mr-3 wrap-anywhere">
                                    {page.path}
                                </span>{' '}
                                Updated <RelativeTime date={page.updatedAt} />
                            </>
                        }
                        actions={
                            <StatusBadge
                                state={page.published ? 'done' : 'draft'}
                            >
                                {page.published ? 'Published' : 'Draft'}
                            </StatusBadge>
                        }
                    />
                ))}
            </DataList>
        ) : (
            <div className="p-5 md:p-6">
                <EmptyState
                    icon={FileText}
                    title="No pages yet"
                    action={
                        <Button variant="outline" asChild>
                            <Link href={create()}>Create the first page</Link>
                        </Button>
                    }
                />
            </div>
        )}
    </SectionCard>
);

function AtAGlance({ counts, moduleSummaries }: DashboardData) {
    const headingId = useId();
    const totals = [
        {
            title: 'Pages',
            icon: FileText,
            href: pages.url(),
            total: counts.published + counts.drafts,
            detail: `${counts.published} published, ${counts.drafts} ${counts.drafts === 1 ? 'draft' : 'drafts'}`,
        },
        {
            title: 'AI changes to check',
            icon: Bot,
            href: pages.url({ query: { view: 'check' } }),
            total: counts.proposals,
            detail:
                counts.proposals === 1
                    ? 'proposed version'
                    : 'proposed versions',
        },
        {
            title: 'Blocks',
            icon: Blocks,
            href: blocks.url(),
            total: counts.shippedBlocks + counts.installedBlocks,
            detail: `${counts.shippedBlocks} shipped, ${counts.installedBlocks} installed`,
        },
        {
            title: 'Media',
            icon: Images,
            href: media.url(),
            total: counts.media,
            detail: counts.media === 1 ? 'image' : 'images',
        },
        ...moduleSummaries.map((summary) => ({
            ...summary,
            icon: moduleIcon(summary.icon),
        })),
    ];

    return (
        <section aria-labelledby={headingId}>
            <h2 id={headingId} className="sr-only">
                At a glance
            </h2>
            {/* As many in a row as there is room for: a row of its own, or one column of three. */}
            <ul className="grid grid-cols-[repeat(auto-fit,minmax(10rem,1fr))] gap-3 sm:grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] md:gap-4">
                {totals.map(({ title, icon: Icon, href, total, detail }) => (
                    // Not the address alone: a module can count two things of the same screen.
                    <li key={`${title} ${href}`}>
                        <Link
                            href={href}
                            className="group flex h-full flex-col gap-1 rounded-lg border bg-card p-4 text-card-foreground shadow-card transition-[border-color,box-shadow] duration-150 outline-none hover:border-foreground/25 hover:shadow-raised focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        >
                            <span className="flex items-start gap-2 text-sm/5 font-medium">
                                <Icon
                                    aria-hidden="true"
                                    className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                />
                                <span className="min-w-0 flex-1 wrap-anywhere">
                                    {title}
                                </span>
                                <ChevronRight
                                    aria-hidden="true"
                                    className="mt-0.5 size-4 shrink-0 text-muted-foreground transition-colors group-hover:text-foreground"
                                />
                            </span>{' '}
                            <span className="flex items-baseline gap-2">
                                <span className="text-2xl/8 font-semibold tabular-nums">
                                    {total}
                                </span>{' '}
                                <span className="min-w-0 text-sm/5 text-muted-foreground">
                                    {detail}
                                </span>
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
        </section>
    );
}

/** Shows nothing once every step is done. */
function SetupChecklist({
    setup,
    moduleSetup,
    onClose,
}: {
    setup: Record<SetupStep, boolean>;
    moduleSetup: ModuleStep[];
    onClose: () => void;
}) {
    const steps: (Step & { key: string; done: boolean })[] = [
        ...(Object.keys(setupSteps) as SetupStep[]).map((step) => ({
            key: step,
            ...setupSteps[step],
            done: setup[step],
        })),
        ...moduleSetup.map(({ label, href, done }) => ({
            key: label,
            title: label,
            href,
            done,
        })),
    ];
    const open = steps.filter(({ done }) => !done);
    const done = steps.filter(({ done }) => done);

    if (open.length === 0) {
        return null;
    }

    return (
        <div className="relative">
            <SectionCard
                icon={ListChecks}
                title="Set up your site"
                action={
                    <>
                        <div className="w-full space-y-2 sm:mr-10 sm:w-40">
                            <p className="text-sm/6 text-muted-foreground tabular-nums sm:text-right">
                                {done.length} of {steps.length} done
                            </p>
                            <div
                                role="progressbar"
                                aria-label="Steps done"
                                aria-valuemin={0}
                                aria-valuemax={steps.length}
                                aria-valuenow={done.length}
                                className="h-1 overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    className="h-full rounded-full bg-primary"
                                    style={{
                                        width: `${(done.length / steps.length) * 100}%`,
                                    }}
                                />
                            </div>
                        </div>
                        {/* In the corner also where the steps done are under the title. */}
                        <div className="absolute top-4 right-4">
                            <CloseButton
                                title="Set up your site"
                                onClose={onClose}
                            />
                        </div>
                    </>
                }
                flush
            >
                <DataList>
                    {open.map(({ key, title, text, href, command }) =>
                        command ? (
                            <li key={key} className="flex gap-3 px-4 py-4">
                                <StepStatus step={key} done={false} />
                                <div className="min-w-0 flex-1 space-y-3">
                                    <div>
                                        <p className="text-sm/5 font-medium">
                                            {title}
                                        </p>
                                        <p className="text-sm/6 text-muted-foreground">
                                            {text}
                                        </p>
                                    </div>
                                    <div className="max-w-xl">
                                        <CopyField
                                            label="Command"
                                            value={command}
                                        />
                                    </div>
                                </div>
                            </li>
                        ) : (
                            <DataRow
                                key={key}
                                leading={<StepStatus step={key} done={false} />}
                                title={<Link href={href}>{title}</Link>}
                                meta={text}
                                actions={
                                    <ChevronRight
                                        aria-hidden="true"
                                        className="pointer-events-none size-4 text-muted-foreground"
                                    />
                                }
                            />
                        ),
                    )}
                </DataList>
                {done.length > 0 && (
                    <ul className="space-y-2 border-t! py-4 text-sm/5 text-muted-foreground">
                        {done.map(({ key, title }) => (
                            <li key={key} className="flex items-center gap-3">
                                <StepStatus step={key} done />
                                {title}
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </div>
    );
}

function ModuleList({ title, icon, href, rows }: ModuleListData) {
    return (
        <SectionCard
            icon={moduleIcon(icon)}
            title={title}
            action={
                <TextLink href={href} className="text-sm/6">
                    See all
                    <span className="sr-only">: {title}</span>
                </TextLink>
            }
            flush
        >
            {rows.length > 0 ? (
                <DataList>
                    {rows.map((row, index) => (
                        <DataRow
                            // Two rows can say the same, and the list is never changed here.
                            // eslint-disable-next-line react/no-array-index-key
                            key={index}
                            title={
                                row.href ? (
                                    <Link href={row.href}>{row.title}</Link>
                                ) : (
                                    row.title
                                )
                            }
                            meta={
                                <>
                                    {row.detail}
                                    {row.at && (
                                        <>
                                            , <RelativeTime date={row.at} />
                                        </>
                                    )}
                                </>
                            }
                        />
                    ))}
                </DataList>
            ) : (
                <p className="p-5 text-sm/6 text-muted-foreground md:p-6">
                    Nothing yet.
                </p>
            )}
        </SectionCard>
    );
}

/** The components of the core, by the names that App\Dashboard gives them. */
const core: Record<
    string,
    { icon: LucideIcon; Component: ComponentType<ComponentProps> }
> = {
    'core/needs-attention': { icon: BellRing, Component: NeedsAttention },
    'core/server-rendering': {
        icon: MonitorCheck,
        Component: ServerRendering,
    },
    'core/setup': { icon: ListChecks, Component: Setup },
    'core/recent-pages': { icon: FileText, Component: RecentPages },
    'core/at-a-glance': { icon: Gauge, Component: AtAGlance },
};

/** @param module the name of the icon of the module, for a component that is not of the core */
export const componentIcon = (name: string, module: string | null) =>
    own(core, name)?.icon ?? moduleIcon(module);

/** One component of the closed list, or nothing: also for one that this person may not see, or whose module is off. */
export function DashboardComponent({
    name,
    data,
    lists,
    onClose,
}: {
    name: string;
    data: DashboardData;
    lists: Record<string, ModuleListData>;
    onClose: () => void;
}) {
    const Component = own(core, name)?.Component;
    const list = own(lists, name);

    if (Component) {
        return <Component {...data} onClose={onClose} />;
    }

    return list ? <ModuleList {...list} /> : null;
}

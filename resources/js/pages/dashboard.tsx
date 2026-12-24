import { Head, Link } from '@inertiajs/react';
import { ChevronRight, ExternalLink, FileText } from 'lucide-react';
import { CopyField } from '@/components/copy-field';
import { DataList, DataRow } from '@/components/data-list';
import { EmptyState } from '@/components/empty-state';
import { Page, PageHeader } from '@/components/page';
import { RelativeTime } from '@/components/relative-time';
import { RenderingAlert } from '@/components/rendering-alert';
import type { Rendering } from '@/components/rendering-alert';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { StepStatus } from '@/components/step-status';
import { Button } from '@/components/ui/button';
import { dashboard, home } from '@/routes';
import { index as blocks } from '@/routes/admin/blocks';
import { index as media } from '@/routes/admin/media';
import { create, edit, index as pages } from '@/routes/admin/pages';
import { show as proposal } from '@/routes/admin/pages/proposal';
import { edit as site } from '@/routes/admin/site';
import { index as updates } from '@/routes/admin/updates';
import { index as users } from '@/routes/users';

type SetupStep = 'homePage' | 'header' | 'registrationClosed' | 'storageLink';

type ModuleStep = { label: string; href: string; done: boolean };

type Props = {
    counts: {
        published: number;
        drafts: number;
        shippedBlocks: number;
        installedBlocks: number;
        media: number;
    };
    /** The numbers that modules add. */
    moduleSummaries: {
        title: string;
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
        href: site.url(),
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

export default function Dashboard({
    counts,
    moduleSummaries,
    recentPages,
    proposals,
    administration,
}: Props) {
    const totals = [
        {
            title: 'Pages',
            href: pages.url(),
            total: counts.published + counts.drafts,
            detail: `${counts.published} published, ${counts.drafts} ${counts.drafts === 1 ? 'draft' : 'drafts'}`,
        },
        {
            title: 'Blocks',
            href: blocks.url(),
            total: counts.shippedBlocks + counts.installedBlocks,
            detail: `${counts.shippedBlocks} shipped, ${counts.installedBlocks} installed`,
        },
        {
            title: 'Media',
            href: media.url(),
            total: counts.media,
            detail: counts.media === 1 ? 'image' : 'images',
        },
        ...moduleSummaries,
    ];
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

    return (
        <>
            <Head title="Dashboard" />

            <Page>
                <PageHeader
                    title="Dashboard"
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                {/* Not <Link>: only a full load changes <html lang> to the language of the site. */}
                                <a href={home.url()}>
                                    <ExternalLink aria-hidden="true" />
                                    View site
                                </a>
                            </Button>
                            <Button asChild>
                                <Link href={create()}>New page</Link>
                            </Button>
                        </>
                    }
                />

                {waiting.length > 0 && (
                    <section
                        aria-labelledby="needs-attention"
                        className="space-y-3"
                    >
                        <h2
                            id="needs-attention"
                            className="text-base/6 font-semibold"
                        >
                            Needs attention
                        </h2>
                        <DataList>
                            {waiting.map(({ title, href, action }) => (
                                <DataRow
                                    key={href}
                                    title={title}
                                    actions={
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            asChild
                                        >
                                            <Link href={href}>
                                                {action}
                                                <span className="sr-only">
                                                    : {title}
                                                </span>
                                            </Link>
                                        </Button>
                                    }
                                />
                            ))}
                        </DataList>
                    </section>
                )}

                {administration?.rendering && (
                    <RenderingAlert {...administration.rendering} />
                )}

                {administration !== null && (
                    <SetupChecklist {...administration} />
                )}

                <div className="grid items-start gap-6 xl:grid-cols-[2fr_1fr]">
                    <SectionCard title="Recent pages" flush>
                        {recentPages.length > 0 ? (
                            <DataList>
                                {recentPages.map((page) => (
                                    <DataRow
                                        key={page.id}
                                        title={
                                            <Link href={edit(page.id)}>
                                                {page.title}
                                            </Link>
                                        }
                                        meta={
                                            <>
                                                <span className="mr-3 wrap-anywhere">
                                                    {page.path}
                                                </span>{' '}
                                                Updated{' '}
                                                <RelativeTime
                                                    date={page.updatedAt}
                                                />
                                            </>
                                        }
                                        actions={
                                            <StatusBadge
                                                tone={
                                                    page.published
                                                        ? 'positive'
                                                        : 'neutral'
                                                }
                                            >
                                                {page.published
                                                    ? 'Published'
                                                    : 'Draft'}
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
                                            <Link href={create()}>
                                                Create the first page
                                            </Link>
                                        </Button>
                                    }
                                />
                            </div>
                        )}
                    </SectionCard>

                    <SectionCard title="At a glance" flush>
                        <DataList>
                            {totals.map(({ title, href, total, detail }) => (
                                <DataRow
                                    key={href}
                                    title={<Link href={href}>{title}</Link>}
                                    meta={detail}
                                    actions={
                                        <span className="pointer-events-none text-2xl/8 font-semibold tabular-nums">
                                            {total}
                                        </span>
                                    }
                                />
                            ))}
                        </DataList>
                    </SectionCard>
                </div>
            </Page>
        </>
    );
}

/** Shows nothing once every step is done. */
function SetupChecklist({
    setup,
    moduleSetup,
}: {
    setup: Record<SetupStep, boolean>;
    moduleSetup: ModuleStep[];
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
        <SectionCard
            title="Set up your site"
            action={
                <div className="w-full space-y-2 sm:w-40">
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
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};

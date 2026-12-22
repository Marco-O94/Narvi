import { Head, Link } from '@inertiajs/react';
import { Circle, CircleCheck } from 'lucide-react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index as blocks } from '@/routes/admin/blocks';
import { index as media } from '@/routes/admin/media';
import { create, edit, index as pages } from '@/routes/admin/pages';
import { edit as site } from '@/routes/admin/site';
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
    /** Only for administrators. */
    administration: {
        pendingAccounts: number;
        setup: Record<SetupStep, boolean>;
        moduleSetup: ModuleStep[];
    } | null;
};

const linkStyles = 'font-medium underline underline-offset-4';

const setupSteps: Record<SetupStep, ReactNode> = {
    homePage: (
        <>
            Publish a home page: a{' '}
            <Link href={pages()} className={linkStyles}>
                page
            </Link>{' '}
            at the path /
        </>
    ),
    header: (
        <>
            Give the site a{' '}
            <Link href={site()} className={linkStyles}>
                header
            </Link>{' '}
            with its links
        </>
    ),
    registrationClosed: (
        <>
            Close{' '}
            <Link href={users()} className={linkStyles}>
                registration
            </Link>{' '}
            once everyone who needs an account has one
        </>
    ),
    storageLink: (
        <>
            Run <code>php artisan storage:link --force</code> on the server, so
            that images are shown
        </>
    ),
};

export default function Dashboard({
    counts,
    moduleSummaries,
    recentPages,
    administration,
}: Props) {
    const stats = [
        {
            title: 'Pages',
            href: pages(),
            total: counts.published + counts.drafts,
            detail: `${counts.published} published, ${counts.drafts} ${counts.drafts === 1 ? 'draft' : 'drafts'}`,
        },
        {
            title: 'Blocks',
            href: blocks(),
            total: counts.shippedBlocks + counts.installedBlocks,
            detail: `${counts.shippedBlocks} shipped, ${counts.installedBlocks} installed`,
        },
        {
            title: 'Media',
            href: media(),
            total: counts.media,
            detail: counts.media === 1 ? 'image' : 'images',
        },
        ...moduleSummaries,
    ];

    return (
        <>
            <Head title="Dashboard" />

            <div className="space-y-8 p-4">
                <h1 className="text-xl font-semibold tracking-tight">
                    Dashboard
                </h1>

                {administration !== null &&
                    administration.pendingAccounts > 0 && (
                        <p className="rounded-lg border p-4 text-sm">
                            {administration.pendingAccounts === 1
                                ? '1 account is waiting for approval. '
                                : `${administration.pendingAccounts} accounts are waiting for approval. `}
                            <Link href={users()} className={linkStyles}>
                                Review accounts
                            </Link>
                        </p>
                    )}

                {administration !== null &&
                    (Object.values(administration.setup).includes(false) ||
                        administration.moduleSetup.some(
                            ({ done }) => !done,
                        )) && <SetupChecklist {...administration} />}

                <ul className="grid gap-4 sm:grid-cols-3">
                    {stats.map((stat) => (
                        <li key={stat.title} className="rounded-lg border p-4">
                            <Link
                                href={stat.href}
                                className="text-sm font-medium underline-offset-4 hover:underline"
                            >
                                {stat.title}
                            </Link>
                            <p className="text-2xl font-semibold tabular-nums">
                                {stat.total}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {stat.detail}
                            </p>
                        </li>
                    ))}
                </ul>

                <section aria-labelledby="recent-pages" className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="recent-pages" className="font-medium">
                            Recently updated pages
                        </h2>
                        <Button size="sm" variant="outline" asChild>
                            <Link href={create()}>New page</Link>
                        </Button>
                    </div>

                    {recentPages.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No pages yet.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {recentPages.map((page) => (
                                <li key={page.id} className="p-4">
                                    <p className="flex items-center gap-2 font-medium">
                                        <Link
                                            href={edit(page.id)}
                                            className="truncate underline-offset-4 hover:underline"
                                        >
                                            {page.title}
                                        </Link>
                                        <Badge
                                            variant={
                                                page.published
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {page.published
                                                ? 'Published'
                                                : 'Draft'}
                                        </Badge>
                                    </p>
                                    <p className="truncate text-sm text-muted-foreground">
                                        {page.path}, updated{' '}
                                        <time dateTime={page.updatedAt}>
                                            {new Date(
                                                page.updatedAt,
                                            ).toLocaleString()}
                                        </time>
                                    </p>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

function SetupChecklist({
    setup,
    moduleSetup,
}: {
    setup: Record<SetupStep, boolean>;
    moduleSetup: ModuleStep[];
}) {
    const steps = [
        ...(Object.keys(setupSteps) as SetupStep[]).map((step) => ({
            key: step,
            text: setupSteps[step],
            done: setup[step],
        })),
        ...moduleSetup.map(({ label, href, done }) => ({
            key: label,
            text: (
                <Link href={href} className={linkStyles}>
                    {label}
                </Link>
            ),
            done,
        })),
    ];

    return (
        <section aria-labelledby="setup" className="space-y-3">
            <h2 id="setup" className="font-medium">
                Set up your site
            </h2>
            <ul className="space-y-2 rounded-lg border p-4 text-sm">
                {steps.map(({ key, text, done }) => (
                    <li key={key} className="flex gap-2">
                        {done ? (
                            <CircleCheck
                                role="img"
                                aria-label="Done"
                                className="mt-0.5 size-4 shrink-0"
                            />
                        ) : (
                            <Circle
                                role="img"
                                aria-label="To do"
                                className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                            />
                        )}
                        <span className={done ? 'text-muted-foreground' : ''}>
                            {text}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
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

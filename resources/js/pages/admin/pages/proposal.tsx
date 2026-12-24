import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import ProposalController from '@/actions/App/Http/Controllers/Admin/ProposalController';
import { humanise } from '@/components/blocks/schema';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Page, PageHeader } from '@/components/page';
import { Refusal } from '@/components/refusal';
import { RelativeTime } from '@/components/relative-time';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { edit, index } from '@/routes/admin/pages';
import { preview } from '@/routes/admin/pages/proposal';

type Difference = { name: string; from: string | null; to: string | null };

export type ProposalProps = {
    page: { id: number; title: string; path: string; published: boolean };
    proposal: {
        id: number;
        /** The page has changed since, so it cannot be accepted. */
        outdated: boolean;
        keepRedirect: boolean;
        user: string | null;
        token: string | null;
        createdAt: string;
    };
    changes: {
        fields: Difference[];
        blocks: {
            id: string;
            type: string;
            change: 'added' | 'removed' | 'changed';
            props: Difference[];
        }[];
        moved: boolean;
    };
};

const tones = {
    added: 'positive',
    removed: 'danger',
    changed: 'neutral',
} as const;

export default function Proposal({ page, proposal, changes }: ProposalProps) {
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [isBusy, setBusy] = useState(false);
    const { fields, blocks, moved } = changes;
    const moves = fields.some(({ name }) => name === 'path');

    const accept = () =>
        router.visit(ProposalController.accept([page.id, proposal.id]), {
            preserveState: 'errors',
            onStart: () => setBusy(true),
            onError: setErrors,
            onFinish: () => setBusy(false),
        });

    return (
        <>
            <Head title={`Proposed version of ${page.title}`} />

            <Page wide>
                <PageHeader
                    title={`Proposed version of “${page.title}”`}
                    description={
                        <>
                            Left <RelativeTime date={proposal.createdAt} />
                            {proposal.user && ` by ${proposal.user}`}
                            {proposal.token &&
                                ` with the token “${proposal.token}”`}
                            . Visitors see it only if you accept it.
                        </>
                    }
                    actions={
                        <>
                            <ConfirmDialog
                                trigger={
                                    <Button variant="outline">Refuse</Button>
                                }
                                title="Refuse the proposed version?"
                                description="It is deleted, and the public page stays as it is."
                                confirmLabel="Refuse"
                                form={ProposalController.destroy.form([
                                    page.id,
                                    proposal.id,
                                ])}
                            />
                            {!proposal.outdated && (
                                <Button disabled={isBusy} onClick={accept}>
                                    Accept and publish
                                </Button>
                            )}
                        </>
                    }
                />

                <Refusal title="Nothing was published" errors={errors} />

                {proposal.outdated && (
                    <p className="max-w-prose text-sm/6 text-warning">
                        The page has changed since this version was made, and to
                        accept it would undo that change. Ask the agent to read
                        the page again and to propose a new version, or{' '}
                        <Link href={edit(page.id)} className="underline">
                            change the page yourself
                        </Link>
                        .
                    </p>
                )}

                <SectionCard
                    title="What changes"
                    description="Also what the pages below do not show, such as where a link leads."
                >
                    {fields.length === 0 && blocks.length === 0 && !moved ? (
                        <p className="text-sm/6">
                            Nothing: the two versions are the same.
                        </p>
                    ) : (
                        <ul className="space-y-6">
                            {fields.length > 0 && (
                                <li className="space-y-3">
                                    <h3 className="text-sm/6 font-semibold">
                                        The page
                                    </h3>
                                    <Differences items={fields} />
                                    {moves && page.published && (
                                        <p className="text-sm/6 text-muted-foreground">
                                            {proposal.keepRedirect
                                                ? `Who opens ${page.path} is sent to the new path.`
                                                : `${page.path} answers “not found” from then on: the agent did not ask for a redirect.`}
                                        </p>
                                    )}
                                </li>
                            )}
                            {moved && (
                                <li className="text-sm/6">
                                    Some blocks are in another order or in
                                    another place.
                                </li>
                            )}
                            {blocks.map(({ id, type, change, props }) => (
                                <li key={id} className="space-y-3">
                                    <h3 className="flex flex-wrap items-center gap-2 text-sm/6 font-semibold wrap-anywhere">
                                        {type}
                                        <span className="font-normal text-muted-foreground">
                                            {id}
                                        </span>
                                        <StatusBadge tone={tones[change]}>
                                            {humanise(change)}
                                        </StatusBadge>
                                    </h3>
                                    <Differences items={props} />
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>

                <div className="grid gap-6 xl:grid-cols-2">
                    {page.published && (
                        <Version title="Public now" address={page.path} />
                    )}
                    {/* Another one may have taken its place at the same address: the frame has to load again. */}
                    <Version
                        key={proposal.id}
                        title="Proposed"
                        address={preview.url(page.id)}
                    />
                </div>
            </Page>
        </>
    );
}

const Differences = ({ items }: { items: Difference[] }) => (
    <dl className="space-y-3 text-sm/6">
        {items.map(({ name, from, to }) => (
            <div key={name}>
                <dt className="text-muted-foreground">{humanise(name)}</dt>
                {from !== null && (
                    <dd className="rounded-sm bg-danger-soft px-2 wrap-anywhere whitespace-pre-wrap">
                        <span className="sr-only">Before: </span>
                        <del className="no-underline">{from}</del>
                    </dd>
                )}
                {to !== null && (
                    <dd className="mt-1 rounded-sm bg-success-soft px-2 wrap-anywhere whitespace-pre-wrap">
                        <span className="sr-only">After: </span>
                        <ins className="no-underline">{to}</ins>
                    </dd>
                )}
            </div>
        ))}
    </dl>
);

/** The page as visitors see it. */
const Version = ({ title, address }: { title: string; address: string }) => (
    <SectionCard
        title={title}
        flush
        action={
            <Button variant="outline" size="sm" asChild>
                <a href={address} target="_blank" rel="noreferrer">
                    Open
                    <span className="sr-only"> “{title}” (new tab)</span>
                </a>
            </Button>
        }
    >
        <iframe
            src={address}
            title={title}
            className="h-[70vh] w-full bg-background"
        />
    </SectionCard>
);

Proposal.layout = {
    breadcrumbs: [{ title: 'Pages', href: index() }],
};

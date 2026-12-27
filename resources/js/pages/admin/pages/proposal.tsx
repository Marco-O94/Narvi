import { Head, Link, router } from '@inertiajs/react';
import { Eye, GitCompare, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import ProposalController from '@/actions/App/Http/Controllers/Admin/ProposalController';
import { humanise, wordOf } from '@/components/blocks/schema';
import { typeOf } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { whereabouts } from '@/components/builder/document';
import { inPanelWords } from '@/components/builder/in-words';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Page, PageHeader } from '@/components/page';
import { Refusal } from '@/components/refusal';
import { RelativeTime } from '@/components/relative-time';
import { SectionCard } from '@/components/section-card';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { index as blocksPage } from '@/routes/admin/blocks';
import { edit, index } from '@/routes/admin/pages';
import { preview } from '@/routes/admin/pages/proposal';
import { t, tx } from '@/lib/t';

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
    /** The blocks of the new version that visitors do not see, because no administrator approved them, and why. */
    held: { type: string; message: string }[];
    catalogue: BlockType[];
    /** Of the two versions, to say where each block is. */
    blocks: { now: BlockInstance[]; proposed: BlockInstance[] };
};

export default function Proposal({
    page,
    proposal,
    changes,
    held,
    catalogue: installed,
    blocks: versions,
}: ProposalProps) {
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [isBusy, setBusy] = useState(false);
    const catalogue = inPanelWords(installed);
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
            <Head
                title={t('Proposed version of :title', { title: page.title })}
            />

            <Page>
                <PageHeader
                    sticky
                    title={t('Proposed version of “:title”', {
                        title: page.title,
                    })}
                    actions={
                        <>
                            <ConfirmDialog
                                trigger={
                                    <Button variant="outline">
                                        {t('Refuse')}
                                    </Button>
                                }
                                title={t('Refuse the proposed version?')}
                                description={t(
                                    'It is deleted, and the public page stays as it is.',
                                )}
                                confirmLabel={t('Refuse')}
                                form={ProposalController.destroy.form([
                                    page.id,
                                    proposal.id,
                                ])}
                            />
                            {!proposal.outdated && (
                                <Button disabled={isBusy} onClick={accept}>
                                    {t('Accept and publish')}
                                </Button>
                            )}
                        </>
                    }
                />

                <Refusal title={t('Nothing was published')} errors={errors} />

                {proposal.outdated && (
                    <Alert variant="warning">
                        <TriangleAlert aria-hidden="true" />
                        <AlertTitle>
                            {t('This version is out of date')}
                        </AlertTitle>
                        <AlertDescription>
                            <p>
                                {tx(
                                    'The page has changed since, and accepting it would undo that change. Ask the agent for a new version, or <a>change the page yourself</a>.',
                                    {
                                        a: (words) => (
                                            <Link
                                                href={edit(page.id)}
                                                className="underline underline-offset-4"
                                            >
                                                {words}
                                            </Link>
                                        ),
                                    },
                                )}
                            </p>
                        </AlertDescription>
                    </Alert>
                )}

                {held.length > 0 && (
                    <Alert variant="warning">
                        <TriangleAlert aria-hidden="true" />
                        <AlertTitle>
                            {t('Visitors will not see all of it')}
                        </AlertTitle>
                        <AlertDescription>
                            {held.map(({ type, message }) => (
                                <p key={type}>
                                    {message}{' '}
                                    <Link
                                        href={`${blocksPage.url()}/${type}`}
                                        className="underline underline-offset-4"
                                    >
                                        {t('Open the block')}
                                        <span className="sr-only">
                                            : {type}
                                        </span>
                                    </Link>
                                </p>
                            ))}
                        </AlertDescription>
                    </Alert>
                )}

                <SectionCard
                    icon={GitCompare}
                    title={t('What changes')}
                    description={tx(
                        proposal.user
                            ? proposal.token
                                ? 'Left :when by :user with the token “:token”'
                                : 'Left :when by :user'
                            : proposal.token
                              ? 'Left :when by a deleted account with the token “:token”'
                              : 'Left :when by the local agent',
                        {
                            when: <RelativeTime date={proposal.createdAt} />,
                            user: proposal.user,
                            token: proposal.token,
                        },
                    )}
                >
                    {fields.length === 0 && blocks.length === 0 && !moved ? (
                        <p className="text-sm/6">
                            {t('Nothing: the two versions are the same.')}
                        </p>
                    ) : (
                        <ul className="space-y-6">
                            {fields.length > 0 && (
                                <li className="space-y-3">
                                    <h3 className="text-sm/6 font-semibold">
                                        {t('The page')}
                                    </h3>
                                    <Differences items={fields} />
                                    {moves && page.published && (
                                        <p className="text-sm/6 text-muted-foreground">
                                            {proposal.keepRedirect
                                                ? t(
                                                      'Who opens :path is sent to the new path.',
                                                      { path: page.path },
                                                  )
                                                : t(
                                                      ':path answers “not found” from then on: the agent did not ask for a redirect.',
                                                      { path: page.path },
                                                  )}
                                        </p>
                                    )}
                                </li>
                            )}
                            {moved && (
                                <li className="text-sm/6">
                                    {t(
                                        'Some blocks are in another order or in another place.',
                                    )}
                                </li>
                            )}
                            {blocks.map(({ id, type, change, props }) => {
                                const block = typeOf(catalogue, type);
                                const where = whereabouts(
                                    change === 'removed'
                                        ? versions.now
                                        : versions.proposed,
                                    id,
                                    catalogue,
                                );

                                return (
                                    <li key={id} className="space-y-3">
                                        <h3 className="text-sm/6 font-semibold wrap-anywhere">
                                            {where?.name ?? type}
                                            <span className="font-normal text-muted-foreground">
                                                {where?.place &&
                                                    ` ${t('in :place', { place: where.place })}`}
                                                {change !== 'changed' &&
                                                    `, ${t(change === 'added' ? 'added' : 'removed')}`}
                                            </span>
                                        </h3>
                                        <Differences
                                            items={props.map((item) =>
                                                inWords(item, block),
                                            )}
                                        />
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </SectionCard>

                <div className="grid gap-6 xl:grid-cols-2">
                    {page.published && (
                        <Version title={t('Public now')} address={page.path} />
                    )}
                    {/* Another one may have taken its place at the same address: the frame has to load again. */}
                    <Version
                        key={proposal.id}
                        title={t('Proposed')}
                        address={preview.url(page.id)}
                    />
                </div>
            </Page>
        </>
    );
}

/** The values of a choice as the builder shows them. */
function inWords(item: Difference, type: BlockType | undefined): Difference {
    const options = type?.props.properties?.[item.name]?.enum;
    const word = (value: string | null) =>
        value === null || !options ? value : wordOf(value, options, item.name);

    return { ...item, from: word(item.from), to: word(item.to) };
}

const Differences = ({ items }: { items: Difference[] }) => (
    <dl className="space-y-3 text-sm/6">
        {items.map(({ name, from, to }) => (
            <div key={name}>
                <dt className="text-muted-foreground">{humanise(name)}</dt>
                {from !== null && (
                    <dd className="rounded-sm bg-danger-soft px-2 wrap-anywhere whitespace-pre-wrap">
                        <span className="sr-only">{t('Before:')} </span>
                        <del className="no-underline">{from}</del>
                    </dd>
                )}
                {to !== null && (
                    <dd className="mt-1 rounded-sm bg-success-soft px-2 wrap-anywhere whitespace-pre-wrap">
                        <span className="sr-only">{t('After:')} </span>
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
        icon={Eye}
        title={title}
        flush
        action={
            <Button variant="outline" size="sm" asChild>
                <a href={address} target="_blank" rel="noreferrer">
                    {tx('Open<rest> “:title” (new tab)</rest>', {
                        title,
                        rest: (words) => (
                            <span className="sr-only">{words}</span>
                        ),
                    })}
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

Proposal.layout = () => ({
    breadcrumbs: [{ title: t('Pages'), href: index() }],
});

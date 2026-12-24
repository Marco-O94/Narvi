import { Head, Link } from '@inertiajs/react';
import { CircleCheck } from 'lucide-react';
import { DataList, DataRow } from '@/components/data-list';
import { EmptyState } from '@/components/empty-state';
import { Page, PageHeader } from '@/components/page';
import { Pagination } from '@/components/pagination';
import { StatusBadge } from '@/components/status-badge';
import type { Paginated } from '@/types';

export type Finding = {
    /** "page /about", "header", "footer" or "site". */
    file: string;
    /** Where in the blocks, as a JSON Pointer. */
    path: string;
    rule: string;
    message: string;
    question: boolean;
    /** Null for what this user cannot change. */
    editUrl: string | null;
};

const places: Record<string, string> = {
    header: 'Header',
    footer: 'Footer',
    site: 'The whole site',
};

export default function Audit({ findings }: { findings: Paginated<Finding> }) {
    return (
        <>
            <Head title="SEO check" />

            <Page>
                <PageHeader
                    title="SEO check"
                    description="What makes the published pages hard to find or to trust. A question may be right as it is: only you know. There is no score, because the text is for people."
                />

                <div className="space-y-4">
                    {findings.data.length > 0 ? (
                        <DataList>
                            {findings.data.map((finding, index) => {
                                const place =
                                    places[finding.file] ??
                                    finding.file.replace(/^page /, '');

                                return (
                                    <DataRow
                                        key={`${finding.file} ${finding.path} ${finding.rule} ${index}`}
                                        title={
                                            finding.editUrl ? (
                                                <Link href={finding.editUrl}>
                                                    {place}
                                                </Link>
                                            ) : (
                                                place
                                            )
                                        }
                                        meta={
                                            <span className="inline-block wrap-anywhere whitespace-normal">
                                                {finding.message}
                                            </span>
                                        }
                                        actions={
                                            <span className="pointer-events-none">
                                                <StatusBadge
                                                    tone={
                                                        finding.question
                                                            ? 'neutral'
                                                            : 'warning'
                                                    }
                                                >
                                                    {finding.question
                                                        ? 'Question'
                                                        : 'To improve'}
                                                </StatusBadge>
                                            </span>
                                        }
                                    />
                                );
                            })}
                        </DataList>
                    ) : (
                        <EmptyState
                            icon={CircleCheck}
                            title="Nothing to report"
                        >
                            The check reads the published pages each time you
                            open this screen.
                        </EmptyState>
                    )}

                    <Pagination list={findings} label="Findings" />
                </div>
            </Page>
        </>
    );
}

Audit.layout = {
    breadcrumbs: [{ title: 'SEO check', href: '/admin/seo/audit' }],
};

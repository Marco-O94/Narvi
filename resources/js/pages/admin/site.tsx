import { Form, Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import SiteController from '@/actions/App/Http/Controllers/Admin/SiteController';
import { BlockEditor } from '@/components/blocks/block-editor';
import { Preview, usePreview } from '@/components/blocks/preview';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { CheckboxField } from '@/components/checkbox-field';
import { History } from '@/components/history';
import type { HistoryEntry } from '@/components/history';
import InputError from '@/components/input-error';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { ListSearch, Pagination } from '@/components/pagination';
import { SaveErrors } from '@/components/save-errors';
import { ShareImageField } from '@/components/share-image-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { edit as editPage } from '@/routes/admin/pages';
import { edit } from '@/routes/admin/site';
import type { Paginated } from '@/types';

type Redirect = {
    id: number;
    path: string;
    page: { id: number; path: string; title: string };
    published: boolean;
};

type Props = {
    site: {
        name: string;
        description: string | null;
        language: string;
        share_image: string | null;
        discourage_search: boolean;
        header: BlockInstance[];
        footer: BlockInstance[];
        revision: number;
    };
    redirects: Paginated<Redirect>;
    history: HistoryEntry[];
    catalogue: BlockType[];
};

export default function Site({ site, redirects, history, catalogue }: Props) {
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

    const save = () => {
        if (form.processing) {
            return;
        }

        form.transform((data) => ({
            ...data,
            header: header.blocks,
            footer: footer.blocks,
            revision,
        }));
        form.submit(SiteController.update(), {
            preserveScroll: true,
            // Another tab may have taken the answer: without a revision every later save would be refused.
            onSuccess: ({ flash }) =>
                setRevision((current) => (flash.revision as number) ?? current),
            onError: (errors) => {
                header.report(errors);
                footer.report(errors);
            },
        });
    };

    return (
        <>
            <Head title="Site" />

            <form
                noValidate
                onSubmit={(event) => {
                    event.preventDefault();
                    save();
                }}
                className="space-y-8 p-4"
            >
                <div className="max-w-[26rem] space-y-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h1 className="text-xl font-semibold tracking-tight">
                            Site
                        </h1>
                        {/* Disabled, it would lose the focus. */}
                        <Button
                            aria-disabled={form.processing}
                            className="aria-disabled:opacity-50"
                        >
                            Save
                        </Button>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        What every page shares. Saving changes the public site
                        at once.
                    </p>

                    <SaveErrors errors={form.errors} />

                    <div className="grid gap-2">
                        <Label htmlFor="name">Name</Label>
                        <Input
                            id="name"
                            required
                            maxLength={255}
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            aria-invalid={Boolean(form.errors.name)}
                            aria-describedby="name-hint name-error"
                        />
                        <p
                            id="name-hint"
                            className="text-xs text-muted-foreground"
                        >
                            Shown in the browser tab after the title of each
                            page.
                        </p>
                        <InputError
                            id="name-error"
                            message={form.errors.name}
                        />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="description">Description</Label>
                        <Textarea
                            id="description"
                            maxLength={500}
                            value={form.data.description}
                            onChange={(event) =>
                                form.setData('description', event.target.value)
                            }
                            aria-invalid={Boolean(form.errors.description)}
                            aria-describedby="description-hint description-error"
                        />
                        <p
                            id="description-hint"
                            className="text-xs text-muted-foreground"
                        >
                            For search engines, on the pages that have no
                            description of their own.
                        </p>
                        <InputError
                            id="description-error"
                            message={form.errors.description}
                        />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="language">Language</Label>
                        <Input
                            id="language"
                            required
                            maxLength={35}
                            autoCapitalize="none"
                            spellCheck={false}
                            value={form.data.language}
                            onChange={(event) =>
                                form.setData('language', event.target.value)
                            }
                            aria-invalid={Boolean(form.errors.language)}
                            aria-describedby="language-hint language-error"
                        />
                        <p
                            id="language-hint"
                            className="text-xs text-muted-foreground"
                        >
                            The language of the content, as a tag such as en, it
                            or pt-BR.
                        </p>
                        <InputError
                            id="language-error"
                            message={form.errors.language}
                        />
                    </div>

                    <ShareImageField
                        value={form.data.share_image}
                        hint="Used by the pages that have none of their own."
                        error={form.errors.share_image}
                        onChange={(src) => form.setData('share_image', src)}
                    />

                    <CheckboxField
                        label="Discourage search engines"
                        hint="Asks them to leave every page out of their results: for a site that is not ready. Visitors still see it."
                        checked={form.data.discourage_search}
                        onChange={(checked) =>
                            form.setData('discourage_search', checked)
                        }
                    />
                </div>
            </form>

            <div className="space-y-8 p-4 pt-0">
                <BlockList title="Header" list={header} catalogue={catalogue} />
                <BlockList title="Footer" list={footer} catalogue={catalogue} />
                <Redirects redirects={redirects} />
                <div className="max-w-[26rem] border-t pt-6">
                    <History
                        entries={history}
                        revision={revision}
                        restore={(restore) => SiteController.restore(restore)}
                    />
                </div>
            </div>
        </>
    );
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

function BlockList({
    title,
    list,
    catalogue,
}: {
    title: string;
    list: ReturnType<typeof useBlocks>;
    catalogue: BlockType[];
}) {
    return (
        <div className="grid items-start gap-6 border-t pt-6 lg:grid-cols-[minmax(20rem,26rem)_minmax(0,1fr)]">
            <div className="min-w-0 space-y-6">
                <BlockEditor
                    title={title}
                    blocks={list.blocks}
                    catalogue={catalogue}
                    preview={list.preview}
                    onChange={list.setBlocks}
                />
            </div>
            <Preview
                title={`${title} preview`}
                tree={list.preview.tree}
                failed={list.preview.failed}
                invalid={list.preview.invalid}
            />
        </div>
    );
}

/** The paths that send visitors to a page. A page adds one when its path changes. */
function Redirects({ redirects }: { redirects: Paginated<Redirect> }) {
    return (
        <section
            aria-labelledby="redirects"
            className="max-w-2xl space-y-3 border-t pt-6"
        >
            <h2 id="redirects" className="text-base font-medium">
                Redirects
            </h2>
            <p className="text-sm text-muted-foreground">
                Paths that send visitors to a page, wherever it moves. Changing
                the path of a published page adds one, and so can you.
            </p>
            <Form
                {...SiteController.storeRedirect.form()}
                options={{ preserveScroll: true }}
                resetOnSuccess
                className="grid items-start gap-3 sm:grid-cols-[1fr_1fr_auto]"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="redirect-path">From</Label>
                            <Input
                                id="redirect-path"
                                name="path"
                                required
                                maxLength={255}
                                autoCapitalize="none"
                                spellCheck={false}
                                placeholder="/old-offer"
                                aria-invalid={Boolean(errors.path)}
                                aria-describedby="redirect-path-error"
                            />
                            <InputError
                                id="redirect-path-error"
                                message={errors.path}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="redirect-target">
                                To the page at
                            </Label>
                            <Input
                                id="redirect-target"
                                name="target"
                                required
                                maxLength={255}
                                autoCapitalize="none"
                                spellCheck={false}
                                placeholder="/offers"
                                aria-invalid={Boolean(errors.target)}
                                aria-describedby="redirect-target-error"
                            />
                            <InputError
                                id="redirect-target-error"
                                message={errors.target}
                            />
                        </div>
                        <Button
                            variant="outline"
                            disabled={processing}
                            className="sm:mt-[1.375rem]"
                        >
                            Add redirect
                        </Button>
                    </>
                )}
            </Form>
            <ListSearch
                list={redirects}
                label="Search redirects by path"
                name="redirects_search"
            />
            {redirects.data.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {redirects.search
                        ? 'No redirect matches the search.'
                        : 'No redirects.'}
                </p>
            ) : (
                <AnimatedList className="divide-y rounded-lg border">
                    {redirects.data.map(({ id, path, page, published }) => (
                        <AnimatedItem
                            key={id}
                            className="flex flex-wrap items-center justify-between gap-3 p-3 text-sm"
                        >
                            <div className="min-w-0 wrap-anywhere">
                                <p className="font-medium">{path}</p>
                                <p className="text-muted-foreground">
                                    to{' '}
                                    <Link
                                        href={editPage(page.id)}
                                        className="underline underline-offset-4"
                                    >
                                        {page.path}
                                    </Link>
                                    {!published &&
                                        ', a draft: visitors get “not found”'}
                                </p>
                            </div>
                            <Form
                                {...SiteController.destroyRedirect.form(id)}
                                options={{ preserveScroll: true }}
                            >
                                {({ processing }) => (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled={processing}
                                        aria-label={`Delete the redirect from ${path}`}
                                    >
                                        Delete
                                    </Button>
                                )}
                            </Form>
                        </AnimatedItem>
                    ))}
                </AnimatedList>
            )}
            <Pagination
                list={redirects}
                label="Redirects"
                // Not links: they would discard what is not saved in the form above.
                onSelect={(url) =>
                    router.get(
                        url,
                        {},
                        { preserveScroll: true, preserveState: true },
                    )
                }
            />
        </section>
    );
}

Site.layout = {
    breadcrumbs: [
        {
            title: 'Site',
            href: edit(),
        },
    ],
};

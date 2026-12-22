import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import PageController from '@/actions/App/Http/Controllers/Admin/PageController';
import { BlockEditor } from '@/components/blocks/block-editor';
import { Preview, usePreview } from '@/components/blocks/preview';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { CheckboxField } from '@/components/checkbox-field';
import { History } from '@/components/history';
import type { HistoryEntry } from '@/components/history';
import InputError from '@/components/input-error';
import { SaveErrors } from '@/components/save-errors';
import { ShareImageField } from '@/components/share-image-field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { index } from '@/routes/admin/pages';

type Props = {
    page: {
        id: number;
        title: string;
        path: string;
        description: string | null;
        share_image: string | null;
        noindex: boolean;
        blocks: BlockInstance[];
        published: boolean;
        revision: number;
    } | null;
    history: HistoryEntry[];
    catalogue: BlockType[];
};

export default function Edit({ page, history, catalogue }: Props) {
    const form = useForm({
        title: page?.title ?? '',
        path: page?.path ?? '/',
        description: page?.description ?? '',
        share_image: page?.share_image ?? '',
        noindex: page?.noindex ?? false,
        keep_redirect: true,
    });
    // Not the prop: a refused save brings the page as it is now, and what is open here is still based on the old one.
    const [revision, setRevision] = useState(page?.revision);
    const [blocks, setBlocks] = useState(page?.blocks ?? []);
    const preview = usePreview(blocks);

    const heading = page ? 'Edit page' : 'New page';

    // Visitors know the old path only when the page is public.
    const moves = page?.published === true && form.data.path !== page.path;

    const save = () => {
        if (form.processing) {
            return;
        }

        form.transform((data) => ({
            ...data,
            keep_redirect: moves && data.keep_redirect,
            blocks,
            revision,
        }));
        form.submit(
            page ? PageController.update(page.id) : PageController.store(),
            {
                preserveScroll: true,
                // Another tab may have taken the answer: without a revision every later save would be refused.
                onSuccess: ({ flash }) =>
                    setRevision(
                        (current) => (flash.revision as number) ?? current,
                    ),
                onError: (errors) =>
                    preview.report({
                        blocks,
                        errors: Object.fromEntries(
                            Object.entries(errors).filter(([key]) =>
                                /^blocks(\/|$)/.test(key),
                            ),
                        ),
                    }),
            },
        );
    };

    return (
        <>
            <Head title={heading} />

            <div className="grid items-start gap-6 p-4 lg:grid-cols-[minmax(20rem,26rem)_minmax(0,1fr)]">
                <div className="min-w-0 space-y-6">
                    <form
                        noValidate
                        onSubmit={(event) => {
                            event.preventDefault();
                            save();
                        }}
                        className="min-w-0 space-y-6"
                    >
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-xl font-semibold tracking-tight">
                                {heading}
                            </h1>
                            <Badge
                                variant={
                                    page?.published ? 'default' : 'secondary'
                                }
                            >
                                {page?.published ? 'Published' : 'Draft'}
                            </Badge>
                            <div className="ml-auto flex gap-2">
                                {page?.published && (
                                    <Button variant="outline" asChild>
                                        <a
                                            href={page.path}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            View
                                            <span className="sr-only">
                                                {' '}
                                                the public page (new tab)
                                            </span>
                                        </a>
                                    </Button>
                                )}
                                {/* Disabled, it would lose the focus. */}
                                <Button
                                    aria-disabled={form.processing}
                                    className="aria-disabled:opacity-50"
                                >
                                    Save
                                </Button>
                            </div>
                        </div>

                        <SaveErrors errors={form.errors} />

                        <div className="grid gap-2">
                            <Label htmlFor="title">Title</Label>
                            <Input
                                id="title"
                                required
                                maxLength={255}
                                value={form.data.title}
                                onChange={(event) =>
                                    form.setData('title', event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.title)}
                                aria-describedby="title-hint title-error"
                            />
                            <p
                                id="title-hint"
                                className="text-xs text-muted-foreground"
                            >
                                Shown in the browser tab, not on the page.
                            </p>
                            <InputError
                                id="title-error"
                                message={form.errors.title}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="path">Path</Label>
                            <Input
                                id="path"
                                required
                                maxLength={255}
                                autoCapitalize="none"
                                spellCheck={false}
                                value={form.data.path}
                                onChange={(event) =>
                                    form.setData('path', event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.path)}
                                aria-describedby="path-hint path-error"
                            />
                            <p
                                id="path-hint"
                                className="text-xs text-muted-foreground"
                            >
                                Where the page is, such as /about/team. / is the
                                home page.
                            </p>
                            <InputError
                                id="path-error"
                                message={form.errors.path}
                            />
                            {moves && (
                                <CheckboxField
                                    label={`Redirect ${page.path} to the new path`}
                                    hint="Links and search results that lead to the old path keep working."
                                    checked={form.data.keep_redirect}
                                    onChange={(checked) =>
                                        form.setData('keep_redirect', checked)
                                    }
                                />
                            )}
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="description">Description</Label>
                            <Textarea
                                id="description"
                                value={form.data.description}
                                onChange={(event) =>
                                    form.setData(
                                        'description',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(form.errors.description)}
                                aria-describedby="description-hint description-error"
                            />
                            <p
                                id="description-hint"
                                className="text-xs text-muted-foreground"
                            >
                                One or two sentences for search engines.
                            </p>
                            <InputError
                                id="description-error"
                                message={form.errors.description}
                            />
                        </div>

                        <ShareImageField
                            value={form.data.share_image}
                            hint="Leave it empty to use the one of the site."
                            error={form.errors.share_image}
                            onChange={(src) => form.setData('share_image', src)}
                        />

                        <CheckboxField
                            label="Hide from search engines"
                            hint="Asks them to leave this page out of their results. Anyone with the link can still open it."
                            checked={form.data.noindex}
                            onChange={(checked) =>
                                form.setData('noindex', checked)
                            }
                        />

                        <BlockEditor
                            title="Content"
                            blocks={blocks}
                            catalogue={catalogue}
                            preview={preview}
                            onChange={setBlocks}
                        />
                    </form>

                    {page && revision !== undefined && (
                        <History
                            entries={history}
                            revision={revision}
                            restore={(restore) =>
                                PageController.restore([page.id, restore])
                            }
                        />
                    )}
                </div>

                <div className="min-w-0 lg:sticky lg:top-4">
                    <Preview
                        tree={preview.tree}
                        failed={preview.failed}
                        invalid={preview.invalid}
                    />
                </div>
            </div>
        </>
    );
}

Edit.layout = {
    breadcrumbs: [
        {
            title: 'Pages',
            href: index(),
        },
    ],
};

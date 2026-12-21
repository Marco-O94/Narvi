import { Head, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import PageController from '@/actions/App/Http/Controllers/Admin/PageController';
import { BlockSettings } from '@/components/blocks/block-settings';
import { BlockTree } from '@/components/blocks/block-tree';
import { Preview, usePreview } from '@/components/blocks/preview';
import { append, remove, trail } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import InputError from '@/components/input-error';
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
        blocks: BlockInstance[];
        published: boolean;
    } | null;
    catalogue: BlockType[];
};

export default function Edit({ page, catalogue }: Props) {
    const form = useForm({
        title: page?.title ?? '',
        path: page?.path ?? '/',
        description: page?.description ?? '',
    });
    const [blocks, setBlocks] = useState(page?.blocks ?? []);
    const [selectedId, setSelectedId] = useState<string | null>(null);
    const contentHeading = useRef<HTMLHeadingElement>(null);
    const preview = usePreview(blocks);

    const selected = selectedId && trail(blocks, selectedId).at(-1);
    const heading = page ? 'Edit page' : 'New page';

    const save = () => {
        form.transform((data) => ({ ...data, blocks }));
        form.submit(
            page ? PageController.update(page.id) : PageController.store(),
            {
                preserveScroll: true,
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
                            variant={page?.published ? 'default' : 'secondary'}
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
                            <Button disabled={form.processing}>Save</Button>
                        </div>
                    </div>

                    {form.hasErrors && (
                        <p
                            role="alert"
                            className="text-sm text-red-600 dark:text-red-400"
                        >
                            Not saved. Fix the fields and blocks marked below,
                            then save again.
                        </p>
                    )}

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
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="description">Description</Label>
                        <Textarea
                            id="description"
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
                            One or two sentences for search engines.
                        </p>
                        <InputError
                            id="description-error"
                            message={form.errors.description}
                        />
                    </div>

                    <section aria-labelledby="content" className="space-y-3">
                        <h2
                            id="content"
                            ref={contentHeading}
                            tabIndex={-1}
                            className="text-base font-medium outline-none"
                        >
                            Content
                        </h2>
                        <InputError message={preview.pageError} />
                        <BlockTree
                            blocks={blocks}
                            catalogue={catalogue}
                            errors={preview.errors}
                            selectedId={selectedId}
                            onSelect={setSelectedId}
                            onAdd={(parentId, block) => {
                                setBlocks(append(blocks, parentId, block));
                                setSelectedId(block.id);
                            }}
                        />
                    </section>

                    {selected && (
                        <BlockSettings
                            key={selected.id}
                            blocks={blocks}
                            block={selected}
                            catalogue={catalogue}
                            errors={preview.errors[selected.id] ?? {}}
                            onChange={setBlocks}
                            onRemove={() => {
                                setBlocks(remove(blocks, selected.id));
                                setSelectedId(null);
                                contentHeading.current?.focus();
                            }}
                        />
                    )}
                </form>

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

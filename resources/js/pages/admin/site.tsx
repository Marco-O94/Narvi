import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import SiteController from '@/actions/App/Http/Controllers/Admin/SiteController';
import { BlockEditor } from '@/components/blocks/block-editor';
import { Preview, usePreview } from '@/components/blocks/preview';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { edit } from '@/routes/admin/site';

type Props = {
    site: {
        name: string;
        description: string | null;
        language: string;
        header: BlockInstance[];
        footer: BlockInstance[];
    };
    catalogue: BlockType[];
};

export default function Site({ site, catalogue }: Props) {
    const form = useForm({
        name: site.name,
        description: site.description ?? '',
        language: site.language,
    });
    const header = useBlocks('header', site.header);
    const footer = useBlocks('footer', site.footer);

    const save = () => {
        form.transform((data) => ({
            ...data,
            header: header.blocks,
            footer: footer.blocks,
        }));
        form.submit(SiteController.update(), {
            preserveScroll: true,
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
                        <Button disabled={form.processing}>Save</Button>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        What every page shares. Saving changes the public site
                        at once.
                    </p>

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
                </div>
            </form>

            <div className="space-y-8 p-4 pt-0">
                <BlockList title="Header" list={header} catalogue={catalogue} />
                <BlockList title="Footer" list={footer} catalogue={catalogue} />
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

Site.layout = {
    breadcrumbs: [
        {
            title: 'Site',
            href: edit(),
        },
    ],
};

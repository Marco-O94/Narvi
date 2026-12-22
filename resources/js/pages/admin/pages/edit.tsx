import { Head, useForm } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import { useRef, useState } from 'react';
import PageController from '@/actions/App/Http/Controllers/Admin/PageController';
import { BlockWorkspace } from '@/components/blocks/block-workspace';
import { usePreview } from '@/components/blocks/preview';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { CheckboxField } from '@/components/checkbox-field';
import { FieldRow } from '@/components/field-row';
import { History } from '@/components/history';
import type { HistoryEntry } from '@/components/history';
import { Appear } from '@/components/motion';
import { Page, PageHeader } from '@/components/page';
import { Refusal } from '@/components/refusal';
import { SaveErrors } from '@/components/save-errors';
import { SectionNav } from '@/components/section-nav';
import { ShareImageField } from '@/components/share-image-field';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { cn } from '@/lib/utils';
import { create, edit, index } from '@/routes/admin/pages';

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

/** The errors about the blocks, which the editor shows at the block they are about. */
const ofBlocks = (errors: Record<string, string>) =>
    Object.fromEntries(
        Object.entries(errors).filter(([key]) => /^blocks(\/|$)/.test(key)),
    );

export default function Edit({ page, history, catalogue }: Props) {
    const form = useForm({
        title: page?.title ?? '',
        path: page?.path ?? '/',
        description: page?.description ?? '',
        share_image: page?.share_image ?? '',
        noindex: page?.noindex ?? false,
        keep_redirect: true,
    });
    const publish = useForm({});
    const saveButton = useRef<HTMLButtonElement>(null);
    // Not the prop: a refused save brings the page as it is now, and what is open here is still based on the old one.
    const [revision, setRevision] = useState(page?.revision);
    const [blocks, setBlocks] = useState(page?.blocks ?? []);
    const [section, setSection] = useState(page ? 'content' : 'settings');
    const [firstSection] = useState(section);
    const preview = usePreview(blocks);

    // The redirect is a choice about a new path, and not a change of its own.
    const content = JSON.stringify({ ...form.data, keep_redirect: 0, blocks });
    const [saved, setSaved] = useState(content);
    const dirty = content !== saved;
    useUnsavedChanges(dirty);

    // Visitors know the old path only when the page is public.
    const moves = page?.published === true && form.data.path !== page.path;

    const save = () => {
        if (form.processing) {
            return;
        }

        publish.clearErrors();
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
                onSuccess: ({ flash, props }) => {
                    // Another request of this browser may have taken the answer, which may have been a refusal: then
                    // nothing here counts as saved, and the next save tells. A new page that has an id was saved.
                    const answer =
                        flash.revision ??
                        (page
                            ? undefined
                            : (props as unknown as Props).page?.revision);

                    if (answer === undefined) {
                        return;
                    }

                    setRevision(answer as number);
                    setSaved(content);

                    if (!page) {
                        setSection('content');
                    }
                },
                onError: (errors) => {
                    const { revision: conflict, ...others } = errors;
                    const refused = ofBlocks(errors);
                    preview.report({ blocks, errors: refused });

                    if (!conflict) {
                        setSection(
                            Object.keys(others).length >
                                Object.keys(refused).length
                                ? 'settings'
                                : 'content',
                        );
                    }
                },
            },
        );
    };

    return (
        <>
            <Head title={page?.title ?? 'New page'} />

            <Page wide>
                <PageHeader
                    sticky
                    title={page?.title ?? 'New page'}
                    status={
                        <StatusBadge
                            tone={page?.published ? 'positive' : 'neutral'}
                        >
                            {/* On a phone "Unsaved" takes the room, and the dot stays. */}
                            <span className={cn(dirty && 'max-sm:sr-only')}>
                                {page?.published ? 'Published' : 'Draft'}
                            </span>
                        </StatusBadge>
                    }
                    description={
                        page?.path ?? 'Visitors see it once you publish it.'
                    }
                    actions={
                        <>
                            {dirty && (
                                <span className="text-sm text-muted-foreground">
                                    Unsaved
                                    <span className="max-sm:sr-only">
                                        {' '}
                                        changes
                                    </span>
                                </span>
                            )}
                            {page?.published && (
                                <Button variant="outline" asChild>
                                    <a
                                        href={page.path}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <ExternalLink aria-hidden="true" />
                                        <span className="max-sm:sr-only">
                                            View
                                        </span>
                                        <span className="sr-only">
                                            {' '}
                                            the public page (new tab)
                                        </span>
                                    </a>
                                </Button>
                            )}
                            <Button
                                ref={saveButton}
                                form="page-form"
                                disabled={form.processing}
                            >
                                Save
                            </Button>
                            {page && !page.published && (
                                <>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={dirty || publish.processing}
                                        aria-describedby="publish-hint"
                                        onClick={() => {
                                            publish.transform(() => ({
                                                revision,
                                            }));
                                            publish.submit(
                                                PageController.publish(page.id),
                                                {
                                                    preserveScroll: true,
                                                    onSuccess: ({ flash }) => {
                                                        // Not the one of the page: it can be of a change that someone else made.
                                                        setRevision(
                                                            (current) =>
                                                                (flash.revision as
                                                                    | number
                                                                    | undefined) ??
                                                                current,
                                                        );
                                                        // This button goes away with the focus.
                                                        saveButton.current?.focus();
                                                    },
                                                    onError: (errors) =>
                                                        preview.report({
                                                            blocks,
                                                            errors: ofBlocks(
                                                                errors,
                                                            ),
                                                        }),
                                                },
                                            );
                                        }}
                                    >
                                        Publish
                                    </Button>
                                    <span id="publish-hint" className="sr-only">
                                        {dirty
                                            ? 'Save your changes first.'
                                            : 'Visitors see the page at once.'}
                                    </span>
                                </>
                            )}
                        </>
                    }
                />

                <SaveErrors errors={form.errors} />
                <Refusal
                    title="Not published"
                    errors={publish.errors as Record<string, string>}
                />

                <BlockWorkspace
                    title="Blocks"
                    blocks={blocks}
                    catalogue={catalogue}
                    preview={preview}
                    onChange={setBlocks}
                    nav={
                        <>
                            <SectionNav
                                label="Parts of the page"
                                value={section}
                                onSelect={setSection}
                                items={[
                                    {
                                        id: 'content',
                                        title: 'Content',
                                        invalid: preview.invalid,
                                    },
                                    {
                                        id: 'settings',
                                        title: 'Settings',
                                        invalid: Object.keys(form.data).some(
                                            (field) => field in form.errors,
                                        ),
                                    },
                                    ...(page
                                        ? [{ id: 'history', title: 'History' }]
                                        : []),
                                ]}
                            />
                            {/* Always there: Save, in the header, sends it. */}
                            <form
                                id="page-form"
                                noValidate
                                hidden={section !== 'settings'}
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    save();
                                }}
                            >
                                <Appear
                                    key={section}
                                    {...(section === firstSection && {
                                        initial: false,
                                    })}
                                    className="max-w-2xl space-y-5"
                                >
                                    <FieldRow
                                        id="title"
                                        label="Title"
                                        required
                                        hint="Shown in the browser tab, not on the page."
                                        error={form.errors.title}
                                    >
                                        {(control) => (
                                            <Input
                                                {...control}
                                                maxLength={255}
                                                value={form.data.title}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'title',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        )}
                                    </FieldRow>

                                    <div className="space-y-3">
                                        <FieldRow
                                            id="path"
                                            label="Path"
                                            required
                                            hint="Where the page is, such as /about/team. / is the home page."
                                            error={form.errors.path}
                                        >
                                            {(control) => (
                                                <Input
                                                    {...control}
                                                    maxLength={255}
                                                    autoCapitalize="none"
                                                    spellCheck={false}
                                                    value={form.data.path}
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'path',
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                            )}
                                        </FieldRow>
                                        {moves && (
                                            <CheckboxField
                                                label={`Redirect ${page.path} to the new path`}
                                                hint="Links and search results that lead to the old path keep working."
                                                checked={
                                                    form.data.keep_redirect
                                                }
                                                onChange={(checked) =>
                                                    form.setData(
                                                        'keep_redirect',
                                                        checked,
                                                    )
                                                }
                                            />
                                        )}
                                    </div>

                                    <FieldRow
                                        id="description"
                                        label="Description"
                                        hint="One or two sentences for search engines."
                                        error={form.errors.description}
                                    >
                                        {(control) => (
                                            <Textarea
                                                {...control}
                                                rows={3}
                                                value={form.data.description}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'description',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        )}
                                    </FieldRow>

                                    <ShareImageField
                                        value={form.data.share_image}
                                        hint="Leave it empty to use the one of the site."
                                        error={form.errors.share_image}
                                        onChange={(src) =>
                                            form.setData('share_image', src)
                                        }
                                    />

                                    <CheckboxField
                                        label="Hide from search engines"
                                        hint="Asks them to leave this page out of their results. Anyone with the link can still open it."
                                        checked={form.data.noindex}
                                        onChange={(checked) =>
                                            form.setData('noindex', checked)
                                        }
                                    />
                                </Appear>
                            </form>
                        </>
                    }
                    side={
                        section === 'content' ? undefined : page &&
                          section === 'history' &&
                          revision !== undefined ? (
                            <Appear>
                                <History
                                    entries={history}
                                    revision={revision}
                                    restore={(restore) =>
                                        PageController.restore([
                                            page.id,
                                            restore,
                                        ])
                                    }
                                />
                            </Appear>
                        ) : null
                    }
                />
            </Page>
        </>
    );
}

Edit.layout = ({ page }: Props) => ({
    breadcrumbs: [
        { title: 'Pages', href: index() },
        page
            ? { title: page.title, href: edit(page.id) }
            : { title: 'New page', href: create() },
    ],
});

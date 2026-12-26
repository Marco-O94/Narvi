import { Head, Link, router, useHttp } from '@inertiajs/react';
import { CircleCheck, ImageUp, SearchX, TriangleAlert } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { DragEvent, RefObject } from 'react';
import MediaController from '@/actions/App/Http/Controllers/Admin/MediaController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { CopyField } from '@/components/copy-field';
import { ListCard } from '@/components/data-table';
import { DateField } from '@/components/date-field';
import { DetailSheet } from '@/components/detail-sheet';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import { fileSize, imageFiles, MediaPicture } from '@/components/media-picture';
import { AnimatedItem, AnimatedList, Appear } from '@/components/motion';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { Refusal } from '@/components/refusal';
import { SectionNav } from '@/components/section-nav';
import { StorageLinkAlert } from '@/components/storage-link-alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { UsedAt, UsedIn } from '@/components/used-at';
import type { Use } from '@/components/used-at';
import { useLastResult } from '@/hooks/use-last-result';
import { msg, t, tn } from '@/lib/t';
import { cn } from '@/lib/utils';
import { index } from '@/routes/admin/media';
import type { MediaItem, Paginated } from '@/types';

const holdsFiles = (event: DragEvent) =>
    event.dataTransfer.types.includes('Files');

const views = [
    ['all', msg('All', 'image')],
    ['without-alt', msg('Without alternative text')],
    ['ai', msg('Made with AI', 'image')],
    ['unused', msg('Not used anywhere')],
] as const;

type View = (typeof views)[number][0];

const sorts = [
    ['newest', msg('Newest first')],
    ['oldest', msg('Oldest first')],
    ['name', msg('By name')],
    ['size', msg('Largest first')],
] as const;

type Sort = (typeof sorts)[number][0];

/** What the address says beside the search: only what is not the usual. */
const inAddress = (view: string, sort: string): Record<string, string> => ({
    ...(view !== 'all' && { view }),
    ...(sort !== 'newest' && { sort }),
});

/** When a view has no image. */
const emptyViews: Partial<Record<View, string>> = {
    'without-alt': msg('Every image has an alternative text'),
    ai: msg('No image is made with AI'),
    unused: msg('Every image is used somewhere'),
};

export default function MediaLibrary({
    media,
    linked,
    maxBytes,
    view,
    sort,
    counts,
    modulesOff,
}: {
    media: Paginated<MediaItem>;
    view: View;
    sort: Sort;
    /** Of the images that nothing uses only in their own view. */
    counts: { all: number } & Partial<Record<View, number>>;
    /** Only in the view of the images that nothing uses: what they hold is not known. */
    modulesOff: string[];
    linked: boolean;
    maxBytes: number;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [dragging, setDragging] = useState(false);
    const { status, uploading, errors, upload } = useUpload(maxBytes);

    const [ticked, setTicked] = useState<number[]>([]);
    // One that was deleted, or that another view or search does not show, counts no more.
    const selected = media.data
        .map(({ id }) => id)
        .filter((id) => ticked.includes(id));
    const go = (view: string, sort: string) =>
        router.get(
            index(),
            {
                ...(media.search && { search: media.search }),
                ...inAddress(view, sort),
            },
            { preserveScroll: true, preserveState: true },
        );
    const choose = () => input.current?.click();
    const emptyTitle = emptyViews[view] ?? msg('No image');

    return (
        <div
            className="relative"
            onDragOver={(event) => {
                if (holdsFiles(event)) {
                    // Without it the browser opens the file in place of the panel.
                    event.preventDefault();
                    setDragging(!uploading);
                }
            }}
            onDragLeave={(event) => {
                if (
                    !event.currentTarget.contains(event.relatedTarget as Node)
                ) {
                    setDragging(false);
                }
            }}
            onDrop={(event) => {
                if (holdsFiles(event)) {
                    event.preventDefault();
                    setDragging(false);

                    if (!uploading) {
                        void upload([...event.dataTransfer.files]);
                    }
                }
            }}
        >
            <Head title={t('Media')} />

            <Page>
                <PageHeader
                    title={t('Media')}
                    description={
                        <span id="upload-notice">
                            {t(
                                'JPEG, PNG, WebP, GIF or AVIF, :size at most each. Anyone with the address can see an image, with what the camera stored in it, such as the place.',
                                { size: fileSize(maxBytes) },
                            )}
                        </span>
                    }
                    actions={
                        <>
                            <input
                                ref={input}
                                type="file"
                                multiple
                                hidden
                                aria-label={t('Images to upload')}
                                accept={imageFiles}
                                onChange={({ target }) => {
                                    const files = [...(target.files ?? [])];
                                    target.value = '';
                                    void upload(files);
                                }}
                            />
                            <Button
                                disabled={uploading}
                                aria-describedby="upload-notice"
                                onClick={choose}
                            >
                                <ImageUp aria-hidden="true" />
                                {t('Upload images')}
                            </Button>
                        </>
                    }
                />

                {!linked && <StorageLinkAlert />}

                <div className="space-y-4">
                    <p role="status" className="text-sm/6 empty:sr-only">
                        {status}
                    </p>
                    <Refusal title={t('Not uploaded')} errors={errors} />

                    {counts.all === 0 ? (
                        <EmptyState
                            icon={ImageUp}
                            title={t('Drop images here')}
                            action={
                                <Button
                                    variant="outline"
                                    disabled={uploading}
                                    onClick={choose}
                                >
                                    {t('Add your first image')}
                                </Button>
                            }
                        />
                    ) : (
                        <ListCard
                            label={t('Images')}
                            views={
                                <SectionNav
                                    label={t('Views of the images')}
                                    value={view}
                                    items={views.map(([id, title]) => ({
                                        id,
                                        title: t(title, {}, 'image'),
                                        count: counts[id],
                                    }))}
                                    onSelect={(view) => go(view, sort)}
                                />
                            }
                            wideSearch
                            search={
                                <div className="flex grow gap-2 max-sm:flex-col sm:min-w-108">
                                    <ListSearch
                                        list={media}
                                        label={t(
                                            'Search by file name or alternative text',
                                        )}
                                        filters={inAddress(view, sort)}
                                    />
                                    <Select
                                        value={sort}
                                        onValueChange={(sort) => go(view, sort)}
                                    >
                                        <SelectTrigger
                                            aria-label={t('Order')}
                                            className="shrink-0"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {sorts.map(([value, title]) => (
                                                <SelectItem
                                                    key={value}
                                                    value={value}
                                                >
                                                    {t(title)}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            }
                        >
                            <ModulesOff
                                titles={modulesOff}

                                className="border-b px-4 py-3"
                            />
                            {media.data.length > 0 && (
                                <Selection
                                    selected={selected}
                                    all={media.data.map(({ id }) => id)}
                                    onChange={setTicked}
                                />
                            )}
                            {media.data.length > 0 ? (
                                <AnimatedList className="grid grid-cols-[repeat(auto-fill,minmax(min(11rem,45%),1fr))] gap-x-4 gap-y-5 p-4">
                                    {media.data.map((item) => (
                                        <AnimatedItem
                                            key={item.id}
                                            className="@container relative min-w-0"
                                        >
                                            <MediaTile item={item} />
                                            {/* In the lower corner of the picture, which is a square: the marks are in the upper ones. */}
                                            <label className="absolute top-[calc(100cqw-2.25rem)] right-2 flex rounded-md bg-card p-1.5 ring-1 ring-border">
                                                <Checkbox
                                                    aria-label={t(
                                                        'Select :name',
                                                        { name: item.name },
                                                    )}
                                                    checked={selected.includes(
                                                        item.id,
                                                    )}
                                                    onCheckedChange={(on) =>
                                                        setTicked(
                                                            on === true
                                                                ? [
                                                                      ...selected,
                                                                      item.id,
                                                                  ]
                                                                : selected.filter(
                                                                      (id) =>
                                                                          id !==
                                                                          item.id,
                                                                  ),
                                                        )
                                                    }
                                                />
                                            </label>
                                        </AnimatedItem>
                                    ))}
                                </AnimatedList>
                            ) : media.search ? (
                                <EmptyState
                                    icon={SearchX}
                                    title={t('No image matches “:search”', {
                                        search: media.search,
                                    })}
                                    action={
                                        <Button variant="outline" asChild>
                                            <Link
                                                href={index()}
                                                data={inAddress(view, sort)}
                                            >
                                                {t('Clear search')}
                                            </Link>
                                        </Button>
                                    }
                                />
                            ) : (
                                <EmptyState
                                    icon={CircleCheck}
                                    title={t(emptyTitle)}
                                    action={
                                        <Button variant="outline" asChild>
                                            <Link href={index()}>
                                                {t('Show all images')}
                                            </Link>
                                        </Button>
                                    }
                                />
                            )}
                        </ListCard>
                    )}

                    <Pagination list={media} label={t('Images')} />
                </div>
            </Page>

            {dragging && (
                <Appear className="pointer-events-none absolute inset-2 z-10 rounded-lg border-2 border-dashed border-foreground bg-background/85">
                    <p className="sticky top-1/2 py-12 text-center text-base/6 font-semibold">
                        {t('Drop the images to upload them')}
                    </p>
                </Appear>
            )}
        </div>
    );
}

/** What can be done with several images at once. It is there before any is selected, so that nothing moves under the pointer. */
function Selection({
    selected,
    all,
    onChange,
}: {
    selected: number[];
    /** Those of this page of the list. */
    all: number[];
    onChange: (selected: number[]) => void;
}) {
    const [asking, setAsking] = useState(false);
    const [refused, setRefused] = useLastResult<Record<string, string>>();
    const reasons = useRef<HTMLDivElement>(null);
    const selectAll = useRef<HTMLButtonElement>(null);
    const deleteThem = tn(
        'Delete :count image|Delete :count images',
        selected.length,
    );

    return (
        <>
            <div className="flex min-h-12 flex-wrap items-center gap-x-4 border-b px-4 py-1.5 text-sm/5">
                <label className="flex items-center gap-2.5 py-1.5">
                    <Checkbox
                        ref={selectAll}
                        checked={selected.length === all.length}
                        onCheckedChange={(on) =>
                            onChange(on === true ? all : [])
                        }
                    />
                    {t('Select all on this page')}
                </label>
                <p role="status" className="text-muted-foreground tabular-nums">
                    {selected.length > 0 &&
                        tn(
                            ':count image selected|:count images selected',
                            selected.length,
                        )}
                </p>
                {selected.length > 0 && (
                    <ConfirmDialog
                        open={asking}
                        onOpenChange={setAsking}
                        trigger={
                            <Button
                                size="sm"
                                variant="ghost"
                                className="ml-auto text-danger hover:bg-danger-soft hover:text-danger"
                            >
                                {deleteThem}
                            </Button>
                        }
                        title={tn(
                            'Delete :count image?|Delete :count images?',
                            selected.length,
                        )}
                        description={t(
                            'The files are deleted for good. An image that is in use is not deleted, and you see where it is used.',
                        )}
                        confirmLabel={deleteThem}
                        data={{ ids: selected }}
                        fallbackFocus={selectAll}
                        focusAfter={reasons}
                        form={{
                            ...MediaController.destroyMany.form(),
                            onError: (errors) => {
                                setAsking(false);
                                setRefused(errors);
                            },
                        }}
                    />
                )}
            </div>
            {refused && (
                <div className="border-b p-4">
                    <InUse
                        title={t('Not deleted: in use')}
                        reasons={refused}
                        place={reasons}
                    />
                </div>
            )}
        </>
    );
}

/** Why images were not deleted, each reason with a link to what uses it. */
function InUse({
    title,
    reasons,
    place,
}: {
    title: string;
    reasons: Record<string, string>;
    /** Gets the focus when the dialog that asked is gone. */
    place: RefObject<HTMLDivElement | null>;
}) {
    return (
        <div
            ref={place}
            tabIndex={-1}
            className="scroll-m-5 rounded-lg outline-none"
        >
            <Refusal
                title={title}
                errors={Object.fromEntries(
                    Object.entries(reasons).map(([key, message]) => [
                        key,
                        <>
                            {message}
                            <UsedAt reason={key} />
                        </>,
                    ]),
                )}
            />
        </div>
    );
}

function useUpload(maxBytes: number) {
    const [progress, setProgress] = useState('');
    const [result, setResult] = useLastResult<{
        status: string;
        errors: Record<string, string>;
    }>();

    /** One request per file: a refused file does not stop the others, and PHP limits the size of a request. */
    const upload = async (files: File[]) => {
        const refused: Record<string, string> = {};
        let uploaded = 0;
        let stopped = false;

        setResult(null);

        for (const [position, file] of files.entries()) {
            const refuse = (message: string) => {
                refused[position] = `${file.name}: ${message}`;
            };

            // Another visit took over, maybe to another page: one more upload would bring the user back here.
            if (stopped) {
                refuse(t('Not sent, because you did something else.'));
                continue;
            }

            setProgress(
                t('Uploading :number of :count…', {
                    number: position + 1,
                    count: files.length,
                }),
            );

            if (file.size > maxBytes) {
                refuse(
                    t('The image must be :size at most.', {
                        size: fileSize(maxBytes),
                    }),
                );
                continue;
            }

            let done = false;

            // Each upload waits for the one before: a new visit would cancel it.
            stopped = await new Promise<boolean>((resolve) => {
                router.post(
                    MediaController.store(),
                    { file },
                    {
                        preserveScroll: true,
                        preserveState: true,
                        onSuccess: () => {
                            done = true;
                            uploaded++;
                        },
                        onError: (messages) => {
                            done = true;
                            refuse(Object.values(messages)[0]);
                        },
                        onFinish: ({ cancelled, interrupted }) => {
                            if (!done) {
                                refuse(
                                    t(
                                        'The upload did not finish. Check the list, then try again.',
                                    ),
                                );
                            }

                            resolve(cancelled || interrupted);
                        },
                    },
                );
            });
        }

        const failed = Object.keys(refused);

        if (failed.length > 0 && uploaded > 0) {
            refused[failed.at(-1)!] +=
                ` ${tn('The other one is in the library.|The other :count of :all are in the library.', uploaded, { all: files.length })}`;
        }

        setProgress('');
        setResult({
            // The notice above the list says it when one was refused.
            status:
                failed.length > 0
                    ? ''
                    : t(':done of :count uploaded.', {
                          done: uploaded,
                          count: files.length,
                      }),
            errors: refused,
        });
    };

    return {
        status: progress || (result?.status ?? ''),
        uploading: progress !== '',
        errors: result?.errors ?? {},
        upload,
    };
}

const credits: {
    name: 'creator' | 'credit' | 'taken_on' | 'license_url';
    label: string;
    hint?: string;
    type?: string;
    placeholder?: string;
    maxLength?: number;
}[] = [
    {
        name: 'creator',
        label: msg('Photographer or artist'),
        maxLength: 255,
    },
    {
        name: 'credit',
        label: msg('Agency or company'),
        maxLength: 255,
    },
    {
        name: 'taken_on',
        label: msg('Made on'),
        hint: msg('Shown only next to a name.'),
        type: 'date',
    },
    {
        name: 'license_url',
        label: msg('Address of the license'),
        placeholder: 'https://',
        type: 'url',
        maxLength: 2048,
    },
];

const madeBy: [string, string][] = [
    ['trainedAlgorithmicMedia', msg('Made with AI')],
    ['compositeWithTrainedAlgorithmicMedia', msg('Made in part with AI')],
    ['digitalCapture', msg('A photo')],
    ['digitalCreation', msg('Drawn or designed by a person')],
];

/** Those that a person chooses from, and the one that the file says when it is another. */
const sourceTypes = (own: string | null) =>
    own === null || madeBy.some(([type]) => type === own)
        ? madeBy
        : [...madeBy, [own, own] as [string, string]];

function MediaTile({ item }: { item: MediaItem }) {
    const [open, setOpen] = useState(false);
    const [asking, setAsking] = useState(false);
    const [saving, setSaving] = useState(false);
    const [refused, setRefused] = useLastResult<Record<string, string>>();
    const reasons = useRef<HTMLDivElement>(null);
    const form = `image-${item.id}`;

    return (
        <DetailSheet
            open={open}
            onOpenChange={(open) => {
                setOpen(open);
                setRefused(null);
            }}
            title={item.name}
            description={t(':width × :height pixels, :size', {
                width: item.width,
                height: item.height,
                size: fileSize(item.size),
            })}
            trigger={
                <button
                    type="button"
                    className="group relative block w-full rounded-lg text-left outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <MediaPicture item={item} />
                </button>
            }
            footer={
                <>
                    <ConfirmDialog
                        open={asking}
                        onOpenChange={setAsking}
                        trigger={
                            <Button
                                variant="ghost"
                                className="mr-auto -ml-3 text-danger hover:bg-danger-soft hover:text-danger"
                            >
                                {t('Delete image')}
                            </Button>
                        }
                        title={t('Delete “:title”?', { title: item.name })}
                        description={t(
                            'The file is deleted for good. An image that is in use is not deleted.',
                        )}
                        confirmLabel={t('Delete image')}
                        focusAfter={reasons}
                        form={{
                            ...MediaController.destroy.form(item.id),
                            onSuccess: () => setOpen(false),
                            onError: (errors) => {
                                setAsking(false);
                                setRefused(errors);
                            },
                        }}
                    />
                    <Button form={form} disabled={saving}>
                        {t('Save')}
                    </Button>
                </>
            }
        >
            {refused && (
                <InUse
                    title={t('Not deleted: the image is in use')}
                    reasons={refused}
                    place={reasons}
                />
            )}
            <img
                src={item.src}
                alt={item.alt ?? ''}
                className="h-46 w-full rounded-lg border bg-muted object-contain"
            />
            <MediaForm
                id={form}
                item={item}
                onSaving={setSaving}
                onSaved={() => setOpen(false)}
            />
            <WhereUsed id={item.id} />
            <div className="border-t pt-4">
                <CopyField compact label={t('Path')} value={item.src} />
            </div>
        </DetailSheet>
    );
}

/** What nobody can say, before a person deletes. */
function ModulesOff({
    titles,
    isOne = false,
    className,
}: {
    titles: string[];
    /** Of one image, and not of a list of them. */
    isOne?: boolean;
    className?: string;
}) {
    return (
        titles.length > 0 && (
            <p className={cn('flex gap-2 text-sm/5 text-warning', className)}>
                <TriangleAlert
                    aria-hidden="true"
                    className="mt-0.5 size-4 shrink-0"
                />
                <span className="max-w-[72ch]">
                    {t(
                        isOne
                            ? 'These modules are off, and nobody knows which images they use: :modules. One of them may need this image.'
                            : 'These modules are off, and nobody knows which images they use: :modules. One of them may need an image of this list.',
                        { modules: titles.map((title) => t(title)).join(', ') },
                    )}
                </span>
            </p>
        )
    );
}

type Uses = { uses: Use[]; modulesOff: string[] };

/** Asked when the details open: the server reads every page to know it. */
function WhereUsed({ id }: { id: number }) {
    const { submit } = useHttp<Record<string, never>, Uses>({});
    const [found, setFound] = useState<Uses | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        submit({ url: MediaController.uses.url(id), method: 'get' })
            .then(setFound)
            .catch(() => setFailed(true));
        // The functions of useHttp change on every render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [id]);

    let answer = <p className="text-muted-foreground">{t('Looking…')}</p>;

    if (failed) {
        answer = (
            <p>
                {t(
                    'This could not be loaded. Close the image and open it again.',
                )}
            </p>
        );
    } else if (found) {
        answer = (
            <>
                {found.uses.length > 0 ? (
                    <UsedIn uses={found.uses} />
                ) : (
                    <p>{t('Not used anywhere.')}</p>
                )}
                <ModulesOff titles={found.modulesOff} isOne className="mt-2" />
            </>
        );
    }

    return (
        <section
            aria-label={t('Used in')}
            className="space-y-1 border-t pt-4 text-sm/5"
        >
            <h3 className="font-semibold">{t('Used in')}</h3>
            <div aria-live="polite">{answer}</div>
        </section>
    );
}

/** What is written about an image. Its button is in the footer of the sheet. */
function MediaForm({
    id,
    item,
    onSaving,
    onSaved,
}: {
    id: string;
    item: MediaItem;
    onSaving: (saving: boolean) => void;
    onSaved: () => void;
}) {
    const [alt, setAlt] = useState(item.alt ?? '');
    const [sourceType, setSourceType] = useState(
        item.digital_source_type ?? '',
    );

    return (
        <Form
            {...MediaController.update.form(item.id)}
            id={id}
            options={{ preserveScroll: true }}
            onStart={() => onSaving(true)}
            onFinish={() => onSaving(false)}
            onSuccess={onSaved}
            className="space-y-4"
        >
            {({ errors }) => (
                <>
                    <FieldRow
                        id="alt"
                        label={
                            <span className="flex grow items-center justify-between gap-2">
                                {t('Alternative text')}
                                {!alt.trim() && (
                                    <span className="inline-flex items-center gap-1.5 text-xs/4 font-normal text-warning">
                                        <TriangleAlert
                                            aria-hidden="true"
                                            className="size-3.5"
                                        />
                                        {t('Missing')}
                                    </span>
                                )}
                            </span>
                        }
                        hint={t(
                            'What the image shows, for people who cannot see it.',
                        )}
                        error={errors.alt}
                    >
                        {(control) => (
                            <Textarea
                                {...control}
                                name="alt"
                                rows={2}
                                maxLength={1000}
                                className="min-h-14"
                                value={alt}
                                onChange={({ target }) => setAlt(target.value)}
                            />
                        )}
                    </FieldRow>
                    <FieldRow
                        id="digital_source_type"
                        label={t('How it was made')}
                        hint={t(
                            'Sales channels such as Google are told when a picture is made with AI.',
                        )}
                        error={errors.digital_source_type}
                    >
                        {(control) => (
                            <Select
                                value={sourceType || '-'}
                                onValueChange={(type) =>
                                    setSourceType(type === '-' ? '' : type)
                                }
                            >
                                <SelectTrigger {...control} className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="-">
                                        {t('Nobody said')}
                                    </SelectItem>
                                    {sourceTypes(item.digital_source_type).map(
                                        ([type, text]) => (
                                            <SelectItem key={type} value={type}>
                                                {t(text)}
                                            </SelectItem>
                                        ),
                                    )}
                                </SelectContent>
                            </Select>
                        )}
                    </FieldRow>
                    <input
                        type="hidden"
                        name="digital_source_type"
                        value={sourceType}
                    />
                    <div
                        role="group"
                        aria-labelledby={`${id}-credit`}
                        className="space-y-3 border-t pt-4"
                    >
                        <div>
                            <p
                                id={`${id}-credit`}
                                className="text-sm/5 font-semibold"
                            >
                                {t('Credit')}
                            </p>
                            <p className="text-xs/4 text-pretty text-muted-foreground">
                                {t(
                                    'Shown under the image, on every page, by the blocks that show a credit.',
                                )}
                            </p>
                        </div>
                        <div className="grid grid-cols-[repeat(auto-fit,minmax(min(11rem,100%),1fr))] items-start gap-x-4 gap-y-3">
                            {credits.map(({ name, label, hint, ...input }) => (
                                <FieldRow
                                    key={name}
                                    id={name}
                                    label={t(label)}
                                    hint={hint && t(hint)}
                                    error={errors[name]}
                                >
                                    {(control) =>
                                        input.type === 'date' ? (
                                            <DateField
                                                {...control}
                                                name={name}
                                                defaultValue={item[name] ?? ''}
                                            />
                                        ) : (
                                            <Input
                                                {...control}
                                                {...input}
                                                name={name}
                                                defaultValue={item[name] ?? ''}
                                            />
                                        )
                                    }
                                </FieldRow>
                            ))}
                        </div>
                    </div>
                </>
            )}
        </Form>
    );
}

MediaLibrary.layout = () => ({
    breadcrumbs: [
        {
            title: t('Media'),
            href: index(),
        },
    ],
});

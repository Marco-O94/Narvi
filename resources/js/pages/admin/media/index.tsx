import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    CircleCheck,
    ImageUp,
    SearchX,
    Sparkles,
    TriangleAlert,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { DragEvent, ReactNode } from 'react';
import MediaController from '@/actions/App/Http/Controllers/Admin/MediaController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { CopyField } from '@/components/copy-field';
import { ListCard } from '@/components/data-table';
import { DetailSheet } from '@/components/detail-sheet';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import { AnimatedItem, AnimatedList, Appear } from '@/components/motion';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { Refusal } from '@/components/refusal';
import { SectionNav } from '@/components/section-nav';
import { StatusBadge } from '@/components/status-badge';
import { StorageLinkAlert } from '@/components/storage-link-alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useLastResult } from '@/hooks/use-last-result';
import { index } from '@/routes/admin/media';
import type { MediaItem, Paginated } from '@/types';

const size = (bytes: number) =>
    bytes < 1024 * 1024
        ? `${Math.ceil(bytes / 1024)} KB`
        : `${(bytes / 1024 / 1024).toFixed(1)} MB`;

const holdsFiles = (event: DragEvent) =>
    event.dataTransfer.types.includes('Files');

const views = [
    ['all', 'All'],
    ['without-alt', 'Without alternative text'],
    ['ai', 'Made with AI'],
] as const;

type View = (typeof views)[number][0];

export default function MediaLibrary({
    media,
    linked,
    maxBytes,
    view,
    counts,
}: {
    media: Paginated<MediaItem>;
    view: View;
    counts: Record<View, number>;
    linked: boolean;
    maxBytes: number;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [dragging, setDragging] = useState(false);
    const { status, uploading, errors, upload } = useUpload(maxBytes);

    const formats = `JPEG, PNG, WebP, GIF or AVIF, ${size(maxBytes)} at most each.`;
    const go = (view: string) =>
        router.get(
            index(),
            {
                ...(media.search && { search: media.search }),
                ...(view !== 'all' && { view }),
            },
            { preserveScroll: true, preserveState: true },
        );
    const choose = () => input.current?.click();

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
            <Head title="Media" />

            <Page>
                <PageHeader
                    title="Media"
                    description={
                        <span id="upload-notice">
                            The images of your pages. Anyone with the address
                            can see one, with the information the camera stored
                            in it, such as the place.
                        </span>
                    }
                    actions={
                        <>
                            <input
                                ref={input}
                                type="file"
                                multiple
                                hidden
                                aria-label="Images to upload"
                                accept="image/jpeg,image/png,image/webp,image/gif,image/avif"
                                onChange={({ target }) => {
                                    const files = [...(target.files ?? [])];
                                    target.value = '';
                                    void upload(files);
                                }}
                            />
                            <Button
                                disabled={uploading}
                                aria-describedby="upload-notice formats"
                                onClick={choose}
                            >
                                <ImageUp aria-hidden="true" />
                                Upload images
                            </Button>
                        </>
                    }
                />

                {!linked && <StorageLinkAlert />}

                <div className="space-y-4">
                    <p role="status" className="text-sm/6 empty:sr-only">
                        {status}
                    </p>
                    <Refusal title="Not uploaded" errors={errors} />

                    {counts.all === 0 ? (
                        <EmptyState
                            icon={ImageUp}
                            title="Drop images here"
                            action={
                                <Button
                                    variant="outline"
                                    disabled={uploading}
                                    onClick={choose}
                                >
                                    Add your first image
                                </Button>
                            }
                        >
                            <p id="formats">{formats}</p>
                        </EmptyState>
                    ) : (
                        <ListCard
                            label="Images"
                            views={
                                <SectionNav
                                    label="Views of the images"
                                    value={view}
                                    items={views.map(([id, title]) => ({
                                        id,
                                        title,
                                        count: counts[id],
                                    }))}
                                    onSelect={go}
                                />
                            }
                            wideSearch
                            search={
                                <ListSearch
                                    list={media}
                                    label="Search by file name or alternative text"
                                    filters={view === 'all' ? {} : { view }}
                                />
                            }
                        >
                            {media.data.length > 0 ? (
                                <AnimatedList className="grid grid-cols-[repeat(auto-fill,minmax(min(11rem,45%),1fr))] gap-x-4 gap-y-5 p-4">
                                    {media.data.map((item) => (
                                        <AnimatedItem
                                            key={item.id}
                                            className="min-w-0"
                                        >
                                            <MediaTile item={item} />
                                        </AnimatedItem>
                                    ))}
                                </AnimatedList>
                            ) : media.search ? (
                                <EmptyState
                                    icon={SearchX}
                                    title={`No image matches “${media.search}”`}
                                    action={
                                        <Button variant="outline" asChild>
                                            <Link
                                                href={index()}
                                                data={
                                                    view === 'all'
                                                        ? {}
                                                        : { view }
                                                }
                                            >
                                                Clear search
                                            </Link>
                                        </Button>
                                    }
                                >
                                    Search in file names and in alternative
                                    texts.
                                </EmptyState>
                            ) : (
                                <EmptyState
                                    icon={CircleCheck}
                                    title={
                                        view === 'ai'
                                            ? 'No image is made with AI'
                                            : 'Every image has an alternative text'
                                    }
                                    action={
                                        <Button variant="outline" asChild>
                                            <Link href={index()}>
                                                Show all images
                                            </Link>
                                        </Button>
                                    }
                                >
                                    New images that need a look appear here.
                                </EmptyState>
                            )}
                            <div className="flex flex-wrap justify-between gap-x-6 gap-y-1 border-t px-4 py-3 text-xs/4 text-muted-foreground">
                                <p className="inline-flex items-center gap-2">
                                    <ImageUp
                                        aria-hidden="true"
                                        className="size-3.5 shrink-0"
                                    />
                                    Drop images anywhere on this page to upload
                                    them.
                                </p>
                                <p id="formats">{formats}</p>
                            </div>
                        </ListCard>
                    )}

                    <Pagination list={media} label="Images" />
                </div>
            </Page>

            {dragging && (
                <Appear className="pointer-events-none absolute inset-2 z-10 rounded-lg border-2 border-dashed border-foreground bg-background/85">
                    <p className="sticky top-1/2 py-12 text-center text-base/6 font-semibold">
                        Drop the images to upload them
                    </p>
                </Appear>
            )}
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
                refuse('Not sent, because you did something else.');
                continue;
            }

            setProgress(`Uploading ${position + 1} of ${files.length}…`);

            if (file.size > maxBytes) {
                refuse(`The image must be ${size(maxBytes)} at most.`);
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
                                    'The upload did not finish. Check the list, then try again.',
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
                uploaded === 1
                    ? ' The other one is in the library.'
                    : ` The other ${uploaded} of ${files.length} are in the library.`;
        }

        setProgress('');
        setResult({
            // The notice above the list says it when one was refused.
            status:
                failed.length > 0
                    ? ''
                    : `${uploaded} of ${files.length} uploaded.`,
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

const credits = [
    {
        name: 'creator',
        label: 'Made by',
        hint: 'The person, such as the photographer.',
        maxLength: 255,
    },
    {
        name: 'credit',
        label: 'Name to credit',
        hint: 'An agency or a company, if any.',
        maxLength: 255,
    },
    {
        name: 'taken_on',
        label: 'Made on',
        hint: 'Shown only next to a name.',
        type: 'date',
    },
    {
        name: 'license_url',
        label: 'License',
        hint: 'The page that says how others may use it.',
        placeholder: 'https://',
        type: 'url',
        maxLength: 2048,
    },
] as const;

const madeBy: [string, string][] = [
    ['trainedAlgorithmicMedia', 'Made with AI'],
    ['compositeWithTrainedAlgorithmicMedia', 'Made in part with AI'],
    ['digitalCapture', 'A photo'],
    ['digitalCreation', 'Drawn or designed by a person'],
];

/** The mark on a picture, of those in the view "Made with AI": Media::OF_AI. */
const ofAi: Partial<Record<string, string>> = {
    trainedAlgorithmicMedia: 'Made with AI',
    compositeWithTrainedAlgorithmicMedia: 'In part with AI',
};

/** Those that a person chooses from, and the one that the file says when it is another. */
const sourceTypes = (own: string | null) =>
    own === null || madeBy.some(([type]) => type === own)
        ? madeBy
        : [...madeBy, [own, own] as [string, string]];

/** Written on the picture, so it has a ground and an edge of its own. */
const Mark = ({ children }: { children: ReactNode }) => (
    <span className="max-w-full rounded-full bg-card ring-1 ring-border">
        {children}
    </span>
);

function MediaTile({ item }: { item: MediaItem }) {
    const { flash } = usePage();
    const [open, setOpen] = useState(false);
    const [asking, setAsking] = useState(false);
    const [saving, setSaving] = useState(false);
    const [refused, setRefused] = useLastResult<Record<string, string>>();
    const reasons = useRef<HTMLDivElement>(null);
    const usedAt = flash.usedAt as Record<string, string> | undefined;
    const form = `image-${item.id}`;
    const ai = item.digital_source_type && ofAi[item.digital_source_type];

    return (
        <DetailSheet
            open={open}
            onOpenChange={(open) => {
                setOpen(open);
                setRefused(null);
            }}
            title={item.name}
            description={`${item.width} × ${item.height} pixels, ${size(item.size)}`}
            trigger={
                <button
                    type="button"
                    className="group relative block w-full rounded-lg text-left outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <img
                        src={item.thumbnail}
                        alt=""
                        loading="lazy"
                        className="aspect-square w-full rounded-lg border bg-muted object-contain transition-colors group-hover:border-input"
                    />
                    <span className="mt-2 block truncate text-sm/5 font-medium">
                        {item.name}
                    </span>
                    <span className="block text-xs/4 text-muted-foreground tabular-nums">
                        {item.width} × {item.height}, {size(item.size)}
                    </span>
                    <span className="absolute top-2 right-1 left-2 flex flex-col items-start gap-1">
                        {ai && (
                            <Mark>
                                <span className="flex h-6 items-center gap-1.5 px-2 text-xs font-medium">
                                    <Sparkles
                                        aria-hidden="true"
                                        className="size-3.5 shrink-0"
                                    />
                                    {ai}
                                </span>
                            </Mark>
                        )}
                        {!item.alt && (
                            <Mark>
                                <StatusBadge state="improve">
                                    No alternative text
                                </StatusBadge>
                            </Mark>
                        )}
                    </span>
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
                                Delete image
                            </Button>
                        }
                        title={`Delete “${item.name}”?`}
                        description="The file is deleted for good. An image that is in use is not deleted."
                        confirmLabel="Delete image"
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
                        Save
                    </Button>
                </>
            }
        >
            {refused && (
                <div
                    ref={reasons}
                    tabIndex={-1}
                    className="scroll-m-5 rounded-lg outline-none"
                >
                    <Refusal
                        title="Not deleted: the image is in use"
                        errors={Object.fromEntries(
                            Object.entries(refused).map(([key, message]) => [
                                key,
                                <>
                                    {message}{' '}
                                    {usedAt?.[key] && (
                                        <Link
                                            href={usedAt[key]}
                                            className="underline underline-offset-4"
                                        >
                                            Open the page
                                        </Link>
                                    )}
                                </>,
                            ]),
                        )}
                    />
                </div>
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
            <div className="border-t pt-4">
                <CopyField compact label="Path" value={item.src} />
            </div>
        </DetailSheet>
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
                                Alternative text
                                {!alt.trim() && (
                                    <span className="inline-flex items-center gap-1.5 text-xs/4 font-normal text-warning">
                                        <TriangleAlert
                                            aria-hidden="true"
                                            className="size-3.5"
                                        />
                                        Missing
                                    </span>
                                )}
                            </span>
                        }
                        hint="What the image shows, for people who cannot see it. A page can say something else."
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
                        label="How it was made"
                        hint="Read from the file when it says so. Google wants to know which pictures of products are of an AI, and the copy that sales channels get says it."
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
                                        Nobody said
                                    </SelectItem>
                                    {sourceTypes(item.digital_source_type).map(
                                        ([type, text]) => (
                                            <SelectItem key={type} value={type}>
                                                {text}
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
                                Credit
                            </p>
                            <p className="text-xs/4 text-pretty text-muted-foreground">
                                Shown under the image where the block says so. A
                                change here is a change on every page.
                            </p>
                        </div>
                        <div className="grid grid-cols-[repeat(auto-fit,minmax(min(11rem,100%),1fr))] items-start gap-x-4 gap-y-3">
                            {credits.map(({ name, label, hint, ...input }) => (
                                <FieldRow
                                    key={name}
                                    id={name}
                                    label={label}
                                    hint={hint}
                                    error={errors[name]}
                                >
                                    {(control) => (
                                        <Input
                                            {...control}
                                            {...input}
                                            name={name}
                                            defaultValue={item[name] ?? ''}
                                        />
                                    )}
                                </FieldRow>
                            ))}
                        </div>
                    </div>
                </>
            )}
        </Form>
    );
}

MediaLibrary.layout = {
    breadcrumbs: [
        {
            title: 'Media',
            href: index(),
        },
    ],
};

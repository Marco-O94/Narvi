import { Form, Head, Link, router } from '@inertiajs/react';
import { ImageUp, SearchX } from 'lucide-react';
import { useRef, useState } from 'react';
import type { DragEvent } from 'react';
import MediaController from '@/actions/App/Http/Controllers/Admin/MediaController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { CopyField } from '@/components/copy-field';
import { DetailSheet } from '@/components/detail-sheet';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import { AnimatedItem, AnimatedList, Appear } from '@/components/motion';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { Refusal } from '@/components/refusal';
import { StorageLinkAlert } from '@/components/storage-link-alert';
import { Toolbar } from '@/components/toolbar';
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
import { index } from '@/routes/admin/media';
import type { MediaItem, Paginated } from '@/types';

const size = (bytes: number) =>
    bytes < 1024 * 1024
        ? `${Math.ceil(bytes / 1024)} KB`
        : `${(bytes / 1024 / 1024).toFixed(1)} MB`;

const holdsFiles = (event: DragEvent) =>
    event.dataTransfer.types.includes('Files');

export default function MediaLibrary({
    media,
    linked,
    maxBytes,
}: {
    media: Paginated<MediaItem>;
    linked: boolean;
    maxBytes: number;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [dragging, setDragging] = useState(false);
    const { status, uploading, errors, upload } = useUpload(maxBytes);

    const notice = `JPEG, PNG, WebP, GIF or AVIF, ${size(maxBytes)} at most each. Anyone with the address can see an image, with the information the camera stored in it, such as the place.`;
    const isEmpty = media.data.length === 0 && media.search === '';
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
                        isEmpty
                            ? 'The images of your pages.'
                            : `${media.total} ${media.total === 1 ? 'image' : 'images'}${media.search && ' found'}`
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
                                aria-describedby="upload-notice"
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
                    <Toolbar>
                        <ListSearch
                            list={media}
                            label="Search by file name or alternative text"
                        />
                    </Toolbar>

                    <p role="status" className="text-sm/6 empty:sr-only">
                        {status}
                    </p>
                    <Refusal title="Not uploaded" errors={errors} />

                    {media.data.length > 0 ? (
                        <>
                            <p
                                id="upload-notice"
                                className="max-w-prose text-xs/5 text-muted-foreground"
                            >
                                {notice}
                            </p>
                            <AnimatedList className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
                                {media.data.map((item) => (
                                    <AnimatedItem
                                        key={item.id}
                                        className="min-w-0"
                                    >
                                        <MediaTile item={item} />
                                    </AnimatedItem>
                                ))}
                            </AnimatedList>
                        </>
                    ) : media.search ? (
                        <EmptyState
                            icon={SearchX}
                            title="No image matches the search"
                            action={
                                <Button variant="outline" asChild>
                                    <Link href={index()}>Clear search</Link>
                                </Button>
                            }
                        />
                    ) : (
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
                            <p id="upload-notice">{notice}</p>
                        </EmptyState>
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
    const [status, setStatus] = useState('');
    const [uploading, setUploading] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    /** One request per file: a refused file does not stop the others, and PHP limits the size of a request. */
    const upload = async (files: File[]) => {
        const refused: Record<string, string> = {};
        let uploaded = 0;
        let stopped = false;

        setErrors({});
        setUploading(true);

        for (const [position, file] of files.entries()) {
            const refuse = (message: string) => {
                refused[position] = `${file.name}: ${message}`;
            };

            // Another visit took over, maybe to another page: one more upload would bring the user back here.
            if (stopped) {
                refuse('Not sent, because you did something else.');
                continue;
            }

            setStatus(`Uploading ${position + 1} of ${files.length}…`);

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

        setErrors(refused);
        setUploading(false);
        setStatus(`${uploaded} of ${files.length} uploaded.`);
    };

    return { status, uploading, errors, upload };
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
        hint: 'An agency or a company, when there is one to name.',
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
        hint: 'The address of the page that says how others may use the image. It starts with https://.',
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

/** Those that a person chooses from, and the one that the file says when it is another. */
const sourceTypes = (own: string | null) =>
    own === null || madeBy.some(([type]) => type === own)
        ? madeBy
        : [...madeBy, [own, own] as [string, string]];

function MediaTile({ item }: { item: MediaItem }) {
    const [open, setOpen] = useState(false);
    const [sourceType, setSourceType] = useState(
        item.digital_source_type ?? '',
    );

    return (
        <DetailSheet
            open={open}
            onOpenChange={setOpen}
            title={item.name}
            description={`${item.width} × ${item.height} pixels, ${size(item.size)}`}
            trigger={
                <button
                    type="button"
                    className="group w-full rounded-lg text-left outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <img
                        src={item.thumbnail}
                        alt=""
                        loading="lazy"
                        className="aspect-[4/3] w-full rounded-lg border bg-muted object-contain transition-[border-color,box-shadow] group-hover:border-foreground/25 group-hover:shadow-raised"
                    />
                    <span className="mt-2 block truncate text-sm/5 font-medium">
                        {item.name}
                    </span>
                    <span className="block text-xs/5 text-muted-foreground">
                        {item.width} × {item.height}
                    </span>
                    {!item.alt && (
                        <span className="block text-xs/5 text-warning">
                            No alternative text
                        </span>
                    )}
                </button>
            }
            footer={
                <ConfirmDialog
                    trigger={
                        <Button
                            variant="ghost"
                            className="text-danger hover:bg-danger-soft hover:text-danger"
                        >
                            Delete image
                        </Button>
                    }
                    title={`Delete “${item.name}”?`}
                    description="The file is deleted for good. An image that is in use is not deleted."
                    confirmLabel="Delete image"
                    form={{
                        ...MediaController.destroy.form(item.id),
                        onSuccess: () => setOpen(false),
                    }}
                />
            }
        >
            <img
                src={item.src}
                alt={item.alt ?? ''}
                className="max-h-72 w-full rounded-lg border bg-muted object-contain"
            />

            <Form
                {...MediaController.update.form(item.id)}
                options={{ preserveScroll: true }}
                className="space-y-3"
            >
                {({ processing, errors }) => (
                    <>
                        <FieldRow
                            id="alt"
                            label="Alternative text"
                            hint="What the image shows, for people who cannot see it. A page can say something else."
                            error={errors.alt}
                        >
                            {(control) => (
                                <Textarea
                                    {...control}
                                    name="alt"
                                    rows={3}
                                    maxLength={1000}
                                    defaultValue={item.alt ?? ''}
                                />
                            )}
                        </FieldRow>
                        <fieldset className="space-y-3">
                            <legend className="text-sm/5 font-medium">
                                Credit
                            </legend>
                            <p className="text-xs/5 text-pretty text-muted-foreground">
                                Shown under the image where the block says so. A
                                change here is a change on every page.
                            </p>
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
                        </fieldset>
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
                                    <SelectTrigger
                                        {...control}
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="-">
                                            Nobody said
                                        </SelectItem>
                                        {sourceTypes(
                                            item.digital_source_type,
                                        ).map(([type, text]) => (
                                            <SelectItem key={type} value={type}>
                                                {text}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            )}
                        </FieldRow>
                        <input
                            type="hidden"
                            name="digital_source_type"
                            value={sourceType}
                        />
                        <Button disabled={processing}>Save</Button>
                    </>
                )}
            </Form>

            <CopyField label="Path" value={item.src} />
        </DetailSheet>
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

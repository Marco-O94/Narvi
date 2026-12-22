import { Form, Head, router } from '@inertiajs/react';
import { useState } from 'react';
import type { ChangeEvent } from 'react';
import { toast } from 'sonner';
import MediaController from '@/actions/App/Http/Controllers/Admin/MediaController';
import InputError from '@/components/input-error';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { ListSearch, Pagination } from '@/components/pagination';
import { StorageLinkAlert } from '@/components/storage-link-alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Violations } from '@/components/violations';
import { useClipboard } from '@/hooks/use-clipboard';
import { index } from '@/routes/admin/media';
import type { MediaItem, Paginated } from '@/types';

const size = (bytes: number) =>
    bytes < 1024 * 1024
        ? `${Math.ceil(bytes / 1024)} KB`
        : `${(bytes / 1024 / 1024).toFixed(1)} MB`;

export default function MediaLibrary({
    media,
    linked,
    maxBytes,
}: {
    media: Paginated<MediaItem>;
    linked: boolean;
    maxBytes: number;
}) {
    return (
        <>
            <Head title="Media" />

            <div className="space-y-6 p-4">
                <h1 className="text-xl font-semibold tracking-tight">Media</h1>

                {!linked && <StorageLinkAlert />}

                <Upload maxBytes={maxBytes} />

                <ListSearch
                    list={media}
                    label="Search by file name or alternative text"
                />

                {media.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {media.search
                            ? 'No image matches the search.'
                            : 'No images yet.'}
                    </p>
                ) : (
                    <AnimatedList className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        {media.data.map((item) => (
                            <AnimatedItem key={item.id} className="min-w-0">
                                <MediaCard item={item} />
                            </AnimatedItem>
                        ))}
                    </AnimatedList>
                )}

                <Pagination list={media} label="Images" />
            </div>
        </>
    );
}

function Upload({ maxBytes }: { maxBytes: number }) {
    const [status, setStatus] = useState('');
    const [uploading, setUploading] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    /** One request per file: a refused file does not stop the others, and PHP limits the size of a request. */
    const upload = async ({ target }: ChangeEvent<HTMLInputElement>) => {
        const files = [...(target.files ?? [])];
        const refused: Record<string, string> = {};
        let uploaded = 0;
        let stopped = false;

        target.value = '';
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

    return (
        <div className="space-y-3 rounded-lg border p-4">
            <Label htmlFor="files">Upload images</Label>
            <Input
                id="files"
                type="file"
                multiple
                accept="image/jpeg,image/png,image/webp,image/gif,image/avif"
                disabled={uploading}
                onChange={(event) => void upload(event)}
                className="max-w-sm"
                aria-describedby="files-hint files-errors"
            />
            <p id="files-hint" className="text-sm text-muted-foreground">
                JPEG, PNG, WebP, GIF or AVIF, {size(maxBytes)} at most each.
                Anyone with the address can see an image, with the information
                the camera stored in it, such as the place.
            </p>
            <p role="status" className="text-sm">
                {status}
            </p>
            <Violations
                id="files-errors"
                title="Not uploaded:"
                errors={errors}
            />
        </div>
    );
}

function MediaCard({ item }: { item: MediaItem }) {
    const [, copy] = useClipboard();
    const field = `alt-${item.id}`;

    return (
        <article
            aria-label={item.name}
            className="space-y-3 rounded-lg border p-3"
        >
            <img
                src={item.thumbnail}
                alt={item.alt ?? ''}
                loading="lazy"
                className="aspect-video w-full rounded-md bg-muted object-contain"
            />
            <div>
                <h2 className="truncate text-sm font-medium" title={item.name}>
                    {item.name}
                </h2>
                <p className="text-xs text-muted-foreground">
                    {item.width} × {item.height}, {size(item.size)}
                </p>
            </div>

            <Form
                {...MediaController.update.form(item.id)}
                options={{ preserveScroll: true }}
                className="grid gap-2"
            >
                {({ processing, errors }) => (
                    <>
                        <Label htmlFor={field}>Alternative text</Label>
                        <div className="flex gap-2">
                            <Input
                                id={field}
                                name="alt"
                                defaultValue={item.alt ?? ''}
                                maxLength={1000}
                                aria-invalid={Boolean(errors.alt)}
                                aria-describedby={`${field}-error`}
                            />
                            <Button
                                variant="outline"
                                disabled={processing}
                                aria-label={`Save the alternative text of ${item.name}`}
                            >
                                Save
                            </Button>
                        </div>
                        <InputError
                            id={`${field}-error`}
                            message={errors.alt}
                        />
                    </>
                )}
            </Form>

            <div className="flex flex-wrap gap-2">
                <Button
                    size="sm"
                    variant="outline"
                    aria-label={`Copy path of ${item.name}`}
                    onClick={async () => {
                        if (await copy(item.src)) {
                            toast.success('Path copied.');
                        } else {
                            // The clipboard needs HTTPS.
                            toast.error(`Could not copy. Path: ${item.src}`);
                        }
                    }}
                >
                    Copy path
                </Button>
                <DeleteMedia item={item} />
            </div>
        </article>
    );
}

function DeleteMedia({ item }: { item: MediaItem }) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    size="sm"
                    variant="ghost"
                    aria-label={`Delete ${item.name}`}
                >
                    Delete
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle className="wrap-anywhere">
                    Delete “{item.name}”?
                </DialogTitle>
                <DialogDescription>
                    The file is deleted for good. An image that is in use is not
                    deleted.
                </DialogDescription>
                <Form
                    {...MediaController.destroy.form(item.id)}
                    options={{ preserveScroll: true }}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <Violations title="Not deleted." errors={errors} />
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    Delete image
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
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

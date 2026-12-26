import { useHttp } from '@inertiajs/react';
import { ImageUp } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import MediaController from '@/actions/App/Http/Controllers/Admin/MediaController';
import { Library } from '@/components/blocks/library';
import InputError from '@/components/input-error';
import { imageFiles, MediaPicture } from '@/components/media-picture';
import { StorageLinkAlert } from '@/components/storage-link-alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/t';
import { library } from '@/routes/admin/media';
import type { MediaItem, Paginated } from '@/types';

type OnPick = (src: string, alt: string | null) => void;

/** The address of an image: typed, or chosen from the media library. */
export function ImageInput({
    label,
    onPick,
    ...input
}: ComponentProps<typeof Input> & { label: string; onPick: OnPick }) {
    const [open, setOpen] = useState(false);

    return (
        <div className="flex flex-wrap items-center gap-2">
            {/^(\/|https?:)/.test(String(input.value)) && (
                <img
                    // Another address may work where the last one did not.
                    key={String(input.value)}
                    src={String(input.value)}
                    alt=""
                    className="h-16 w-24 rounded-md border bg-muted object-contain"
                />
            )}
            <Input {...input} type="text" className="min-w-40 flex-1" />
            <ImageDialog
                open={open}
                onOpenChange={setOpen}
                onPick={onPick}
                trigger={
                    <Button
                        type="button"
                        variant="outline"
                        aria-label={t('Choose :name from the library', {
                            name: label,
                        })}
                    >
                        {t('Choose')}
                    </Button>
                }
            />
        </div>
    );
}

/** Asks for an image of the media library. */
export function ImageDialog({
    trigger,
    open,
    onOpenChange,
    onPick,
}: {
    trigger?: ReactNode;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onPick: OnPick;
}) {
    const pick: OnPick = (src, alt) => {
        onPick(src, alt);
        onOpenChange(false);
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            {trigger && <DialogTrigger asChild>{trigger}</DialogTrigger>}
            <DialogContent
                aria-describedby={undefined}
                className="sm:max-w-3xl"
            >
                <DialogTitle>{t('Choose an image')}</DialogTitle>
                <Upload onPick={pick} />
                <Images onPick={pick} />
            </DialogContent>
        </Dialog>
    );
}

/** Uploads one image and chooses it. Closing the window before the answer chooses nothing. */
function Upload({ onPick }: { onPick: OnPick }) {
    const input = useRef<HTMLInputElement>(null);
    const [refused, setRefused] = useState('');
    const { submit, transform, cancel, processing } = useHttp<
        { file: File | null },
        { image: MediaItem }
    >({ file: null });

    useEffect(() => cancel, [cancel]);

    const upload = (file: File) => {
        setRefused('');
        transform(() => ({ file }));
        const fail = () =>
            setRefused(
                t(
                    'The upload did not finish. The file may be larger than the server takes.',
                ),
            );
        submit(MediaController.store(), {
            onSuccess: ({ image }) => onPick(image.src, image.alt),
            onError: (errors) => setRefused(Object.values(errors)[0]),
            onHttpException: fail,
            onNetworkError: fail,
        }).catch(() => {
            // Said above, or the window was closed.
        });
    };

    return (
        <div className="space-y-2">
            <div className="flex justify-end">
                <input
                    ref={input}
                    type="file"
                    hidden
                    aria-label={t('Image to upload')}
                    accept={imageFiles}
                    onChange={({ target }) => {
                        const file = target.files?.[0];
                        target.value = '';

                        if (file) {
                            upload(file);
                        }
                    }}
                />
                <Button
                    type="button"
                    variant="outline"
                    disabled={processing}
                    onClick={() => input.current?.click()}
                >
                    <ImageUp aria-hidden="true" />
                    {t(processing ? 'Uploading…' : 'Upload an image')}
                </Button>
            </div>
            {refused && (
                <div role="alert">
                    <InputError message={refused} />
                </div>
            )}
        </div>
    );
}

type Loaded = { linked: boolean; media: Paginated<MediaItem> };

const Images = ({ onPick }: { onPick: OnPick }) => (
    <Library<Loaded>
        label={t('Images')}
        hint={t('Search by file name or alternative text')}
        empty={{
            search: t('No image matches the search.'),
            all: t('No images yet. Upload the first one.'),
        }}
        address={(search) =>
            library.url(search ? { query: { search } } : undefined)
        }
        listOf={({ media }) => media}
    >
        {({ linked, media }) => (
            <>
                {!linked && <StorageLinkAlert />}
                <ul className="grid grid-cols-2 gap-x-3 gap-y-4 sm:grid-cols-4">
                    {media.data.map((item) => (
                        <li key={item.id} className="min-w-0">
                            <button
                                type="button"
                                // What is not all in sight: a long name, and what the picture shows.
                                title={[item.name, item.alt]
                                    .filter(Boolean)
                                    .join('\n')}
                                onClick={() => onPick(item.src, item.alt)}
                                className="group relative block w-full rounded-lg text-left outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            >
                                <MediaPicture item={item} />
                            </button>
                        </li>
                    ))}
                </ul>
            </>
        )}
    </Library>
);

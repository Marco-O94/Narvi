import { useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { Library } from '@/components/blocks/library';
import { StorageLinkAlert } from '@/components/storage-link-alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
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
                        aria-label={`Choose ${label} from the library`}
                    >
                        Choose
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
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            {trigger && <DialogTrigger asChild>{trigger}</DialogTrigger>}
            <DialogContent className="sm:max-w-3xl">
                <DialogTitle>Choose an image</DialogTitle>
                <DialogDescription>
                    The images uploaded on the Media page.
                </DialogDescription>
                <Images
                    onPick={(src, alt) => {
                        onPick(src, alt);
                        onOpenChange(false);
                    }}
                />
            </DialogContent>
        </Dialog>
    );
}

type Loaded = { linked: boolean; media: Paginated<MediaItem> };

const Images = ({ onPick }: { onPick: OnPick }) => (
    <Library<Loaded>
        label="Images"
        hint="File name or alternative text"
        empty={{
            search: 'No image matches the search.',
            all: 'No images yet. Upload one on the Media page.',
        }}
        address={(search) =>
            library.url(search ? { query: { search } } : undefined)
        }
        listOf={({ media }) => media}
    >
        {({ linked, media }) => (
            <>
                {!linked && <StorageLinkAlert />}
                <ul className="grid max-h-[50svh] grid-cols-2 gap-3 overflow-auto p-1 sm:grid-cols-4">
                    {media.data.map(({ id, src, thumbnail, name, alt }) => (
                        <li key={id}>
                            <button
                                type="button"
                                title={name}
                                onClick={() => onPick(src, alt)}
                                className="block w-full overflow-hidden rounded-lg border bg-muted transition-colors outline-none hover:border-foreground/40 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            >
                                <img
                                    src={thumbnail}
                                    alt={alt ?? name}
                                    loading="lazy"
                                    className="aspect-square w-full object-contain text-xs"
                                />
                            </button>
                        </li>
                    ))}
                </ul>
            </>
        )}
    </Library>
);

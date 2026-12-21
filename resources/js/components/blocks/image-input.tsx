import { useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { ComponentProps } from 'react';
import InputError from '@/components/input-error';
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
import type { MediaItem } from '@/types';

type OnPick = (src: string, alt: string | null) => void;

/** The address of an image: typed, or chosen from the media library. */
export function ImageInput({
    label,
    onPick,
    ...input
}: ComponentProps<typeof Input> & { label: string; onPick: OnPick }) {
    const [open, setOpen] = useState(false);

    return (
        <div className="flex flex-wrap gap-2">
            <Input {...input} type="text" className="min-w-40 flex-1" />
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogTrigger asChild>
                    <Button
                        type="button"
                        variant="outline"
                        aria-label={`Choose ${label} from the library`}
                    >
                        Choose
                    </Button>
                </DialogTrigger>
                <DialogContent className="sm:max-w-3xl">
                    <DialogTitle>Choose an image</DialogTitle>
                    <DialogDescription>
                        The images uploaded on the Media page.
                    </DialogDescription>
                    <Library
                        onPick={(src, alt) => {
                            onPick(src, alt);
                            setOpen(false);
                        }}
                    />
                </DialogContent>
            </Dialog>
        </div>
    );
}

function Library({ onPick }: { onPick: OnPick }) {
    const { submit } = useHttp<
        Record<string, never>,
        { linked: boolean; media: MediaItem[] }
    >({});
    const [loaded, setLoaded] = useState<{
        linked: boolean;
        media: MediaItem[];
    } | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        submit(library())
            .then(setLoaded)
            .catch(() => setFailed(true));
        // The functions of useHttp change on every render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    if (failed) {
        return (
            <div role="alert">
                <InputError message="The library could not be loaded. Check your connection and that you are still signed in." />
            </div>
        );
    }

    if (!loaded) {
        return (
            <p role="status" className="text-sm text-muted-foreground">
                Loading…
            </p>
        );
    }

    return (
        <>
            {!loaded.linked && <StorageLinkAlert />}
            {loaded.media.length === 0 && (
                <p className="text-sm text-muted-foreground">
                    No images yet. Upload one on the Media page.
                </p>
            )}
            <ul className="grid max-h-[60svh] grid-cols-2 gap-3 overflow-auto p-1 sm:grid-cols-4">
                {loaded.media.map(({ id, src, name, alt }) => (
                    <li key={id}>
                        <button
                            type="button"
                            title={name}
                            onClick={() => onPick(src, alt)}
                            className="block w-full overflow-hidden rounded-md border bg-muted outline-none hover:border-foreground focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            <img
                                src={src}
                                alt={alt ?? name}
                                loading="lazy"
                                className="aspect-square w-full object-contain text-xs"
                            />
                        </button>
                    </li>
                ))}
            </ul>
        </>
    );
}

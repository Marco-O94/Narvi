import { useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { ComponentProps } from 'react';
import InputError from '@/components/input-error';
import { Pagination } from '@/components/pagination';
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

type Loaded = { linked: boolean; media: Paginated<MediaItem> };

function Library({ onPick }: { onPick: OnPick }) {
    const { submit, processing } = useHttp<Record<string, never>, Loaded>({});
    const [loaded, setLoaded] = useState<Loaded | null>(null);
    const [failed, setFailed] = useState(false);
    const [search, setSearch] = useState('');

    const load = (url: string) => {
        setFailed(false);
        submit({ url, method: 'get' })
            .then(setLoaded)
            .catch(() => setFailed(true));
    };
    const find = () => load(library.url({ query: { search } }));

    useEffect(() => {
        load(library.url());
        // The functions of useHttp change on every render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <>
            {/* Not a form: its submit would reach the form of the editor. */}
            <div role="search" className="flex gap-2">
                <Input
                    type="search"
                    value={search}
                    maxLength={255}
                    aria-label="Search by file name or alternative text"
                    placeholder="File name or alternative text"
                    onChange={(event) => setSearch(event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            event.preventDefault();

                            if (!processing) {
                                find();
                            }
                        }
                    }}
                />
                <Button
                    type="button"
                    variant="outline"
                    disabled={processing}
                    onClick={find}
                >
                    Search
                </Button>
            </div>

            {failed && (
                <div role="alert">
                    <InputError message="The library could not be loaded. Check your connection and that you are still signed in." />
                </div>
            )}
            <p
                role="status"
                className="text-sm text-muted-foreground empty:hidden"
            >
                {processing && 'Loading…'}
                {!processing &&
                    !failed &&
                    loaded?.media.data.length === 0 &&
                    (loaded.media.search
                        ? 'No image matches the search.'
                        : 'No images yet. Upload one on the Media page.')}
            </p>

            {loaded && !failed && (
                <>
                    {!loaded.linked && <StorageLinkAlert />}
                    <ul className="grid max-h-[50svh] grid-cols-2 gap-3 overflow-auto p-1 sm:grid-cols-4">
                        {loaded.media.data.map(
                            ({ id, src, thumbnail, name, alt }) => (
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
                            ),
                        )}
                    </ul>
                    <Pagination
                        list={loaded.media}
                        label="Images"
                        onSelect={(url) => !processing && load(url)}
                    />
                </>
            )}
        </>
    );
}

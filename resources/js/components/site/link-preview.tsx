import { ImageOff } from 'lucide-react';
import type { ReactNode } from 'react';

/** What others show of the site: a search engine, and a chat or a social network where someone shares a link. */
export function LinkPreview({
    name,
    description,
    image,
    hidden,
}: {
    name: string;
    description: string;
    image: string;
    /** Search engines are asked to leave the site out. */
    hidden: boolean;
}) {
    // Never drawn on the server: the screen opens on another section.
    const { host } = window.location;

    return (
        <div className="space-y-6">
            <Example title="In search results">
                {hidden ? (
                    <p className="p-5 text-sm/6 text-pretty text-muted-foreground">
                        Search engines are asked to leave the whole site out, so
                        there is no result to show.
                    </p>
                ) : (
                    <div className="space-y-1 p-5 wrap-anywhere">
                        <p className="text-xs/5 text-muted-foreground">
                            {host}
                        </p>
                        <p className="text-lg/7 font-medium">{name}</p>
                        <p className="line-clamp-3 text-sm/6 text-muted-foreground">
                            {description ||
                                'Without a description, search engines choose some text of the page.'}
                        </p>
                    </div>
                )}
            </Example>
            <Example title="When someone shares a link">
                <div className="flex aspect-[1200/630] items-center justify-center border-b bg-muted text-muted-foreground">
                    {/^(\/|https?:)/.test(image) ? (
                        <img
                            // Another address may work where the last one did not.
                            key={image}
                            src={image}
                            alt=""
                            className="size-full object-cover"
                        />
                    ) : (
                        <p className="flex flex-col items-center gap-2 text-sm/6">
                            <ImageOff aria-hidden="true" className="size-6" />
                            No share image
                        </p>
                    )}
                </div>
                <div className="space-y-1 px-5 py-4 wrap-anywhere">
                    <p className="text-xs/5 text-muted-foreground">{host}</p>
                    <p className="text-sm/5 font-medium">{name}</p>
                    {description && (
                        <p className="line-clamp-2 text-sm/6 text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
            </Example>
        </div>
    );
}

function Example({ title, children }: { title: string; children: ReactNode }) {
    return (
        <figure className="space-y-2">
            <figcaption className="text-sm/5 font-medium">{title}</figcaption>
            <div className="overflow-hidden rounded-lg border bg-card">
                {children}
            </div>
        </figure>
    );
}

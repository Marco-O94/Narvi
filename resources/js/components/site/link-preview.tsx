import { ImageOff } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { t } from '@/lib/t';
import { cn } from '@/lib/utils';

/** What others show of the site: a search engine, and a chat or a social network where someone shares a link. */
export function LinkPreview({
    address,
    name,
    shared = name,
    description,
    image,
    hidden,
    compact = false,
}: {
    /** Where the page is, without https://. */
    address: string;
    /** The title of the search result. */
    name: string;
    /** The title of a shared link, when it is another one. */
    shared?: string;
    description: string;
    image: string;
    /** Search engines are asked to leave the page, or the whole site, out. */
    hidden: boolean;
    /** One of the two at a time, in little room. */
    compact?: boolean;
}) {
    const [isShared, setShared] = useState(false);

    const result = (
        <>
            {hidden ? (
                <p
                    className={cn(
                        'text-sm/6 text-pretty text-muted-foreground',
                        compact ? 'p-3' : 'p-5',
                    )}
                >
                    {t(
                        'Search engines are asked to leave this out, so there is no result to show.',
                    )}
                </p>
            ) : (
                <div
                    className={cn(
                        'space-y-1 wrap-anywhere',
                        compact ? 'p-3' : 'p-5',
                    )}
                >
                    <p className="text-xs/5 text-muted-foreground">{address}</p>
                    <p
                        className={cn(
                            'font-medium',
                            compact ? 'text-base/6' : 'text-lg/7',
                        )}
                    >
                        {name}
                    </p>
                    <p className="line-clamp-3 text-sm/6 text-muted-foreground">
                        {description ||
                            t(
                                'Without a description, search engines choose some text of the page.',
                            )}
                    </p>
                </div>
            )}
        </>
    );

    const link = (
        <>
            <div
                className={cn(
                    'flex aspect-[1200/630] items-center justify-center bg-muted text-muted-foreground',
                    !compact && 'border-b',
                )}
            >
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
                        {t('No share image')}
                    </p>
                )}
            </div>
            <div
                className={cn(
                    'space-y-1 wrap-anywhere',
                    compact ? 'p-3' : 'px-5 py-4',
                )}
            >
                <p className="text-xs/5 text-muted-foreground">{address}</p>
                <p className="text-sm/5 font-medium">{shared}</p>
                {description && (
                    <p className="line-clamp-2 text-sm/6 text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
        </>
    );

    if (compact) {
        return (
            <div className="overflow-hidden rounded-md border bg-card">
                <div
                    role="group"
                    aria-label={t('What to show')}
                    className="flex border-b"
                >
                    {[false, true].map((shared) => (
                        <button
                            key={String(shared)}
                            type="button"
                            aria-pressed={isShared === shared}
                            onClick={() => setShared(shared)}
                            className="relative h-9 flex-1 text-sm/5 font-medium text-muted-foreground outline-none after:absolute after:inset-x-3 after:bottom-0 after:hidden after:h-0.5 after:bg-primary hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset aria-pressed:text-foreground aria-pressed:after:block"
                        >
                            {t(shared ? 'When shared' : 'In search')}
                        </button>
                    ))}
                </div>
                {isShared ? link : result}
            </div>
        );
    }

    return (
        <div className="space-y-6">
            <Example title={t('In search results')}>{result}</Example>
            <Example title={t('When someone shares a link')}>{link}</Example>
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

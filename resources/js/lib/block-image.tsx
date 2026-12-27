import { createContext, useContext } from 'react';
import type { ComponentProps } from 'react';
import { safeUrl } from '@/lib/safe-url';

/** What the server knows about the images of the media library that a page uses, by address. */
export type BlockImages = Record<
    string,
    {
        width: number;
        height: number;
        variants: { src: string; width: number }[];
        /** Of the first image of a page, when its block says how tall it is drawn: the "sizes" that the server preloads it with. */
        sizes?: string;
        /** Missing where nobody wrote who made the image. */
        credit?: {
            text: string | null;
            creator: string | null;
            /** "2025-06-01", and the same in the language of the site. */
            date: string | null;
            day: string | null;
            license: string | null;
        };
    }
>;

/** Set by the public site. Empty in previews and fixtures, where every image is loaded from its own address. */
export const BlockImagesContext = createContext<BlockImages>({});

/** The address of the image that a visitor sees first, set by the public site: see Site\PageController. */
export const LeadImageContext = createContext<string | null>(null);

/**
 * The one way for a block to show an image: the value of a prop with "format": "image". When the media library has
 * smaller copies of it, the browser downloads the one that fits.
 */
export function BlockImage({
    src,
    alt,
    className,
    frame,
    opened = false,
    sizes,
    ...own
}: {
    src: string;
    alt: string;
    className?: string;
    /** Width divided by height of the frame, when the image is cropped to fill one. */
    frame?: number;
    /** For an image that the visitor asked to see large, in a window that opens. */
    opened?: boolean;
    /** The width at which the image is drawn, for who knows it better than the browser. */
    sizes?: string;
} & Pick<
    ComponentProps<'img'>,
    | 'id'
    | 'lang'
    | 'ref'
    | 'role'
    | 'aria-hidden'
    | 'aria-label'
    | 'aria-labelledby'
    | 'aria-describedby'
>) {
    const images = useContext(BlockImagesContext);
    const isLead = useContext(LeadImageContext) === src;
    const image = Object.hasOwn(images, src) ? images[src] : undefined;
    // The browser compares these widths with that of the frame, so what is cropped at the sides does not count. For the first
    // image it does: the server preloads it without knowing the frame, and other widths could download a second file.
    const shown =
        image && frame && !isLead
            ? Math.min(1, (frame * image.height) / image.width)
            : 1;

    return (
        <img
            {...own}
            {...(image?.variants.length && {
                srcSet: image.variants
                    .map(
                        ({ src, width }) =>
                            `${src} ${Math.ceil(width * shown)}w`,
                    )
                    .join(', '),
                // The width the image has on the page, or that of the window in a browser without "auto". An opened image has
                // no width of its own on the page: it takes the one written here.
                sizes:
                    // The first image was chosen for the whole window: never a smaller one after it.
                    (sizes && (isLead ? `max(100vw, ${sizes})` : sizes)) ??
                    (opened
                        ? `min(100vw, ${image.width}px)`
                        : isLead
                          ? (image.sizes ?? '100vw')
                          : 'auto, 100vw'),
            })}
            // After "srcSet", or some browsers start to download the original.
            src={src}
            alt={alt}
            width={image?.width}
            height={image?.height}
            loading={isLead || opened ? undefined : 'lazy'}
            fetchPriority={isLead ? 'high' : undefined}
            decoding="async"
            className={className}
        />
    );
}

/**
 * Who made an image and when, as the media library says, for people and for search engines. Nothing when it does not say.
 *
 * @see https://developers.google.com/search/docs/appearance/structured-data/image-license-metadata
 */
export function ImageCredit({ src }: { src: string }) {
    const images = useContext(BlockImagesContext);
    const credit = Object.hasOwn(images, src) ? images[src].credit : undefined;

    if (!credit) {
        return null;
    }

    const { text, creator, date, day, license } = credit;
    const names = (
        <>
            {creator && (
                <span
                    itemProp="creator"
                    itemScope
                    itemType="https://schema.org/Person"
                >
                    <span itemProp="name">{creator}</span>
                </span>
            )}
            {creator && text && ' / '}
            {text && <span itemProp="creditText">{text}</span>}
        </>
    );

    return (
        <p
            itemScope
            itemType="https://schema.org/ImageObject"
            className="mt-2 text-xs/5 wrap-break-word text-current/80"
        >
            <link itemProp="contentUrl" href={src} />
            {license ? (
                <a
                    itemProp="license"
                    rel="license noopener"
                    href={safeUrl(license)}
                    className="underline underline-offset-4"
                >
                    {names}
                </a>
            ) : (
                names
            )}
            {date && (
                <>
                    {', '}
                    <time itemProp="dateCreated" dateTime={date}>
                        {day}
                    </time>
                </>
            )}
        </p>
    );
}

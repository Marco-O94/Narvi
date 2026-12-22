import { createContext, useContext } from 'react';

/** What the server knows about the images of the media library that a page uses, by address. */
export type BlockImages = Record<
    string,
    {
        width: number;
        height: number;
        variants: { src: string; width: number }[];
    }
>;

/** Set by the public site. Empty in previews and fixtures, where every image is loaded from its own address. */
export const BlockImagesContext = createContext<BlockImages>({});

/**
 * The one way for a block to show an image: the value of a prop with "format": "image". When the media library has
 * smaller copies of it, the browser downloads the one that fits.
 */
export function BlockImage({
    src,
    alt,
    className,
    frame,
}: {
    src: string;
    alt: string;
    className?: string;
    /** Width divided by height of the frame, when the image is cropped to fill one. */
    frame?: number;
}) {
    const images = useContext(BlockImagesContext);
    const image = Object.hasOwn(images, src) ? images[src] : undefined;
    // The browser compares these widths with that of the frame, so what is cropped at the sides does not count.
    const shown =
        image && frame ? Math.min(1, (frame * image.height) / image.width) : 1;

    return (
        <img
            {...(image?.variants.length && {
                srcSet: image.variants
                    .map(
                        ({ src, width }) =>
                            `${src} ${Math.ceil(width * shown)}w`,
                    )
                    .join(', '),
                // The width the image has on the page, or that of the window in a browser without "auto".
                sizes: 'auto, 100vw',
            })}
            // After "srcSet", or some browsers start to download the original.
            src={src}
            alt={alt}
            width={image?.width}
            height={image?.height}
            loading="lazy"
            decoding="async"
            className={className}
        />
    );
}

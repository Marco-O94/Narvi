/** An uploaded image. */
export type MediaItem = {
    id: number;
    src: string;
    /** A smaller copy, or the image itself while it has none. */
    thumbnail: string;
    name: string;
    alt: string | null;
    size: number;
    width: number;
    height: number;
};

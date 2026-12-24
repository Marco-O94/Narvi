/** An uploaded image. */
export type MediaItem = {
    id: number;
    src: string;
    /** A smaller copy, or the image itself while it has none. */
    thumbnail: string;
    name: string;
    alt: string | null;
    creator: string | null;
    credit: string | null;
    /** "2025-06-01" */
    taken_on: string | null;
    license_url: string | null;
    size: number;
    width: number;
    height: number;
};

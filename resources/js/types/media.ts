/** An uploaded image. */
export type MediaItem = {
    id: number;
    src: string;
    name: string;
    alt: string | null;
    size: number;
    width: number;
    height: number;
};

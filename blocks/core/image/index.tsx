import { BlockImage, ImageCredit } from '@/lib/block-image';
import { BlockText } from '@/lib/block-text';
import { own } from '@/lib/own';

const aspects = {
    wide: 'aspect-video w-full object-cover',
    landscape: 'aspect-4/3 w-full object-cover',
    square: 'aspect-square w-full object-cover',
    portrait: 'aspect-3/4 w-full object-cover',
    original: 'h-auto max-w-full',
};

const frames = {
    wide: 16 / 9,
    landscape: 4 / 3,
    square: 1,
    portrait: 3 / 4,
    original: undefined,
};

const corners = {
    none: '',
    md: 'rounded-lg',
    full: 'max-w-48 rounded-full',
};

const zoomed =
    'transition-transform duration-500 ease-out motion-safe:hover:scale-105';

type Props = {
    src: string;
    alt: string;
    caption?: string;
    aspect?: keyof typeof aspects;
    rounded?: keyof typeof corners;
    hover?: 'none' | 'zoom';
    showCredit?: boolean;
};

export default function Image({
    src,
    alt,
    caption,
    aspect = 'wide',
    rounded = 'none',
    hover = 'none',
    showCredit = false,
}: Props) {
    // Any other shape would make an ellipse.
    const shape =
        rounded === 'full' && aspect !== 'original' ? 'square' : aspect;

    const zooms = hover === 'zoom';
    const image = (
        <BlockImage
            src={src}
            alt={alt}
            className={`${own(aspects, shape)} ${zooms ? zoomed : own(corners, rounded)}`}
            frame={own(frames, shape)}
        />
    );

    return (
        <figure>
            {zooms ? (
                // It cuts what grows out of it. An original can be narrower than its place.
                <div
                    className={`overflow-hidden ${own(corners, rounded)} ${shape === 'original' ? 'w-fit max-w-full' : ''}`}
                >
                    {image}
                </div>
            ) : (
                image
            )}
            {showCredit && <ImageCredit src={src} />}
            {caption && (
                <figcaption className="mt-3 text-sm wrap-break-word text-current/80">
                    <BlockText at="caption" value={caption} format="inline" />
                </figcaption>
            )}
        </figure>
    );
}

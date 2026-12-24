import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { BlockImage, ImageCredit } from '@/lib/block-image';
import { BlockText } from '@/lib/block-text';
import { own } from '@/lib/own';

const counts = {
    two: '@2xl:grid-cols-2',
    three: 'grid-cols-2 @2xl:grid-cols-3',
    four: 'grid-cols-2 @2xl:grid-cols-3 @5xl:grid-cols-4',
};

const aspects = {
    square: 'aspect-square object-cover',
    landscape: 'aspect-4/3 object-cover',
    portrait: 'aspect-3/4 object-cover',
    natural: 'h-auto',
};

const frames = {
    square: 1,
    landscape: 4 / 3,
    portrait: 3 / 4,
    natural: undefined,
};

const gaps = {
    none: '',
    sm: 'gap-[calc(--spacing(2)*var(--density))]',
    md: 'gap-[calc(--spacing(4)*var(--density))]',
    lg: 'gap-[calc(--spacing(8)*var(--density))]',
};

const corners = { none: '', md: 'rounded-lg', full: 'rounded-full' };

type Item = { src: string; alt: string; caption?: string };

type Labels = {
    enlargeLabel?: string;
    previousLabel?: string;
    nextLabel?: string;
    closeLabel?: string;
};

type Props = Labels & {
    images: Item[];
    columns?: keyof typeof counts;
    aspect?: keyof typeof aspects;
    gap?: keyof typeof gaps;
    rounded?: keyof typeof corners;
    enlarge?: boolean;
    showCredit?: boolean;
};

export default function Gallery({
    images,
    columns = 'three',
    aspect = 'square',
    gap = 'md',
    rounded = 'none',
    enlarge = false,
    showCredit = false,
    enlargeLabel,
    previousLabel,
    nextLabel,
    closeLabel,
}: Props) {
    // Any other shape would make an ellipse.
    const shape = rounded === 'full' ? 'square' : aspect;

    return (
        // Safari drops the list semantics of an unstyled list without the role.
        <ul
            role="list"
            className={`grid items-start *:min-w-0 ${own(counts, columns)} ${own(gaps, gap)}`}
        >
            {images.map(({ src, alt, caption }, index) => {
                const image = (
                    <BlockImage
                        src={src}
                        alt={alt}
                        className={`w-full ${own(aspects, shape)} ${own(corners, rounded)}`}
                        frame={own(frames, shape)}
                    />
                );

                return (
                    // With the text as the key, the builder would lose the caption being written at each letter.
                    // eslint-disable-next-line react/no-array-index-key
                    <li key={index}>
                        <figure>
                            {enlarge ? (
                                <Enlarge
                                    images={images}
                                    index={index}
                                    corner={own(corners, rounded)}
                                    showCredit={showCredit}
                                    enlargeLabel={enlargeLabel}
                                    previousLabel={previousLabel}
                                    nextLabel={nextLabel}
                                    closeLabel={closeLabel}
                                >
                                    {image}
                                </Enlarge>
                            ) : (
                                image
                            )}
                            {showCredit && <ImageCredit src={src} />}
                            {caption && (
                                <figcaption className="my-3 text-sm wrap-break-word text-current/80">
                                    <BlockText
                                        at={`images/${index}/caption`}
                                        value={caption}
                                        format="inline"
                                    />
                                </figcaption>
                            )}
                        </figure>
                    </li>
                );
            })}
        </ul>
    );
}

/** One window for each image, so that the focus returns to the image that opened it. */
function Enlarge({
    images,
    index,
    corner = '',
    showCredit,
    enlargeLabel = 'Enlarge the image',
    previousLabel = 'Previous image',
    nextLabel = 'Next image',
    closeLabel = 'Close',
    children,
}: Labels & {
    images: Item[];
    index: number;
    corner?: string;
    showCredit: boolean;
    children: ReactNode;
}) {
    const [shown, setShown] = useState(index);
    const image = images.at(shown);
    const last = images.length - 1;
    const place = `${shown + 1} / ${images.length}`;

    return (
        <Dialog onOpenChange={() => setShown(index)}>
            <DialogTrigger
                className={`block w-full cursor-zoom-in focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current ${corner}`}
            >
                {children}
                <span className="sr-only">{enlargeLabel}</span>
            </DialogTrigger>
            {image && (
                <DialogContent
                    aria-describedby={undefined}
                    closeLabel={closeLabel}
                    className="w-fit max-w-[calc(100%-2rem)] sm:max-w-[min(72rem,calc(100%-2rem))]"
                    onKeyDown={(event) => {
                        if (event.key === 'ArrowLeft' && shown > 0) {
                            setShown(shown - 1);
                        } else if (event.key === 'ArrowRight' && shown < last) {
                            setShown(shown + 1);
                        }
                    }}
                >
                    <DialogTitle className="font-sans text-sm/6 font-medium">
                        {place}
                    </DialogTitle>
                    <figure aria-live="polite">
                        <BlockImage
                            // A new element: the old image does not stay while the next one loads.
                            key={shown}
                            src={image.src}
                            alt={image.alt}
                            opened
                            className="mx-auto h-auto max-h-[70svh] w-auto max-w-full"
                        />
                        {showCredit && <ImageCredit src={image.src} />}
                        {image.caption && (
                            <figcaption className="mt-3 text-sm wrap-break-word text-current/80">
                                <BlockText
                                    at={`images/${shown}/caption`}
                                    value={image.caption}
                                    format="inline"
                                />
                            </figcaption>
                        )}
                    </figure>
                    {last > 0 && (
                        <div className="flex justify-center gap-2">
                            <Button
                                variant="outline"
                                size="icon"
                                className="size-11"
                                aria-label={previousLabel}
                                disabled={shown === 0}
                                onClick={() => setShown(shown - 1)}
                            >
                                <ChevronLeft aria-hidden="true" />
                            </Button>
                            <Button
                                variant="outline"
                                size="icon"
                                className="size-11"
                                aria-label={nextLabel}
                                disabled={shown === last}
                                onClick={() => setShown(shown + 1)}
                            >
                                <ChevronRight aria-hidden="true" />
                            </Button>
                        </div>
                    )}
                </DialogContent>
            )}
        </Dialog>
    );
}

import { BlockImage } from '@/lib/block-image';
import { own } from '@/lib/own';

const aspects = {
    wide: 'aspect-video w-full object-cover',
    landscape: 'aspect-4/3 w-full object-cover',
    square: 'aspect-square w-full object-cover',
    original: 'h-auto max-w-full',
};

const frames = {
    wide: 16 / 9,
    landscape: 4 / 3,
    square: 1,
    original: undefined,
};

type Props = {
    aspect?: keyof typeof aspects;
    rounded?: 'none' | 'md';
    data: { src: string; alt: string };
};

export default function Picture({
    aspect = 'wide',
    rounded = 'none',
    data,
}: Props) {
    return (
        <BlockImage
            src={data.src}
            alt={data.alt}
            className={`not-first:mt-5 ${own(aspects, aspect)} ${rounded === 'md' ? 'rounded-lg' : ''}`}
            frame={own(frames, aspect)}
        />
    );
}

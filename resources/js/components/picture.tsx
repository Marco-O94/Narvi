import { ImageOff } from 'lucide-react';
import { cn } from '@/lib/utils';

/** The small picture of a row, or a sign that it has none. */
export function Picture({
    src,
    className = 'size-10',
}: {
    src: string | null;
    className?: string;
}) {
    return src ? (
        <img
            src={src}
            alt=""
            loading="lazy"
            className={cn(
                'shrink-0 rounded-md bg-muted object-cover',
                className,
            )}
        />
    ) : (
        <span
            className={cn(
                'flex shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground',
                className,
            )}
        >
            <ImageOff aria-hidden="true" className="size-5" />
        </span>
    );
}

import { Bot } from 'lucide-react';
import type { ReactNode } from 'react';
import { StatusBadge } from '@/components/status-badge';
import { language, msg, t } from '@/lib/t';
import type { MediaItem } from '@/types';

/** The files that the library takes, for the window of the browser that chooses them. */
export const imageFiles =
    'image/jpeg,image/png,image/webp,image/gif,image/avif';

export const fileSize = (bytes: number) =>
    bytes < 1024 * 1024
        ? `${Math.ceil(bytes / 1024)} KB`
        : `${new Intl.NumberFormat(language(), {
              minimumFractionDigits: 1,
              maximumFractionDigits: 1,
              useGrouping: false,
          }).format(bytes / 1024 / 1024)} MB`;

/** The mark on a picture, of those in the view "Made with AI": Media::OF_AI. */
const ofAi: Partial<Record<string, string>> = {
    trainedAlgorithmicMedia: msg('Made with AI'),
    compositeWithTrainedAlgorithmicMedia: msg('In part with AI'),
};

/** Written on the picture, so it has a ground and an edge of its own. On a phone the words take two lines. */
const Mark = ({ children }: { children: ReactNode }) => (
    <span className="max-w-full rounded-xl bg-card ring-1 ring-border [&>span]:h-auto [&>span]:min-h-6 [&>span]:rounded-xl [&>span]:whitespace-normal">
        {children}
    </span>
);

/** An image of the library in a list, with its name and what one should know before using it: inside a button that is "group relative". */
export function MediaPicture({ item }: { item: MediaItem }) {
    const ai = item.digital_source_type && ofAi[item.digital_source_type];

    return (
        <>
            <img
                src={item.thumbnail}
                alt=""
                loading="lazy"
                className="aspect-square w-full rounded-lg border bg-muted object-contain transition-colors group-hover:border-input"
            />
            <span className="mt-2 block truncate text-sm/5 font-medium">
                {item.name}
            </span>
            <span className="block text-xs/4 text-muted-foreground tabular-nums">
                {item.width} × {item.height}, {fileSize(item.size)}
            </span>
            <span className="absolute top-2 right-1 left-2 flex flex-col items-start gap-1">
                {ai && (
                    <Mark>
                        <span className="flex items-center gap-1.5 px-2 text-xs font-medium">
                            <Bot
                                aria-hidden="true"
                                className="size-3.5 shrink-0"
                            />
                            {t(ai)}
                        </span>
                    </Mark>
                )}
                {!item.alt && (
                    <Mark>
                        <StatusBadge state="improve">
                            {t('No alternative text')}
                        </StatusBadge>
                    </Mark>
                )}
            </span>
        </>
    );
}

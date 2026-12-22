import { Play } from 'lucide-react';
import { useState } from 'react';
import { own } from '@/lib/own';

// Each with the version of its player that tracks visitors least.
const providers = {
    youtube: {
        name: 'YouTube',
        player: (id: string) =>
            `https://www.youtube-nocookie.com/embed/${id}?autoplay=1`,
    },
    vimeo: {
        name: 'Vimeo',
        player: (id: string) =>
            `https://player.vimeo.com/video/${id}?dnt=1&autoplay=1`,
    },
};

type Props = {
    provider: keyof typeof providers;
    videoId: string;
    title: string;
};

export default function Video({ provider, videoId, title }: Props) {
    const [playing, setPlaying] = useState(false);
    const chosen = own(providers, provider);

    if (!chosen) {
        return null;
    }

    const { name, player } = chosen;

    // The provider learns nothing about a visitor who does not play the video.
    if (!playing) {
        return (
            <button
                type="button"
                onClick={() => setPlaying(true)}
                className="flex aspect-video w-full cursor-pointer flex-col items-center justify-center gap-3 rounded-md border bg-muted p-4 text-center text-foreground transition-colors hover:bg-muted/80 focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-current"
            >
                <Play aria-hidden="true" className="size-12" />
                <span className="max-w-full font-medium wrap-break-word">
                    {title}
                </span>
                <span className="text-sm text-current/80">{name}</span>
            </button>
        );
    }

    return (
        <iframe
            // The button that had the focus is gone.
            ref={(frame) => frame?.focus()}
            src={player(videoId)}
            title={title}
            allow="autoplay; encrypted-media; fullscreen; picture-in-picture"
            // YouTube refuses to play when it does not know which site shows the video.
            referrerPolicy="strict-origin-when-cross-origin"
            className="aspect-video w-full rounded-md bg-muted"
        />
    );
}

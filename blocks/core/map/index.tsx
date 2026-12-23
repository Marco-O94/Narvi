import { MapPin } from 'lucide-react';
import { useState } from 'react';
import { BlockText } from '@/lib/block-text';
import { own } from '@/lib/own';

/** Half of the width shown, in degrees, and the closest zoom of the site of OpenStreetMap. */
const zooms = {
    street: { reach: 0.004, level: 17 },
    area: { reach: 0.02, level: 15 },
    city: { reach: 0.1, level: 12 },
};

const aspects = {
    landscape: 'aspect-4/3',
    wide: 'aspect-4/3 @2xl:aspect-21/9',
    square: 'aspect-square',
};

type Props = {
    title: string;
    address: string;
    latitude: number;
    longitude: number;
    zoom?: keyof typeof zooms;
    aspect?: keyof typeof aspects;
    buttonLabel?: string;
    linkLabel?: string;
};

export default function Map({
    title,
    address,
    latitude,
    longitude,
    zoom = 'street',
    aspect = 'landscape',
    buttonLabel = 'Show the map',
    linkLabel = 'Open in OpenStreetMap',
}: Props) {
    const [shown, setShown] = useState(false);
    const { reach, level } = own(zooms, zoom) ?? zooms.street;
    const degrees = (value: number) => Number(value).toFixed(6);
    const lat = degrees(latitude);
    const lon = degrees(longitude);
    const box = [
        longitude - reach,
        latitude - reach / 2,
        longitude + reach,
        latitude + reach / 2,
    ]
        .map(degrees)
        .join('%2C');
    // Across the whole page the shape alone would fill the screen.
    const frame = `w-full max-h-128 rounded-lg bg-muted ${own(aspects, aspect)}`;

    return (
        <div>
            {shown ? (
                <iframe
                    // The button that had the focus is gone.
                    ref={(map) => map?.focus()}
                    src={`https://www.openstreetmap.org/export/embed.html?bbox=${box}&layer=mapnik&marker=${lat}%2C${lon}`}
                    title={title}
                    sandbox="allow-scripts allow-same-origin allow-popups"
                    referrerPolicy="strict-origin-when-cross-origin"
                    className={frame}
                />
            ) : (
                // OpenStreetMap learns nothing about a visitor who does not ask for the map.
                <div
                    className={`flex items-center justify-center border p-5 text-foreground ${frame}`}
                >
                    <div className="flex min-w-0 flex-col items-center gap-3 text-center">
                        <MapPin
                            aria-hidden="true"
                            className="size-8 text-highlight"
                        />
                        <button
                            type="button"
                            onClick={() => setShown(true)}
                            className="min-h-11 max-w-full cursor-pointer rounded-md bg-primary px-5 py-2 font-semibold wrap-break-word text-primary-foreground transition-colors hover:bg-primary-hover focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-current"
                        >
                            <BlockText at="buttonLabel" value={buttonLabel} />
                        </button>
                        <span className="text-sm text-current/80">
                            OpenStreetMap
                        </span>
                    </div>
                </div>
            )}
            <p className="mt-3 wrap-break-word">
                <span className="block font-medium">
                    <BlockText at="title" value={title} />
                </span>
                <span className="block text-current/80">
                    <BlockText at="address" value={address} />
                </span>
            </p>
            <a
                href={`https://www.openstreetmap.org/?mlat=${lat}&mlon=${lon}#map=${level}/${lat}/${lon}`}
                className="inline-flex min-h-11 max-w-full items-center rounded-sm font-medium underline underline-offset-4 hover:decoration-2 focus-visible:outline-2 focus-visible:outline-current"
            >
                <span className="min-w-0 wrap-break-word">
                    <BlockText at="linkLabel" value={linkLabel} />
                </span>
            </a>
        </div>
    );
}

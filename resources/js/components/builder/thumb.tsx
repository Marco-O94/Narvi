type Bar = [
    x: number,
    y: number,
    width: number,
    height: number,
    look?: 'key' | 'area',
];

const thumbs: Record<string, Bar[]> = {
    'core/hero': [
        [6, 8, 30, 4],
        [6, 14, 22, 4],
        [6, 21, 26, 2],
        [6, 26, 12, 5, 'key'],
    ],
    'core/hero-with-image': [
        [4, 9, 21, 4],
        [4, 16, 18, 2],
        [4, 20, 14, 2],
        [4, 25, 10, 4, 'key'],
        [30, 6, 22, 24],
    ],
    'core/feature-grid': [
        [4, 5, 24, 4],
        ...[4, 21, 38].flatMap((x): Bar[] => [
            [x, 14, 14, 17, 'area'],
            [x + 2, 17, 9, 3, 'key'],
            [x + 2, 23, 10, 2],
        ]),
    ],
    'core/call-to-action': [
        [2, 7, 52, 22, 'area'],
        [6, 13, 22, 4],
        [6, 20, 17, 2],
        [38, 15, 12, 6, 'key'],
    ],
};

export const hasThumb = (type: string) => Object.hasOwn(thumbs, type);

const looks: Record<string, string> = {
    key: 'text-primary',
    area: 'text-foreground/10',
    plain: 'text-foreground/40',
};

const Drawing = ({ bars }: { bars: Bar[] }) => (
    <svg viewBox="0 0 56 36" aria-hidden="true" className="size-auto h-9 w-14">
        {bars.map(([x, y, width, height, look = 'plain']) => (
            <rect
                key={`${x} ${y}`}
                {...{ x, y, width, height }}
                rx="1"
                fill="currentColor"
                className={looks[look]}
            />
        ))}
    </svg>
);

/** A drawing of a ready-made section. */
export const Thumb = ({ type }: { type: string }) => (
    <Drawing bars={thumbs[type]} />
);

/** Columns of these proportions. */
export function ColumnsThumb({ sizes }: { sizes: number[] }) {
    const total = sizes.reduce((sum, size) => sum + size, 0);
    const room = 52 - (sizes.length - 1) * 2;

    return (
        <Drawing
            bars={sizes.map((size, index): Bar => [
                2 +
                    index * 2 +
                    (room * sizes.slice(0, index).reduce((a, b) => a + b, 0)) /
                        total,
                6,
                (room * size) / total,
                24,
            ])}
        />
    );
}

import { useLayoutEffect, useRef } from 'react';
import type { CSSProperties } from 'react';
import { Button } from '@/components/ui/button';
import { t, tn } from '@/lib/t';
import { cn } from '@/lib/utils';
import { number, shortDay } from '@/pages/modules/measurement/builder/results';

export type Day = { day: string; count: number };

/** The day of a change of the site, with its number in the list of changes. */
export type Mark = { number: number; day: string; title: string };

/** Before and after a change, as Narvi\Measurement\Results::AROUND. */
const AROUND = 7;
/** What a mark needs, in days, to stand clear of the next one at the smallest width. */
const ROOM = 3;

/** The lines of the scale, from 0 to a round number that is not under the highest day. */
function scaleOf(highest: number): number[] {
    const rough = Math.max(highest / 4, 1);
    const power = 10 ** Math.floor(Math.log10(rough));
    const step = [1, 2, 5, 10].find((one) => one * power >= rough)! * power;
    const lines = Math.max(Math.ceil(highest / step), 1);

    return Array.from({ length: lines + 1 }, (_, line) => line * step);
}

/** The page views of each day as bars, those of the 28 days before in a lighter tone, and under them the changes of the site. */
export function ResultsChart({
    days,
    from,
    marks,
    picked,
    onPick,
}: {
    /** The oldest first. */
    days: Day[];
    /** The first day of the last 28. */
    from: string;
    marks: Mark[];
    /** The number of a mark. */
    picked: number | null;
    onPick: (number: number) => void;
}) {
    // A tool that counts since yesterday does not get one bar as wide as the card.
    const slots = Math.max(days.length, 28);
    const lines = scaleOf(Math.max(...days.map(({ count }) => count), 0));
    const top = lines[lines.length - 1];
    const start = days.findIndex(({ day }) => day >= from);
    const at = (slot: number) => `${(slot / slots) * 100}%`;

    const lanes: number[] = [];
    const placed = marks
        .map((mark) => ({
            ...mark,
            slot: days.findIndex(({ day }) => day === mark.day),
        }))
        .filter(({ slot }) => slot >= 0)
        .sort((a, b) => a.number - b.number)
        .map((mark) => {
            // Under the others when there is no room beside them.
            let lane = lanes.findIndex((last) => mark.slot - last >= ROOM);
            lane = lane === -1 ? lanes.length : lane;
            lanes[lane] = mark.slot;

            return { ...mark, lane };
        });
    const shown = placed.find((mark) => mark.number === picked);

    // Where it does not fit, the last days are what matters.
    const scroller = useRef<HTMLDivElement>(null);
    useLayoutEffect(() => {
        const { scrollWidth, clientWidth } = scroller.current!;
        scroller.current!.scrollLeft =
            (scrollWidth * days.length) / slots - clientWidth;
    }, [days.length, slots]);

    return (
        <div
            ref={scroller}
            role="region"
            aria-label={t('Page views of each day')}
            // Whoever has no mouse scrolls it with the arrows.
            // eslint-disable-next-line jsx-a11y/no-noninteractive-tabindex
            tabIndex={0}
            className="overflow-x-auto pb-4 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset"
        >
            <div className="min-w-170 px-5 text-xs/4 text-muted-foreground tabular-nums md:px-6">
                <div className="relative ml-10 h-6">
                    {start > 0 && <span>{t('The 28 days before')}</span>}
                    <span
                        className={cn(
                            'absolute top-0 font-medium text-foreground',
                            start > 0 && 'border-l border-foreground pl-2',
                        )}
                        style={{ left: at(start) }}
                    >
                        {tn(
                            'Last :count days|Last :count days',
                            days.length - start,
                        )}
                    </span>
                </div>
                <div className="relative ml-10 h-55">
                    {lines.map((line) => (
                        <span
                            key={line}
                            aria-hidden="true"
                            className="absolute right-full mr-2 translate-y-1/2"
                            style={{ bottom: `${(line / top) * 100}%` }}
                        >
                            {number(line)}
                        </span>
                    ))}
                    <svg
                        role="img"
                        aria-label={t(
                            'Page views of each day from :from to :to. The numbers are in the table under “The numbers of each day”.',
                            {
                                from: shortDay(days[0].day),
                                to: shortDay(days[days.length - 1].day),
                            },
                        )}
                        viewBox={`0 0 ${slots} ${top}`}
                        preserveAspectRatio="none"
                        className="size-full overflow-visible"
                    >
                        {shown && (
                            <rect
                                x={Math.max(shown.slot - AROUND, 0)}
                                width={
                                    Math.min(shown.slot + AROUND + 1, slots) -
                                    Math.max(shown.slot - AROUND, 0)
                                }
                                height={top}
                                className="fill-muted"
                            />
                        )}
                        {lines.map((line) => (
                            <line
                                key={line}
                                x2={slots}
                                y1={top - line}
                                y2={top - line}
                                vectorEffect="non-scaling-stroke"
                                className="stroke-border"
                            />
                        ))}
                        {days.map(({ day, count }, slot) => (
                            <rect
                                key={day}
                                x={slot + 0.15}
                                y={top - count}
                                width={0.7}
                                height={count}
                                className={cn(
                                    'transition-colors duration-180',
                                    slot === shown?.slot
                                        ? 'fill-primary'
                                        : 'fill-ring',
                                    slot < start &&
                                        slot !== shown?.slot &&
                                        'opacity-40',
                                )}
                            >
                                <title>
                                    {`${shortDay(day)}: ${number(count)}`}
                                </title>
                            </rect>
                        ))}
                    </svg>
                </div>
                <div
                    className="relative mt-1.5 ml-10"
                    style={{ height: `${lanes.length * 1.75}rem` }}
                >
                    {placed.map(({ number, day, title, slot, lane }) => (
                        <MarkButton
                            key={number}
                            mark={{ number, day, title }}
                            isPicked={number === picked}
                            onPick={onPick}
                            className="absolute -translate-x-1/2"
                            style={{
                                left: at(slot + 0.5),
                                top: `${lane * 1.75}rem`,
                            }}
                        />
                    ))}
                </div>
                <div className="relative mt-1.5 ml-10 h-4">
                    {days.map(({ day }, slot) =>
                        slot % 14 === 0 && slot < slots - 5 ? (
                            <span
                                key={day}
                                className="absolute"
                                style={{ left: at(slot) }}
                            >
                                {shortDay(day)}
                            </span>
                        ) : (
                            slot === slots - 1 && (
                                <span key={day} className="absolute right-0">
                                    {shortDay(day)}
                                </span>
                            )
                        ),
                    )}
                </div>
            </div>
        </div>
    );
}

/** The number of a change, under its day in the chart and in the list. */
export function MarkButton({
    mark,
    isPicked,
    onPick,
    className,
    style,
}: {
    mark: Mark;
    isPicked: boolean;
    onPick: (number: number) => void;
    className?: string;
    style?: CSSProperties;
}) {
    return (
        <Button
            size="icon"
            variant={isPicked ? 'default' : 'outline'}
            aria-pressed={isPicked}
            aria-label={t(':number. :day, :title: show it in the chart', {
                number: mark.number,
                day: shortDay(mark.day),
                title: mark.title,
            })}
            onClick={() => onPick(mark.number)}
            className={cn(
                'size-6 rounded-full border-input text-xs/4 font-semibold tabular-nums max-md:min-h-6 max-md:min-w-6',
                className,
            )}
            style={style}
        >
            {mark.number}
        </Button>
    );
}

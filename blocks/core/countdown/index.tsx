import { useId } from 'react';
import { BlockText } from '@/lib/block-text';
import { own } from '@/lib/own';
import { useNow } from '@/lib/use-now';

/** The smallest unit shown, in seconds. */
const steps = {
    days: 86400,
    'days-hours-minutes': 60,
    'with-seconds': 1,
};

const aligns = {
    start: { text: '', row: '' },
    center: { text: 'text-center', row: 'justify-center' },
};

type Props = {
    date: string;
    title?: string;
    units?: keyof typeof steps;
    endedText: string;
    daysLabel?: string;
    hoursLabel?: string;
    minutesLabel?: string;
    secondsLabel?: string;
    align?: keyof typeof aligns;
};

export default function Countdown({
    date,
    title,
    units = 'days-hours-minutes',
    endedText,
    daysLabel = 'Days',
    hoursLabel = 'Hours',
    minutesLabel = 'Minutes',
    secondsLabel = 'Seconds',
    align = 'start',
}: Props) {
    const id = useId();
    const now = useNow();
    const step = own(steps, units) ?? 60;
    const { text, row } = own(aligns, align) ?? aligns.start;
    // Rounded up, or the last minute would show nothing left.
    const left =
        now === null
            ? null
            : Math.ceil((Date.parse(date) - now) / 1000 / step) * step;

    if (left !== null && !(left > 0)) {
        return (
            <p className={`text-lg/7 font-medium wrap-break-word ${text}`}>
                <BlockText at="endedText" value={endedText} />
            </p>
        );
    }

    const parts = [
        { at: 'daysLabel', label: daysLabel, seconds: 86400, before: Infinity },
        { at: 'hoursLabel', label: hoursLabel, seconds: 3600, before: 24 },
        { at: 'minutesLabel', label: minutesLabel, seconds: 60, before: 60 },
        { at: 'secondsLabel', label: secondsLabel, seconds: 1, before: 60 },
    ].filter(({ seconds }) => seconds >= step);

    return (
        <div className={text}>
            {title && (
                <p
                    id={id}
                    className="mb-4 text-lg/7 font-medium text-balance wrap-break-word"
                >
                    <BlockText at="title" value={title} />
                </p>
            )}
            <time
                role="timer"
                dateTime={date}
                aria-labelledby={title ? id : undefined}
                className={`flex flex-wrap gap-x-8 gap-y-4 ${row}`}
            >
                {parts.map(({ at, label, seconds, before }) => (
                    <span key={at} className="min-w-0">
                        <span className="block font-heading text-4xl/[1.1] font-semibold lining-nums tabular-nums @2xl:text-5xl/[1.08]">
                            {/* Before the page has a clock. */}
                            {left === null
                                ? '–'
                                : Math.floor(left / seconds) % before}
                        </span>{' '}
                        <span className="mt-1 block text-sm/6 wrap-break-word text-current/80">
                            <BlockText at={at} value={label} />
                        </span>
                    </span>
                ))}
            </time>
        </div>
    );
}

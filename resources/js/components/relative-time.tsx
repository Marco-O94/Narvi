import { useSyncExternalStore } from 'react';

const units = [
    ['day', 86_400],
    ['hour', 3_600],
    ['minute', 60],
] as const;

const relative = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });

/** "2 hours ago", or the date when it is more than 30 days away. */
export function relativeTime(date: Date, now: Date): string {
    const seconds = (date.getTime() - now.getTime()) / 1000;

    if (Math.abs(seconds) > 30 * 86_400) {
        return date.toLocaleDateString('en', { dateStyle: 'medium' });
    }

    for (const [unit, length] of units) {
        if (Math.abs(seconds) >= length) {
            // Up: 29 days and 23 hours from now are "in 30 days". In the past the same is down.
            return relative.format(Math.ceil(seconds / length), unit);
        }
    }

    return 'just now';
}

const never = () => () => {};

/** The server knows neither the time zone nor the clock of the browser: the first text is the same for both. */
const useBrowser = () =>
    useSyncExternalStore(
        never,
        () => true,
        () => false,
    );

/** "3 days", for how long something is so. */
export function Elapsed({ since }: { since: string }) {
    const seconds = useBrowser()
        ? (Date.now() - new Date(since).getTime()) / 1000
        : 0;
    const [unit, length] =
        units.find(([, length]) => seconds >= length) ?? units[2];

    return seconds < 60
        ? 'a moment'
        : new Intl.NumberFormat('en', {
              style: 'unit',
              unit,
              unitDisplay: 'long',
          }).format(Math.trunc(seconds / length));
}

export function RelativeTime({ date }: { date: string }) {
    const browser = useBrowser();
    const value = new Date(date);

    return (
        <time
            dateTime={date}
            title={
                browser
                    ? value.toLocaleString('en', {
                          dateStyle: 'long',
                          timeStyle: 'short',
                      })
                    : undefined
            }
        >
            {browser
                ? relativeTime(value, new Date())
                : value.toLocaleDateString('en', {
                      dateStyle: 'medium',
                      timeZone: 'UTC',
                  })}
        </time>
    );
}

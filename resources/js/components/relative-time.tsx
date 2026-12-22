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
            return relative.format(Math.trunc(seconds / length), unit);
        }
    }

    return 'just now';
}

const never = () => () => {};

export function RelativeTime({ date }: { date: string }) {
    // The server knows neither the time zone nor the clock of the browser: the first text is the same for both.
    const browser = useSyncExternalStore(
        never,
        () => true,
        () => false,
    );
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

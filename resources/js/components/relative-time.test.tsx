import { renderToString } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import { RelativeTime, relativeTime } from '@/components/relative-time';

const now = new Date('2026-06-15T12:00:00Z');
const at = (date: string) => relativeTime(new Date(date), now);

test('a recent moment is told from now, and an old one by its date', () => {
    expect(at('2026-06-15T11:59:30Z')).toBe('just now');
    expect(at('2026-06-15T11:00:01Z')).toBe('59 minutes ago');
    expect(at('2026-06-15T10:00:00Z')).toBe('2 hours ago');
    expect(at('2026-06-14T12:00:00Z')).toBe('yesterday');
    expect(at('2026-06-17T12:00:00Z')).toBe('in 2 days');
    // A page just deleted, which stays in the trash for 30 days.
    expect(at('2026-07-15T11:59:58Z')).toBe('in 30 days');
    expect(at('2026-01-10T12:00:00Z')).toBe('Jan 10, 2026');
});

test('the server gives the date, which does not depend on its clock', () => {
    expect(
        renderToString(<RelativeTime date="2026-06-15T23:30:00Z" />),
    ).toContain('Jun 15, 2026');
});

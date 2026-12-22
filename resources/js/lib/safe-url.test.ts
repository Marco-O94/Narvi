import { expect, test } from 'vite-plus/test';
import { safeUrl } from '@/lib/safe-url';

test.each([
    'https://example.com',
    'https://example.com/a?b=c#d',
    '/',
    '/about#team',
])('%s is a safe address', (url) => {
    expect(safeUrl(url)).toBe(url);
});

test.each([
    undefined,
    '',
    'javascript:alert(1)',
    ' javascript:alert(1)',
    'java\nscript:alert(1)',
    'data:text/html,x',
    'http://example.com',
    'https:///example.com',
    '//example.com',
    '/\\example.com',
    '/\t/example.com',
    'about',
])('%j gives no address', (url) => {
    expect(safeUrl(url)).toBeUndefined();
});

test('an object that changes its text gives no address', () => {
    const texts = ['/', 'javascript:alert(1)'];
    const url = { toString: () => texts.shift() } as unknown as string;

    expect(safeUrl(url)).toBeUndefined();
});

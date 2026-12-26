import { expect, test } from 'vite-plus/test';
import { usualPath } from '@/lib/language';

test.each([
    ['/', 'it', '/'],
    ['/', 'en', '/en'],
    ['/chi-siamo/noi', 'en', '/en/chi-siamo/noi'],
    ['/chi-siamo', 'pt-BR', '/pt-br/chi-siamo'],
    // The tag of another language gives way.
    ['/en/about', 'pt-BR', '/pt-br/about'],
    ['/pt-br', 'it', '/'],
    ['/english', 'en', '/en/english'],
    // As somebody may write it.
    ['about', 'en', '/en/about'],
])('%s in %s is usually at %s', (path, language, usual) => {
    expect(usualPath(path, language, ['it', 'en', 'pt-BR'])).toBe(usual);
});

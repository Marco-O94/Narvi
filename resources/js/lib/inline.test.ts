import { readFileSync } from 'node:fs';
import { expect, test } from 'vite-plus/test';
import { inlineUrl, parseInline, plainText } from '@/lib/inline';
import type { Inline } from '@/lib/inline';

const cases = JSON.parse(
    readFileSync('tests/fixtures/inline.json', 'utf8'),
) as {
    name: string;
    input: string;
    tokens: Inline[];
    plain: string;
    valid: boolean;
}[];

const addresses = (parts: Inline[]): string[] =>
    parts.flatMap((part) =>
        typeof part === 'string'
            ? []
            : 'link' in part
              ? [part.href]
              : addresses('bold' in part ? part.bold : part.italic),
    );

test.each(cases)('$name', ({ input, tokens, plain, valid }) => {
    expect(parseInline(input)).toEqual(tokens);
    expect(plainText(input)).toBe(plain);
    expect(addresses(tokens).every((href) => inlineUrl(href))).toBe(valid);
});

test.each(['*', '**a', '*a ', '[', '[a](', '[a]', '[a](/x)', '***a* ', '\\'])(
    'a long text of %j is read in a moment',
    (piece) => {
        const start = performance.now();
        parseInline(piece.repeat(20_000));
        expect(performance.now() - start).toBeLessThan(1000);
    },
);

import { expect, test } from 'vite-plus/test';
import { inPage } from '@/blocks/page-width';

test('the width of the window in a style becomes that of the page', () => {
    for (const [given, expected] of [
        ['a{width:50vw}', 'a{width:195px}'],
        [
            'a{margin:-2.5vw .5VW;height:26vh}',
            'a{margin:-9.75px 1.95px;height:26vh}',
        ],
        [
            'a{--edge:clamp(1rem,5svw,4rem)}',
            'a{--edge:clamp(1rem,19.5px,4rem)}',
        ],
        // Names, as Tailwind writes them.
        [
            '.gap-\\[1vw\\],.w-\\[calc\\(100vw-2rem\\)\\]{gap:1vw}',
            '.gap-\\[1vw\\],.w-\\[calc\\(100vw-2rem\\)\\]{gap:3.9px}',
        ],
        ['a{animation:move-5vw 1s}', 'a{animation:move-5vw 1s}'],
    ]) {
        expect(inPage(given, 390)).toBe(expected);
    }
});

test('a media query for the width answers for the page, and the others stay', () => {
    const yes = '(min-width:0)';
    const no = '(max-width:0)';

    for (const [query, expected] of [
        ['(max-width: 760px)', yes],
        ['(min-width:48rem)', no],
        ['(width >= 390px)', yes],
        ['(width<390px)', no],
        ['(20rem <= width < 40rem)', yes],
        ['(40em>width>30em)', no],
        ['not all and (min-width: 760px)', `not all and ${no}`],
        [
            '(hover: hover) and (max-width:540px), print',
            `(hover: hover) and ${yes}, print`,
        ],
        ['(max-height: 500px)', '(max-height: 500px)'],
    ]) {
        expect(inPage(`@media ${query} {a{top:0}}`, 390)).toBe(
            `@media ${expected} {a{top:0}}`,
        );
    }

    // This one asks for the element around, which is as wide as the page already.
    expect(inPage('@container (width >= 42rem) {}', 390)).toBe(
        '@container (width >= 42rem) {}',
    );
});

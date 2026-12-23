// @vitest-environment jsdom
import { expect, test } from 'vite-plus/test';
import { serialise, toNodes } from '@/components/builder/inline-dom';
import { parseInline } from '@/lib/inline';
import cases from '../../../../tests/fixtures/inline.json';

const inline = { format: 'inline' } as const;

const holding = (html: string) => {
    const element = document.createElement('span');
    element.innerHTML = html;

    return element;
};

const written = (text: string, kind: Parameters<typeof toNodes>[1]) => {
    const element = document.createElement('span');
    element.append(...toNodes(text, kind));

    return element;
};

const read = (html: string, before = '') =>
    serialise(holding(html), inline, before);

test('a text that nobody changed is stored as it was typed', () => {
    for (const { name, input } of cases.filter(
        ({ input }) => input.length < 1000,
    )) {
        expect(serialise(written(input, inline), inline, input), name).toBe(
            input,
        );
    }
});

test('what is written reads back as the same text, whatever its marks', () => {
    // Two marks and a link over random pieces of a text that holds the characters of the markers.
    const words = ['a', 'b c', ' ', '*', '(d)', '[', 'e]', ' f', 'g ', '\\'];
    let seed = 7;
    const next = (limit: number) =>
        (seed = (seed * 48271) % 2147483647) % limit;
    let lost = 0;

    for (let round = 0; round < 3000; round++) {
        const element = document.createElement('span');

        for (let piece = 0; piece < 1 + next(4); piece++) {
            let node: Node = document.createTextNode(words[next(words.length)]);

            for (const name of ['strong', 'em', 'a'].filter(() => !next(3))) {
                const holder = document.createElement(name);
                holder.setAttribute('href', '/x');
                holder.append(node);
                node = holder;
            }

            element.append(node);
        }

        const text = serialise(element, inline);
        const shown = written(text, inline);
        expect(shown.textContent, text).toBe(element.textContent);
        lost += Number(
            element.querySelector('strong, em, a') !== null &&
                element.textContent!.trim() !== '' &&
                parseInline(text).every((part) => typeof part === 'string'),
        );
    }

    // Marks around spaces, or around one letter beside another mark, have no way to be written.
    expect(lost).toBeLessThan(200);
});

test('only bold, italic and links are read, and all the rest is text', () => {
    expect(read('a <b>b</b> <i>c</i> <a href="/d">d</a>')).toBe(
        'a **b** *c* [d](/d)',
    );
    expect(
        read('<span style="font-weight:bold">a</span><script>b</script>'),
    ).toBe('ab');
    expect(read('&lt;b&gt;a&lt;/b&gt;')).toBe('<b>a</b>');
});

test('a marker is never beside a space, and nothing is marked twice', () => {
    expect(read('a <b>b </b>c')).toBe('a **b** c');
    expect(read('<b>a</b><strong>b</strong>')).toBe('**ab**');
    expect(read('<b>a <a href="/x">b</a> c</b>')).toBe('**a [b](/x) c**');
    expect(read('<a href="/x">a <b>b</b></a>')).toBe('[a **b**](/x)');
    expect(read('<b><i>a</i> b</b>')).toBe('***a* b**');
});

test('markers that are typed stay what they are', () => {
    expect(read('5 * 3 * 2 (six)')).toBe('5 * 3 * 2 (six)');
    expect(read('*a*')).toBe('\\*a\\*');
    expect(read('[a](/b)')).toBe('\\[a\\]\\(/b\\)');
});

test('each paragraph is one, and a short text has one line', () => {
    const long = { format: 'inline', paragraphs: true } as const;

    expect(
        serialise(holding('<p>a <b>b</b></p><p><br></p><p>c</p>'), long),
    ).toBe('a **b**\n\nc');
    expect(serialise(written('a\n\nb', long), long, 'a\n\nb')).toBe('a\n\nb');
    expect(serialise(holding('a<br>b\n c<br>'), {})).toBe('a b c');
    // Without the format nothing has a meaning, and nothing is escaped.
    expect(serialise(holding('a <b>*b*</b>'), {})).toBe('a *b*');
});

test('a single line break is a space while writing, as it is on the page', () => {
    const long = { format: 'inline', paragraphs: true } as const;
    const text = 'a\nb **c\nd**\n\ne';
    const shown = written(text, long);

    expect([...shown.children].map((child) => child.textContent)).toEqual([
        'a b c d',
        'e',
    ]);
    // What nobody changed stays as it was typed.
    expect(serialise(shown, long, text)).toBe(text);
    expect(serialise(holding('<p>a<br>b</p>'), long)).toBe('a b');
});

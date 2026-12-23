import { safeUrl } from '@/lib/safe-url';

/** A piece of a text whose prop has "format": "inline". */
export type Inline =
    | string
    | { bold: Inline[] }
    | { italic: Inline[] }
    | { link: Inline[]; href: string };

/** No pair crosses a blank line. */
const blankLine = /(\n[ \t\r\n]*\n)/;

/** One star of a run that may be a marker: how many stars the run has, and whether something can start or end there. */
type Star = { run: number; opens: boolean; closes: boolean };

/**
 * Read **bold**, *italic* and [text](address). A marker without its pair, or a run of four or more stars, is ordinary text, and a
 * backslash before one of * [ ] ( ) \ gives the character itself.
 *
 * src/Blocks/InlineText.php checks the links by the same rules, and tests/fixtures/inline.json holds the two together.
 */
export function parseInline(text: string): Inline[] {
    return joined(
        text
            .split(blankLine)
            .flatMap((part, index) => (index % 2 ? [part] : paragraph(part))),
    );
}

/** The text without its markers, as a reader sees it. */
export const plainText = (text: string): string => plain(parseInline(text));

const plain = (parts: Inline[]): string =>
    parts
        .map((part) =>
            typeof part === 'string'
                ? part
                : plain(
                      'bold' in part
                          ? part.bold
                          : 'italic' in part
                            ? part.italic
                            : part.link,
                  ),
        )
        .join('');

/** The address of a link in a text, or undefined for one that the server refuses. */
export function inlineUrl(href: string): string | undefined {
    return /^(mailto:[^\s@?&/\\()]+@[^\s@?&/\\()]+|tel:\+?[0-9-]+)$/.test(href)
        ? href
        : /[()]/.test(href)
          ? undefined
          : safeUrl(href);
}

function paragraph(text: string): Inline[] {
    const lastEnd = text.lastIndexOf(')');
    const parts: (Inline | Star)[] = [];
    // The brackets that a link may start at, by their place in "parts".
    let open: number[] = [];

    for (let index = 0; index < text.length; index++) {
        const character = text[index];

        if (character === '\\' && /^[*[\]()\\]/.test(text[index + 1] ?? '')) {
            parts.push(text[++index]);
        } else if (character === '*') {
            const run = /^\*+/.exec(text.slice(index, index + 4))![0].length;

            if (run > 3) {
                let end = index;

                while (text[end] === '*') {
                    end++;
                }

                parts.push(text.slice(index, end));
                index = end - 1;
                continue;
            }

            const opens = /^[^ \t\r\n]/.test(text[index + run] ?? '');
            const closes = /^[^ \t\r\n]/.test(text[index - 1] ?? '');

            for (let star = 0; star < run; star++) {
                parts.push({ run, opens, closes });
            }

            index += run - 1;
        } else if (character === '[') {
            open.push(parts.length);
            parts.push('[');
        } else if (character === ']') {
            const start = open.pop();

            if (
                start === undefined ||
                text[index + 1] !== '(' ||
                lastEnd < index ||
                // A link needs a text.
                !parts
                    .slice(start + 1)
                    .some(
                        (part) =>
                            typeof part !== 'string' || /[^ \t\r\n]/.test(part),
                    )
            ) {
                parts.push(']');
                continue;
            }

            const end = text.indexOf(')', index);
            const inside = parts.splice(start);
            parts.push({
                link: emphasis(inside.slice(1)),
                href: text.slice(index + 2, end),
            });
            index = end;
            // A link is never inside another one.
            open = [];
        } else {
            parts.push(character);
        }
    }

    return emphasis(parts);
}

const isStar = (part: Inline | Star): part is Star =>
    typeof part === 'object' && 'run' in part;

/** Give each star its pair. At most one bold and one italic are open at a time: the last one started counts. */
function emphasis(parts: (Inline | Star)[]): Inline[] {
    const opened = { bold: -1, italic: -1 };
    /** What starts, or ends, at a star. The second star of a bold marker is skipped. */
    const marks = new Map<number, 'bold' | 'italic' | 'end' | 'skip'>();

    const close = (kind: 'bold' | 'italic', at: number) => {
        const other = kind === 'bold' ? 'italic' : 'bold';
        let start = opened[kind];

        // In ***a** b* the bold is inside, so the first of the three stars is the italic one.
        if (kind === 'bold' && opened.italic === start + 2) {
            opened.italic = start;
            start += 1;
        }

        // Started inside this pair and not ended in it: ordinary text.
        if (opened[other] > start) {
            opened[other] = -1;
        }

        marks.set(start, kind).set(at, 'end');

        if (kind === 'bold') {
            marks.set(start + 1, 'skip').set(at + 1, 'skip');
        }

        opened[kind] = -1;
    };

    for (let index = 0; index < parts.length; index++) {
        const part = parts[index];

        if (!isStar(part)) {
            continue;
        }

        const end = index + part.run;

        while (index < end) {
            const left = end - index;
            const kind = (['bold', 'italic'] as const)
                .filter(
                    (kind) =>
                        opened[kind] >= 0 &&
                        (kind === 'bold' ? left >= 2 : left !== 2),
                )
                .sort((a, b) => opened[b] - opened[a])[0];

            if (!part.closes || !kind) {
                break;
            }

            close(kind, index);
            index += kind === 'bold' ? 2 : 1;
        }

        if (part.opens && end > index) {
            if (end - index >= 2) {
                opened.bold = index;
            }

            if (end - index !== 2) {
                opened.italic = end - 1;
            }
        }

        index = end - 1;
    }

    const root: Inline[] = [];
    const stack = [root];

    parts.forEach((part, index) => {
        const mark = marks.get(index);
        const current = stack[stack.length - 1];

        if (mark === 'bold' || mark === 'italic') {
            const inside: Inline[] = [];
            current.push(
                mark === 'bold' ? { bold: inside } : { italic: inside },
            );
            stack.push(inside);
        } else if (mark === 'end') {
            stack.pop();
        } else if (mark !== 'skip') {
            current.push(isStar(part) ? '*' : part);
        }
    });

    return joined(root);
}

/** Texts that follow each other as one, at every level. */
function joined(parts: Inline[]): Inline[] {
    const result: Inline[] = [];
    let text = '';

    for (const part of parts) {
        if (typeof part === 'string') {
            text += part;
            continue;
        }

        if (text !== '') {
            result.push(text);
            text = '';
        }

        result.push(
            'bold' in part
                ? { bold: joined(part.bold) }
                : 'italic' in part
                  ? { italic: joined(part.italic) }
                  : part,
        );
    }

    return text === '' ? result : [...result, text];
}

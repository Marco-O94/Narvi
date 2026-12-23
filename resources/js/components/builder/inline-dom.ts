import { parseInline } from '@/lib/inline';
import type { Inline } from '@/lib/inline';

/** A text with one look. The unit in which what is on the page and what is stored are compared. */
type Run = { text: string; bold: boolean; italic: boolean; href?: string };

type Look = Omit<Run, 'text'>;

const plain: Look = { bold: false, italic: false };

const sameLook = (a: Look, b: Look) =>
    a.bold === b.bold && a.italic === b.italic && a.href === b.href;

const runsOf = (parts: Inline[], look: Look = plain): Run[] =>
    parts.flatMap((part) =>
        typeof part === 'string'
            ? [{ ...look, text: part }]
            : 'bold' in part
              ? runsOf(part.bold, { ...look, bold: true })
              : 'italic' in part
                ? runsOf(part.italic, { ...look, italic: true })
                : runsOf(part.link, { ...look, href: part.href }),
    );

/** Runs that follow each other with the same look are one. */
const joined = (runs: Run[]) =>
    runs.reduce<Run[]>((all, run) => {
        const last = all.at(-1);

        if (last && sameLook(last, run)) {
            all[all.length - 1] = { ...last, text: last.text + run.text };
        } else if (run.text !== '') {
            all.push(run);
        }

        return all;
    }, []);

/**
 * A marker does not hold a space at its ends, and bold spaces look like any other: what is at the ends of a bold or an italic
 * part goes out of it.
 */
function trimmed(runs: Run[]): Run[] {
    const pieces = runs.flatMap((run) =>
        run.text
            .split(/(\s+)/)
            .filter(Boolean)
            .map((text) => ({ ...run, text })),
    );

    for (const mark of ['bold', 'italic'] as const) {
        for (const list of [pieces, pieces.toReversed()]) {
            list.forEach((piece, index) => {
                if (/^\s/.test(piece.text) && !list[index - 1]?.[mark]) {
                    piece[mark] = false;
                }
            });
        }
    }

    return joined(pieces);
}

const escape = (text: string) => text.replace(/[*[\]()\\]/g, '\\$&');

type Mark = 'bold' | 'italic' | 'href';

/** Which mark is inside which. */
const orders: Mark[][] = [
    ['bold', 'italic', 'href'],
    ['italic', 'bold', 'href'],
    ['href', 'bold', 'italic'],
    ['href', 'italic', 'bold'],
    ['bold', 'href', 'italic'],
    ['italic', 'href', 'bold'],
];

/** Write runs as text, with the first mark outside the others. */
function write(
    runs: Run[],
    [mark, ...inner]: Mark[],
    letters: (text: string) => string,
): string {
    if (mark === undefined) {
        return runs.map(({ text }) => letters(text)).join('');
    }

    let text = '';

    for (let start = 0, end = 0; start < runs.length; start = end) {
        const value = runs[start][mark];

        while (end < runs.length && runs[end][mark] === value) {
            end++;
        }

        const inside = write(runs.slice(start, end), inner, letters);
        text +=
            mark === 'href' && value !== undefined
                ? `[${inside}](${value})`
                : value === true
                  ? mark === 'bold'
                      ? `**${inside}**`
                      : `*${inside}*`
                  : inside;
    }

    return text;
}

/** Write one paragraph as a text that reads back as the same runs. */
function paragraph(runs: Run[]): string {
    const wanted = trimmed(runs);

    for (const letters of [(text: string) => text, escape]) {
        const texts = orders
            .map((order) => write(wanted, order, letters))
            .filter((text) =>
                isSame(trimmed(runsOf(parseInline(text))), wanted),
            )
            // A longer one has a link or a mark in two pieces.
            .sort((a, b) => a.length - b.length);

        if (texts.length > 0) {
            return texts[0];
        }
    }

    // Looks that the markers cannot say: the words count more.
    return escape(wanted.map(({ text }) => text).join(''));
}

const isSame = (a: Run[], b: Run[]) =>
    a.length === b.length &&
    a.every(
        (run, index) => run.text === b[index].text && sameLook(run, b[index]),
    );

const blocks = /^(P|DIV|LI|H[1-6]|BLOCKQUOTE)$/;

/** Read what is written on the page. Only bold, italic and links count: all the rest is its text. */
function read(node: Node, look: Look, paragraphs: Run[][]) {
    if (node.nodeType === 3) {
        paragraphs.at(-1)!.push({ ...look, text: node.nodeValue ?? '' });

        return;
    }

    const name = node.nodeName;

    if (name === 'BR') {
        paragraphs.at(-1)!.push({ ...look, text: '\n' });

        return;
    }

    const isBlock = blocks.test(name);

    if (isBlock && paragraphs.at(-1)!.length > 0) {
        paragraphs.push([]);
    }

    const inside: Look = {
        bold: look.bold || name === 'B' || name === 'STRONG',
        italic: look.italic || name === 'I' || name === 'EM',
        href:
            look.href ??
            (name === 'A'
                ? ((node as Element).getAttribute('href') ?? undefined)
                : undefined),
    };

    for (const child of node.childNodes) {
        read(child, inside, paragraphs);
    }

    if (isBlock) {
        paragraphs.push([]);
    }
}

type Kind = { format?: 'inline'; paragraphs?: boolean };

/** The text to store for what is written in an element. "before" is the text that was there. */
export function serialise(
    element: Node,
    { format, paragraphs: long }: Kind,
    before = '',
): string {
    const found: Run[][] = [[]];
    element.childNodes.forEach((child) => read(child, plain, found));

    const paragraphs = found
        .map((runs) => tidy(joined(runs)))
        .filter((runs) => runs.length > 0);
    const text = (
        format === 'inline'
            ? paragraphs.map(paragraph)
            : paragraphs.map((runs) => runs.map(({ text }) => text).join(''))
    ).join(long ? '\n\n' : ' ');

    // Written in another way it can say the same: what nobody changed stays as it was typed.
    const old = (long ? before.trim().split(blankLine) : [before])
        .map((value) =>
            tidy(
                runsOf(
                    format === 'inline' ? parseInline(value.trim()) : [value],
                ),
            ),
        )
        .filter((runs) => runs.length > 0);
    const isUnchanged =
        old.length === paragraphs.length &&
        old.every((runs, index) => isSame(runs, paragraphs[index]));

    return isUnchanged ? before : text;
}

/** What starts a new paragraph. */
export const blankLine = /\n\s*\n/;

/** A single line break is shown as a space. */
export const oneLine = (text: string) => text.replace(/\s*\n\s*/g, ' ');

/** In one line, and without the line break that a browser leaves at the end of what is written. */
function tidy(runs: Run[]): Run[] {
    const last = runs.at(-1);
    const tidied = last
        ? runs.with(-1, { ...last, text: last.text.replace(/\n+$/, '') })
        : runs;

    return joined(tidied.map((run) => ({ ...run, text: oneLine(run.text) })));
}

/** What to write in: the elements of a stored text, made without reading it as HTML. */
export function toNodes(text: string, { format, paragraphs }: Kind): Node[] {
    const show = (value: string) =>
        format === 'inline'
            ? parseInline(value).map(element)
            : [document.createTextNode(oneLine(value))];

    return paragraphs
        ? text
              .trim()
              .split(blankLine)
              .map((value) => {
                  const holder = document.createElement('p');
                  holder.append(...show(value));

                  if (value === '') {
                      // Gives the caret a line to stand on.
                      holder.append(document.createElement('br'));
                  }

                  return holder;
              })
        : show(text);
}

function element(part: Inline): Node {
    if (typeof part === 'string') {
        return document.createTextNode(oneLine(part));
    }

    const [name, inside] =
        'bold' in part
            ? (['strong', part.bold] as const)
            : 'italic' in part
              ? (['em', part.italic] as const)
              : (['a', part.link] as const);
    const made = document.createElement(name);

    if ('href' in part) {
        // Read back as it is. Nothing follows it: the builder stops every click on a link.
        made.setAttribute('href', part.href);
    }

    made.append(...inside.map(element));

    return made;
}

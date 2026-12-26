import { createElement, Fragment } from 'react';
import type { ReactNode } from 'react';
import { own } from '@/lib/own';

type Values = Record<string, string | number>;
/** What stands in place of ":name", or what draws the words between "<name>" and "</name>". */
type Parts = Record<string, ReactNode | ((words: ReactNode) => ReactNode)>;

/** Each file is a chunk of its own, and English needs none. PHP reads the same files. See docs/panel-language.md. */
const files = import.meta.glob<Record<string, string>>(
    ['../../../lang/*.json', '../../../modules/*/lang/*.json'],
    { import: 'default' },
);

let current = 'en';
let words: Record<string, string> = {};
/** By what t() gave, the English it came from. */
const sources = new Map<string, string>();

/** The language of the panel, for Intl and toLocaleString. */
export const language = () => current;

/**
 * Load the words of a language of the panel. Only app.tsx calls it, before the screen is drawn.
 *
 * shortcut: the first screen, that of the sign-in too, waits for the words of all the modules. Load those with the first screen after it when it feels slow.
 */
export async function speak(tag = 'en') {
    if (tag !== current) {
        const loaded = await Promise.all(
            Object.keys(files)
                .filter((path) => path.endsWith(`/lang/${tag}.json`))
                .map((path) => files[path]()),
        );
        words = Object.assign({}, ...loaded);
        current = tag;
    }
}

const translated = (text: string, context?: string) =>
    (context && own(words, `${text} [${context}]`)) || own(words, text) || text;

function remember(said: string, text: string) {
    if (current !== 'en') {
        sources.set(said, text);
    }

    return said;
}

/** The English of a text that t() or tn() gave, for what depends on the words, such as the icon of a button. */
export const english = (said: string) => sources.get(said) ?? said;

const fill = (text: string, values: Values = {}) =>
    text.replace(/:([a-z]\w*)/gi, (all, name: string) =>
        String(own(values, name) ?? all),
    );

/**
 * A text of the panel in its language. The key is the English text: t('Delete ":title"?', { title }).
 *
 * @param context  tells apart one English text with two translations. Its key is "Published [product]"
 */
export const t = (text: string, values?: Values, context?: string) =>
    remember(fill(translated(text, context), values), fill(text, values));

/**
 * A text that counts, both forms in one key: tn(':count page|:count pages', total). As trans_choice() of Laravel.
 *
 * shortcut: one form for 1 and one for the rest, which is right for English and Italian. Use Intl.PluralRules for a language with more.
 */
export function tn(text: string, count: number, values?: Values) {
    const form = (forms: string) => {
        const [one, other = one] = forms.split('|');

        return fill(count === 1 ? one : other, { count, ...values });
    };

    return remember(form(translated(text)), form(text));
}

/** A text that holds elements: tx('Read <a>the guide</a> of :name.', { a: (words) => <a href="/">{words}</a>, name: <b>Ada</b> }). */
export const tx = (text: string, parts: Parts, context?: string): ReactNode =>
    weave(translated(text, context), parts);

function weave(text: string, parts: Parts): ReactNode {
    const nodes: ReactNode[] = [];
    let end = 0;

    for (const found of text.matchAll(/<(\w+)>(.*?)<\/\1>|:([a-z]\w*)/gi)) {
        const [all, tag, inside, name] = found;
        const part = own(parts, tag ?? name);

        if (part !== undefined) {
            nodes.push(
                text.slice(end, found.index),
                typeof part === 'function' ? part(weave(inside, parts)) : part,
            );
            end = found.index + all.length;
        }
    }

    return [...nodes, text.slice(end)].map((node, key) =>
        createElement(Fragment, { key }, node),
    );
}

/**
 * A text outside any function, which is read before the language is known. Give it to t() where it is shown.
 *
 * @param _context  that of t(). Only the check of the texts reads it
 */
export const msg = (text: string, _context?: string) => text;

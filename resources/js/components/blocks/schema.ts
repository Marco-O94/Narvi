import { firstSentence } from '@/components/blocks/block-groups';
import { own } from '@/lib/own';
import { english, msg, t } from '@/lib/t';

/** The subset of JSON Schema a block describes its props in: schemas/props.json. */
export type PropSchema = {
    type: string | string[];
    title?: string;
    description?: string;
    /** In place of a description, for a tooltip beside the label. */
    tip?: string;
    default?: unknown;
    const?: unknown;
    enum?: unknown[];
    minimum?: number;
    maximum?: number;
    multipleOf?: number;
    maxLength?: number;
    pattern?: string;
    format?: string;
    /** What the prop is in the Markdown of a page, such as "label": the text of a link or of a button. "action" is what a press does. */
    role?: string;
    items?: PropSchema;
    minItems?: number;
    maxItems?: number;
    properties?: Record<string, PropSchema>;
    required?: string[];
};

export type Props = Record<string, unknown>;

/**
 * A schema with the help for a person: the first sentence of each description. The rest is for the agent that writes the block. A
 * choice has no format and no limit to tell, so its help waits in a tooltip.
 */
export const forPeople = ({
    description,
    ...schema
}: PropSchema): PropSchema => ({
    ...schema,
    ...(description !== undefined && {
        [schema.enum || schemaType(schema) === 'boolean'
            ? 'tip'
            : 'description']: firstSentence(description),
    }),
    ...(schema.items && { items: forPeople(schema.items) }),
    ...(schema.properties && {
        properties: Object.fromEntries(
            Object.entries(schema.properties).map(([name, property]) => [
                name,
                forPeople(property),
            ]),
        ),
    }),
});

// shortcut: a prop that accepts several types is edited as the first one, add a type picker when a block needs it
export const schemaType = (schema: PropSchema) =>
    [schema.type].flat().find((type) => type !== 'null');

/** Whether a value can be edited with the fields of its schema: a draft can hold a text where a list belongs. */
export function fits(schema: PropSchema, value: unknown): boolean {
    switch (schema.enum ? undefined : schemaType(schema)) {
        case 'array':
            return Array.isArray(value);
        case 'object':
            return (
                typeof value === 'object' &&
                value !== null &&
                !Array.isArray(value)
            );
        default:
            return true;
    }
}

/** What a required value starts from. Undefined when only the author can choose. */
export function initialValue(schema: PropSchema): unknown {
    const fixed = schema.default ?? schema.const;

    if (fixed !== undefined || schema.enum) {
        return fixed;
    }

    switch (schemaType(schema)) {
        case 'string':
            return '';
        case 'boolean':
            return false;
        case 'array':
            return [];
        case 'object':
            return Object.fromEntries(
                (schema.required ?? [])
                    .map((name) => [
                        name,
                        initialValue(schema.properties![name]),
                    ])
                    .filter(([, value]) => value !== undefined),
            );
        default:
            return undefined;
    }
}

/** Whether an optional value says nothing, so it is left out of the data. */
export function isBlank(schema: PropSchema, value: unknown): boolean {
    // A select has its own option for leaving the value out.
    if (schema.enum || schema.const !== undefined) {
        return value === undefined || value === schema.default;
    }

    if (typeof value === 'boolean') {
        return value === (schema.default ?? false);
    }

    if (Array.isArray(value)) {
        // With a default, an empty list says that nothing of it is wanted.
        return value.length === 0 && schema.default === undefined;
    }

    return value === undefined || value === '';
}

/** Names from HTML, for who does not know it. */
const plain: Record<string, string> = {
    href: 'link',
    src: 'image',
    alt: 'alternative text',
};

/** "newTab" becomes "New tab", and "buttonHref" becomes "Button link", in the language of the panel. */
export const humanise = (name: string) => t(inWords(name), {}, 'field');

function inWords(name: string) {
    const words = name
        .replace(/[A-Z]/g, ' $&')
        .toLowerCase()
        .replace(/\b(href|src|alt)\b/g, (word) => plain[word]);

    return words[0].toUpperCase() + words.slice(1);
}

/** What a setting is called: by its title, or else by its name. */
export const labelOf = (name: string, schema: PropSchema | undefined) =>
    schema?.title ? t(schema.title) : humanise(name);

/** What the values of a choice mean to a person, where the value is an abbreviation or a word of CSS. */
const words: Record<string, string> = {
    '': msg('None'),
    xs: msg('Extra small'),
    sm: msg('Small'),
    md: msg('Normal'),
    lg: msg('Large'),
    xl: msg('Extra large'),
    '2xl': msg('Extra large 2'),
    '3xl': msg('Extra large 3'),
    '4xl': msg('Extra large 4'),
    '5xl': msg('Extra large 5'),
    default: msg('Normal'),
    auto: msg('Automatic'),
    muted: msg('Quiet'),
    primary: msg('Brand colour'),
    highlight: msg('Highlighted'),
    start: msg('Left'),
    center: msg('Centre'),
    end: msg('Right'),
    between: msg('Spread to the edges'),
    stretch: msg('Stretched'),
    baseline: msg('On the same line of text'),
    halves: msg('2 columns'),
    thirds: msg('3 columns'),
    quarters: msg('4 columns'),
    sixths: msg('6 columns'),
    'one-two': msg('1/3 + 2/3'),
    'two-one': msg('2/3 + 1/3'),
    'two-three': msg('2/5 + 3/5'),
    'three-two': msg('3/5 + 2/5'),
    half: msg('Half of the window'),
    most: msg('Most of the window'),
    screen: msg('All of the window'),
    unordered: msg('Dots'),
    ordered: msg('Numbers'),
    natural: msg('As it is'),
    original: msg('As it is'),
    'days-hours-minutes': msg('Days, hours and minutes'),
    youtube: msg('YouTube'),
};

/** The same, of a set that has another meaning: a place from top to bottom, one in either direction, and a scale of buttons. */
const wordsIn = (options: unknown[], name?: string): Record<string, string> =>
    options.includes('baseline')
        ? { start: msg('Left or top'), end: msg('Right or bottom') }
        : options.includes('stretch') || name === 'contentPosition'
          ? { start: msg('Top'), center: msg('Middle'), end: msg('Bottom') }
          : options.includes('secondary')
            ? { primary: msg('Primary') }
            : name === 'slot'
              ? { '': msg('Main place') }
              : {};

/** A value of a choice, in words for people: "sm" is "Small", and "with-seconds" is "With seconds". What is stored stays the value. */
export function wordOf(
    option: unknown,
    options: unknown[],
    name?: string,
): string {
    if (typeof option === 'boolean') {
        return t(option ? 'Yes' : 'No');
    }

    if (typeof option !== 'string') {
        return JSON.stringify(option);
    }

    const word =
        own(wordsIn(options, name), option) ??
        own(words, option) ??
        // Anything else was written for people already.
        (/^[a-z][a-zA-Z0-9-]*$/.test(option)
            ? inWords(option.replaceAll('-', ' '))
            : option);

    return t(word, {}, 'choice');
}

/** What one of a list is called: "Links" holds a "Link". The English plural says it, whatever the language of the label is. */
export function itemName(item: PropSchema | undefined, list: string) {
    if (item?.title) {
        return t(item.title);
    }

    const one = english(list).replace(/s$/, '');

    return one === english(list) ? list : t(one, {}, 'field');
}

/** The schema of a value inside others, such as "items/2/answer". */
export const schemaAt = (
    schema: PropSchema,
    path: string,
): PropSchema | undefined =>
    path
        .split('/')
        .reduce<PropSchema | undefined>(
            (at, key) => at?.items ?? at?.properties?.[key],
            schema,
        );

export const valueAt = (value: unknown, path: string): unknown =>
    path
        .split('/')
        .reduce<unknown>(
            (at, key) =>
                typeof at === 'object' && at !== null
                    ? (at as Props)[key]
                    : undefined,
            value,
        );

/** The same value with another one inside it. Undefined takes the name out of its object. */
export function withValue(
    value: unknown,
    path: string,
    next: unknown,
): unknown {
    const [key, ...rest] = path.split('/');
    const inside =
        rest.length === 0
            ? next
            : withValue(valueAt(value, key), rest.join('/'), next);

    if (Array.isArray(value)) {
        return value.with(Number(key), inside);
    }

    const { [key]: _, ...others } = (value ?? {}) as Props;

    // In its place, so that what was only written again is the same JSON.
    return inside === undefined
        ? others
        : { ...((value ?? {}) as Props), [key]: inside };
}

/** Values that tell a reader nothing. */
const isAddress = (name: string, { format }: PropSchema) =>
    format === 'image' || /^(anchor|videoId)$|href$/i.test(name);

/** The first text an author typed, to tell apart two blocks, or two items of a list, of the same kind. */
export const firstText = (
    schema: PropSchema,
    value: Props,
): string | undefined =>
    Object.entries(schema.properties ?? {})
        .filter(
            ([name, property]) => !property.enum && !isAddress(name, property),
        )
        .map(([name]) =>
            Array.isArray(value[name]) ? value[name][0] : value[name],
        )
        .find((text) => typeof text === 'string' && text !== '') as
        | string
        | undefined;

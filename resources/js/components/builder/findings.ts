import {
    humanise,
    itemName,
    schemaAt,
    valueAt,
} from '@/components/blocks/schema';
import { errorsByBlock, typeOf, walk } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { inside, inWords } from '@/lib/error-words';
import { language, t } from '@/lib/t';

/** Something to look at, at a JSON Pointer from the blocks: "/0/children/1/props/level". */
export type Found = { path: string; message: string };

/** The block that a pointer is about, and the prop in it. */
export function targetOf(blocks: BlockInstance[], path: string) {
    const [[id, errors] = []] = Object.entries(
        errorsByBlock(blocks, { [`blocks${path}`]: '' }),
    );

    return {
        block: walk(blocks).find((block) => block.id === id),
        prop: /^\/props\/(.*)/.exec(Object.keys(errors ?? {})[0])?.[1] ?? '',
    };
}

/**
 * What to do in an empty prop: "Write the text of the button.", or of an item, "Write the text of link 4." Another language would
 * need the gender of each label, so there it is the same for all, as in askFor().
 */
function askOf({ title, props }: BlockType, prop: string) {
    if (language() !== 'en') {
        return t('This cannot be empty.');
    }

    const keys = prop.split('/');
    const at = (length: number) =>
        schemaAt(props, keys.slice(0, length).join('/'));
    const nameOf = (length: number): string => {
        const key = keys[length - 1];

        return /^\d+$/.test(key)
            ? `${inside(itemName(at(length), humanise(keys[length - 2])))} ${Number(key) + 1}`
            : `the ${
                  // Of a button, where visitors read it.
                  key === 'label' && at(length)?.role === 'label'
                      ? 'text'
                      : inside(at(length)?.title ?? humanise(key))
              }`;
    };
    const schema = at(keys.length);
    const name = nameOf(keys.length);
    // An item of a list is nearer than the block.
    const owner =
        keys.length > 2 ? nameOf(keys.length - 1) : `the ${inside(title)}`;

    if (keys.at(-1) === 'href') {
        return `Write where ${owner} leads.`;
    }

    return `${schema?.enum || schema?.format === 'image' ? 'Choose' : 'Write'} ${name}${
        // Not "the text of the text".
        name === owner ? '' : ` of ${owner}`
    }.`;
}

/** The server says once, of what holds them, which props are missing. Here each is said at its own field. */
const eachMissing = ({ path, message }: Found): Found[] =>
    /^The required properties \((.+)\) are missing$/
        .exec(message)?.[1]
        .split(', ')
        .map((name) => ({
            path: `${path}/${name}`,
            message: 'This field is required.',
        })) ?? [{ path, message }];

/** Two rules can ask for the same: it is one thing to look at. */
export const unique = (found: Found[]) => [
    ...new Map(
        found.map((one) => [`${one.path} ${one.message}`, one]),
    ).values(),
];

const isHolder = (value: unknown) =>
    typeof value === 'object' && value !== null;

/** What was found, for the person who edits the blocks: without what they changed since it was looked for, and in their words. */
export const forPerson = (
    found: Found[],
    checked: BlockInstance[],
    blocks: BlockInstance[],
    catalogue: BlockType[],
) =>
    unique(
        found.flatMap(eachMissing).flatMap(({ path, message }) => {
            const { block, prop } = targetOf(checked, path);

            if (!block || prop === '') {
                return [{ path, message: inWords(message) }];
            }

            const now = walk(blocks).find(({ id }) => id === block.id);
            const before = valueAt(block.props, prop);
            const after = valueAt(now?.props, prop);
            const type = typeOf(catalogue, block.type);

            // An error about a list or an object says nothing about the fields in it, which change at every letter.
            return before === after || (isHolder(before) && isHolder(after))
                ? [
                      {
                          path,
                          message: inWords(message, type && askOf(type, prop)),
                      },
                  ]
                : [];
        }),
    );

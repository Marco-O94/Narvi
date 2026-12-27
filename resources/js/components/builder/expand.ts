import { filled } from '@/blocks/inside';
import type { Place } from '@/blocks/inside';
import type { BlockNode } from '@/blocks/render';
import { fits, schemaType } from '@/components/blocks/schema';
import type { Props, PropSchema } from '@/components/blocks/schema';
import { retarget, typeOf } from '@/components/blocks/tree';
import type { BlockType } from '@/components/blocks/tree';

/** A part of a composite or of a fallback, ready to draw: a primitive or a markup block. */
export type Part = Place & {
    /** Only of a block that an action can have as its target. */
    id?: string;
    type: string;
    props: Props;
    children: Part[];
    /** The place of the markup block around it that it goes in. */
    slot?: string;
    /** The prop of the composite that each bound value comes from, by its path here: { "text": "title" }. */
    origins: Record<string, string>;
};

/** Where a value of a part is in the props of the composite, or null for one that the composite fixes. */
export function originOf(
    origins: Record<string, string>,
    at: string,
): string | null {
    for (let end = at.length; end > 0; end = at.lastIndexOf('/', end - 1)) {
        const start = at.slice(0, end);

        if (Object.hasOwn(origins, start)) {
            return origins[start] + at.slice(end);
        }
    }

    return null;
}

/** The tree that stands for a block: that of a composite, or the fallback of one whose code does not run now. */
const treeOf = (type: BlockType | undefined) =>
    type?.tree ?? (type?.file ? undefined : type?.fallback);

/**
 * Replace a composite by its tree, as BlockRegistry::expand() does on the server: tests/fixtures/expand.json holds the two
 * together. In the browser so that a letter written on the page is drawn at once. Null when a part is not installed.
 */
export function expand(
    node: {
        id?: string;
        slot?: string;
        type: string;
        props: Props;
        /** Left out, the fallback keeps the place for them. */
        children?: BlockNode[];
    } & Place,
    catalogue: BlockType[],
    depth = 0,
): Part | null {
    if (node.$bind) {
        return placeOf(node);
    }

    const definition = typeOf(catalogue, node.type);

    // As deep as the server allows: a composite may contain itself until the server refuses it.
    if (!definition || depth > 64) {
        return null;
    }

    const tree = treeOf(definition);
    const children = node.children?.map((child) =>
        expand(child, catalogue, depth + 1),
    );

    if (children?.includes(null)) {
        return null;
    }

    if (!tree) {
        return {
            ...(definition.actions && { id: node.id }),
            ...(node.slot !== undefined && { slot: node.slot }),
            type: node.type,
            props: node.props,
            children: (children ?? []) as Part[],
            origins: {},
        };
    }

    const bound = bind(
        scoped(tree, node.id ?? ''),
        { ...defaultsOf(definition), ...node.props },
        catalogue,
        depth + 1,
    );
    const part = bound && children ? filled(bound, children as Part[]) : bound;

    return part && node.slot !== undefined
        ? { ...part, slot: node.slot }
        : part;
}

/** The place of the blocks inside, in the tree of a fallback. */
const placeOf = ({ $bind, slot }: Pick<Part, '$bind' | 'slot'>): Part => ({
    $bind,
    ...(slot !== undefined && { slot }),
    type: '',
    props: {},
    children: [],
    origins: {},
});

/** What the fallback of a block that runs draws in its place, while its file is on the way and after an error. */
export function instead(
    node: Pick<Part, 'id' | 'type' | 'props'> & Partial<Part>,
    catalogue: BlockType[],
): Part | null {
    const part = expand(
        { id: node.id, type: node.type, props: node.props },
        catalogue.map((type) =>
            type.type === node.type ? { ...type, file: null } : type,
        ),
    );

    return part && node.origins ? through(part, node.origins) : part;
}

/** The tree with ids for one instance of the composite alone, as Actions::scoped() gives it on the server. */
export function scoped(tree: BlockNode, scope: string): BlockNode {
    const name = (id: string) => (id === tree.id ? scope : `${scope}/${id}`);
    const node = (one: BlockNode, place: string): BlockNode =>
        one.$bind
            ? one
            : {
                  ...one,
                  id: name(one.id ?? `#${place}`),
                  props: retarget(one.props, name),
                  children: one.children.map((child, index) =>
                      node(child, `${place}.${index}`),
                  ),
              };

    return { ...node(tree, ''), id: scope };
}

export const defaultsOf = ({ props }: BlockType): Props =>
    Object.fromEntries(
        Object.entries(props.properties ?? {})
            .filter(([, { default: value }]) => value !== undefined)
            .map(([name, { default: value }]) => [name, value]),
    );

function bind(
    node: BlockNode,
    given: Props,
    catalogue: BlockType[],
    depth: number,
): Part | null {
    if (node.$bind) {
        return placeOf(node);
    }

    const bound: Record<string, string> = {};
    const props = resolve(node.props, given, '', bound) as Props;
    const type = typeOf(catalogue, node.type);
    const children = node.children.map((child) =>
        bind(child, given, catalogue, depth + 1),
    );

    if (!type || depth > 64 || children.includes(null)) {
        return null;
    }

    if (treeOf(type)) {
        const part = expand(
            { id: node.id, slot: node.slot, type: node.type, props },
            catalogue,
            depth + 1,
        );

        return part && filled(through(part, bound), children as Part[]);
    }

    return {
        ...(type.actions && { id: node.id }),
        ...(node.slot !== undefined && { slot: node.slot }),
        type: node.type,
        props,
        children: children as Part[],
        origins: bound,
    };
}

/** The parts of a composite inside another one, whose values come from the props of the outer one. */
const through = (part: Part, bound: Record<string, string>): Part => ({
    ...part,
    children: part.children.map((child) => through(child, bound)),
    origins: Object.fromEntries(
        Object.entries(part.origins)
            .map(([at, origin]) => [at, originOf(bound, origin)])
            .filter(([, origin]) => origin !== null),
    ) as Record<string, string>,
});

const binding = (value: unknown): string | undefined =>
    typeof value === 'object' && value !== null && '$bind' in value
        ? String(value.$bind)
        : undefined;

/** Put the given props where a tree has {"$bind": "prop"}. "bound" gets which prop went where. */
export function resolve(
    value: unknown,
    given: Props,
    at = '',
    bound: Record<string, string> = {},
): unknown {
    const name = binding(value);

    if (name !== undefined) {
        bound[at] = name;

        return given[name];
    }

    if (typeof value !== 'object' || value === null) {
        return value;
    }

    // Binding an optional prop that is left out, and that has no default, leaves the key out, as if never written.
    const isThere = (item: unknown) => {
        const prop = binding(item);

        return prop === undefined || given[prop] !== undefined;
    };
    const inside = (key: string | number) =>
        at === '' ? `${key}` : `${at}/${key}`;

    return Array.isArray(value)
        ? value
              .filter(isThere)
              .map((item, index) => resolve(item, given, inside(index), bound))
        : Object.fromEntries(
              Object.entries(value)
                  .filter(([, item]) => isThere(item))
                  .map(([key, item]) => [
                      key,
                      resolve(item, given, inside(key), bound),
                  ]),
          );
}

/** Stands for a text that is not written yet: a block leaves out an empty one, and there would be nothing to write in. */
export const EMPTY = '\u200b';

/** Stands for an image that is not chosen yet. */
export const NO_IMAGE = `data:image/svg+xml,${encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="400" viewBox="0 0 640 400"><path fill="#8883" d="M0 0h640v400H0z"/><g fill="none" stroke="#888" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"><rect width="96" height="96" x="272" y="152" rx="10"/><circle cx="302" cy="182" r="10"/><path d="m368 218-18-18a10 10 0 0 0-14 0l-48 48"/></g></svg>',
)}`;

/**
 * Props that a component can draw. A draft can miss a required value, or hold one of another type, and a component counts on what
 * its schema promises.
 */
export function drawable(schema: PropSchema, value: unknown): unknown {
    const type = schemaType(schema);

    if (schema.enum) {
        return schema.enum.includes(value)
            ? value
            : (schema.default ?? schema.enum[0]);
    }

    switch (type) {
        case 'string':
            if (schema.format === 'date-time') {
                // Half written it is no date, and a component could fail on it.
                return Number.isNaN(Date.parse(String(value)))
                    ? '2100-01-01T00:00:00Z'
                    : value;
            }

            return typeof value === 'string' && value !== ''
                ? value
                : schema.format === 'image'
                  ? NO_IMAGE
                  : EMPTY;
        case 'integer':
        case 'number':
            return typeof value === 'number' ? value : (schema.minimum ?? 0);
        case 'boolean':
            return value === true;
        case 'array':
            return (fits(schema, value) ? (value as unknown[]) : []).map(
                (item) => drawable(schema.items!, item),
            );
        case 'object': {
            const given = (fits(schema, value) ? value : {}) as Props;

            return Object.fromEntries(
                Object.entries(schema.properties ?? {})
                    .filter(
                        ([name]) =>
                            given[name] !== undefined ||
                            schema.required?.includes(name),
                    )
                    .map(([name, property]) => [
                        name,
                        drawable(property, given[name]),
                    ]),
            );
        }
        default:
            return value;
    }
}

import { createElement, Fragment, useId } from 'react';
import type { ReactNode } from 'react';
import { useMovement } from '@/blocks/movement';
import { BlockImage } from '@/lib/block-image';
import { BlockText } from '@/lib/block-text';
import { safeUrl } from '@/lib/safe-url';
import lists from '../../../schemas/markup.json';

/** Where the value of a prop goes. */
type Prop = { prop: string; format?: string; default?: unknown };

type Node =
    | string
    | Prop
    | { slot: true }
    | {
          tag: string;
          attributes: Record<string, string | Prop>;
          children: Node[];
      };

/** A markup block as Narvi\Core\Blocks\MarkupFilter gives it. In "style", and in what a drawing refers to, {{name}} is an id of the block. */
export type Drawing = { nodes: Node[]; style: string };

type Use = {
    /** Of this use of the block, in front of each of its ids. */
    id: string;
    props: Record<string, unknown>;
    children: ReactNode;
};

const html = new Set(lists.html);
const svg = new Set(lists.svg);
const attributes = lists.attributes as Record<
    string,
    Record<string, string | string[]>
>;

/** The attributes that React writes in another way than with a capital letter for each hyphen. */
const reactNames: Record<string, string> = {
    class: 'className',
    colspan: 'colSpan',
    rowspan: 'rowSpan',
};

const nameIn = (name: string) =>
    Object.hasOwn(reactNames, name)
        ? reactNames[name]
        : name.startsWith('aria-')
          ? name
          : name.replace(/-([a-z])/g, (_, letter: string) =>
                letter.toUpperCase(),
            );

const kindOf = (tag: string, name: string) =>
    [tag, ...(svg.has(tag) ? ['svg *'] : []), '*']
        .filter((of) => Object.hasOwn(attributes, of))
        .map((of) => attributes[of])
        .find((of) => Object.hasOwn(of, name))?.[name];

const valueOf = (
    { prop, default: fallback }: Prop,
    { props }: Use,
): string | number | undefined => {
    const value = Object.hasOwn(props, prop) ? props[prop] : fallback;

    return typeof value === 'string' || typeof value === 'number'
        ? value
        : undefined;
};

const withIds = (text: string, id: string) =>
    text.replace(/\{\{([\w-]*)\}\}/g, (_, name: string) =>
        name === '' ? id : `${id}-${name}`,
    );

const words = (text: string, change: (word: string) => string) =>
    text.split(/\s+/).filter(Boolean).map(change).join(' ');

/** Undefined leaves the attribute out. */
function attribute(
    kind: string | string[] | undefined,
    given: string | Prop,
    use: Use,
): string | number | undefined {
    const value = typeof given === 'string' ? given : valueOf(given, use);

    if (value === undefined || typeof value === 'number') {
        return kind === 'value' ? value : undefined;
    }

    switch (kind) {
        case 'class':
            // No class of the site has this in front, so none of them reaches the block.
            return words(value, (name) => `_${name}`);
        case 'id':
        case 'ids':
            return words(value, (name) => `${use.id}-${name}`);
        case 'address':
        case 'local':
            return typeof given === 'string'
                ? value.replace(/^#?/, `#${use.id}-`)
                : safeUrl(value);
        case 'value':
            return withIds(value, use.id);
        case 'text':
            return value;
        default:
            return Array.isArray(kind) && kind.includes(value)
                ? value
                : undefined;
    }
}

/** The texts of a drawing. The builder puts an element around a text that is written in place, and SVG shows none of HTML. */
const textOf = (node: Node, use: Use) =>
    typeof node === 'string'
        ? node
        : 'prop' in node
          ? `${valueOf(node, use) ?? ''}`
          : undefined;

function draw(nodes: Node[], use: Use, inSvg = false): ReactNode {
    return nodes.map((node, index) => (
        // They never reorder.
        // eslint-disable-next-line react/no-array-index-key
        <Fragment key={index}>{drawOne(node, use, inSvg)}</Fragment>
    ));
}

function drawOne(node: Node, use: Use, inSvg: boolean): ReactNode {
    if (typeof node === 'string') {
        return node;
    }

    if ('slot' in node) {
        return <div data-markup-slot="">{use.children}</div>;
    }

    if ('prop' in node) {
        const value = valueOf(node, use);

        return typeof value === 'string' ? (
            <BlockText
                at={node.prop}
                value={value}
                format={node.format === 'inline' ? 'inline' : undefined}
            />
        ) : (
            value
        );
    }

    const { tag, children } = node;
    const isDrawing = inSvg || tag === 'svg';

    if (!(isDrawing ? svg : html).has(tag)) {
        throw new Error(`A markup block cannot have <${tag}>.`);
    }

    const given = Object.fromEntries(
        Object.entries(node.attributes)
            .map(([name, value]) => [
                nameIn(name),
                attribute(kindOf(tag, name), value, use),
            ])
            // React has something to say about some names also when they have no value.
            .filter(([, value]) => value !== undefined),
    );

    if (tag === 'img') {
        const { src } = node.attributes;
        const address = safeUrl(
            typeof src === 'object'
                ? (valueOf(src, use) as string | undefined)
                : undefined,
        );

        return (
            address && (
                <BlockImage
                    src={address}
                    alt={`${given.alt ?? ''}`}
                    className={given.className as string | undefined}
                />
            )
        );
    }

    if (children.length === 0) {
        return createElement(tag, given);
    }

    const texts = isDrawing
        ? children.map((child) => textOf(child, use))
        : [undefined];

    return createElement(
        tag,
        given,
        // One text: React wants no more in a <title>.
        texts.includes(undefined)
            ? children.map((child, index) =>
                  // They never reorder.
                  // eslint-disable-next-line react/no-array-index-key
                  createElement(
                      Fragment,
                      { key: index },
                      texts[index] ?? drawOne(child, use, isDrawing),
                  ),
              )
            : texts.join(''),
    );
}

/**
 * A block of HTML, SVG and CSS that nobody of this repository wrote. It is elements of React from the lists of schemas/markup.json, never a text of
 * HTML. Its style holds inside it and stops at the blocks that a page puts in it, and the element around it cuts off what is drawn outside.
 */
export function MarkupBlock({
    drawing,
    props,
    children,
}: {
    drawing: Drawing;
    props: Record<string, unknown>;
    children?: ReactNode;
}) {
    const id = useId();
    const { isMoving } = useMovement();

    return (
        <div data-markup={isMoving ? '' : 'still'}>
            {drawing.style !== '' && (
                <style>{withIds(drawing.style, id)}</style>
            )}
            {/* The style reaches what is in here, so neither the element that holds the block in its place nor itself. */}
            <div id={id} className="contents">
                {draw(drawing.nodes, { id, props, children })}
            </div>
        </div>
    );
}

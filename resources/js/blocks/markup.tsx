import {
    Children,
    createElement,
    Fragment,
    isValidElement,
    useContext,
    useEffect,
    useId,
    useRef,
    useState,
} from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { ActionButton } from '@/blocks/actions';
import type { Action } from '@/blocks/actions';
import { useMovement } from '@/blocks/movement';
import { useInPage } from '@/blocks/page-width';
import type { BlockNode } from '@/blocks/render';
import { DetailsMenu } from '@/components/ui/details-menu';
import { BlockImage, BlockImagesContext } from '@/lib/block-image';
import type { BlockImages } from '@/lib/block-image';
import { BlockText } from '@/lib/block-text';
import { safeUrl } from '@/lib/safe-url';
import lists from '../../../schemas/markup.json';

/** Where the value of a prop goes. */
type Prop = { prop: string; format?: string; default?: unknown };

type Node =
    | string
    | Prop
    | { slot: true | string }
    | {
          tag: string;
          attributes: Record<string, string | Prop>;
          children: Node[];
      };

/**
 * A markup block as Narvi\Core\Blocks\MarkupFilter gives it. In "style", and in what a drawing refers to, {{name}} is an id of the block, and
 * url({{$name}}) the image of a prop.
 */
export type Drawing = {
    nodes: Node[];
    style: string;
    /** The props whose image the style shows. */
    images?: Prop[];
    /** The names of the places for blocks, when they have one. "" is the place without. */
    slots?: string[];
    /** Whether it mixes its colours with what is under it. */
    blends?: boolean;
};

type Use = {
    /** Of this use of the block, in front of each of its ids. */
    id: string;
    props: Record<string, unknown>;
    /** The blocks for a place, by its name. */
    inside: (slot: string) => ReactNode;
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
    datetime: 'dateTime',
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

/** The address of an image of the media library, and of no other: a style and a drawing load it by themselves, without what BlockImage does. */
const inLibrary = (value: unknown): value is string =>
    typeof value === 'string' && /^\/storage\/media\/[\w.-]+$/.test(value);

/** An address of this site. Who saves the page can change it without an approval, and no visitor may then ask another site. */
const isHere = (value: unknown): value is string =>
    typeof value === 'string' && /^\/(?![/\\])/.test(value);

/** The largest copy of an image: the original can be larger than any page needs, or many times heavier. */
const copyOf = (src: string, images: BlockImages) => {
    const image = Object.hasOwn(images, src) ? images[src] : undefined;
    const copy = image?.variants.at(-1);

    return image && copy && copy.width <= image.width
        ? { src: copy.src, scale: copy.width / image.width }
        : { src, scale: 1 };
};

/** The style of one use of the block, with its images. One that is not there leaves the rest of its declaration. */
const styleOf = ({ style, images = [] }: Drawing, use: Use, all: BlockImages) =>
    withIds(
        images.reduce((text, image) => {
            const value = valueOf(image, use);
            const { src, scale } = copyOf(`${value}`, all);

            return text.replaceAll(
                `url({{$${image.prop}}})`,
                !inLibrary(value) || !inLibrary(src)
                    ? 'none'
                    : scale === 1
                      ? `url("${src}")`
                      : // It keeps the size of the original where the style gives none.
                        `image-set(url("${src}") ${scale.toFixed(4)}x)`,
            );
        }, style),
        use.id,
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
            // From a prop it is the name of a place of the page, for the links of any other.
            return typeof given === 'string'
                ? `${use.id}-${value}`
                : /^[a-z][a-z0-9-]*$/.test(value)
                  ? value
                  : undefined;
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
        case 'language':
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
        const name = node.slot === true ? '' : node.slot;

        return <div data-markup-slot={name}>{use.inside(name)}</div>;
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
        const value = typeof src === 'object' && valueOf(src, use);
        const address = isHere(value) && safeUrl(value);

        return (
            address && (
                <SharpImage
                    {...given}
                    src={address}
                    alt={`${given.alt ?? ''}`}
                />
            )
        );
    }

    if (tag === 'image') {
        const { href } = node.attributes;
        const address = typeof href === 'object' && valueOf(href, use);

        return (
            inLibrary(address) && <DrawnImage {...given} address={address} />
        );
    }

    if (tag === 'button') {
        const { action } = node.attributes;

        return (
            <ActionButton
                {...given}
                does={use.props[(action as Prop).prop] as Action}
            >
                {draw(children, use)}
            </ActionButton>
        );
    }

    // A menu, and not a part of a text that stays open while the rest is read.
    if (tag === 'details' && hasTag(children, 'nav')) {
        return <DetailsMenu {...given}>{draw(children, use)}</DetailsMenu>;
    }

    if (tag === 'details' && 'open' in given) {
        return (
            <details {...given} open>
                {draw(children, use)}
            </details>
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

const unknownImage: BlockImages[string] = { width: 0, height: 0, variants: [] };

/**
 * An image that fills a frame of any shape. The browser chooses a copy by the width of the frame, and one that "object-fit: cover" crops at its
 * sides is drawn wider than that. One that is stretched to a taller frame needs the pixels of its height too.
 */
function SharpImage({
    src,
    ...props
}: Omit<ComponentProps<typeof BlockImage>, 'ref' | 'sizes'>) {
    const images = useContext(BlockImagesContext);
    const { width, height, variants } = Object.hasOwn(images, src)
        ? images[src]
        : unknownImage;
    const element = useRef<HTMLImageElement>(null);
    const [drawn, setDrawn] = useState(0);

    useEffect(() => {
        if (height === 0 || !('ResizeObserver' in window)) {
            return;
        }

        const observer = new ResizeObserver(([{ target, contentRect }]) => {
            const wide = /^(cover|fill)?$/.test(
                getComputedStyle(target).objectFit,
            )
                ? Math.ceil((contentRect.height * width) / height)
                : 0;
            const { currentSrc } = target as HTMLImageElement;
            const chosen =
                variants.find((copy) => currentSrc.endsWith(copy.src))?.width ??
                0;

            // Never back to a smaller copy, and never another one when that of the browser is enough.
            if (
                wide > contentRect.width + 1 &&
                chosen < wide * window.devicePixelRatio
            ) {
                setDrawn((before) => Math.max(before, wide));
            }
        });
        observer.observe(element.current!);

        return () => observer.disconnect();
    }, [width, height, variants]);

    return (
        <BlockImage
            {...props}
            ref={element}
            src={src}
            sizes={drawn > 0 ? `${drawn}px` : undefined}
        />
    );
}

/** An image in an <svg>. */
const DrawnImage = ({
    address,
    ...props
}: { address: string } & ComponentProps<'image'>) => (
    <image
        {...props}
        href={copyOf(address, useContext(BlockImagesContext)).src}
    />
);

/** A bar takes less of the window than this, and more of its width. */
const HALF = 0.5;

/**
 * Leaves the room of a bar that stays at the top while the page goes by, so that a link to a part of the page stops under it. Not in the
 * builder, which has bars of its own.
 */
function useBar(host: { current: HTMLElement | null }, isOn: boolean) {
    useEffect(() => {
        if (!isOn || document.querySelector('[data-builder]')) {
            return;
        }

        const { style } = document.documentElement;
        const measure = () => {
            const rooms = [...host.current!.querySelectorAll('*')].map(
                (element) => {
                    const { position, top } = getComputedStyle(element);

                    if (
                        position !== 'sticky' ||
                        top === 'auto' ||
                        element.closest('[data-markup]') !== host.current
                    ) {
                        return 0;
                    }

                    let around = element.parentElement!;

                    while (getComputedStyle(around).display === 'contents') {
                        around = around.parentElement!;
                    }

                    const { width, height } = element.getBoundingClientRect();

                    return around.clientHeight > window.innerHeight &&
                        width > window.innerWidth * HALF &&
                        height < window.innerHeight * HALF
                        ? parseFloat(top) + height
                        : 0;
                },
            );
            const room = Math.max(0, ...rooms);
            style.scrollPaddingTop = room > 0 ? `${room}px` : '';
        };

        measure();
        window.addEventListener('resize', measure);

        return () => {
            window.removeEventListener('resize', measure);
            style.scrollPaddingTop = '';
        };
    }, [host, isOn]);
}

/** Whether a page has its own <main> in one of these blocks, and so gets no other around them. */
export const holdsMain = (blocks: BlockNode[]): boolean =>
    blocks.some(
        ({ drawing, children }) =>
            (drawing && hasTag(drawing.nodes, 'main')) || holdsMain(children),
    );

const hasTag = (nodes: Node[], tag: string): boolean =>
    nodes.some(
        (node) =>
            typeof node === 'object' &&
            'tag' in node &&
            (node.tag === tag || hasTag(node.children, tag)),
    );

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
    const images = useContext(BlockImagesContext);
    const host = useRef<HTMLDivElement>(null);
    const { slots = [''] } = drawing;
    const style = useInPage(drawing.style);
    useBar(host, drawing.style.includes('position:sticky'));

    // What names no place, or one that is not there, goes in the one without a name, or else in the first.
    const usual = slots.includes('') ? '' : slots[0];
    const use: Use = {
        id,
        props,
        inside: (name) =>
            slots.length === 1
                ? children
                : Children.toArray(children).filter((child) => {
                      const slot = isValidElement<{ slot?: string }>(child)
                          ? child.props.slot
                          : undefined;

                      return (
                          name ===
                          (slot !== undefined && slots.includes(slot)
                              ? slot
                              : usual)
                      );
                  }),
    };

    return (
        <div
            ref={host}
            data-markup={isMoving ? '' : 'still'}
            data-blends={drawing.blends ? '' : undefined}
        >
            {drawing.style !== '' && (
                <style>{styleOf({ ...drawing, style }, use, images)}</style>
            )}
            {/* The style reaches what is in here, so neither the element that holds the block in its place nor itself. */}
            <div id={id} className="contents">
                {draw(drawing.nodes, use)}
            </div>
        </div>
    );
}

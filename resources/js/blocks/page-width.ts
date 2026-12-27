import { createContext, useContext, useMemo } from 'react';
import type { CSSProperties } from 'react';

/** The width of the page that the builder draws, in pixels. Null on a public page, which is as wide as the window. */
export const PageWidthContext = createContext<number | null>(null);

/** The style of a block, asking for the width of the page where it asks for that of the window. */
export function useInPage(style: string) {
    const width = useContext(PageWidthContext);

    return useMemo(
        () => (width === null ? style : inPage(style, width)),
        [style, width],
    );
}

const pixels = { px: 1, em: 16, rem: 16 };

const length = String.raw`(-?[\d.]+)(px|r?em)?`;
const plain = new RegExp(`^(min|max)-width:${length}$`);
const range = new RegExp(
    `^(?:${length}(<=?|>=?))?width(?:(<=?|>=?)${length})?$`,
);

const inPixels = (value: string, unit = 'px') =>
    Number(value) * pixels[unit as keyof typeof pixels];

const compare = (a: number, sign: string, b: number) =>
    (sign.endsWith('=') && a === b) || (sign[0] === '<' ? a < b : a > b);

/** Whether a page of this width has a feature of a media query. Undefined for one that does not ask for the width. */
function matches(feature: string, width: number): boolean | undefined {
    const text = feature.replace(/\s+/g, '').toLowerCase();
    const old = plain.exec(text);

    if (old) {
        const edge = inPixels(old[2], old[3]);

        return old[1] === 'min' ? width >= edge : width <= edge;
    }

    const [, low, lowUnit, before, after, high, highUnit] =
        range.exec(text) ?? [];

    return before === undefined && after === undefined
        ? undefined
        : (before === undefined ||
              compare(inPixels(low, lowUnit), before, width)) &&
              (after === undefined ||
                  compare(width, after, inPixels(high, highUnit)));
}

/**
 * The builder draws the page in its own window, at the width of another one: "vw" and the media queries for the width would answer for the
 * window. The height stays that of the window. What Tailwind writes in the name of a class, such as "\[1vw\]", is no value.
 */
export function inPage(style: string, width: number): string {
    return ofPage(
        style.replace(/@media[^{;]*/g, (query) =>
            query.replace(/\(([^()]*)\)/g, (whole, feature: string) => {
                const answer = matches(feature, width);

                return answer === undefined
                    ? whole
                    : answer
                      ? '(min-width:0)'
                      : '(max-width:0)';
            }),
        ),
        (part) => `${Number((part * width).toFixed(3))}px`,
    );
}

const ofPage = (style: string, say: (part: number) => string) =>
    style.replace(
        /(?<![\w.#\\-])(-?(?:\d+\.?\d*|\.\d+))[sld]?v[wi](?![\w\\-])/gi,
        (_, value: string) => say(Number(value) / 100),
    );

/** For the "style" of an element, which does not know the width: the builder sets this variable on the page and on its windows. */
export const pageWidthStyle = (width: number) =>
    ({ '--page-width': `${width}px` }) as CSSProperties;

type Make = (type: unknown, props: Props, key?: unknown) => unknown;
type Props = { style?: Record<string, unknown> } | null;

/** What makes the elements of a block with code in the builder: "vw" in the "style" of one is of the page too. */
export const jsxInPage = (runtime: Record<string, unknown>) => {
    const inPageToo =
        (make: Make): Make =>
        (type, props, key) =>
            make(
                type,
                props?.style
                    ? {
                          ...props,
                          style: Object.fromEntries(
                              Object.entries(props.style).map(
                                  ([name, value]) => [
                                      name,
                                      typeof value === 'string'
                                          ? ofPage(
                                                value,
                                                (part) =>
                                                    `calc(var(--page-width) * ${part})`,
                                            )
                                          : value,
                                  ],
                              ),
                          ),
                      }
                    : props,
                key,
            );

    return {
        ...runtime,
        jsx: inPageToo(runtime.jsx as Make),
        jsxs: inPageToo(runtime.jsxs as Make),
    };
};

import { createContext, Fragment, useContext } from 'react';
import type { ComponentType, ReactNode } from 'react';
import { inlineUrl, parseInline } from '@/lib/inline';
import type { Inline } from '@/lib/inline';

export type BlockTextProps = {
    /** Where the value is in the props of the block, such as "text" or "items/2/answer". */
    at: string;
    value: string;
    /** Bold, italic and links, for a prop with "format": "inline" in block.json. Without it the text is shown as it is. */
    format?: 'inline';
    /** A blank line starts a new <p>, and the texts are in no other element. */
    paragraphs?: boolean;
};

/** What the page builder writes a text in place with. Null everywhere else, so none of it reaches the public site. */
export const BlockTextContext =
    createContext<ComponentType<BlockTextProps> | null>(null);

/**
 * The one way for a block to show a text from its props that people write in place. It adds no element of its own, and never
 * reads HTML: a tag in the text is shown as it is typed.
 */
export function BlockText(props: BlockTextProps) {
    const Editor = useContext(BlockTextContext);

    return Editor ? <Editor {...props} /> : <InlineText {...props} />;
}

/** The text as a visitor sees it. */
export function InlineText({ value, format, paragraphs }: BlockTextProps) {
    const show = (text: string) =>
        format === 'inline' ? nodes(parseInline(text)) : text;

    return paragraphs
        ? value
              .trim()
              .split(/\n\s*\n/)
              .map((paragraph, index) => (
                  // Paragraphs have no identity of their own, and they hold no state.
                  // eslint-disable-next-line react/no-array-index-key
                  <p key={index}>{show(paragraph)}</p>
              ))
        : show(value);
}

const nodes = (parts: Inline[]): ReactNode =>
    parts.map((part, index) =>
        typeof part === 'string' ? (
            part
        ) : (
            // The parts have no identity of their own, and they hold no state.
            // eslint-disable-next-line react/no-array-index-key
            <Fragment key={index}>{element(part)}</Fragment>
        ),
    );

function element(part: Exclude<Inline, string>): ReactNode {
    if ('bold' in part) {
        return <strong>{nodes(part.bold)}</strong>;
    }

    if ('italic' in part) {
        return <em>{nodes(part.italic)}</em>;
    }

    const href = inlineUrl(part.href);

    return href === undefined ? (
        nodes(part.link)
    ) : (
        <a
            href={href}
            className="rounded-sm font-medium underline underline-offset-4 hover:decoration-2 focus-visible:outline-2 focus-visible:outline-current"
        >
            {nodes(part.link)}
        </a>
    );
}

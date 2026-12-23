import { usePage } from '@inertiajs/react';
import { Component } from 'react';
import type { ReactElement, ReactNode } from 'react';
import { publicComponents } from '@/blocks/public-components';
import { RenderBlock } from '@/blocks/render';
import type { BlockNode } from '@/blocks/render';
import { CurrentPageContext } from '@/components/ui/page-link';
import { BlockImagesContext } from '@/lib/block-image';
import type { BlockImages } from '@/lib/block-image';

export type FrameProps = {
    header: BlockNode[];
    footer: BlockNode[];
    images: BlockImages;
};

/** The header and the footer of the site around the content of a page. */
export function Frame({
    header,
    footer,
    images,
    children,
}: {
    /** The builder draws by itself the one that it changes. */
    header: BlockNode[] | ReactElement;
    footer: BlockNode[] | ReactElement;
    images: BlockImages;
    children: ReactNode;
}) {
    const draw = (part: BlockNode[] | ReactElement) =>
        Array.isArray(part) ? <Blocks blocks={part} /> : part;
    const isEmpty = (part: BlockNode[] | ReactElement) =>
        Array.isArray(part) && part.length === 0;
    const path = usePage().url.replace(/[?#].*$/, '');

    return (
        <CurrentPageContext value={path}>
            <BlockImagesContext value={images}>
                {/* The blocks follow the width of this element, not of the window: a preview of the panel gives them another. */}
                <div className="@container flex min-h-svh flex-col">
                    {!isEmpty(header) && <header>{draw(header)}</header>}
                    <main className="flex-1">{children}</main>
                    {!isEmpty(footer) && (
                        <footer className="border-t">{draw(footer)}</footer>
                    )}
                </div>
            </BlockImagesContext>
        </CurrentPageContext>
    );
}

export function Blocks({ blocks }: { blocks: BlockNode[] }) {
    return blocks.map((block, index) => (
        // The blocks come from the server and never reorder here.
        // eslint-disable-next-line react/no-array-index-key
        <BlockBoundary key={index}>
            <RenderBlock node={block} components={publicComponents} />
        </BlockBoundary>
    ));
}

/** Leaves out a block that fails to render, instead of the whole page. React logs the error to the console. */
class BlockBoundary extends Component<
    { children: ReactNode },
    { failed: boolean }
> {
    state = { failed: false };

    static getDerivedStateFromError() {
        return { failed: true };
    }

    render() {
        return this.state.failed ? null : this.props.children;
    }
}

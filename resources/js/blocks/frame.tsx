import { usePage } from '@inertiajs/react';
import { Component } from 'react';
import type { ReactNode } from 'react';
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
}: FrameProps & { children: ReactNode }) {
    const path = usePage().url.replace(/[?#].*$/, '');

    return (
        <CurrentPageContext value={path}>
            <BlockImagesContext value={images}>
                {/* The blocks follow the width of this element, not of the window: a preview of the panel gives them another. */}
                <div className="@container flex min-h-svh flex-col">
                    {header.length > 0 && (
                        <header>
                            <Blocks blocks={header} />
                        </header>
                    )}
                    <main className="flex-1">{children}</main>
                    {footer.length > 0 && (
                        <footer className="border-t">
                            <Blocks blocks={footer} />
                        </footer>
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

import { Head } from '@inertiajs/react';
import { Component } from 'react';
import type { ReactNode } from 'react';
import { components } from '@/blocks/components';
import { RenderBlock } from '@/blocks/render';
import type { BlockNode } from '@/blocks/render';

type Props = {
    title: string;
    description: string | null;
    header: BlockNode[];
    blocks: BlockNode[];
    footer: BlockNode[];
};

export default function Page({
    title,
    description,
    header,
    blocks,
    footer,
}: Props) {
    return (
        <>
            <Head title={title}>
                {description && (
                    <meta
                        head-key="description"
                        name="description"
                        content={description}
                    />
                )}
            </Head>
            {header.length > 0 && (
                <header>
                    <Blocks blocks={header} />
                </header>
            )}
            <main>
                <Blocks blocks={blocks} />
            </main>
            {footer.length > 0 && (
                <footer>
                    <Blocks blocks={footer} />
                </footer>
            )}
        </>
    );
}

function Blocks({ blocks }: { blocks: BlockNode[] }) {
    return blocks.map((block, index) => (
        // The blocks come from the server and never reorder here.
        // eslint-disable-next-line react/no-array-index-key
        <BlockBoundary key={index}>
            <RenderBlock node={block} components={components} />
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

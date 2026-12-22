import { Head } from '@inertiajs/react';
import { Blocks, Frame } from '@/blocks/frame';
import type { FrameProps } from '@/blocks/frame';
import type { BlockNode } from '@/blocks/render';

type Props = FrameProps & {
    title: string;
    description: string | null;
    blocks: BlockNode[];
};

export default function Page({ title, description, blocks, ...frame }: Props) {
    return (
        <Frame {...frame}>
            <Head title={title}>
                {description && (
                    <meta
                        head-key="description"
                        name="description"
                        content={description}
                    />
                )}
            </Head>
            <Blocks blocks={blocks} />
        </Frame>
    );
}

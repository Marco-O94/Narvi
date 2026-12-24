import { Blocks } from '@/blocks/frame';
import type { BlockNode } from '@/blocks/render';

export default function Product({
    product,
    blocks,
}: {
    product: { name: string };
    blocks: BlockNode[];
}) {
    return (
        <>
            <h1>{product.name}</h1>
            <Blocks blocks={blocks} />
        </>
    );
}

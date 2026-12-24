import type { ComponentProps } from 'react';
import { Blocks } from '@/blocks/frame';
import type { BlockNode } from '@/blocks/render';
import SiteLayout from '@/layouts/site-layout';

type Props = Omit<ComponentProps<typeof SiteLayout>, 'children'> & {
    blocks: BlockNode[];
};

export default function Page({ blocks, ...page }: Props) {
    return (
        <SiteLayout {...page}>
            <Blocks blocks={blocks} />
        </SiteLayout>
    );
}

import type { ComponentProps } from 'react';
import { Blocks } from '@/blocks/frame';
import { holdsMain } from '@/blocks/markup';
import type { BlockNode } from '@/blocks/render';
import SiteLayout from '@/layouts/site-layout';

type Props = Omit<ComponentProps<typeof SiteLayout>, 'children'> & {
    blocks: BlockNode[];
};

export default function Page({ blocks, ...page }: Props) {
    return (
        <SiteLayout {...page} hasMain={holdsMain(blocks)}>
            <Blocks blocks={blocks} />
        </SiteLayout>
    );
}

import type { ReactNode } from 'react';
import { Tabs as TabList } from '@/components/ui/tabs';
import { BlockText } from '@/lib/block-text';
import { own } from '@/lib/own';

const aligns = { start: '', center: 'justify-center' };

type Props = {
    label: string;
    labels: string[];
    align?: keyof typeof aligns;
    children?: ReactNode;
};

export default function Tabs({
    label,
    labels,
    align = 'start',
    children,
}: Props) {
    return (
        <TabList
            label={label}
            tabs={labels.map((text, index) => (
                // With the text as the key, the builder would lose the one being written at each letter.
                // eslint-disable-next-line react/no-array-index-key
                <BlockText key={index} at={`labels/${index}`} value={text} />
            ))}
            listClassName={own(aligns, align)}
        >
            {children}
        </TabList>
    );
}

import { useId, useRef, useState } from 'react';
import { BlockSettings } from '@/components/blocks/block-settings';
import { BlockTree } from '@/components/blocks/block-tree';
import type { usePreview } from '@/components/blocks/preview';
import { append, remove, trail } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import InputError from '@/components/input-error';
import { Appear } from '@/components/motion';

/** One list of blocks: its tree, and the settings of the selected block. */
export function BlockEditor({
    title,
    blocks,
    catalogue,
    preview,
    onChange,
}: {
    title: string;
    blocks: BlockInstance[];
    catalogue: BlockType[];
    preview: ReturnType<typeof usePreview>;
    onChange: (blocks: BlockInstance[]) => void;
}) {
    const headingId = useId();
    const heading = useRef<HTMLHeadingElement>(null);
    const [selectedId, setSelectedId] = useState<string | null>(null);
    const selected = selectedId && trail(blocks, selectedId).at(-1);

    return (
        <>
            <section aria-labelledby={headingId} className="space-y-3">
                <h2
                    id={headingId}
                    ref={heading}
                    tabIndex={-1}
                    className="text-base font-medium outline-none"
                >
                    {title}
                </h2>
                <InputError message={preview.pageError} />
                <BlockTree
                    blocks={blocks}
                    catalogue={catalogue}
                    errors={preview.errors}
                    selectedId={selectedId}
                    onSelect={setSelectedId}
                    onAdd={(parentId, block) => {
                        onChange(append(blocks, parentId, block));
                        setSelectedId(block.id);
                    }}
                />
            </section>

            {selected && (
                <Appear key={selected.id} from={{ y: 6 }}>
                    <BlockSettings
                        blocks={blocks}
                        block={selected}
                        catalogue={catalogue}
                        errors={preview.errors[selected.id] ?? {}}
                        onChange={onChange}
                        onRemove={() => {
                            onChange(remove(blocks, selected.id));
                            setSelectedId(null);
                            heading.current?.focus();
                        }}
                    />
                </Appear>
            )}
        </>
    );
}

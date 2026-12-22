import { ArrowLeft } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { BlockSettings } from '@/components/blocks/block-settings';
import { BlockTree } from '@/components/blocks/block-tree';
import type { usePreview } from '@/components/blocks/preview';
import { append, remove, trail } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import InputError from '@/components/input-error';
import { Appear } from '@/components/motion';
import { Button } from '@/components/ui/button';

/** One list of blocks, or in its place the settings of the block that is open. */
export function BlockEditor({
    title,
    blocks,
    catalogue,
    preview,
    onChange,
    selectedId,
    onSelect,
}: {
    title: string;
    blocks: BlockInstance[];
    catalogue: BlockType[];
    preview: ReturnType<typeof usePreview>;
    onChange: (blocks: BlockInstance[]) => void;
    /** For who shows the open block elsewhere too. With onSelect. */
    selectedId?: string | null;
    onSelect?: (id: string | null) => void;
}) {
    const headingId = useId();
    const editor = useRef<HTMLDivElement>(null);
    const [ownId, setOwnId] = useState<string | null>(null);
    const select = onSelect ?? setOwnId;
    const openId = selectedId === undefined ? ownId : selectedId;
    const open = openId === null ? undefined : trail(blocks, openId).at(-1);

    // The list and the settings take each other's place, and the focus would be lost with what it was on.
    const last = useRef(open?.id);
    useEffect(() => {
        if (last.current === open?.id) {
            return;
        }

        const row = editor.current?.querySelector<HTMLElement>(
            `[data-block-row="${last.current}"]`,
        );
        last.current = open?.id;
        (
            row ?? editor.current?.querySelector<HTMLElement>('[tabindex="-1"]')
        )?.focus();
    }, [open?.id]);

    return (
        <div ref={editor} className="min-w-0">
            {open ? (
                <Appear key={open.id} from={{ y: 6 }} className="space-y-3">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="-ml-2.5 text-muted-foreground"
                        onClick={() => select(null)}
                    >
                        <ArrowLeft />
                        All blocks
                    </Button>
                    <BlockSettings
                        blocks={blocks}
                        block={open}
                        catalogue={catalogue}
                        errors={preview.errors[open.id] ?? {}}
                        onChange={onChange}
                        onRemove={() => {
                            onChange(remove(blocks, open.id));
                            select(null);
                        }}
                    />
                </Appear>
            ) : (
                <section aria-labelledby={headingId} className="space-y-3">
                    <h2
                        id={headingId}
                        tabIndex={-1}
                        className="text-base/6 font-semibold outline-none"
                    >
                        {title}
                    </h2>
                    <InputError message={preview.pageError} />
                    <BlockTree
                        blocks={blocks}
                        catalogue={catalogue}
                        errors={preview.errors}
                        onSelect={select}
                        onAdd={(parentId, block) => {
                            onChange(append(blocks, parentId, block));
                            select(block.id);
                        }}
                    />
                </section>
            )}
        </div>
    );
}

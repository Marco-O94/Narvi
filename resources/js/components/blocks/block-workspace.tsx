import { useState } from 'react';
import type { ReactNode } from 'react';
import { BlockEditor } from '@/components/blocks/block-editor';
import { Preview } from '@/components/blocks/preview';
import type { usePreview } from '@/components/blocks/preview';
import { trail } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { cn } from '@/lib/utils';

/** A list of blocks beside what it looks like. A screen narrower than two columns shows one of the two at a time. */
export function BlockWorkspace({
    title,
    blocks,
    catalogue,
    preview,
    onChange,
    nav,
    side,
}: {
    title: string;
    blocks: BlockInstance[];
    catalogue: BlockType[];
    preview: ReturnType<typeof usePreview>;
    onChange: (blocks: BlockInstance[]) => void;
    /** Above the left column, whatever it shows: the SectionNav, and what must stay mounted. */
    nav?: ReactNode;
    /** At the left in place of the blocks, while the preview stays. */
    side?: ReactNode;
}) {
    const [selectedId, setSelectedId] = useState<string | null>(null);
    const [view, setView] = useState('edit');

    // The preview knows only the outermost blocks.
    const root = selectedId === null ? undefined : trail(blocks, selectedId)[0];
    const editing = side === undefined;
    const previewing = editing && view === 'preview';

    // What a refused save marked is in the list, which the preview may hide.
    const [refusals, setRefusals] = useState(preview.refusals);

    if (refusals !== preview.refusals) {
        setRefusals(preview.refusals);
        setView('edit');
    }

    return (
        <div className="grid items-start gap-x-8 gap-y-6 xl:grid-cols-[24rem_minmax(0,1fr)]">
            <div className="min-w-0 space-y-6">
                {nav}
                {editing && (
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        aria-label="What to show"
                        value={view}
                        onValueChange={(value) => value && setView(value)}
                        className="xl:hidden"
                    >
                        <ToggleGroupItem value="edit" className="px-4">
                            Edit
                        </ToggleGroupItem>
                        <ToggleGroupItem value="preview" className="px-4">
                            Preview
                        </ToggleGroupItem>
                    </ToggleGroup>
                )}
                {editing ? (
                    <div className={cn(previewing && 'max-xl:hidden')}>
                        <BlockEditor
                            title={title}
                            blocks={blocks}
                            catalogue={catalogue}
                            preview={preview}
                            onChange={onChange}
                            selectedId={selectedId}
                            onSelect={setSelectedId}
                        />
                    </div>
                ) : (
                    side
                )}
            </div>
            <div
                className={cn(
                    // Under the top bar and a sticky PageHeader.
                    'min-w-0 xl:sticky xl:top-40',
                    !previewing && 'max-xl:hidden',
                )}
            >
                <Preview
                    tree={preview.tree}
                    failed={preview.failed}
                    invalid={preview.invalid}
                    selected={
                        editing && root ? blocks.indexOf(root) : undefined
                    }
                    onSelect={
                        editing
                            ? (index) => {
                                  setSelectedId(blocks[index]?.id ?? null);
                                  setView('edit');
                              }
                            : undefined
                    }
                />
            </div>
        </div>
    );
}

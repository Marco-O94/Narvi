import { useState } from 'react';
import type { PointerEvent } from 'react';
import {
    blockLook,
    firstSentence,
    groupBlocks,
} from '@/components/blocks/block-groups';
import type { BlockType } from '@/components/blocks/tree';
import { hasThumb, Thumb } from '@/components/builder/thumb';
import { Input } from '@/components/ui/input';

/** Every block there is, to drag onto the page or to click. */
export function AddTab({
    catalogue,
    place,
    onAdd,
    onGrab,
}: {
    catalogue: BlockType[];
    /** Where a click puts a block, such as "after Heading". */
    place: string;
    onAdd: (type: BlockType) => void;
    onGrab: (event: PointerEvent<HTMLElement>, type: BlockType) => void;
}) {
    const [search, setSearch] = useState('');
    const words = search.toLowerCase().trim();
    const groups = groupBlocks(
        catalogue.filter(({ type, title, description }) =>
            `${title} ${type} ${description}`.toLowerCase().includes(words),
        ),
    );

    return (
        <div className="space-y-5 p-4">
            <div className="space-y-2">
                <Input
                    type="search"
                    aria-label="Search blocks"
                    placeholder="Search blocks"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                />
                <p className="text-xs/5 text-muted-foreground">
                    Drag a block onto the page, or click it to add it {place}.
                </p>
            </div>
            {groups.length === 0 && (
                <p role="status" className="text-sm/6 text-muted-foreground">
                    No block matches the search.
                </p>
            )}
            {groups.map(({ title, blocks }) => (
                <section key={title} aria-label={title}>
                    <h2 className="mb-2 text-sm/5 font-medium">{title}</h2>
                    <ul className="grid grid-cols-2 gap-2">
                        {blocks.map((type) => {
                            const Icon = blockLook(type.type).icon;

                            return (
                                <li key={type.type} className="min-w-0">
                                    <button
                                        type="button"
                                        title={firstSentence(type.description)}
                                        onPointerDown={(event) => {
                                            if (
                                                event.button === 0 &&
                                                event.pointerType === 'mouse'
                                            ) {
                                                onGrab(event, type);
                                            }
                                        }}
                                        onClick={() => onAdd(type)}
                                        className="flex h-full min-h-19 w-full cursor-grab flex-col items-center justify-center gap-2 rounded-md border bg-card p-2 text-center text-xs/4 font-medium transition-[border-color,translate,scale] duration-140 outline-none select-none hover:-translate-y-0.5 hover:border-foreground/40 focus-visible:ring-[3px] focus-visible:ring-ring/50 active:translate-y-0 active:scale-98"
                                    >
                                        {hasThumb(type.type) ? (
                                            <Thumb type={type.type} />
                                        ) : (
                                            <Icon
                                                aria-hidden="true"
                                                className="size-5 text-muted-foreground"
                                            />
                                        )}
                                        {type.title}
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                </section>
            ))}
        </div>
    );
}

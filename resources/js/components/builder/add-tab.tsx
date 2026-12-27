import { Plus } from 'lucide-react';
import { useState } from 'react';
import type { PointerEvent, ReactNode } from 'react';
import {
    blockLook,
    findBlocks,
    firstSentence,
} from '@/components/blocks/block-groups';
import type { BlockType } from '@/components/blocks/tree';
import { hasThumb, Thumb } from '@/components/builder/thumb';
import { SearchField } from '@/components/search-field';
import { t } from '@/lib/t';
import { cn } from '@/lib/utils';

const tile =
    "group/tile relative isolate flex h-full min-h-19 w-full cursor-grab touch-pan-y flex-col items-center justify-center gap-2 rounded-md border bg-card px-2 pt-3 pb-2.5 text-center text-[13px]/4.25 outline-ring select-none [transition:opacity_180ms,border-color_140ms,background-color_140ms,translate_180ms_var(--ease-motion),scale_140ms_var(--ease-motion)] before:absolute before:-inset-px before:-z-1 before:rounded-[inherit] before:opacity-0 before:shadow-[0_1px_2px_rgb(26_28_34/0.08),0_8px_16px_-8px_rgb(26_28_34/0.3)] before:transition-opacity before:duration-180 before:ease-[ease] before:content-[''] hover:border-input hover:bg-background hover:before:opacity-100 focus-visible:border-input focus-visible:bg-background focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:before:opacity-100 data-held:opacity-30 lively:hover:-translate-y-0.5 lively:active:translate-y-0 lively:active:scale-98";

/** Shown when the tile is pointed at or has the focus. The tile itself is what is pressed and dragged. */
const onHover =
    'absolute opacity-0 duration-140 ease-[ease] group-hover/tile:opacity-100 group-focus-visible/tile:opacity-100';

/** Every block there is, to drag onto the page or to click. */
export function AddTab({
    catalogue,
    hint,
    onAdd,
    onGrab,
}: {
    catalogue: BlockType[];
    /** Where a click puts a block, such as "Drag, or click to add after Heading." */
    hint: ReactNode;
    onAdd: (type: BlockType) => void;
    onGrab: (event: PointerEvent<HTMLElement>, type: BlockType) => void;
}) {
    const [search, setSearch] = useState('');
    const groups = findBlocks(
        catalogue.filter(({ held }) => !held),
        search,
    );

    return (
        <div className="space-y-5 p-4">
            <div className="space-y-3">
                <SearchField
                    size="sm"
                    label={t('Search blocks')}
                    value={search}
                    shortcut
                    results={groups.flatMap(({ blocks }) => blocks).length}
                    onSearch={setSearch}
                />
                <p className="text-xs/4.5 text-muted-foreground [&_b]:font-semibold [&_b]:text-foreground">
                    {hint}
                </p>
            </div>
            {groups.length === 0 && (
                <p className="text-sm/6 text-muted-foreground">
                    {t('No block matches the search.')}
                </p>
            )}
            {groups.map(({ title, blocks }) => (
                <section key={title} aria-label={t(title)}>
                    <h2 className="mb-2 text-[13px]/5 font-semibold">
                        {t(title)}
                    </h2>
                    <ul className="grid grid-cols-2 gap-2">
                        {blocks.map((type) => {
                            const Icon = blockLook(type.type).icon;

                            return (
                                <li key={type.type} className="min-w-0">
                                    <button
                                        type="button"
                                        data-tile=""
                                        aria-label={t('Add :title', {
                                            title: type.title,
                                        })}
                                        title={firstSentence(type.description)}
                                        onPointerDown={(event) => {
                                            if (event.button === 0) {
                                                onGrab(event, type);
                                            }
                                        }}
                                        onClick={() => onAdd(type)}
                                        className={tile}
                                    >
                                        <span
                                            aria-hidden="true"
                                            className={cn(
                                                onHover,
                                                'top-2 left-2 h-2.5 w-1.5 bg-[radial-gradient(circle,var(--muted-foreground)_1px,transparent_1.4px)] bg-size-[4px_4px] transition-opacity',
                                            )}
                                        />
                                        <span
                                            aria-hidden="true"
                                            className={cn(
                                                onHover,
                                                'top-1 right-1 grid size-5 place-items-center rounded-sm transition-[opacity,background-color] hover:bg-primary hover:text-primary-foreground',
                                            )}
                                        >
                                            <Plus className="size-3.5" />
                                        </span>
                                        {hasThumb(type.type) ? (
                                            <Thumb type={type.type} />
                                        ) : (
                                            <Icon
                                                aria-hidden="true"
                                                strokeWidth={1.75}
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

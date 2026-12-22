import { SearchX } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import {
    blockLook,
    firstSentence,
    groupBlocks,
} from '@/components/blocks/block-groups';
import type { BlockType } from '@/components/blocks/tree';
import { EmptyState } from '@/components/empty-state';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';

/** Every block that can go in a place, to choose one. */
export function BlockPicker({
    options,
    onPick,
    trigger,
}: {
    options: BlockType[];
    onPick: (type: BlockType) => void;
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');
    const field = useRef<HTMLInputElement>(null);

    const words = search.toLowerCase().trim();
    const groups = groupBlocks(
        options.filter(({ type, title, description }) =>
            `${title} ${type} ${description}`.toLowerCase().includes(words),
        ),
    );

    return (
        <Dialog
            open={open}
            onOpenChange={(open) => {
                setOpen(open);
                setSearch('');
            }}
        >
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent
                className="flex h-[40rem] flex-col sm:max-w-[640px]"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    field.current?.focus();
                }}
            >
                <DialogTitle>Add a block</DialogTitle>
                <DialogDescription className="sr-only">
                    Choose what to add. You can move it afterwards.
                </DialogDescription>
                <Input
                    ref={field}
                    type="search"
                    aria-label="Search the blocks"
                    placeholder="Search the blocks"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    className="shrink-0"
                />
                <div className="-mx-6 -mb-6 min-h-0 flex-1 space-y-6 overflow-y-auto border-t px-6 py-5">
                    {groups.map(({ title, blocks }) => (
                        <section key={title} aria-label={title}>
                            <h3 className="mb-2 text-sm/5 font-medium">
                                {title}
                            </h3>
                            <ul className="grid gap-1 sm:grid-cols-2">
                                {blocks.map((type) => {
                                    const Icon = blockLook(type.type).icon;

                                    return (
                                        <li key={type.type} className="min-w-0">
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setOpen(false);
                                                    onPick(type);
                                                }}
                                                className="-mx-2 flex w-[calc(100%+1rem)] items-start gap-3 rounded-md p-2 text-left transition-colors outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                            >
                                                <span className="flex size-9 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground">
                                                    <Icon
                                                        aria-hidden="true"
                                                        className="size-4"
                                                    />
                                                </span>
                                                <span className="min-w-0">
                                                    <span className="block text-sm/5 font-medium">
                                                        {type.title}
                                                    </span>
                                                    <span className="line-clamp-2 text-xs/5 text-muted-foreground">
                                                        {firstSentence(
                                                            type.description,
                                                        )}
                                                    </span>
                                                </span>
                                            </button>
                                        </li>
                                    );
                                })}
                            </ul>
                        </section>
                    ))}
                    {groups.length === 0 && (
                        <EmptyState
                            icon={SearchX}
                            title="No block matches"
                            action={
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => {
                                        setSearch('');
                                        field.current?.focus();
                                    }}
                                >
                                    Clear search
                                </Button>
                            }
                        />
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}

import { Form, Head, Link, useRemember } from '@inertiajs/react';
import { Download, PackagePlus, Search, SearchX, Upload } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import BlockController from '@/actions/App/Http/Controllers/Admin/BlockController';
import type { BlockNode } from '@/blocks/render';
import {
    blockGroups,
    blockLook,
    firstSentence,
    groupBlocks,
} from '@/components/blocks/block-groups';
import { BlockStage } from '@/components/blocks/block-stage';
import { EmptyState } from '@/components/empty-state';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { Page, PageHeader } from '@/components/page';
import { Toolbar } from '@/components/toolbar';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Violations } from '@/components/violations';
import { cn } from '@/lib/utils';
import { downloadAll, index, show } from '@/routes/admin/blocks';
import { exampleLook } from './example-look';

type Block = {
    type: string;
    source: 'shipped' | 'installed';
    title: string;
    description: string;
    /** Only the first one: the others are on the page of the block. */
    fixtures: { name: string; tree: BlockNode | null }[];
};

const everything = { search: '', source: 'all', kind: 'all' };

const namespaceOf = (type: string) => type.split('/')[0];

const sourceName = (namespace: string) =>
    namespace === 'core'
        ? 'Narvi'
        : namespace[0].toUpperCase() + namespace.slice(1);

export default function BlockCatalogue({
    blocks,
    canManage,
}: {
    blocks: Block[];
    canManage: boolean;
}) {
    // Kept in the history: Back from the page of a block finds the same blocks.
    const [filters, setFilters] = useRemember(everything);
    const field = useRef<HTMLInputElement>(null);

    const words = filters.search.trim().toLowerCase();
    const shown = blocks.filter(
        ({ type, title, description }) =>
            `${title} ${type} ${description}`.toLowerCase().includes(words) &&
            [namespaceOf(type), 'all'].includes(filters.source) &&
            [blockLook(type).group, 'all'].includes(filters.kind),
    );
    const sources = [...new Set(blocks.map(({ type }) => namespaceOf(type)))];

    return (
        <Page>
            <Head title="Blocks" />

            <PageHeader
                title="Blocks"
                description="The pieces your pages are made of."
                actions={
                    <>
                        {blocks.some(
                            ({ source }) => source === 'installed',
                        ) && (
                            <Button variant="outline" asChild>
                                <a href={downloadAll.url()}>
                                    <Download />
                                    Download installed
                                </a>
                            </Button>
                        )}
                        {canManage && <InstallDialog />}
                    </>
                }
            />

            <Toolbar
                end={
                    <p role="status" className="tabular-nums">
                        {shown.length} {shown.length === 1 ? 'block' : 'blocks'}
                    </p>
                }
            >
                <div className="relative w-full sm:w-72">
                    <Search
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-y-0 left-3 my-auto size-4 text-muted-foreground"
                    />
                    <Input
                        ref={field}
                        type="search"
                        aria-label="Search the blocks"
                        placeholder="Search the blocks"
                        value={filters.search}
                        onChange={(event) =>
                            setFilters({
                                ...filters,
                                search: event.target.value,
                            })
                        }
                        className="pl-9"
                    />
                </div>
                <Filter
                    label="Source"
                    all="All sources"
                    options={sources.map((source) => [
                        source,
                        sourceName(source),
                    ])}
                    value={filters.source}
                    onChange={(source) => setFilters({ ...filters, source })}
                />
                <Filter
                    label="Kind"
                    all="All kinds"
                    options={blockGroups.map(({ title }) => [title, title])}
                    value={filters.kind}
                    onChange={(kind) => setFilters({ ...filters, kind })}
                />
            </Toolbar>

            {groupBlocks(shown).map(({ title, description, blocks }) => (
                <section key={title} aria-label={title} className="space-y-4">
                    <div>
                        <h2 className="text-base/6 font-semibold">{title}</h2>
                        <p className="text-sm/6 text-muted-foreground">
                            {description}
                        </p>
                    </div>
                    <AnimatedList
                        className={cn(
                            'grid gap-6',
                            title === 'Ready-made sections'
                                ? 'md:grid-cols-2'
                                : 'sm:grid-cols-2 xl:grid-cols-3',
                        )}
                    >
                        {blocks.map((block) => (
                            <AnimatedItem key={block.type} className="min-w-0">
                                <BlockTile block={block} />
                            </AnimatedItem>
                        ))}
                    </AnimatedList>
                </section>
            ))}

            {shown.length === 0 && (
                <EmptyState
                    icon={SearchX}
                    title="No block matches"
                    action={
                        <Button
                            variant="outline"
                            onClick={() => {
                                setFilters(everything);
                                field.current?.focus();
                            }}
                        >
                            Clear filters
                        </Button>
                    }
                />
            )}
        </Page>
    );
}

function Filter({
    label,
    all,
    options,
    value,
    onChange,
}: {
    label: string;
    all: string;
    options: [value: string, name: string][];
    value: string;
    onChange: (value: string) => void;
}) {
    return (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger aria-label={label} className="max-sm:flex-1">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value="all">{all}</SelectItem>
                {options.map(([value, name]) => (
                    <SelectItem key={value} value={value}>
                        {name}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

function BlockTile({ block }: { block: Block }) {
    const tree = block.fixtures[0]?.tree ?? null;
    const { group, icon: Icon, width, padded } = exampleLook(block.type, tree);
    // A new array on each render would clear the error of a block that failed, and render it again.
    const nodes = useMemo(() => tree && [tree], [tree]);
    const [namespace, name] = block.type.split('/');

    return (
        <article className="relative flex h-full flex-col overflow-hidden rounded-lg border bg-card transition-[border-color,box-shadow] duration-150 focus-within:border-foreground/25 focus-within:shadow-raised hover:border-foreground/25 hover:shadow-raised">
            <div
                aria-hidden="true"
                className={cn(
                    'border-b bg-muted text-sm/6 text-muted-foreground',
                    // Room for the tallest of them.
                    group === 'Ready-made sections'
                        ? 'aspect-video'
                        : 'aspect-[16/10]',
                )}
            >
                {nodes && padded ? (
                    <BlockStage tree={nodes} width={width} padded crop inert />
                ) : nodes ? (
                    // A sheet on the canvas, as in the previews. A long one is cut at the bottom.
                    <div className="flex h-full overflow-hidden p-5">
                        <div className="my-auto w-full">
                            <BlockStage tree={nodes} width={width} inert />
                        </div>
                    </div>
                ) : (
                    <div className="flex h-full flex-col items-center justify-center gap-2">
                        <Icon className="size-6" />
                        No preview
                    </div>
                )}
            </div>
            <div className="space-y-1 p-4">
                <div className="flex items-center justify-between gap-3">
                    <h3 className="min-w-0 text-sm/5 font-medium">
                        {/* Only here, and drawn over the whole tile: around the example it would hold other links and forms. */}
                        <Link
                            href={show([namespace, name])}
                            className="wrap-anywhere outline-none after:absolute after:inset-0 after:rounded-lg after:ring-ring/50 after:ring-inset focus-visible:after:ring-[3px]"
                        >
                            {block.title}
                        </Link>
                    </h3>
                    {block.source === 'installed' && <Badge>Installed</Badge>}
                </div>
                <p className="line-clamp-2 text-sm/6 text-pretty text-muted-foreground">
                    {firstSentence(block.description)}
                </p>
            </div>
        </article>
    );
}

function InstallDialog() {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">
                    <PackagePlus />
                    Install blocks
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Install blocks</DialogTitle>
                <DialogDescription>
                    Add blocks made for another site, or bring back the ones you
                    downloaded.
                </DialogDescription>
                <Form
                    {...BlockController.store.form()}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="min-w-0 space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <FileDrop />
                            {/* It is there from the start: nothing to interrupt a screen reader for. */}
                            <Alert variant="warning" role="note">
                                <AlertDescription>
                                    A block that is already installed is
                                    replaced, and the pages that use it change
                                    at once.
                                </AlertDescription>
                            </Alert>
                            <p className="text-xs/5 text-muted-foreground">
                                If you are asked for your password first, choose
                                the file again afterwards.
                            </p>
                            <Violations
                                id="package-errors"
                                title="Nothing was installed."
                                errors={errors}
                            />
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing}>Install</Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

/** The file input of the browser, which takes a dropped file by itself, drawn as the area to drop it on. */
function FileDrop() {
    const [name, setName] = useState('');
    const [over, setOver] = useState(false);

    return (
        <div
            className={cn(
                'relative flex h-40 flex-col items-center justify-center gap-1 rounded-lg border border-dashed border-input px-6 text-center transition-colors hover:bg-accent/50 has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50',
                over && 'bg-accent',
            )}
        >
            <Upload
                aria-hidden="true"
                className="mb-1 size-6 text-muted-foreground"
            />
            <label
                htmlFor="package"
                className="text-sm/5 font-medium wrap-anywhere"
            >
                <span className={cn(name && 'sr-only')}>
                    Drop a package here, or choose a file
                </span>
                {name && <span aria-hidden="true">{name}</span>}
            </label>
            <p id="package-hint" className="text-xs/5 text-muted-foreground">
                A .zip of blocks built from other blocks, 2 MB at most.
            </p>
            <input
                id="package"
                name="package"
                type="file"
                accept=".zip"
                required
                aria-describedby="package-hint package-errors"
                onChange={(event) =>
                    setName(event.target.files?.[0]?.name ?? '')
                }
                onDragEnter={() => setOver(true)}
                onDragLeave={() => setOver(false)}
                onDrop={() => setOver(false)}
                className="absolute inset-0 cursor-pointer opacity-0"
            />
        </div>
    );
}

BlockCatalogue.layout = {
    breadcrumbs: [
        {
            title: 'Blocks',
            href: index(),
        },
    ],
};

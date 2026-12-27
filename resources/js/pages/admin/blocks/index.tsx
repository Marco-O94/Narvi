import { Head, Link, router, usePage } from '@inertiajs/react';
import { Download, PackagePlus, SearchX, Upload } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import BlockController from '@/actions/App/Http/Controllers/Admin/BlockController';
import type { BlockNode } from '@/blocks/render';
import {
    blockGroups,
    blockLook,
    findBlocks,
    firstSentence,
} from '@/components/blocks/block-groups';
import { BlockStage } from '@/components/blocks/block-stage';
import { EmptyState } from '@/components/empty-state';
import { Form } from '@/components/form';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { Page, PageHeader } from '@/components/page';
import { SearchField } from '@/components/search-field';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Violations } from '@/components/violations';
import { cn } from '@/lib/utils';
import { downloadAll, index, show, unlock } from '@/routes/admin/blocks';
import { exampleLook } from './example-look';
import { msg, t, tn } from '@/lib/t';

type Block = {
    type: string;
    source: 'shipped' | 'installed';
    title: string;
    description: string;
    /** What an administrator said of a markup block or a block with code that was sent to the site. Null for a block that needs no approval. */
    review: 'waiting' | 'approved' | 'refused' | null;
    /** Only the first one: the others are on the page of the block. */
    fixtures: { name: string; tree: BlockNode | null }[];
};

const waitingTitle = msg('Waiting for approval');

const everything = { search: '', source: 'all', kind: 'all' };

const namespaceOf = (type: string) => type.split('/')[0];

const sourceName = (namespace: string) =>
    namespace === 'core'
        ? 'Narvi'
        : namespace[0].toUpperCase() + namespace.slice(1);

export default function BlockCatalogue({
    blocks,
    canManage,
    isLocked,
}: {
    blocks: Block[];
    canManage: boolean;
    /** Whether the password was not typed for a while. */
    isLocked: boolean;
}) {
    const { url } = usePage();
    const [filters, setFilters] = useState({
        ...everything,
        ...Object.fromEntries(new URLSearchParams(url.split('?')[1])),
    });
    // In the address: a link, a reload and Back from the page of a block find the same blocks.
    const filter = (changed: Partial<typeof everything>) => {
        const next = { ...filters, ...changed };
        setFilters(next);
        router.replace({
            url: index.url({
                query: Object.fromEntries(
                    Object.entries(next).filter(
                        ([, value]) => value && value !== 'all',
                    ),
                ),
            }),
            preserveScroll: true,
            preserveState: true,
        });
    };
    const field = useRef<HTMLInputElement>(null);

    const found = findBlocks(
        blocks.filter(
            ({ type }) =>
                [namespaceOf(type), 'all'].includes(filters.source) &&
                [blockLook(type).group, 'all'].includes(filters.kind),
        ),
        filters.search,
    );
    const shown = found.flatMap(({ blocks }) => blocks);
    const isWaiting = ({ review }: Block) => review === 'waiting';
    // First, because each of them waits for somebody.
    const groups = [
        { title: waitingTitle, blocks: shown.filter(isWaiting) },
        ...found.map(({ title, blocks }) => ({
            title: title as string,
            blocks: blocks.filter((block) => !isWaiting(block)),
        })),
    ].filter(({ blocks }) => blocks.length > 0);
    const sources = [...new Set(blocks.map(({ type }) => namespaceOf(type)))];

    return (
        <Page>
            <Head title={t('Blocks')} />

            <PageHeader
                title={t('Blocks')}
                description={t('The pieces your pages are made of.')}
                actions={
                    <>
                        {blocks.some(
                            ({ source }) => source === 'installed',
                        ) && (
                            <Button variant="outline" asChild>
                                <a href={downloadAll.url()}>
                                    <Download />
                                    {t('Download installed')}
                                </a>
                            </Button>
                        )}
                        {canManage && <InstallDialog isLocked={isLocked} />}
                    </>
                }
            />

            <Toolbar>
                <SearchField
                    ref={field}
                    label={t('Search the blocks')}
                    value={filters.search}
                    shortcut
                    className="sm:w-72"
                    onSearch={(search) => filter({ search })}
                />
                <Filter
                    label={t('Source')}
                    all={t('All sources')}
                    options={sources.map((source) => [
                        source,
                        sourceName(source),
                    ])}
                    value={filters.source}
                    onChange={(source) => filter({ source })}
                />
                <Filter
                    label={t('Kind')}
                    all={t('All kinds')}
                    options={blockGroups.map((title) => [title, t(title)])}
                    value={filters.kind}
                    onChange={(kind) => filter({ kind })}
                />
                <p role="status" className="sr-only">
                    {tn(':count block|:count blocks', shown.length)}
                </p>
            </Toolbar>

            {groups.map(({ title, blocks }) => (
                <section
                    key={title}
                    aria-label={t(title)}
                    className="space-y-4"
                >
                    <h2 className="text-base/6 font-semibold">{t(title)}</h2>
                    <AnimatedList
                        className={cn(
                            'grid gap-6',
                            title === 'Ready-made sections'
                                ? 'grid-cols-[repeat(auto-fill,minmax(min(100%,22rem),1fr))]'
                                : 'grid-cols-[repeat(auto-fill,minmax(min(100%,17rem),1fr))]',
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
                    title={t('No block matches')}
                    action={
                        <Button
                            variant="outline"
                            onClick={() => {
                                filter(everything);
                                field.current?.focus();
                            }}
                        >
                            {t('Clear filters')}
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
                        {t('No preview')}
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
                            {t(block.title)}
                        </Link>
                    </h3>
                    {block.source === 'installed' && (
                        <Badge>
                            {block.review === 'waiting'
                                ? t('Waiting for approval')
                                : block.review === 'refused'
                                  ? t('Refused')
                                  : t('Installed')}
                        </Badge>
                    )}
                </div>
                <p className="line-clamp-2 text-sm/6 text-pretty text-muted-foreground">
                    {firstSentence(block.description)}
                </p>
            </div>
        </article>
    );
}

function InstallDialog({ isLocked }: { isLocked: boolean }) {
    const [open, setOpen] = useState(usePage().flash.unlocked === true);

    if (isLocked) {
        return (
            <Button variant="outline" asChild>
                <Link href={unlock()}>
                    <PackagePlus />
                    {t('Install blocks')}
                </Link>
            </Button>
        );
    }

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">
                    <PackagePlus />
                    {t('Install blocks')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{t('Install blocks')}</DialogTitle>
                <DialogDescription>
                    {t(
                        'Add blocks made for another site, or bring back the ones you downloaded.',
                    )}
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
                                    {t(
                                        'A block that is already installed is replaced, and the pages that use it change at once. Visitors see a markup block or a block with code only after you approve it.',
                                    )}
                                </AlertDescription>
                            </Alert>
                            <Violations
                                id="package-errors"
                                title={t('Nothing was installed.')}
                                errors={errors}
                            />
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        {t('Cancel')}
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing}>
                                    {t('Install')}
                                </Button>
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
                    {t('Drop a package here, or choose a file')}
                </span>
                {name && <span aria-hidden="true">{name}</span>}
            </label>
            <p id="package-hint" className="text-xs/5 text-muted-foreground">
                {t(
                    'A .zip of blocks built from other blocks, of markup blocks or of blocks with code, 2 MB at most.',
                )}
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

BlockCatalogue.layout = () => ({
    breadcrumbs: [
        {
            title: t('Blocks'),
            href: index(),
        },
    ],
});

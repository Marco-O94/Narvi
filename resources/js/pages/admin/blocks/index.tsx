import { Form, Head } from '@inertiajs/react';
import { useMemo } from 'react';
import BlockController from '@/actions/App/Http/Controllers/Admin/BlockController';
import type { BlockNode } from '@/blocks/render';
import { PreviewFrame } from '@/components/blocks/preview';
import type { PropSchema } from '@/components/blocks/schema';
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
import { Label } from '@/components/ui/label';
import { Violations } from '@/components/violations';
import { download, downloadAll, index } from '@/routes/admin/blocks';

type Fixture = { name: string; tree: BlockNode | null };

type Block = {
    type: string;
    kind: 'primitive' | 'composite';
    source: 'shipped' | 'installed';
    title: string;
    description: string;
    props: PropSchema;
    fixtures: Fixture[];
};

/** A type as the two parameters of a route. */
const route = (type: string) => {
    const [namespace, name] = type.split('/');

    return { namespace, name };
};

export default function BlockCatalogue({
    blocks,
    canManage,
}: {
    blocks: Block[];
    canManage: boolean;
}) {
    return (
        <>
            <Head title="Blocks" />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold tracking-tight">
                        Blocks
                    </h1>
                    {blocks.some(({ source }) => source === 'installed') && (
                        <Button variant="outline" asChild>
                            <a href={downloadAll.url()}>
                                Download installed blocks
                            </a>
                        </Button>
                    )}
                </div>

                {canManage && <InstallForm />}

                <ul className="space-y-6">
                    {blocks.map((block) => (
                        <li key={block.type}>
                            <BlockCard block={block} canManage={canManage} />
                        </li>
                    ))}
                </ul>
            </div>
        </>
    );
}

function InstallForm() {
    return (
        <Form
            {...BlockController.store.form()}
            options={{ preserveScroll: true }}
            resetOnSuccess
            className="space-y-3 rounded-lg border p-4"
        >
            {({ processing, errors }) => (
                <>
                    <Label htmlFor="package">Install a block package</Label>
                    <div className="flex flex-wrap gap-3">
                        <Input
                            id="package"
                            name="package"
                            type="file"
                            accept=".zip"
                            required
                            className="max-w-sm"
                            aria-describedby="package-hint package-errors"
                        />
                        <Button disabled={processing}>Install</Button>
                    </div>
                    <p
                        id="package-hint"
                        className="text-sm text-muted-foreground"
                    >
                        A .zip of composite blocks, 2 MB at most. A block that
                        is already installed is replaced, and the pages that use
                        it change at once. If you are asked for your password
                        first, choose the file again afterwards.
                    </p>
                    <Violations
                        id="package-errors"
                        title="Nothing was installed."
                        errors={errors}
                    />
                </>
            )}
        </Form>
    );
}

function BlockCard({ block, canManage }: { block: Block; canManage: boolean }) {
    return (
        <article
            aria-label={block.title}
            className="space-y-4 rounded-lg border p-4"
        >
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 space-y-1">
                    <h2 className="flex flex-wrap items-center gap-2 font-medium">
                        {block.title}
                        <Badge variant="secondary">{block.kind}</Badge>
                        <Badge
                            variant={
                                block.source === 'installed'
                                    ? 'default'
                                    : 'outline'
                            }
                        >
                            {block.source}
                        </Badge>
                    </h2>
                    <p className="font-mono text-sm text-muted-foreground">
                        {block.type}
                    </p>
                    <p className="max-w-prose text-sm">{block.description}</p>
                </div>
                {block.source === 'installed' && (
                    <div className="flex flex-wrap gap-2">
                        <Button size="sm" variant="outline" asChild>
                            <a
                                href={download.url(route(block.type))}
                                aria-label={`Download ${block.title}`}
                            >
                                Download
                            </a>
                        </Button>
                        {canManage && <RemoveBlock block={block} />}
                    </div>
                )}
            </div>

            <ul className="grid gap-4 xl:grid-cols-2">
                {block.fixtures.map((fixture) => (
                    <li key={fixture.name} className="min-w-0 space-y-1">
                        <h3 className="text-sm text-muted-foreground">
                            Example: {fixture.name}
                        </h3>
                        <FixturePreview tree={fixture.tree} />
                    </li>
                ))}
            </ul>

            <PropList schema={block.props} />
        </article>
    );
}

function FixturePreview({ tree }: { tree: BlockNode | null }) {
    // A new array on each render would clear the error of a block that failed, and render it again.
    const nodes = useMemo(() => tree && [tree], [tree]);

    return nodes ? (
        <PreviewFrame tree={nodes} className="max-h-96" />
    ) : (
        <p className="text-sm text-red-600 dark:text-red-400">
            This example has no preview: a block it uses is missing or has
            changed, or the examples on this page are too large together.
        </p>
    );
}

function PropList({ schema }: { schema: PropSchema }) {
    const props = Object.entries(schema.properties ?? {});

    if (props.length === 0) {
        return <p className="text-sm text-muted-foreground">No props.</p>;
    }

    return (
        <dl className="space-y-2 text-sm">
            {props.map(([name, prop]) => (
                <div key={name}>
                    <dt>
                        <span className="font-mono font-medium">{name}</span>{' '}
                        <span className="text-muted-foreground">
                            {[prop.type].flat().join(' or ')}
                            {schema.required?.includes(name) && ', required'}
                            {prop.enum &&
                                `, one of ${prop.enum.map((value) => JSON.stringify(value)).join(', ')}`}
                            {prop.default !== undefined &&
                                `, default ${JSON.stringify(prop.default)}`}
                        </span>
                    </dt>
                    <dd className="max-w-prose">{prop.description}</dd>
                </div>
            ))}
        </dl>
    );
}

function RemoveBlock({ block }: { block: Block }) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    size="sm"
                    variant="ghost"
                    aria-label={`Remove ${block.title}`}
                >
                    Remove
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Remove “{block.title}”?</DialogTitle>
                <DialogDescription>
                    {block.type} is deleted from this site. Download it first if
                    you may need it again. A block that is in use is not
                    removed.
                </DialogDescription>
                <Form
                    {...BlockController.destroy.form(route(block.type))}
                    options={{ preserveScroll: true }}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <Violations title="Not removed." errors={errors} />
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    Remove block
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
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

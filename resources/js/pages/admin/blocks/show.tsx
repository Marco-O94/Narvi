import { Head, Link } from '@inertiajs/react';
import { Download, Info, SlidersHorizontal, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import BlockController from '@/actions/App/Http/Controllers/Admin/BlockController';
import type { BlockNode } from '@/blocks/render';
import { BlockStage } from '@/components/blocks/block-stage';
import { DeviceSwitch, usePreviewWidth } from '@/components/blocks/preview';
import { schemaType } from '@/components/blocks/schema';
import type { PropSchema } from '@/components/blocks/schema';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { CopyField } from '@/components/copy-field';
import { Appear } from '@/components/motion';
import { Page, PageHeader } from '@/components/page';
import { SectionCard } from '@/components/section-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectLabel,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import { download, index, show } from '@/routes/admin/blocks';
import { exampleLook } from './example-look';

type Fixture = { name: string; tree: BlockNode | null };

type Block = {
    type: string;
    kind: 'primitive' | 'composite';
    source: 'shipped' | 'installed';
    title: string;
    description: string;
    props: PropSchema;
    children: string[];
    /** The function of a module that says what the block shows. */
    data: string | null;
    fixtures: Fixture[];
};

/** A type as the two parameters of a route. */
const route = (type: string) => {
    const [namespace, name] = type.split('/');

    return { namespace, name };
};

/** The name of an example as words: "outline-small" is "Outline small". */
const words = (name: string) =>
    name[0].toUpperCase() + name.slice(1).replaceAll('-', ' ');

/** An example that shows how little or how much a block can hold, not how it usually looks. */
const isLimit = ({ name }: Fixture) => /^(longest|full|minimal)\b/.test(name);

export default function BlockDetail({
    block,
    canManage,
    usages,
}: {
    block: Block;
    canManage: boolean;
    /** The owner of each use, as the server names it: "page /about", "header" or "core/hero/block.json". */
    usages: string[];
}) {
    return (
        <Page>
            <Head title={block.title} />

            <PageHeader
                title={block.title}
                description={block.description}
                actions={
                    block.source === 'installed' && (
                        <>
                            <Button variant="outline" asChild>
                                <a href={download.url(route(block.type))}>
                                    <Download />
                                    Download
                                </a>
                            </Button>
                            {canManage && (
                                <ConfirmDialog
                                    trigger={
                                        <Button
                                            variant="ghost"
                                            className="text-danger hover:text-danger"
                                        >
                                            <Trash2 />
                                            Remove
                                        </Button>
                                    }
                                    title={`Remove “${block.title}”?`}
                                    description={`${block.type} is deleted from this site. Download it first if you may need it again. A block that is in use is not removed.`}
                                    confirmLabel="Remove block"
                                    form={BlockController.destroy.form(
                                        route(block.type),
                                    )}
                                />
                            )}
                        </>
                    )
                }
            />

            {/* Without the key, another block would open on the example chosen for this one. */}
            <Examples key={block.type} block={block} />

            <div className="grid items-start gap-6 xl:grid-cols-[2fr_1fr]">
                <Settings schema={block.props} />
                <About block={block} usages={usages} />
            </div>
        </Page>
    );
}

function Examples({ block }: { block: Block }) {
    const typical = block.fixtures.filter((fixture) => !isLimit(fixture));
    const limits = block.fixtures.filter(isLimit);
    const [name, setName] = useState([...typical, ...limits][0]?.name);
    const [width, setWidth] = usePreviewWidth();

    const tree =
        block.fixtures.find((fixture) => fixture.name === name)?.tree ?? null;
    // A new array on each render would clear the error of a block that failed, and render it again.
    const nodes = useMemo(() => tree && [tree], [tree]);

    return (
        <section
            aria-label="Preview"
            className="overflow-hidden rounded-lg border bg-card shadow-card"
        >
            <div className="flex items-center justify-between gap-3 border-b px-4 py-3">
                <h2 className="sr-only">Preview</h2>
                <Select value={name} onValueChange={setName}>
                    <SelectTrigger
                        aria-label="Example"
                        className="min-w-0 sm:min-w-52"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {typical.map(({ name }) => (
                            <SelectItem key={name} value={name}>
                                {words(name)}
                            </SelectItem>
                        ))}
                        {limits.length > 0 && (
                            <SelectGroup>
                                <SelectLabel>Limits</SelectLabel>
                                {limits.map(({ name }) => (
                                    <SelectItem key={name} value={name}>
                                        {words(name)}
                                    </SelectItem>
                                ))}
                            </SelectGroup>
                        )}
                    </SelectContent>
                </Select>
                <DeviceSwitch width={width} onChange={setWidth} />
            </div>
            <div
                // It scrolls, and not every example holds something that takes the focus.
                tabIndex={0}
                role="group"
                aria-label="Preview"
                className="max-h-[70svh] overflow-auto bg-muted p-4 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset md:p-8"
            >
                <Appear key={name}>
                    {nodes ? (
                        <BlockStage
                            tree={nodes}
                            width={width}
                            padded={exampleLook(block.type, tree).padded}
                        />
                    ) : (
                        <p className="max-w-prose text-sm/6 text-muted-foreground">
                            This example has no preview. A block it uses is
                            missing or has changed, or the examples of this
                            block are too large together.
                        </p>
                    )}
                </Appear>
            </div>
        </section>
    );
}

function Settings({ schema }: { schema: PropSchema }) {
    const props = Object.entries(schema.properties ?? {});

    if (props.length === 0) {
        return (
            <SectionCard icon={SlidersHorizontal} title="Settings">
                <p className="text-sm/6 text-muted-foreground">
                    This block has no settings.
                </p>
            </SectionCard>
        );
    }

    return (
        <SectionCard icon={SlidersHorizontal} title="Settings" flush>
            {/* On a phone the cells of a row stack. The roles stay: a browser drops those of a table that is not drawn as one. */}
            <table
                role="table"
                className="w-full text-left text-sm/6 max-md:block"
            >
                <thead role="rowgroup" className="max-md:sr-only">
                    <tr role="row" className="border-b">
                        {['Name', 'What it does', 'Values', 'Default'].map(
                            (title) => (
                                <th
                                    key={title}
                                    role="columnheader"
                                    scope="col"
                                    className={cn(cell, 'py-3 font-medium')}
                                >
                                    {title}
                                </th>
                            ),
                        )}
                    </tr>
                </thead>
                <tbody role="rowgroup" className="divide-y max-md:block">
                    {props.map(([name, prop]) => (
                        <tr
                            key={name}
                            role="row"
                            className="align-top max-md:grid max-md:gap-2 max-md:py-4"
                        >
                            <th
                                role="rowheader"
                                scope="row"
                                className={cn(cell, 'font-normal')}
                            >
                                <span className="font-mono text-[0.8125rem]/6 font-medium">
                                    {name}
                                </span>
                                {schema.required?.includes(name) && (
                                    <span className="block text-xs/5 text-muted-foreground">
                                        required
                                    </span>
                                )}
                            </th>
                            <td
                                role="cell"
                                className={cn(cell, 'max-w-prose text-pretty')}
                            >
                                {prop.description}
                            </td>
                            <td role="cell" className={cn(cell, 'md:w-44')}>
                                {prop.enum ? (
                                    <ul className="flex flex-wrap gap-1">
                                        {prop.enum.map((value) => (
                                            <li
                                                key={String(value)}
                                                className="flex"
                                            >
                                                <Badge
                                                    variant="outline"
                                                    className="font-mono"
                                                >
                                                    {String(value)}
                                                </Badge>
                                            </li>
                                        ))}
                                    </ul>
                                ) : (
                                    typeName(prop)
                                )}
                            </td>
                            <td
                                role="cell"
                                className={cn(
                                    cell,
                                    'md:w-36',
                                    // On a phone nothing stands above it to say what an empty one is.
                                    prop.default === undefined &&
                                        'max-md:hidden',
                                )}
                            >
                                <span
                                    aria-hidden="true"
                                    className="text-muted-foreground md:hidden"
                                >
                                    Default:{' '}
                                </span>
                                {defaultText(prop)}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </SectionCard>
    );
}

const cell = 'px-5 md:px-3 md:py-4 md:first:pl-6 md:last:pr-6';

/** What an author gives for a prop, without the words of the schema. */
function typeName(prop: PropSchema) {
    if (prop.format === 'image') {
        return 'Image';
    }

    switch (schemaType(prop)) {
        case 'string':
            return 'Text';
        case 'boolean':
            return 'Yes or no';
        case 'array':
            return `List, ${prop.maxItems} at most`;
        case 'object':
            return 'Group';
        default:
            return 'Number';
    }
}

function defaultText({ default: value }: PropSchema): ReactNode {
    if (value === undefined) {
        return <span className="text-muted-foreground">None</span>;
    }

    if (typeof value === 'boolean') {
        return value ? 'Yes' : 'No';
    }

    return (
        <span className="font-mono text-[0.8125rem]/6 wrap-anywhere">
            {typeof value === 'string' ? value : JSON.stringify(value)}
        </span>
    );
}

function About({ block, usages }: { block: Block; usages: string[] }) {
    return (
        <SectionCard icon={Info} title="About">
            <div className="space-y-5">
                <CopyField label="Type" value={block.type} />
                <dl className="space-y-5 text-sm/6">
                    <Fact name="Kind">
                        {block.kind === 'primitive'
                            ? 'Component'
                            : 'Built from other blocks'}
                    </Fact>
                    <Fact name="Source">
                        {block.source === 'shipped'
                            ? 'Shipped with Narvi'
                            : 'Installed'}
                    </Fact>
                    {block.data && (
                        <Fact name="Live data">
                            From {block.data}, on each view of a page. The
                            examples here are not real.
                        </Fact>
                    )}
                    <Fact name="Children">
                        {block.children.includes('*')
                            ? 'Any block'
                            : block.children.join(', ') || 'None'}
                    </Fact>
                    <Fact name="Used in">
                        {usages.length > 0 ? (
                            <ul className="max-h-80 overflow-y-auto">
                                {usages.map((usage) => (
                                    <li key={usage} className="wrap-anywhere">
                                        <Usage owner={usage} />
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            'Not used yet.'
                        )}
                    </Fact>
                </dl>
            </div>
        </SectionCard>
    );
}

function Fact({ name, children }: { name: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-muted-foreground">{name}</dt>
            <dd>{children}</dd>
        </div>
    );
}

function Usage({ owner }: { owner: string }) {
    if (owner.startsWith('page ')) {
        return <>Page {owner.slice('page '.length)}</>;
    }

    if (owner.endsWith('/block.json')) {
        const type = owner.slice(0, -'/block.json'.length);

        return (
            <>
                Block{' '}
                <Link
                    href={show(route(type))}
                    className="underline underline-offset-4"
                >
                    {type}
                </Link>
            </>
        );
    }

    return <>The {owner} of the site</>;
}

// An arrow function: Inertia calls it with the props of the page, and takes any other for a component.
BlockDetail.layout = ({ block }: { block: Block }) => ({
    breadcrumbs: [
        { title: 'Blocks', href: index() },
        { title: block.title, href: show(route(block.type)) },
    ],
});

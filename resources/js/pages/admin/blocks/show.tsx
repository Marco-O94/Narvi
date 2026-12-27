import { Head, Link, usePage } from '@inertiajs/react';
import {
    CodeXml,
    Download,
    Info,
    ListTree,
    ShieldCheck,
    SlidersHorizontal,
    Trash2,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import BlockController from '@/actions/App/Http/Controllers/Admin/BlockController';
import type { BlockNode } from '@/blocks/render';
import { blockLook, inSentences } from '@/components/blocks/block-groups';
import { BlockStage } from '@/components/blocks/block-stage';
import {
    ChecksResult,
    CodeExamples,
    CodeSource,
    useCodeChecks,
    Versions,
} from '@/components/blocks/code-review';
import type { Checks, Code, Violation } from '@/components/blocks/code-review';
import {
    DeviceSwitch,
    PreviewFrame,
    usePreviewWidth,
} from '@/components/blocks/preview';
import { schemaType } from '@/components/blocks/schema';
import type { PropSchema } from '@/components/blocks/schema';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { CopyField } from '@/components/copy-field';
import { Appear } from '@/components/motion';
import { Page, PageHeader } from '@/components/page';
import { RelativeTime } from '@/components/relative-time';
import { SectionCard } from '@/components/section-card';
import TextLink from '@/components/text-link';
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
import { UsedIn } from '@/components/used-at';
import type { Use } from '@/components/used-at';
import { cn } from '@/lib/utils';
import { download, example, index, show, unlock } from '@/routes/admin/blocks';
import { exampleLook } from './example-look';
import { t, tx } from '@/lib/t';

type Fixture = { name: string; tree: BlockNode | null };

/** What an administrator said of a markup block or a block with code that was sent to the site, and who sent it. */
type Review = {
    state: 'waiting' | 'approved' | 'refused';
    /** Of the content on this screen: the answer is for that and nothing else. */
    hash: string;
    user: string | null;
    token: string | null;
    local: boolean;
    /** Null when somebody put the block on the disk. */
    sentAt: string | null;
    reviewer: string | null;
    reviewedAt: string | null;
    /** Of a block with code: what the checks found, null until they ran. */
    violations: Violation[] | null;
};

type Block = {
    type: string;
    source: 'shipped' | 'installed';
    title: string;
    description: string;
    props: PropSchema;
    children: string[];
    /** The names of the places for blocks in a markup block. "" is the one without. */
    slots: string[];
    /** The function of a module that says what the block shows. */
    data: string | null;
    /** What a composite is made of, with {"$bind": "name"} where one of its settings goes. */
    tree: BlockNode | null;
    /** The same kind of tree: what stands in for a block with code while visitors do not get its code. */
    fallback: BlockNode | null;
    /** Of a markup block and of one whose code came in at runtime, as its author wrote it. */
    written: { markup: string; style: string } | { code: string } | null;
    /** Null for a block that needs no approval. */
    review: Review | null;
    /** Of a block with code, for an administrator. */
    code: Code | null;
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
    isLocked,
    parts,
    usages,
}: {
    block: Block;
    canManage: boolean;
    /** Whether the password was not typed for a while. */
    isLocked: boolean;
    /** The titles of the blocks in the tree and of those it can hold, by type. One that is not there is not installed. */
    parts: Record<string, string>;
    usages: Use[];
}) {
    const { code, review } = block;
    const checks = useCodeChecks({
        type: route(block.type),
        hash: review?.hash ?? '',
        found: review?.violations ?? null,
        code,
    });

    return (
        <Page>
            <Head title={t(block.title)} />

            <PageHeader
                title={t(block.title)}
                description={inSentences(block.description)}
                actions={
                    block.source === 'installed' && (
                        <div className="space-y-1.5">
                            <div className="flex flex-wrap items-center gap-2 sm:justify-end">
                                <Button variant="outline" asChild>
                                    <a href={download.url(route(block.type))}>
                                        <Download />
                                        {t('Download')}
                                    </a>
                                </Button>
                                {canManage && (
                                    <Remove
                                        block={block}
                                        isLocked={isLocked}
                                        isUsed={usages.length > 0}
                                    />
                                )}
                            </div>
                            {canManage && usages.length > 0 && (
                                <p
                                    id="in-use"
                                    className="max-w-64 text-xs/5 text-pretty text-muted-foreground sm:text-right"
                                >
                                    {t(
                                        'It cannot be removed while something uses it: see “Used in”.',
                                    )}
                                </p>
                            )}
                        </div>
                    )
                }
            />

            {review && (
                <Approval
                    block={block}
                    review={review}
                    checks={checks}
                    canManage={canManage}
                    isLocked={isLocked}
                />
            )}

            {code ? (
                <CodeExamples
                    key={block.type}
                    type={block.type}
                    code={code}
                    checks={checks}
                />
            ) : (
                // Without the key, another block would open on the example chosen for this one.
                <Examples
                    key={block.type}
                    block={block}
                    canManage={canManage}
                />
            )}

            <div className="grid items-start gap-6 xl:grid-cols-[2fr_1fr]">
                <div className="min-w-0 space-y-6 empty:hidden">
                    <Settings schema={block.props} />
                    {block.written && 'markup' in block.written && (
                        <Written {...block.written} />
                    )}
                    {code && <CodeSource {...code} />}
                    {block.tree && <MadeOf tree={block.tree} parts={parts} />}
                    {code?.fallback && <Fallback tree={code.fallback} />}
                    {block.fallback && (
                        <MadeOf
                            title={t('What the fallback is made of')}
                            tree={block.fallback}
                            parts={parts}
                        />
                    )}
                </div>
                <div className="min-w-0 space-y-6">
                    <About block={block} parts={parts} usages={usages} />
                    {code && code.versions.length > 0 && (
                        <Versions
                            type={route(block.type)}
                            files={code.files}
                            versions={code.versions}
                            isLocked={isLocked}
                        />
                    )}
                </div>
            </div>
        </Page>
    );
}

function Approval({
    block: { type, code, fallback, written },
    review,
    checks,
    canManage,
    isLocked,
}: {
    block: Block;
    review: Review;
    checks: Checks;
    canManage: boolean;
    isLocked: boolean;
}) {
    const [open, setOpen] = useState(usePage().flash.unlocked === 'approve');
    const button = useRef<HTMLButtonElement>(null);
    // The button of the answer goes away with it.
    const card = useRef<HTMLDivElement>(null);
    const { state, hash, user, token, reviewer } = review;
    // The content on the screen when the dialog opened. A refusal brings the new one, which nobody looked at yet.
    const [seen, setSeen] = useState(hash);
    const isCode = written !== null && 'code' in written;
    const isReady =
        !isCode ||
        (checks.isOver &&
            checks.built !== undefined &&
            review.violations?.length === 0);
    // What visitors have while they do not get it.
    const inItsPlace = fallback
        ? t(
              'Visitors see its fallback in its place, which is made of other blocks.',
          )
        : t('Visitors see nothing in its place.');

    return (
        <div ref={card} tabIndex={-1} className="outline-none">
            <SectionCard
                icon={ShieldCheck}
                title={t(
                    state === 'waiting'
                        ? 'Waiting for approval'
                        : state === 'approved'
                          ? 'Approved'
                          : 'Refused',
                )}
                description={
                    review.sentAt === null
                        ? t('Nobody knows who put it on this site.')
                        : tx(
                              user
                                  ? token
                                      ? 'Sent :when by :user with the token “:token”'
                                      : 'Sent :when by :user'
                                  : token
                                    ? 'Sent :when by a deleted account with the token “:token”'
                                    : review.local
                                      ? 'Sent :when by the local agent'
                                      : 'Sent :when by a deleted account',
                              {
                                  when: <RelativeTime date={review.sentAt} />,
                                  user,
                                  token,
                              },
                          )
                }
            >
                <div className="space-y-4">
                    <p className="max-w-prose text-sm/6 text-pretty">
                        {state === 'waiting'
                            ? isCode
                                ? inItsPlace
                                : t(
                                      'Visitors see nothing in its place. Look at each example in the three widths and read the markup and the style, then approve it only if you want every visitor to see it.',
                                  )
                            : state === 'approved'
                              ? code?.stopped
                                  ? t(
                                        code.stopped === 'switch'
                                            ? 'It is approved, but “Run blocks with code” is off under Site, Identity.'
                                            : 'It is approved, but its file could not be written. The web server needs permission to write in storage/app/public/blocks.',
                                    ) +
                                    ' ' +
                                    inItsPlace
                                  : t(
                                        'Visitors see it on the pages that use it. The approval is for this content: when somebody replaces the block, it waits again.',
                                    )
                              : inItsPlace}
                    </p>
                    {code && state !== 'approved' && (
                        <p className="max-w-prose text-sm/6 text-pretty">
                            {t(
                                'Once approved, its code runs in the browser of every visitor of the pages that use it. Look at the examples in the three widths, in light and dark, and read the source. When you cannot tell what it does, ask somebody who can.',
                            )}
                        </p>
                    )}
                    {code && (
                        <ChecksResult
                            checks={checks}
                            found={review.violations}
                            isApproved={state === 'approved'}
                        />
                    )}
                    {state !== 'waiting' && review.reviewedAt && (
                        <p className="text-sm/6 text-muted-foreground">
                            {tx(
                                reviewer
                                    ? 'Answered :when by :user'
                                    : 'Answered :when by a deleted account',
                                {
                                    when: (
                                        <RelativeTime
                                            date={review.reviewedAt}
                                        />
                                    ),
                                    user: reviewer,
                                },
                            )}
                        </p>
                    )}
                    {canManage && (
                        <div className="flex flex-wrap gap-2">
                            {state !== 'approved' &&
                                (isLocked && !isReady ? (
                                    <Button disabled>{t('Approve')}</Button>
                                ) : isLocked ? (
                                    <Button asChild>
                                        <Link
                                            href={unlock(route(type), {
                                                query: { approve: hash },
                                            })}
                                        >
                                            {t('Approve')}
                                        </Link>
                                    </Button>
                                ) : (
                                    <ConfirmDialog
                                        open={open}
                                        onOpenChange={(open) => {
                                            setOpen(open);
                                            setSeen(hash);
                                        }}
                                        trigger={
                                            <Button ref={button}>
                                                {t('Approve')}
                                            </Button>
                                        }
                                        title={t('Approve this block?')}
                                        description={t(
                                            'Visitors see it at once on the public pages that use it, and authors find it in the builder.',
                                        )}
                                        confirmLabel={t('Approve')}
                                        disabled={!isReady}
                                        {...(isCode && {
                                            data: {
                                                built: checks.built ?? null,
                                            },
                                        })}
                                        // Nothing had it before a dialog that is open from the start.
                                        focusAfter={button}
                                        fallbackFocus={card}
                                        form={BlockController.approve.form({
                                            ...route(type),
                                            hash: seen,
                                        })}
                                    >
                                        {code && !isReady && (
                                            <ChecksResult
                                                checks={checks}
                                                found={review.violations}
                                                isApproved={false}
                                            />
                                        )}
                                    </ConfirmDialog>
                                ))}
                            {state !== 'refused' && (
                                <ConfirmDialog
                                    trigger={
                                        <Button variant="outline">
                                            {t('Refuse')}
                                        </Button>
                                    }
                                    title={t('Refuse this block?')}
                                    description={
                                        inItsPlace +
                                        ' ' +
                                        t(
                                            'Authors do not find it in the builder. It stays here, and you can still approve it.',
                                        )
                                    }
                                    confirmLabel={t('Refuse')}
                                    fallbackFocus={card}
                                    form={BlockController.refuseReview.form({
                                        ...route(type),
                                        hash,
                                    })}
                                />
                            )}
                        </div>
                    )}
                </div>
            </SectionCard>
        </div>
    );
}

function Remove({
    block,
    isLocked,
    isUsed,
}: {
    block: Block;
    isLocked: boolean;
    isUsed: boolean;
}) {
    const [open, setOpen] = useState(
        usePage().flash.unlocked === true && !isUsed,
    );
    const button = useRef<HTMLButtonElement>(null);
    const look = {
        variant: 'ghost',
        className: 'text-danger hover:text-danger',
    } as const;

    if (isLocked && !isUsed) {
        return (
            <Button {...look} asChild>
                <Link href={unlock(route(block.type))}>
                    <Trash2 />
                    {t('Remove')}
                </Link>
            </Button>
        );
    }

    return (
        // Also for a block in use: when that is known only from the refusal, the dialog stays and says it.
        <ConfirmDialog
            open={open}
            onOpenChange={setOpen}
            trigger={
                <Button
                    {...look}
                    ref={button}
                    disabled={isUsed}
                    aria-describedby={isUsed ? 'in-use' : undefined}
                >
                    <Trash2 />
                    {t('Remove')}
                </Button>
            }
            title={t('Remove “:title”?', { title: t(block.title) })}
            description={t(
                ':type is deleted from this site. Download it first if you may need it again.',
                { type: block.type },
            )}
            confirmLabel={t('Remove block')}
            // Nothing had it before a dialog that is open from the start.
            focusAfter={button}
            form={BlockController.destroy.form(route(block.type))}
        />
    );
}

function Examples({ block, canManage }: { block: Block; canManage: boolean }) {
    const isHeld = block.review !== null && block.review.state !== 'approved';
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
            aria-label={t('Preview')}
            className="overflow-hidden rounded-lg border bg-card shadow-card"
        >
            <div className="flex items-center justify-between gap-3 border-b px-4 py-3">
                <h2 className="sr-only">{t('Preview')}</h2>
                <Select value={name} onValueChange={setName}>
                    <SelectTrigger
                        aria-label={t('Example')}
                        className="min-w-0 sm:min-w-52"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {typical.map(({ name }) => (
                            <SelectItem key={name} value={name}>
                                {t(words(name), {}, 'example')}
                            </SelectItem>
                        ))}
                        {limits.length > 0 && (
                            <SelectGroup>
                                <SelectLabel>{t('Limits')}</SelectLabel>
                                {limits.map(({ name }) => (
                                    <SelectItem key={name} value={name}>
                                        {t(words(name), {}, 'example')}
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
                aria-label={t('Preview')}
                className="max-h-[70svh] overflow-auto bg-muted p-4 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset md:p-8"
            >
                <Appear key={name}>
                    {isHeld && canManage && name ? (
                        // A page of the public site, so that nothing of the panel is around what nobody approved yet. Its headers let only the scripts
                        // of the build run in it, which need the origin.
                        <FittedFrame
                            // Another content is at the same address.
                            key={block.review?.hash}
                            src={example.url(route(block.type), {
                                query: { example: name },
                            })}
                            width={width}
                        />
                    ) : nodes ? (
                        <BlockStage
                            tree={nodes}
                            width={width}
                            padded={exampleLook(block.type, tree).padded}
                        />
                    ) : (
                        <p className="max-w-prose text-sm/6 text-muted-foreground">
                            {t(
                                isHeld
                                    ? 'Only an administrator sees the preview of a block that is not approved.'
                                    : 'This example has no preview. A block it uses is missing or has changed, or the examples of this block are too large together.',
                            )}
                        </p>
                    )}
                </Appear>
            </div>
        </section>
    );
}

/** A page of this width, made smaller to fit in the space there is. The page keeps its width, because the style of a block can ask for it. */
function FittedFrame({ src, width }: { src: string; width: number }) {
    const outer = useRef<HTMLDivElement>(null);
    const [room, setRoom] = useState(0);

    useEffect(() => {
        const observer = new ResizeObserver(() =>
            setRoom(outer.current!.clientWidth),
        );
        observer.observe(outer.current!);

        return () => observer.disconnect();
    }, []);

    const scale = Math.min(1, room / width) || 1;

    return (
        <div
            ref={outer}
            className="relative mx-auto h-[60svh] overflow-hidden"
            style={{ maxWidth: width }}
        >
            <iframe
                src={src}
                title={t('Preview')}
                sandbox="allow-scripts allow-same-origin"
                style={{
                    width,
                    height: `${100 / scale}%`,
                    transform: `scale(${scale})`,
                }}
                className={cn(
                    'absolute top-0 left-0 max-w-none origin-top-left bg-background',
                    // Its scale is not known before the first measure.
                    room === 0 && 'invisible',
                )}
            />
        </div>
    );
}

function Settings({ schema }: { schema: PropSchema }) {
    const props = Object.entries(schema.properties ?? {});

    if (props.length === 0) {
        return null;
    }

    return (
        <SectionCard icon={SlidersHorizontal} title={t('Settings')} flush>
            {/* On a phone the cells of a row stack. The roles stay: a browser drops those of a table that is not drawn as one. */}
            <table
                role="table"
                className="w-full text-left text-sm/6 max-md:block"
            >
                <thead role="rowgroup" className="max-md:sr-only">
                    <tr role="row" className="border-b">
                        {[
                            t('Name'),
                            t('What it does'),
                            t('Values'),
                            t('Default'),
                        ].map((title) => (
                            <th
                                key={title}
                                role="columnheader"
                                scope="col"
                                className={cn(cell, 'py-3 font-medium')}
                            >
                                {title}
                            </th>
                        ))}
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
                                        {t('required')}
                                    </span>
                                )}
                            </th>
                            <td
                                role="cell"
                                className={cn(cell, 'max-w-prose text-pretty')}
                            >
                                {prop.description &&
                                    inSentences(prop.description)}
                            </td>
                            <td role="cell" className={cn(cell, 'md:w-44')}>
                                {prop.enum ? (
                                    <span className="font-mono text-[0.8125rem]/6 wrap-anywhere">
                                        {prop.enum.join(', ')}
                                    </span>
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
                                    {t('Default:')}{' '}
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
    if (prop.role === 'action') {
        return t('What a press does to another block');
    }

    if (prop.format === 'image') {
        return t('Image');
    }

    switch (schemaType(prop)) {
        case 'string':
            return t('Text');
        case 'boolean':
            return t('Yes or no');
        case 'array':
            return t('List, :count at most', { count: prop.maxItems ?? '' });
        case 'object':
            return t('Group');
        default:
            return t('Number');
    }
}

function defaultText({ default: value }: PropSchema): ReactNode {
    if (value === undefined) {
        return <span className="text-muted-foreground">{t('None')}</span>;
    }

    if (typeof value === 'boolean') {
        return t(value ? 'Yes' : 'No');
    }

    return (
        <span className="font-mono text-[0.8125rem]/6 wrap-anywhere">
            {typeof value === 'string' ? value : JSON.stringify(value)}
        </span>
    );
}

/** The source of a markup block, to read before it is approved. */
function Written({ markup, style }: { markup: string; style: string }) {
    return (
        <SectionCard
            icon={CodeXml}
            title={t('Markup and style')}
            description={t(
                'What the block draws. {{name}} is where the value of a setting goes.',
            )}
        >
            <div className="space-y-5">
                {[
                    [t('Markup'), markup],
                    [t('Style'), style],
                ].map(
                    ([title, source]) =>
                        source !== '' && (
                            <div key={title} className="space-y-1.5">
                                <h3 className="text-sm/6 font-medium">
                                    {title}
                                </h3>
                                <pre
                                    // It scrolls, and holds nothing that takes the focus.
                                    tabIndex={0}
                                    aria-label={title}
                                    className="max-h-96 overflow-auto rounded-md bg-muted p-3 font-mono text-[0.8125rem]/5 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    {source}
                                </pre>
                            </div>
                        ),
                )}
            </div>
        </SectionCard>
    );
}

/** What visitors have in place of a block with code while they do not get it. It is made of blocks that the site has, so the panel can draw it. */
function Fallback({ tree }: { tree: BlockNode }) {
    // A new array on each render would clear the error of a block that failed, and render it again.
    const nodes = useMemo(() => [tree], [tree]);

    return (
        <SectionCard
            icon={ListTree}
            title={t('Fallback')}
            description={t(
                'What visitors see until the block is approved and its code is loaded, without JavaScript and after an error. Here with the settings of the first example.',
            )}
        >
            {/* Narrow, so that its texts can be read in this column. */}
            <PreviewFrame tree={nodes} width={640} className="max-h-128" />
        </SectionCard>
    );
}

/** The tree of a composite, to read. */
function MadeOf({
    title = t('Made of'),
    tree,
    parts,
}: {
    title?: string;
    tree: BlockNode;
    parts: Record<string, string>;
}) {
    return (
        <SectionCard
            icon={ListTree}
            title={title}
            description={t(
                'Each block with those inside it. Where it says “from”, the value is that of a setting of this block.',
            )}
        >
            <ul>
                <Part node={tree} parts={parts} />
            </ul>
        </SectionCard>
    );
}

function Part({
    node,
    parts,
}: {
    node: BlockNode;
    parts: Record<string, string>;
}) {
    if (node.$bind) {
        return (
            <li className="py-1.5 text-sm/6 text-muted-foreground">
                {node.slot === undefined
                    ? t('The blocks that a page puts inside it')
                    : t(
                          'The blocks that a page puts inside it, in the place “:slot”',
                          { slot: node.slot },
                      )}
            </li>
        );
    }

    const { icon: Icon } = blockLook(node.type);
    const props = Object.entries(node.props);

    return (
        <li>
            <div className="flex gap-2.5 py-1.5 text-sm/6">
                <Icon
                    aria-hidden="true"
                    className="mt-1 size-4 shrink-0 text-muted-foreground"
                />
                <div className="min-w-0 wrap-anywhere">
                    {parts[node.type] ? (
                        <TextLink href={show(route(node.type))}>
                            {t(parts[node.type])}
                        </TextLink>
                    ) : (
                        t(':type, which is not installed', { type: node.type })
                    )}
                    {props.length > 0 && (
                        <dl className="flex flex-wrap gap-x-4 text-xs/5 text-muted-foreground">
                            {props.map(([name, value]) => (
                                <div key={name}>
                                    <dt className="inline font-mono">
                                        {name}:
                                    </dt>{' '}
                                    <dd className="inline">{given(value)}</dd>
                                </div>
                            ))}
                        </dl>
                    )}
                </div>
            </div>
            {node.children.length > 0 && (
                <ul className="ml-2 border-l pl-3 sm:pl-5">
                    {node.children.map((child, index) => (
                        // A tree to read: its order never changes.
                        <Part key={index} node={child} parts={parts} />
                    ))}
                </ul>
            )}
        </li>
    );
}

/** The value of a prop in the tree of a composite. */
function given(value: unknown): string {
    if (Array.isArray(value)) {
        return `[${value.map(given).join(', ')}]`;
    }

    if (value && typeof value === 'object') {
        return '$bind' in value
            ? t('from :name', { name: String(value.$bind) })
            : `{${Object.entries(value)
                  .map(([name, inner]) => `${name}: ${given(inner)}`)
                  .join(', ')}}`;
    }

    return typeof value === 'string' ? `“${value}”` : String(value);
}

function About({
    block,
    parts,
    usages,
}: {
    block: Block;
    parts: Record<string, string>;
    usages: Use[];
}) {
    return (
        <SectionCard icon={Info} title={t('About')}>
            <div className="space-y-5">
                <CopyField label={t('Type')} value={block.type} />
                <dl className="space-y-5 text-sm/6">
                    {block.source === 'installed' && (
                        <Fact name={t('Source')}>{t('Installed')}</Fact>
                    )}
                    {block.data && (
                        <Fact name={t('Live data')}>
                            {t(
                                'Updated on each visit. The examples here are not real.',
                            )}
                        </Fact>
                    )}
                    {block.children.length > 0 && (
                        <Fact name={t('Can hold')}>
                            {block.children.includes('*')
                                ? t('Any block')
                                : block.children
                                      .map((type) =>
                                          parts[type] ? t(parts[type]) : type,
                                      )
                                      .join(', ')}
                        </Fact>
                    )}
                    {block.slots.length > 1 && (
                        <Fact name={t('Places for them')}>
                            {block.slots
                                .map((name) => name || t('Main place'))
                                .join(', ')}
                        </Fact>
                    )}
                    <Fact name={t('Used in')}>
                        {usages.length > 0 ? (
                            <UsedIn uses={usages} />
                        ) : (
                            t('Not used yet.')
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

// An arrow function: Inertia calls it with the props of the page, and takes any other for a component.
BlockDetail.layout = ({ block }: { block: Block }) => ({
    breadcrumbs: [
        { title: t('Blocks'), href: index() },
        { title: t(block.title), href: show(route(block.type)) },
    ],
});

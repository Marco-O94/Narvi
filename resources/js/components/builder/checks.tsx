import {
    CircleAlert,
    CircleCheck,
    ListChecks,
    TriangleAlert,
} from 'lucide-react';
import { useRef } from 'react';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { errorsByBlock, locate, typeOf } from '@/components/blocks/tree';
import { labelOf } from '@/components/builder/document';
import type { useChecks } from '@/components/builder/use-checks';
import { DetailSheet } from '@/components/detail-sheet';
import { EmptyState } from '@/components/empty-state';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/** The block that a pointer is about, and the prop in it. */
function targetOf(blocks: BlockInstance[], path: string) {
    const [[id, errors] = []] = Object.entries(
        errorsByBlock(blocks, { [`blocks${path}`]: '' }),
    );

    return {
        block: id === undefined ? undefined : locate(blocks, id)?.block,
        prop: /^\/props\/(.*)/.exec(Object.keys(errors ?? {})[0])?.[1] ?? '',
    };
}

/** What stops the page from being published, and what is likely a mistake. */
export function Checks({
    checks: { blocks, violations, warnings, failed },
    refused,
    catalogue,
    open,
    onOpenChange: setOpen,
    onPage,
    onOpen,
}: {
    checks: ReturnType<typeof useChecks>;
    /** Why the page itself, such as its path, was not saved. */
    refused: string[];
    catalogue: BlockType[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Go to the settings of the page. */
    onPage: () => void;
    /** Go to the field. */
    onOpen: (id: string, prop: string) => void;
}) {
    const chosen = useRef<(() => void) | null>(null);
    const toFix = [
        ...refused.map((message) => ({ path: '', message })),
        ...violations,
    ];
    const count = toFix.length + warnings.length;

    return (
        <DetailSheet
            open={open}
            onOpenChange={setOpen}
            title="Checks"
            onCloseAutoFocus={(event) => {
                if (chosen.current) {
                    event.preventDefault();
                    chosen.current();
                    chosen.current = null;
                }
            }}
            description="A draft can be saved as it is. To publish it, nothing may be left in the first list."
            trigger={
                <Button variant="ghost" size="sm" className="max-lg:px-2">
                    <ListChecks aria-hidden="true" />
                    <span className="max-lg:sr-only">Checks</span>
                    {count > 0 && (
                        <span
                            className={cn(
                                'grid h-5 min-w-5 place-items-center rounded-full px-1 text-xs',
                                toFix.length > 0
                                    ? 'bg-danger-soft text-danger'
                                    : 'bg-warning-soft text-warning',
                            )}
                        >
                            {count}
                            <span className="sr-only"> to look at</span>
                        </span>
                    )}
                </Button>
            }
        >
            {failed && (
                <p role="alert" className="text-sm text-danger">
                    The page could not be checked. Check your connection and
                    that you are still signed in.
                </p>
            )}
            {!failed && count === 0 && (
                <EmptyState icon={CircleCheck} title="Nothing to fix">
                    The page can be published.
                </EmptyState>
            )}
            {[
                {
                    title: 'To fix before publishing',
                    found: toFix,
                    icon: CircleAlert,
                    tone: 'text-danger',
                },
                {
                    title: 'Worth a look',
                    found: warnings,
                    icon: TriangleAlert,
                    tone: 'text-warning',
                },
            ]
                .filter(({ found }) => found.length > 0)
                .map(({ title, found, icon: Icon, tone }) => (
                    <section key={title} className="space-y-2">
                        <h3 className="text-sm/5 font-medium">{title}</h3>
                        <ul className="-mx-2">
                            {found.map(({ path, message }) => {
                                const { block, prop } = targetOf(blocks, path);

                                return (
                                    <li key={`${path} ${message}`}>
                                        <button
                                            type="button"
                                            className="flex w-full gap-2.5 rounded-md p-2 text-left text-sm/5 outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                            onClick={() => {
                                                setOpen(false);

                                                chosen.current = () =>
                                                    block
                                                        ? onOpen(block.id, prop)
                                                        : onPage();
                                            }}
                                        >
                                            <Icon
                                                aria-hidden="true"
                                                className={cn(
                                                    'mt-0.5 size-4 shrink-0',
                                                    tone,
                                                )}
                                            />
                                            <span className="min-w-0 wrap-anywhere">
                                                <span className="block font-medium">
                                                    {block
                                                        ? [
                                                              typeOf(
                                                                  catalogue,
                                                                  block.type,
                                                              )?.title ??
                                                                  block.type,
                                                              prop &&
                                                                  labelOf(prop),
                                                          ]
                                                              .filter(Boolean)
                                                              .join(', ')
                                                        : 'Page'}
                                                </span>
                                                {message}
                                            </span>
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                ))}
        </DetailSheet>
    );
}

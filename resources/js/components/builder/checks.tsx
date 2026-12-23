import { CircleAlert, ListChecks, TriangleAlert } from 'lucide-react';
import { useRef } from 'react';
import { humanise } from '@/components/blocks/schema';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { errorsByBlock, locate, typeOf } from '@/components/blocks/tree';
import { labelOf } from '@/components/builder/document';
import { Popover, PopoverTitle } from '@/components/builder/popover';
import { useRoot } from '@/components/builder/root';
import type { useChecks } from '@/components/builder/use-checks';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

const heading = 'text-[15px]/5.5 font-semibold';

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

/** What stops the page from being published, or the header or the footer from being saved, and what is likely a mistake. */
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
    /** Why the page itself, such as its path, cannot be saved. */
    refused: string[];
    catalogue: BlockType[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Go to what is around the blocks. */
    onPage: () => void;
    /** Go to the field. */
    onOpen: (id: string, prop: string) => void;
}) {
    const root = useRoot();
    const isPage = root === 'page';
    const hasChosen = useRef(false);
    const ofPage = refused.map((message) => ({ path: '', message }));
    const toFix = ofPage.length + violations.length;
    const count = toFix + warnings.length;

    return (
        <Popover
            open={open}
            onOpenChange={setOpen}
            // The focus is in the field already.
            onCloseAutoFocus={(event) => {
                if (hasChosen.current) {
                    event.preventDefault();
                    hasChosen.current = false;
                }
            }}
            trigger={
                <Button
                    variant="ghost"
                    size="sm"
                    className="aria-expanded:bg-accent max-lg:px-2"
                >
                    <ListChecks aria-hidden="true" />
                    <span className="max-lg:sr-only">Checks</span>
                    <span
                        className={cn(
                            'grid h-5 min-w-5 place-items-center rounded-full px-1 text-xs font-semibold',
                            toFix > 0
                                ? 'bg-destructive text-white'
                                : warnings.length > 0
                                  ? 'bg-warning-soft text-warning'
                                  : 'bg-success-soft text-success',
                        )}
                    >
                        {count}
                        <span className="sr-only"> to look at</span>
                    </span>
                </Button>
            }
        >
            <PopoverTitle className="sr-only">Checks</PopoverTitle>
            {failed && (
                <p role="alert" className="text-danger">
                    The {root} could not be checked. Check your connection and
                    that you are still signed in.
                </p>
            )}
            {!failed && count === 0 && (
                <>
                    <h3 className={heading}>Nothing to fix</h3>
                    <p className="text-muted-foreground">
                        Every block has what it needs, and every link to a place
                        of {isPage ? 'this' : 'a'} page finds it.
                    </p>
                </>
            )}
            {[
                {
                    title: 'To fix before saving',
                    found: isPage ? ofPage : [...ofPage, ...violations],
                    icon: CircleAlert,
                    tone: 'text-danger',
                },
                {
                    title: 'To fix before publishing',
                    found: isPage ? violations : [],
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
                    <section key={title}>
                        <h3 className={heading}>{title}</h3>
                        <ul>
                            {found.map(({ path, message }) => {
                                const { block, prop } = targetOf(blocks, path);

                                return (
                                    <li key={`${path} ${message}`}>
                                        <button
                                            type="button"
                                            className="flex w-full gap-2.5 rounded-md px-2 py-2.5 text-left outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 lively:active:scale-97"
                                            onClick={() => {
                                                hasChosen.current = true;
                                                setOpen(false);

                                                if (block) {
                                                    onOpen(block.id, prop);
                                                } else {
                                                    onPage();
                                                }
                                            }}
                                        >
                                            <Icon
                                                aria-hidden="true"
                                                className={cn(
                                                    'mt-0.5 size-4 shrink-0',
                                                    tone,
                                                )}
                                            />
                                            <span className="min-w-0">
                                                <span className="block font-semibold">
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
                                                        : humanise(root)}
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
            {count > 0 && (
                <p className="pt-1 text-xs/4.5 text-muted-foreground">
                    The {root} is checked as you work.{' '}
                    {isPage
                        ? 'The blocks of a draft can be saved unfinished. To publish it, nothing may be left to fix.'
                        : 'Visitors see what you save at once, so nothing may be left to fix.'}
                </p>
            )}
        </Popover>
    );
}

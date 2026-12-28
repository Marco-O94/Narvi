import { CircleAlert, ListChecks, TriangleAlert } from 'lucide-react';
import { useRef } from 'react';
import type { BlockType } from '@/components/blocks/tree';
import { typeOf } from '@/components/blocks/tree';
import { labelOf } from '@/components/builder/document';
import { targetOf } from '@/components/builder/findings';
import { Popover, PopoverTitle } from '@/components/builder/popover';
import { useRoot } from '@/components/builder/root';
import type { useChecks } from '@/components/builder/use-checks';
import { Button } from '@/components/ui/button';
import { msg, t } from '@/lib/t';
import { cn } from '@/lib/utils';

const heading = 'text-[15px]/5.5 font-semibold';

/** What stops the page from being published, or the header or the footer from being saved, and what is likely a mistake. */
export function Checks({
    checks: { blocks, violations, warnings, failed },
    refused,
    name,
    isPage,
    isPublic,
    catalogue,
    open,
    onOpenChange: setOpen,
    onPage,
    onOpen,
}: {
    checks: ReturnType<typeof useChecks>;
    /** Why the page itself, such as its path, cannot be saved. */
    refused: string[];
    /** What is built. */
    name: string;
    /** Not for the header, the footer or a template, which have no draft. */
    isPage: boolean;
    /** Visitors see what is saved. */
    isPublic: boolean;
    catalogue: BlockType[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Go to what is around the blocks. */
    onPage: () => void;
    /** Go to the field. */
    onOpen: (id: string, prop: string) => void;
}) {
    const root = useRoot();
    const isDraft = isPage && !isPublic;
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
                    title={t('Checks')}
                    className="aria-expanded:bg-accent max-xl:px-2"
                >
                    <ListChecks aria-hidden="true" />
                    <span className="max-xl:sr-only">{t('Checks')}</span>
                    <span
                        className={cn(
                            // As wide for one digit as for two.
                            'grid h-5 min-w-6 place-items-center rounded-full px-1 text-xs font-semibold',
                            toFix > 0
                                ? 'bg-destructive text-white'
                                : warnings.length > 0
                                  ? 'bg-warning-soft text-warning'
                                  : // Its room stays, or the buttons beside it would move.
                                    'invisible',
                        )}
                    >
                        {count}
                    </span>
                    <span className="sr-only">
                        {count > 0
                            ? ` ${t('to look at')}`
                            : !failed && ` ${t('nothing to fix')}`}
                    </span>
                </Button>
            }
        >
            <PopoverTitle className="sr-only">{t('Checks')}</PopoverTitle>
            {failed && (
                <p role="alert" className="text-danger">
                    {t(
                        root === 'page'
                            ? 'The page could not be checked. Check your connection and that you are still logged in.'
                            : root === 'header'
                              ? 'The header could not be checked. Check your connection and that you are still logged in.'
                              : 'The footer could not be checked. Check your connection and that you are still logged in.',
                    )}
                </p>
            )}
            {!failed && count === 0 && (
                <h3 className={heading}>{t('Nothing to fix')}</h3>
            )}
            {[
                {
                    title: msg('To fix before saving'),
                    found: isDraft ? ofPage : [...ofPage, ...violations],
                    icon: CircleAlert,
                    tone: 'text-danger',
                },
                {
                    title: msg('To fix before publishing'),
                    found: isDraft ? violations : [],
                    icon: CircleAlert,
                    tone: 'text-danger',
                },
                {
                    title: msg('Worth a look'),
                    found: warnings,
                    icon: TriangleAlert,
                    tone: 'text-warning',
                },
            ]
                .filter(({ found }) => found.length > 0)
                .map(({ title, found, icon: Icon, tone }) => (
                    <section key={title}>
                        <h3 className={heading}>{t(title)}</h3>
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
                                                        : name}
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
            {isPage && isPublic && toFix > 0 && (
                <p className="pt-1 text-xs/4.5 text-muted-foreground">
                    {t('To save this page unfinished, unpublish it first.')}
                </p>
            )}
        </Popover>
    );
}

import { Link } from '@inertiajs/react';
import { Bot } from 'lucide-react';
import { useContext, useState } from 'react';
import { Popover, PopoverTitle } from '@/components/builder/popover';
import { LanguageContext, useRoot } from '@/components/builder/root';
import type { StoredPage } from '@/components/builder/save';
import { CopyField } from '@/components/copy-field';
import { FieldRow } from '@/components/field-row';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { ai } from '@/routes/admin';

/** How to have an agent change this page, or this header or footer. Nothing runs here: the agent is one of the user, over MCP. */
export function AskAgent({
    page,
    revision,
}: {
    /** Null for the header and the footer of the site, and for a page that was never saved, which an agent cannot find. */
    page: StoredPage | null;
    revision: number | undefined;
}) {
    const root = useRoot();
    const language = useContext(LanguageContext);
    const isNew = root === 'page' && !page;
    // It stays while this is closed, to look at the page and go on.
    const [wish, setWish] = useState('');
    const start = page
        ? `On my Narvi site, change the page at ${page.path} (id ${page.id}):`
        : `On my Narvi site, change the ${root} that every page${language ? ` in ${language}` : ''} shows:`;

    return (
        <Popover
            className="w-140 space-y-3"
            trigger={
                <Button
                    variant="ghost"
                    size="sm"
                    title="Ask an agent"
                    className="aria-expanded:bg-accent max-[90rem]:has-[>svg]:px-2 max-md:hidden"
                >
                    <Bot aria-hidden="true" />
                    <span className="max-[90rem]:sr-only">Ask an agent</span>
                </Button>
            }
        >
            <PopoverTitle>An agent can edit this {root} too</PopoverTitle>
            <p>
                Connect an AI agent to Narvi over MCP, and ask it for the change
                in your own words. It works on the same blocks as you, and never
                writes code.
            </p>
            {isNew ? (
                <p>
                    Save the page first: an agent cannot find one that was never
                    saved.
                </p>
            ) : (
                <>
                    <FieldRow
                        id="agent-wish"
                        label="What do you want to change?"
                    >
                        {(control) => (
                            <Textarea
                                {...control}
                                placeholder="Make the title shorter and add our opening hours under it"
                                value={wish}
                                onChange={(event) =>
                                    setWish(event.target.value)
                                }
                            />
                        )}
                    </FieldRow>
                    <CopyField
                        kind="text"
                        label="Paste this to your agent"
                        value={`${start} ${wish.trim()}`.trim()}
                    />
                    <p>
                        {page ? (
                            <>
                                It reads the page with <code>get_page</code>,
                                tries a change with <code>validate_page</code>{' '}
                                and stores it with <code>save_page</code>.
                            </>
                        ) : (
                            <>
                                It reads the {root} with <code>get_site</code>{' '}
                                and stores it with <code>save_site</code>, whose{' '}
                                <code>dry_run</code> only tries a change. Its
                                token needs the <code>admin</code> scope.
                            </>
                        )}{' '}
                        The checks are the same as yours.
                    </p>
                    <p className="text-muted-foreground">
                        It sees what is saved: save your changes first.{' '}
                        {revision !== undefined &&
                            `You have revision ${revision} open. `}
                        If the agent saves before you, your save is refused, and
                        nothing is overwritten.
                    </p>
                </>
            )}
            <Button variant="outline" size="sm" asChild>
                <Link href={ai()}>How to connect an agent</Link>
            </Button>
        </Popover>
    );
}

import { useContext } from 'react';
import { Link } from '@inertiajs/react';
import { Bot } from 'lucide-react';
import { Popover, PopoverTitle } from '@/components/builder/popover';
import { LanguageContext, useRoot } from '@/components/builder/root';
import type { StoredPage } from '@/components/builder/save';
import { CopyField } from '@/components/copy-field';
import { Button } from '@/components/ui/button';
import { ai } from '@/routes/admin';

/** How to have an agent change this page, or this header or footer. Nothing runs here: the agent is one of the user, over MCP. */
export function AskAgent({
    page,
    revision,
}: {
    /** Null for the header and the footer of the site. */
    page: StoredPage | null;
    revision: number | undefined;
}) {
    const root = useRoot();
    const language = useContext(LanguageContext);

    return (
        <Popover
            trigger={
                <Button
                    variant="ghost"
                    size="sm"
                    title="Ask an agent"
                    className="aria-expanded:bg-accent max-xl:has-[>svg]:px-2 max-md:hidden"
                >
                    <Bot aria-hidden="true" />
                    <span className="max-xl:sr-only">Ask an agent</span>
                </Button>
            }
        >
            <PopoverTitle>An agent can edit this {root} too</PopoverTitle>
            <p>
                Connect an AI agent to Narvi over MCP, and ask it for the change
                in your own words. It works on the same blocks as you, and never
                writes code.
            </p>
            <CopyField
                kind="text"
                label="Start with"
                value={
                    page
                        ? `On my Narvi site, change the page at ${page.path} (id ${page.id}):`
                        : `On my Narvi site, change the ${root} that every page${language ? ` in ${language}` : ''} shows:`
                }
            />
            <p>
                {page ? (
                    <>
                        It reads the page with <code>get_page</code>, tries a
                        change with <code>validate_page</code> and stores it
                        with <code>save_page</code>.
                    </>
                ) : (
                    <>
                        It reads the {root} with <code>get_site</code> and
                        stores it with <code>save_site</code>, whose{' '}
                        <code>dry_run</code> only tries a change. Its token
                        needs the <code>admin</code> scope.
                    </>
                )}{' '}
                The checks are the same as yours.
            </p>
            <p className="text-muted-foreground">
                It sees what is saved: save your changes first.{' '}
                {revision !== undefined &&
                    `You have revision ${revision} open. `}
                If the agent saves before you, your save is refused, and nothing
                is overwritten.
            </p>
            <Button variant="outline" size="sm" asChild>
                <Link href={ai()}>How to connect an agent</Link>
            </Button>
        </Popover>
    );
}

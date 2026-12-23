import { Link } from '@inertiajs/react';
import { Bot } from 'lucide-react';
import { Popover, PopoverTitle } from '@/components/builder/popover';
import type { StoredPage } from '@/components/builder/save';
import { CopyField } from '@/components/copy-field';
import { Button } from '@/components/ui/button';
import { ai } from '@/routes/admin';

/** How to have an agent change this page. Nothing runs here: the agent is one of the user, over MCP. */
export function AskAgent({
    page,
    revision,
}: {
    page: StoredPage;
    revision: number | undefined;
}) {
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
            <PopoverTitle>An agent can edit this page too</PopoverTitle>
            <p>
                Connect an AI agent to Narvi over MCP, and ask it for the change
                in your own words. It works on the same blocks as you, and never
                writes code.
            </p>
            <CopyField
                kind="text"
                label="Start with"
                value={`On my Narvi site, change the page at ${page.path} (id ${page.id}):`}
            />
            <p>
                It reads the page with <code>get_page</code>, tries a change
                with <code>validate_page</code> and stores it with{' '}
                <code>save_page</code>. The checks are the same as yours.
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

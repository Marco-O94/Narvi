import { FileText, Hash } from 'lucide-react';
import { createContext, useContext, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { Library } from '@/components/blocks/library';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { links } from '@/routes/admin/pages';
import type { Paginated } from '@/types';

/** The addresses of the anchors on the page that is open, such as "/about#team". */
export const AnchorsContext = createContext<string[]>([]);

type LinkedPage = { title: string; path: string; published: boolean };

/** The address of a link: typed, or a page of this site. */
export function LinkInput({
    label,
    onPick,
    ...input
}: ComponentProps<typeof Input> & {
    label: string;
    onPick: (address: string) => void;
}) {
    return (
        <div className="flex items-center gap-2">
            <Input
                {...input}
                type="text"
                inputMode="url"
                autoCapitalize="none"
                spellCheck={false}
                className="min-w-0 flex-1"
            />
            <LinkDialog
                onPick={onPick}
                trigger={
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        aria-label={`${label}: choose a page of this site`}
                        title="Choose a page of this site"
                    >
                        <FileText aria-hidden="true" />
                    </Button>
                }
            />
        </div>
    );
}

/** Asks for a page of this site, or for an anchor of the one that is open. */
export function LinkDialog({
    trigger,
    onPick,
    onOpen,
    onCloseAutoFocus,
}: {
    trigger: ReactNode;
    onPick: (address: string) => void;
    onOpen?: () => void;
    /** When the focus goes back to the trigger. Prevent it to send the focus elsewhere. */
    onCloseAutoFocus?: (event: Event) => void;
}) {
    const [open, setOpen] = useState(false);
    const anchors = useContext(AnchorsContext);
    const pick = (address: string) => {
        onPick(address);
        setOpen(false);
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(open) => {
                setOpen(open);

                if (open) {
                    onOpen?.();
                }
            }}
        >
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent onCloseAutoFocus={onCloseAutoFocus}>
                <DialogTitle>Choose a page</DialogTitle>
                <DialogDescription>
                    The pages of this site. Visitors cannot open a draft.
                </DialogDescription>
                <Library<Paginated<LinkedPage>>
                    label="Pages"
                    hint="Title or path"
                    empty={{
                        search: 'No page matches the search.',
                        all: 'No pages yet.',
                    }}
                    address={(search) =>
                        links.url(search ? { query: { search } } : undefined)
                    }
                    listOf={(pages) => pages}
                >
                    {({ data }) => (
                        <ul className="-mx-2 max-h-[40svh] overflow-auto p-1">
                            {data.map(({ title, path, published }) => (
                                <Target key={path} onClick={() => pick(path)}>
                                    <FileText aria-hidden="true" />
                                    <span className="truncate">{title}</span>
                                    <span className="truncate font-normal text-muted-foreground">
                                        {path}
                                        {!published && ', draft'}
                                    </span>
                                </Target>
                            ))}
                        </ul>
                    )}
                </Library>
                {anchors.length > 0 && (
                    <section className="space-y-2 border-t pt-4">
                        <h3 className="text-sm/5 font-medium">On this page</h3>
                        <ul className="-mx-2 max-h-[20svh] overflow-auto p-1">
                            {anchors.map((address) => (
                                <Target
                                    key={address}
                                    onClick={() => pick(address)}
                                >
                                    <Hash aria-hidden="true" />
                                    <span className="truncate">{address}</span>
                                </Target>
                            ))}
                        </ul>
                    </section>
                )}
            </DialogContent>
        </Dialog>
    );
}

const Target = ({
    onClick,
    children,
}: {
    onClick: () => void;
    children: ReactNode;
}) => (
    <li>
        <button
            type="button"
            onClick={onClick}
            className="flex min-h-9 w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm font-medium outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 [&_svg]:size-4 [&_svg]:shrink-0 [&_svg]:text-muted-foreground"
        >
            {children}
        </button>
    </li>
);

import { ChevronDown, FileText, Hash } from 'lucide-react';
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
import { t } from '@/lib/t';
import { links } from '@/routes/admin/pages';
import type { Paginated } from '@/types';

/** The page that is open and the anchors on it now, saved or not. The header and the footer have no page. */
export const AnchorsContext = createContext<{
    path: string | null;
    anchors: string[];
}>({ path: null, anchors: [] });

type LinkedPage = {
    title: string;
    path: string;
    published: boolean;
    anchors: string[];
};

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
                        aria-label={t(':field: choose a page of this site', {
                            field: label,
                        })}
                        title={t('Choose a page of this site')}
                    >
                        <FileText aria-hidden="true" />
                    </Button>
                }
            />
        </div>
    );
}

/** Asks for a page of this site, or for an anchor on one. */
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
    const here = useContext(AnchorsContext);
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
                <DialogTitle>{t('Choose a page')}</DialogTitle>
                <DialogDescription>
                    {t('Visitors cannot open a draft.')}
                </DialogDescription>
                <Library<Paginated<LinkedPage>>
                    label={t('Pages')}
                    hint={t('Search by title or path')}
                    empty={{
                        search: t('No page matches the search.'),
                        all: t('No pages yet.'),
                    }}
                    address={(search) =>
                        links.url(search ? { query: { search } } : undefined)
                    }
                    listOf={(pages) => pages}
                >
                    {({ data }) => (
                        <ul>
                            {data.map((page) => (
                                <PageTarget
                                    key={page.path}
                                    page={page}
                                    // Those of the open page are below, as they are now.
                                    anchors={
                                        page.path === here.path
                                            ? []
                                            : page.anchors
                                    }
                                    onPick={pick}
                                />
                            ))}
                        </ul>
                    )}
                </Library>
                {here.anchors.length > 0 && (
                    <section className="space-y-2 border-t pt-4">
                        <h3 className="text-sm/5 font-medium">
                            {t('On this page')}
                        </h3>
                        <ul className="-mx-2 max-h-[20svh] overflow-auto p-1">
                            {here.anchors.map((anchor) => (
                                <Anchor
                                    key={anchor}
                                    address={`${here.path}#${anchor}`}
                                    onPick={pick}
                                />
                            ))}
                        </ul>
                    </section>
                )}
            </DialogContent>
        </Dialog>
    );
}

const Anchor = ({
    address,
    onPick,
}: {
    address: string;
    onPick: (address: string) => void;
}) => (
    <li>
        <Target onClick={() => onPick(address)}>
            <Hash aria-hidden="true" />
            <span className="truncate">{address}</span>
        </Target>
    </li>
);

/** A page, and under it the places on it that a link can lead to. */
function PageTarget({
    page: { title, path, published },
    anchors,
    onPick,
}: {
    page: LinkedPage;
    anchors: string[];
    onPick: (address: string) => void;
}) {
    const [isOpen, setOpen] = useState(false);

    return (
        <li>
            <div className="flex items-center gap-1">
                <Target onClick={() => onPick(path)}>
                    <FileText aria-hidden="true" />
                    <span className="truncate">{title}</span>
                    <span className="truncate font-normal text-muted-foreground">
                        {path}
                        {!published && `, ${t('draft')}`}
                    </span>
                </Target>
                {anchors.length > 0 && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        aria-expanded={isOpen}
                        aria-label={t('Anchors on :page', { page: title })}
                        title={t('Anchors on :page', { page: title })}
                        className="group shrink-0 text-muted-foreground"
                        onClick={() => setOpen(!isOpen)}
                    >
                        <Hash aria-hidden="true" />
                        {anchors.length}
                        <ChevronDown
                            aria-hidden="true"
                            className="transition-transform group-aria-expanded:rotate-180 motion-reduce:transition-none"
                        />
                    </Button>
                )}
            </div>
            {isOpen && (
                <ul className="pl-6">
                    {anchors.map((anchor) => (
                        <Anchor
                            key={anchor}
                            address={`${path}#${anchor}`}
                            onPick={onPick}
                        />
                    ))}
                </ul>
            )}
        </li>
    );
}

const Target = ({
    onClick,
    children,
}: {
    onClick: () => void;
    children: ReactNode;
}) => (
    <button
        type="button"
        onClick={onClick}
        className="flex min-h-9 w-full min-w-0 items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm font-medium outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 [&_svg]:size-4 [&_svg]:shrink-0 [&_svg]:text-muted-foreground"
    >
        {children}
    </button>
);

import { ChevronRight, CircleAlert } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { t } from '@/lib/t';
import { cn } from '@/lib/utils';

/** Opens by itself when something in it was refused. Whoever closes it then is not contradicted until the problem changes. */
function useOpen(startsOpen: boolean, problem: string) {
    const [open, setOpen] = useState(startsOpen || problem !== '');
    const [seen, setSeen] = useState(problem);

    if (problem !== seen) {
        setSeen(problem);

        if (problem !== '') {
            setOpen(true);
        }
    }

    return [open, setOpen] as const;
}

const chevron =
    'shrink-0 text-muted-foreground transition-transform duration-180 group-data-[state=open]:rotate-90';

const Content = ({ children }: { children: ReactNode }) => (
    <CollapsibleContent className="overflow-hidden duration-180 data-[state=closed]:animate-collapsible-up data-[state=open]:animate-collapsible-down">
        {children}
    </CollapsibleContent>
);

/** A part of the Page tab. Closed it still says the essential. */
export function Group({
    icon: Icon,
    title,
    summary,
    note,
    problem = '',
    startsOpen = false,
    children,
}: {
    /** Beside the title. */
    icon: LucideIcon;
    title: string;
    /** Seen while it is closed, such as "English, Italian". Empty when all is as usual. */
    summary: string;
    /** Always seen, such as that something in it is not saved. */
    note?: ReactNode;
    /** The errors of its fields, as one text. */
    problem?: string;
    /** For the first one of the tab. */
    startsOpen?: boolean;
    children: ReactNode;
}) {
    const [open, setOpen] = useOpen(startsOpen, problem);

    return (
        <Collapsible open={open} onOpenChange={setOpen} className="border-b">
            <h3>
                <CollapsibleTrigger className="group flex min-h-11 w-full items-center gap-2 px-4 text-left transition-colors outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset">
                    <Icon
                        aria-hidden="true"
                        className="size-4 shrink-0 text-muted-foreground"
                    />
                    <span className="text-sm/5 font-semibold whitespace-nowrap">
                        {title}
                    </span>
                    {problem !== '' && (
                        <>
                            <CircleAlert
                                aria-hidden="true"
                                className="size-4 shrink-0 text-danger"
                            />
                            <span className="sr-only">{t('has problems')}</span>
                        </>
                    )}
                    <span className="min-w-0 flex-1 truncate text-right text-xs/4 text-muted-foreground group-data-[state=open]:invisible">
                        {summary}
                    </span>
                    <ChevronRight
                        aria-hidden="true"
                        className={cn('size-4', chevron)}
                    />
                </CollapsibleTrigger>
            </h3>
            {note && (
                <div className="px-4 pb-3 text-xs/4 font-medium">{note}</div>
            )}
            <Content>
                <div className="space-y-4 px-4 pt-1 pb-5 text-sm/5">
                    {children}
                </div>
            </Content>
        </Collapsible>
    );
}

/** What few people need, as the last rows of a card: across all of it, with a line above. */
export function Disclosure({
    label,
    note,
    problem = '',
    startsOpen = false,
    children,
}: {
    label: string;
    /** Beside the label, such as why it is closed. */
    note?: string;
    /** The errors of its fields, as one text. */
    problem?: string;
    startsOpen?: boolean;
    children: ReactNode;
}) {
    const [open, setOpen] = useOpen(startsOpen, problem);

    return (
        <Collapsible open={open} onOpenChange={setOpen} className="border-t">
            <CollapsibleTrigger className="group flex min-h-11 w-full items-center gap-2 px-5 text-left text-sm/5 font-medium transition-colors outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset md:px-6">
                <ChevronRight
                    aria-hidden="true"
                    className={cn('size-4', chevron)}
                />
                {label}
                {note && (
                    <span className="font-normal text-muted-foreground">
                        {note}
                    </span>
                )}
            </CollapsibleTrigger>
            <Content>{children}</Content>
        </Collapsible>
    );
}

/** What few people need, inside a Group. */
export function More({
    label,
    problem = '',
    children,
}: {
    label: string;
    problem?: string;
    children: ReactNode;
}) {
    const [open, setOpen] = useOpen(false, problem);

    return (
        <Collapsible open={open} onOpenChange={setOpen}>
            <CollapsibleTrigger className="group flex min-h-6 items-center gap-1.5 rounded-sm text-left text-xs/4 font-medium text-muted-foreground outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50">
                <ChevronRight
                    aria-hidden="true"
                    className={cn('size-3.5', chevron)}
                />
                {label}
            </CollapsibleTrigger>
            <Content>
                {/* The room at the sides is for the ring of a field that has the focus. */}
                <div className="-mx-1 space-y-4 px-1 pt-4 pb-1">{children}</div>
            </Content>
        </Collapsible>
    );
}

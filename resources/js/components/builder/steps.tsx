import { ChevronDown } from 'lucide-react';
import { humanise } from '@/components/blocks/schema';
import { menuLook } from '@/components/builder/point-menu';
import { useRoot } from '@/components/builder/root';
import type { Step } from '@/components/builder/use-builder';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';

/** What was done since the page was opened, the last change first, to go back to any of it. */
export const Steps = ({
    past,
    future,
    onStep,
}: {
    past: Step[];
    /** What was undone, the next one last. */
    future: Step[];
    onStep: (by: number) => void;
}) => {
    const opened = `${humanise(useRoot())} opened`;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="sm"
                    className="-ml-1 w-5 has-[>svg]:px-0 aria-expanded:bg-accent max-[52rem]:hidden"
                    aria-label="History of this visit"
                    title="History of this visit"
                >
                    <ChevronDown aria-hidden="true" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="start"
                sideOffset={6}
                className={cn(
                    menuLook,
                    'max-h-[60svh] w-80 overflow-y-auto p-4',
                )}
            >
                <DropdownMenuLabel className="p-0 pb-2 text-[15px]/5.5 font-semibold">
                    History of this visit
                </DropdownMenuLabel>
                <DropdownMenuRadioGroup
                    value={String(past.length)}
                    onValueChange={(at) => onStep(Number(at) - past.length)}
                >
                    {[...past, ...future.toReversed()]
                        .map(({ label }, index) => ({ label, at: index + 1 }))
                        .toReversed()
                        .concat({ label: opened, at: 0 })
                        .map(({ label, at }) => (
                            <DropdownMenuRadioItem
                                key={at}
                                value={String(at)}
                                // The colour says which one it is.
                                className={cn(
                                    'pl-2 data-[state=checked]:bg-warning-soft data-[state=checked]:font-semibold [&>span:first-child]:hidden',
                                    at > past.length && 'text-muted-foreground',
                                )}
                            >
                                {label}
                            </DropdownMenuRadioItem>
                        ))}
                </DropdownMenuRadioGroup>
                <p className="pt-3 text-xs/4.5 text-muted-foreground">
                    The last 30, until you leave the page. Each save is also
                    kept under History.
                </p>
            </DropdownMenuContent>
        </DropdownMenu>
    );
};

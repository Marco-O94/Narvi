import { ChevronDown } from 'lucide-react';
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
}) => (
    <DropdownMenu>
        <DropdownMenuTrigger asChild>
            <Button
                variant="ghost"
                size="sm"
                className="px-1 max-lg:hidden"
                aria-label="Changes of this visit"
                title="Changes of this visit"
            >
                <ChevronDown aria-hidden="true" />
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent
            align="end"
            className="max-h-[60svh] w-64 overflow-y-auto"
        >
            <DropdownMenuLabel>Changes of this visit</DropdownMenuLabel>
            <DropdownMenuRadioGroup
                value={String(past.length)}
                onValueChange={(at) => onStep(Number(at) - past.length)}
            >
                {[...past, ...future.toReversed()]
                    .map(({ label }, index) => ({ label, at: index + 1 }))
                    .toReversed()
                    .concat({ label: 'As it was opened', at: 0 })
                    .map(({ label, at }) => (
                        <DropdownMenuRadioItem
                            key={at}
                            value={String(at)}
                            className={
                                at > past.length ? 'text-muted-foreground' : ''
                            }
                        >
                            {label}
                        </DropdownMenuRadioItem>
                    ))}
            </DropdownMenuRadioGroup>
            <p className="px-2 pt-2 pb-1 text-xs/4 text-muted-foreground">
                The last 30, until you leave the page. Each save is also kept
                under History.
            </p>
        </DropdownMenuContent>
    </DropdownMenu>
);

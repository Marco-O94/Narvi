import { ChevronDown } from 'lucide-react';
import { IconButton } from '@/components/icon-button';
import { menuLook } from '@/components/builder/point-menu';
import { useRoot } from '@/components/builder/root';
import type { Step } from '@/components/builder/use-builder';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { t } from '@/lib/t';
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
    const root = useRoot();
    const opened = t(
        root === 'page'
            ? 'Page opened'
            : root === 'header'
              ? 'Header opened'
              : 'Footer opened',
    );

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <IconButton
                    size="sm"
                    className="-ml-1 w-5 has-[>svg]:px-0 aria-expanded:bg-accent max-md:hidden"
                    label={t('Changes to undo')}
                >
                    <ChevronDown aria-hidden="true" />
                </IconButton>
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
                    {t('Changes to undo')}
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
                                className={cn(
                                    at > past.length && 'text-muted-foreground',
                                )}
                            >
                                {label}
                            </DropdownMenuRadioItem>
                        ))}
                </DropdownMenuRadioGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
};

import { Check, Move, Search } from 'lucide-react';
import { isCalmSystem, setCalm, useCalm } from '@/components/builder/motion';
import { menuLook } from '@/components/builder/point-menu';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';

/** How large the page is shown: as the window allows, or a part of its size. */
export type Zoom = 'fit' | '1' | '0.75';

const sizes: { value: Zoom; label: string }[] = [
    { value: 'fit', label: 'Fit the window' },
    { value: '1', label: '100%' },
    { value: '0.75', label: '75%' },
];

/** The icon says which one it is, in the place of the dot. */
const item = 'pl-2 [&>span:first-child]:hidden';

export function ViewMenu({
    width,
    scale,
    zoom,
    onZoom,
}: {
    width: number;
    scale: number;
    zoom: Zoom;
    onZoom: (zoom: Zoom) => void;
}) {
    const isCalm = useCalm();

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                title="Zoom and motion"
                data-slide="end"
                className="shrink-0 rounded-md px-1.5 py-1 text-muted-foreground tabular-nums transition-colors duration-140 outline-none hover:bg-accent hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
                {Math.round(width)} px, shown at {Math.round(scale * 100)}%
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className={cn(menuLook, 'w-68')}>
                <DropdownMenuRadioGroup
                    value={zoom}
                    onValueChange={(zoom) => onZoom(zoom as Zoom)}
                >
                    {sizes.map(({ value, label }) => (
                        <DropdownMenuRadioItem
                            key={value}
                            value={value}
                            className={item}
                        >
                            {value === zoom ? (
                                <Check aria-hidden="true" />
                            ) : (
                                <Search
                                    aria-hidden="true"
                                    className="text-muted-foreground"
                                />
                            )}
                            {label}
                        </DropdownMenuRadioItem>
                    ))}
                </DropdownMenuRadioGroup>
                <DropdownMenuSeparator />
                <DropdownMenuCheckboxItem
                    checked={isCalm}
                    // The system asks for it, and the builder does as it says.
                    disabled={isCalm && isCalmSystem()}
                    onCheckedChange={setCalm}
                    className={item}
                >
                    {isCalm ? (
                        <Check aria-hidden="true" />
                    ) : (
                        <Move
                            aria-hidden="true"
                            className="text-muted-foreground"
                        />
                    )}
                    Reduce motion
                </DropdownMenuCheckboxItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

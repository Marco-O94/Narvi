import { isCalmSystem, setCalm, useCalm } from '@/components/builder/motion';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

/** How large the page is shown: as the window allows, or a part of its size. */
export type Zoom = 'fit' | '1' | '0.75';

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
                className="shrink-0 rounded-md px-1.5 py-1 text-muted-foreground tabular-nums outline-none hover:bg-accent hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
                {Math.round(width)} px, shown at {Math.round(scale * 100)}%
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuRadioGroup
                    value={zoom}
                    onValueChange={(zoom) => onZoom(zoom as Zoom)}
                >
                    <DropdownMenuRadioItem value="fit">
                        Fit the window
                    </DropdownMenuRadioItem>
                    <DropdownMenuRadioItem value="1">
                        100%
                    </DropdownMenuRadioItem>
                    <DropdownMenuRadioItem value="0.75">
                        75%
                    </DropdownMenuRadioItem>
                </DropdownMenuRadioGroup>
                <DropdownMenuSeparator />
                <DropdownMenuCheckboxItem
                    checked={isCalm}
                    // The system asks for it, and the builder does as it says.
                    disabled={isCalm && isCalmSystem()}
                    onCheckedChange={setCalm}
                >
                    Reduce motion
                </DropdownMenuCheckboxItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

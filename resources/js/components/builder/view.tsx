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
import { msg, t } from '@/lib/t';
import { cn } from '@/lib/utils';

/** How large the page is shown: as the window allows, or a part of its size. */
export type Zoom = 'fit' | '1' | '0.75';

const sizes: { value: Zoom; label: string }[] = [
    { value: 'fit', label: msg('Fit the window') },
    { value: '1', label: '100%' },
    { value: '0.75', label: '75%' },
];

export function ViewMenu({
    scale,
    zoom,
    onZoom,
}: {
    scale: number;
    zoom: Zoom;
    onZoom: (zoom: Zoom) => void;
}) {
    const isCalm = useCalm();
    const percent = `${Math.round(scale * 100)}%`;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                aria-label={t('Zoom, :percent', { percent })}
                title={t('Zoom and motion')}
                data-slide="end"
                className="shrink-0 rounded-sm px-1.5 py-1 text-muted-foreground tabular-nums transition-colors duration-140 outline-none hover:bg-accent hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
                {percent}
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className={cn(menuLook, 'w-68')}>
                <DropdownMenuRadioGroup
                    value={zoom}
                    onValueChange={(zoom) => onZoom(zoom as Zoom)}
                >
                    {sizes.map(({ value, label }) => (
                        <DropdownMenuRadioItem key={value} value={value}>
                            {t(label)}
                        </DropdownMenuRadioItem>
                    ))}
                </DropdownMenuRadioGroup>
                <DropdownMenuSeparator />
                <DropdownMenuCheckboxItem
                    checked={isCalm}
                    // The system asks for it, and the builder does as it says.
                    disabled={isCalm && isCalmSystem()}
                    onCheckedChange={setCalm}
                >
                    {t('Reduce motion')}
                </DropdownMenuCheckboxItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

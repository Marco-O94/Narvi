import { CircleHelp } from 'lucide-react';
import { useState } from 'react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { t } from '@/lib/t';

/** What a field does, for who asks. It stands at the right of the label, in an element that is "relative", after the field. */
export const Tip = ({
    label,
    children,
}: {
    /** That of the field. */
    label: string;
    children: string;
}) => {
    // A tap does not point at anything, so a click opens it too.
    const [open, setOpen] = useState(false);

    return (
        <Tooltip open={open} onOpenChange={setOpen}>
            <TooltipTrigger
                type="button"
                onPointerDown={(event) => event.preventDefault()}
                onClick={(event) => {
                    event.preventDefault();
                    setOpen(true);
                }}
                aria-label={t('About :label', { label })}
                className="absolute -top-1 -right-1.5 rounded-sm p-1.5 text-muted-foreground outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
                <CircleHelp aria-hidden="true" className="size-3.5" />
            </TooltipTrigger>
            <TooltipContent>{children}</TooltipContent>
        </Tooltip>
    );
};

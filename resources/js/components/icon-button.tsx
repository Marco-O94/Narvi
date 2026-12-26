import type { ComponentProps, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

/** A button that is only an icon. Its name comes when it is pointed at, and when the keyboard reaches it. */
export const IconButton = ({
    label,
    tip = label,
    ...button
}: ComponentProps<typeof Button> & {
    label: string;
    /** What to show instead of the name, such as an explanation. */
    tip?: ReactNode;
}) => (
    <Tooltip>
        <TooltipTrigger asChild>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label={label}
                {...button}
            />
        </TooltipTrigger>
        <TooltipContent>{tip}</TooltipContent>
    </Tooltip>
);

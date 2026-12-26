import type { ReactNode } from 'react';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useIsMobile } from '@/hooks/use-mobile';
import { cn } from '@/lib/utils';

/** One thing of a list, opened beside it: at the right, or from the bottom of a phone. */
export function DetailSheet({
    trigger,
    open,
    onOpenChange,
    title,
    description,
    footer,
    onCloseAutoFocus,
    children,
}: {
    /** The button that opens it. It gets the focus back. Without it, say in onCloseAutoFocus what does. */
    trigger?: ReactNode;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: ReactNode;
    footer?: ReactNode;
    /** When the focus goes back to the trigger. Prevent it to send the focus elsewhere. */
    onCloseAutoFocus?: (event: Event) => void;
    children: ReactNode;
}) {
    const phone = useIsMobile();

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            {trigger && <SheetTrigger asChild>{trigger}</SheetTrigger>}
            <SheetContent
                side={phone ? 'bottom' : 'right'}
                className={cn(
                    'gap-0 outline-none',
                    !phone && 'w-full sm:max-w-md',
                )}
                {...(!description && { 'aria-describedby': undefined })}
                onCloseAutoFocus={onCloseAutoFocus}
                // Not the first control: that can be the one that deletes, or a field that opens the keyboard of a phone.
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    (event.currentTarget as HTMLElement).focus();
                }}
            >
                <SheetHeader className="gap-1 border-b p-5 md:px-6">
                    <SheetTitle className="wrap-anywhere">{title}</SheetTitle>
                    {description && (
                        <SheetDescription className="wrap-anywhere">
                            {description}
                        </SheetDescription>
                    )}
                </SheetHeader>
                <div className="space-y-6 p-5 md:min-h-0 md:flex-1 md:overflow-y-auto md:px-6">
                    {children}
                </div>
                {footer && (
                    <SheetFooter className="flex-row flex-wrap items-center border-t px-5 py-4 md:px-6">
                        {footer}
                    </SheetFooter>
                )}
            </SheetContent>
        </Sheet>
    );
}

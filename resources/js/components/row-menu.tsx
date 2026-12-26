import { ChevronDown, MoreHorizontal } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { t } from '@/lib/t';

/** The actions of a row, or of a screen, that need no button of their own. Its children are DropdownMenuItem. */
export function RowMenu({
    label,
    ofScreen = false,
    boxed = false,
    children,
}: {
    /** Says which row, such as "Actions for About". */
    label: string;
    /** In a PageHeader: a button that says "More". */
    ofScreen?: boolean;
    /** With a border, beside the other buttons of a PageHeader. */
    boxed?: boolean;
    children: ReactNode;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                {ofScreen ? (
                    // The name starts with what is written on it, for who uses the voice.
                    <Button
                        variant="outline"
                        aria-label={t('More: :label', { label })}
                    >
                        {t('More')}
                        <ChevronDown aria-hidden="true" />
                    </Button>
                ) : (
                    <Button
                        variant={boxed ? 'outline' : 'ghost'}
                        size="icon"
                        aria-label={label}
                    >
                        <MoreHorizontal />
                    </Button>
                )}
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="min-w-44">
                {children}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

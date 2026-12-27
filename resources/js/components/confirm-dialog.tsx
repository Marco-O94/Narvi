import { useRef, useState } from 'react';
import type { ComponentProps, ReactNode, RefObject } from 'react';
import { Form } from '@/components/form';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Violations } from '@/components/violations';
import { t } from '@/lib/t';

/** The button in use, or the one of the menu whose item is in use: the item is gone when the dialog closes. */
export const opener = () => {
    const menu = document.activeElement
        ?.closest('[role="menu"]')
        ?.getAttribute('aria-labelledby');

    return menu
        ? document.getElementById(menu)
        : (document.activeElement as HTMLElement | null);
};

const explained = (
    { revision, ...others }: Record<string, string>,
    hint: string | undefined,
) =>
    revision
        ? { revision: [revision, hint].filter(Boolean).join(' '), ...others }
        : others;

/**
 * Asks before it sends a form. Give it a trigger, or open and onOpenChange when a RowMenu opens it: then render it
 * outside the menu, which takes its items with it when it closes.
 */
export function ConfirmDialog({
    trigger,
    open,
    onOpenChange,
    title,
    description,
    confirmLabel,
    dismissLabel = t('Cancel'),
    form,
    tone = 'danger',
    data,
    conflictHint,
    conflictAction,
    disabled = false,
    fallbackFocus,
    focusAfter,
    children,
}: {
    trigger?: ReactNode;
    open?: boolean;
    onOpenChange?: (open: boolean) => void;
    title: string;
    /** What cannot be undone, or what goes with it. Not what the title says already. */
    description?: ReactNode;
    confirmLabel: string;
    /** Another word where what is confirmed is itself a cancellation: in Italian both are "Annulla". */
    dismissLabel?: string;
    /** The props of the form, such as PageController.destroy.form(id). */
    form: Omit<ComponentProps<typeof Form>, 'children' | 'transform'>;
    tone?: 'danger' | 'default';
    /** Sent with the form, such as the revision. */
    data?: Record<string, string | number | boolean | null | number[]>;
    /** Added to the error about the revision: what to do when something else changed it. */
    conflictHint?: string;
    /** Under that error, the button that does it. */
    conflictAction?: ReactNode;
    /** While something in the children is still to be agreed to. */
    disabled?: boolean;
    /** What gets the focus when the button that opened the dialog went away with what was confirmed. */
    fallbackFocus?: RefObject<HTMLElement | null>;
    /** What gets the focus before that button when it is there, such as the reasons of a refusal shown outside the dialog. */
    focusAfter?: RefObject<HTMLElement | null>;
    /** Between the description and the buttons, inside the form. As a function it shows the errors itself. */
    children?: ReactNode | ((errors: Record<string, string>) => ReactNode);
}) {
    const [ownOpen, setOwnOpen] = useState(false);
    const returnTo = useRef<HTMLElement | null>(null);
    const setOpen = onOpenChange ?? setOwnOpen;

    return (
        <Dialog open={open ?? ownOpen} onOpenChange={setOpen}>
            {trigger && <DialogTrigger asChild>{trigger}</DialogTrigger>}
            <DialogContent
                {...(!description && { 'aria-describedby': undefined })}
                onOpenAutoFocus={() => {
                    returnTo.current = opener();
                }}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    // Nothing had it before a dialog that is open from the start: then it was on the whole page.
                    const last =
                        returnTo.current?.isConnected &&
                        returnTo.current !== document.body
                            ? returnTo
                            : fallbackFocus;
                    (focusAfter?.current ?? last?.current)?.focus();
                }}
            >
                <DialogTitle>{title}</DialogTitle>
                {description && (
                    <DialogDescription>{description}</DialogDescription>
                )}
                <Form
                    {...form}
                    options={{ preserveScroll: true, ...form.options }}
                    transform={(fields) => ({ ...fields, ...data })}
                    onSuccess={(page) => {
                        setOpen(false);
                        form.onSuccess?.(page);
                    }}
                    // What is wide in it, such as code, scrolls there.
                    className="min-w-0 space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            {typeof children === 'function' ? (
                                children(errors)
                            ) : (
                                <>
                                    {children}
                                    <Violations
                                        errors={explained(errors, conflictHint)}
                                    />
                                    {errors.revision && conflictAction}
                                </>
                            )}
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        {dismissLabel}
                                    </Button>
                                </DialogClose>
                                <Button
                                    variant={
                                        tone === 'danger'
                                            ? 'destructive'
                                            : 'default'
                                    }
                                    disabled={processing || disabled}
                                >
                                    {confirmLabel}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

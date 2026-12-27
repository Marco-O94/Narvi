import { useState } from 'react';
import type { ReactNode } from 'react';
import { useTarget } from '@/blocks/actions';
import { blockButtonVariants } from '@/components/ui/block-button';
import {
    Dialog,
    DialogCloseMark,
    DialogContent,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { BlockText } from '@/lib/block-text';
import { own } from '@/lib/own';

// Of the window, which stays that far from the edges of a small screen.
const widths = {
    sm: 'sm:max-w-md',
    md: 'sm:max-w-[min(42rem,calc(100%-2rem))]',
    lg: 'sm:max-w-[min(64rem,calc(100%-2rem))]',
};

// A design has its windows as wide on any screen, and never as tall as it: what is behind stays in sight.
const bareWidths = {
    sm: 'max-w-[90vw] sm:max-w-[min(28rem,90vw)]',
    md: 'max-w-[90vw] sm:max-w-[min(40rem,90vw)]',
    lg: 'max-w-[90vw] sm:max-w-[min(64rem,90vw)]',
};

const looks = {
    card: {
        widths,
        window: '',
        title: 'pr-8 text-xl/7 font-semibold wrap-break-word',
        // The scroll bar is at the edge of the window.
        scroll: '-mx-6 -mb-6 px-6 pt-1 pb-6',
        content: 'gap-[calc(--spacing(5)*var(--density))]',
        close: '',
        closed: 'gap-4 rounded-lg border bg-popover p-6 text-popover-foreground',
    },
    bare: {
        widths: bareWidths,
        window: 'max-h-[85dvh] gap-0 rounded-none border-0 bg-background bg-(image:--texture) p-0 text-foreground',
        title: 'sr-only',
        scroll: '',
        content: '',
        // Over whatever is in the corner, such as a photo.
        close: 'top-3.5 right-3.5 size-12 rounded-full border-[1.5px] border-current bg-background text-foreground hover:bg-foreground hover:text-background max-md:size-11 [&_svg]:stroke-[1.6] [&_svg:not([class*=size-])]:size-6',
        closed: 'bg-background bg-(image:--texture) text-foreground',
    },
};

const backdrops = {
    dark: '',
    brand: 'bg-(--band-background)/70',
};

type Props = {
    label?: string;
    title: string;
    variant?: 'primary' | 'secondary' | 'outline' | 'link';
    size?: 'sm' | 'md' | 'lg';
    width?: keyof typeof widths;
    look?: keyof typeof looks;
    backdrop?: keyof typeof backdrops;
    closeLabel?: string;
    children?: ReactNode;
};

export default function DialogBlock({
    label,
    title,
    variant = 'primary',
    size = 'md',
    width = 'md',
    look = 'card',
    backdrop = 'dark',
    closeLabel = 'Close',
    children,
}: Props) {
    const [open, setOpen] = useState(false);
    useTarget(
        (what) => setOpen(what === 'open' || (what === 'toggle' && !open)),
        { isOpen: open },
    );

    const style = own(looks, look) ?? looks.card;
    const content = (
        // The window is outside the page, so it is the container of the blocks in it.
        <div className="@container min-w-0">
            <div className={`flex flex-col *:my-0! ${style.content}`}>
                {children}
            </div>
        </div>
    );

    const parts = (
        <>
            <Dialog open={open} onOpenChange={(next) => setOpen(next)}>
                {label && (
                    <DialogTrigger
                        className={`cursor-pointer ${blockButtonVariants({ variant, size })}`}
                    >
                        <span className="min-w-0 wrap-break-word">
                            <BlockText at="label" value={label} />
                        </span>
                    </DialogTrigger>
                )}
                <DialogContent
                    aria-describedby={undefined}
                    closeLabel={closeLabel}
                    onLink={() => setOpen(false)}
                    closeClassName={style.close}
                    overlayClassName={own(backdrops, backdrop)}
                    className={`flex flex-col ${style.window} ${own(style.widths, width)}`}
                >
                    <DialogTitle className={style.title}>
                        <BlockText at="title" value={title} />
                    </DialogTitle>
                    {/* It scrolls alone, so that the button that closes the window stays. With the focus, for who scrolls with the keys. */}
                    <div
                        role="group"
                        aria-label={title}
                        tabIndex={0}
                        className={`min-h-0 overflow-y-auto focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-current ${style.scroll}`}
                    >
                        {content}
                    </div>
                </DialogContent>
            </Dialog>
            {/* What a closed window holds stays in the page, for search engines. The builder shows it here, to be edited. */}
            {!open && (
                <div
                    data-closed-dialog=""
                    className={`relative mt-4 hidden w-full min-w-80 flex-col shadow-raised ${style.closed} ${own(style.widths, width)}`}
                >
                    <h2 className={style.title}>
                        <BlockText at="title" value={title} />
                    </h2>
                    {content}
                    <DialogCloseMark className={style.close} />
                </div>
            )}
        </>
    );

    // Without a button nothing of it takes a place in the page, also not the gap around an empty element.
    return label ? (
        <div className="max-w-full not-first:mt-2">{parts}</div>
    ) : (
        parts
    );
}

import { useLayoutEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { devices } from '@/components/blocks/preview';
import { ease, isCalm, play, time } from '@/components/builder/motion';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { t } from '@/lib/t';
import { cn } from '@/lib/utils';

/** A row of buttons, one of which is pressed: which part of the panel is shown. */
export function Segments({
    label,
    isLine = false,
    children,
}: {
    label: string;
    /** Underlined, under another row of them. */
    isLine?: boolean;
    children: ReactNode;
}) {
    const row = useRef<HTMLDivElement>(null);
    const last = useRef<HTMLElement | null>(null);

    // What marks the pressed one belongs to it, and starts from the place of the one before.
    useLayoutEffect(() => {
        const pressed = row.current!.querySelector<HTMLElement>(
            ':scope > [aria-pressed=true]',
        );
        const before = last.current;
        last.current = pressed;

        if (pressed && before?.isConnected && before !== pressed && !isCalm()) {
            play(
                pressed,
                [
                    {
                        translate: `${before.offsetLeft - pressed.offsetLeft}px 0px`,
                        width: `${before.offsetWidth}px`,
                    },
                    { translate: '0px 0px', width: `${pressed.offsetWidth}px` },
                ],
                {
                    duration: time.slow,
                    easing: ease.settle,
                    pseudoElement: '::before',
                },
            );
        }
    });

    return (
        <div
            ref={row}
            role="group"
            aria-label={label}
            className={cn(
                'relative flex',
                isLine
                    ? 'gap-5 border-b px-4'
                    : 'gap-0.5 rounded-md bg-muted p-0.5',
            )}
        >
            {children}
        </div>
    );
}

export const SegmentButton = ({
    active,
    isLine = false,
    label,
    onClick,
    children,
}: {
    active: boolean;
    isLine?: boolean;
    /** For one that is only an icon. */
    label?: string;
    onClick: () => void;
    children: ReactNode;
}) => {
    const button = (
        <button
            type="button"
            aria-pressed={active}
            aria-label={label}
            onClick={onClick}
            className={cn(
                "relative isolate flex items-center justify-center text-sm font-medium text-muted-foreground transition-[color,scale] duration-140 ease-[ease] outline-none before:absolute before:left-0 before:-z-1 before:hidden before:w-full before:content-[''] hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-pressed:text-foreground aria-pressed:before:block lively:active:scale-97 [&_svg]:size-4",
                isLine
                    ? '-mb-px gap-2 border-b-2 border-transparent py-2 before:-bottom-0.5 before:h-0.5 before:bg-primary'
                    : 'h-8 min-w-9 flex-1 gap-1.5 rounded-sm before:inset-y-0 before:rounded-sm before:bg-card before:shadow-[0_1px_2px_rgb(26_28_34/0.12)] max-md:h-10',
            )}
        >
            {children}
        </button>
    );

    return label ? (
        <Tooltip>
            <TooltipTrigger asChild>{button}</TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    ) : (
        button
    );
};

/** The width of the page, by what it is looked at on. */
export const DeviceSegments = ({
    width,
    onWidth,
}: {
    width: number;
    onWidth: (width: number) => void;
}) => (
    <Segments label={t('Width of the page')}>
        {devices.map(({ name, width: own, icon: Icon }) => (
            <SegmentButton
                key={name}
                label={t(name)}
                active={own === width}
                onClick={() => own !== width && onWidth(own)}
            >
                <Icon aria-hidden="true" />
            </SegmentButton>
        ))}
    </Segments>
);

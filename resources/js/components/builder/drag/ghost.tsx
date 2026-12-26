import type { Ref } from 'react';
import { blockLook } from '@/components/blocks/block-groups';

/**
 * The copy that follows the pointer, and what will happen there. The drag fills it: React draws it once, with the type of what is
 * dragged, and not while it goes.
 */
export function Ghost({
    ref,
    type,
    title,
}: {
    ref: Ref<HTMLDivElement>;
    type: string;
    title: string;
}) {
    const Icon = blockLook(type).icon;

    return (
        <div
            ref={ref}
            hidden
            aria-hidden="true"
            className="group/ghost pointer-events-none fixed inset-0 z-50 overflow-hidden"
        >
            {/* Over everything while it is dragged: for the cursor, and nothing under it lights up. */}
            <div
                data-part="shield"
                className="absolute inset-0 cursor-grabbing touch-none group-data-held/ghost:pointer-events-auto group-data-refused/ghost:cursor-not-allowed"
            />
            <div
                data-part="copy"
                className="absolute top-0 left-0 will-change-transform before:absolute before:inset-0 before:rounded-md before:opacity-0 before:shadow-[0_0_0_1px_--alpha(var(--edge)/25%),0_4px_8px_rgb(26_28_34/0.14),0_24px_48px_-12px_rgb(26_28_34/0.45)] before:transition-opacity before:duration-280 before:ease-motion group-data-up/ghost:before:opacity-100"
            >
                <div
                    data-part="paper"
                    className="absolute inset-0 overflow-hidden rounded-md transition-[opacity,filter] duration-180 ease-[ease] group-data-refused/ghost:opacity-60! group-data-refused/ghost:grayscale group-data-up/ghost:opacity-90 group-data-up/ghost:data-row:opacity-72"
                />
            </div>
            <div
                data-part="note"
                className="absolute top-0 left-0 flex max-w-80 items-center gap-2 rounded-md bg-popover px-3 py-2 text-popover-foreground opacity-0 shadow-floating outline outline-border transition-[opacity,background-color] duration-140 ease-[ease] will-change-transform group-data-refused/ghost:bg-destructive group-data-refused/ghost:text-white group-data-up/ghost:opacity-100 group-data-up/ghost:duration-180"
            >
                <Icon className="size-4.5 shrink-0" />
                <div className="min-w-0">
                    <p className="text-[13px]/5 font-semibold">{title}</p>
                    <p
                        data-part="where"
                        className="text-xs/4 opacity-85 group-data-refused/ghost:opacity-100"
                    />
                </div>
            </div>
        </div>
    );
}

export const ghostPart = (
    ghost: HTMLElement,
    name: 'shield' | 'copy' | 'paper' | 'note',
) => ghost.querySelector<HTMLElement>(`[data-part=${name}]`)!;

export function showNote(
    ghost: HTMLElement,
    where: string,
    isRefused: boolean,
) {
    ghost.toggleAttribute('data-refused', isRefused);
    ghost.querySelector('[data-part=where]')!.textContent = where;
}

import type { Ref } from 'react';
import type { Dragged } from '@/components/builder/drag/aim';

/** The copy that follows the pointer, and what will happen there. The drag fills it: React does not draw while it goes. */
export function Ghost({ ref }: { ref: Ref<HTMLDivElement> }) {
    return (
        <div
            ref={ref}
            hidden
            aria-hidden="true"
            className="group/ghost pointer-events-none fixed inset-0 z-50 overflow-hidden"
        >
            <div
                data-part="copy"
                className="absolute top-0 left-0 origin-top-left overflow-hidden rounded-md opacity-90 shadow-raised ring-1 ring-border will-change-transform group-data-refused/ghost:grayscale"
            />
            <div
                data-part="note"
                className="absolute top-0 left-0 max-w-72 rounded-md bg-(--navy) px-3 py-2 text-white will-change-transform group-data-refused/ghost:bg-destructive"
            >
                <p data-part="title" className="text-sm/5 font-medium" />
                <p data-part="where" className="text-xs/4 text-white/85" />
            </div>
        </div>
    );
}

export function showNote(
    ghost: HTMLElement,
    { title }: Dragged,
    where: string,
    isRefused: boolean,
) {
    ghost.toggleAttribute('data-refused', isRefused);
    ghost.querySelector<HTMLElement>('[data-part=note]')!.hidden = false;
    ghost.querySelector('[data-part=title]')!.textContent = title;
    ghost.querySelector('[data-part=where]')!.textContent = where;
}

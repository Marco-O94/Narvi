import { resize } from '@/components/builder/motion';

/**
 * Do what changes the size of the page, and leave where it is what the author looks at: the selected block, or the first one in
 * sight.
 */
export function keepPlace(
    scroller: HTMLElement,
    page: HTMLElement,
    selected: HTMLElement | undefined,
    change: () => void,
) {
    resize(page, () => {
        if (scroller.scrollTop < 1) {
            change();

            return;
        }

        const { top, bottom } = scroller.getBoundingClientRect();
        const at = selected?.getBoundingClientRect().top ?? -Infinity;
        const anchor =
            at >= top && at < bottom
                ? selected
                : [
                      ...page.querySelectorAll<HTMLElement>(
                          'main > [data-block]',
                      ),
                  ].find((block) => block.getBoundingClientRect().bottom > top);
        const was = anchor?.getBoundingClientRect();
        change();

        if (!anchor?.isConnected || !was) {
            return;
        }

        const is = anchor.getBoundingClientRect();
        // One that begins above the window keeps the same part of it there.
        const part = was.top < top ? is.height / (was.height || 1) : 1;
        scroller.scrollTop +=
            is.top -
            scroller.getBoundingClientRect().top -
            (was.top - top) * part;
    });
}

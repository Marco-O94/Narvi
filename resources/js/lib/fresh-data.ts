import { router } from '@inertiajs/react';

/** The screens that save on the revision they opened with. */
const editors = ['admin/site', 'admin/site-part', 'admin/pages/edit'];

/**
 * Inertia shows a screen again as it was: for 30 seconds after the pointer was on its link, and always when the Back
 * button brings it back. An editor would then save on an old revision, and be refused because of the user's own change.
 */
export function keepDataFresh() {
    router.on('finish', ({ detail: { visit } }) => {
        if (visit.method !== 'get') {
            router.flushAll();
        }
    });

    router.on('navigate', ({ detail: { page, type } }) => {
        if (type !== 'history' || !editors.includes(page.component)) {
            return;
        }

        const app = document.getElementById('app')!;
        // What is typed before the answer would be lost with the old screen.
        app.inert = true;
        // A new screen, and not only its props: an editor keeps what it opened with.
        router.visit(window.location.href, {
            replace: true,
            preserveScroll: true,
            preserveState: false,
            onFinish: () => {
                app.inert = false;
            },
        });
    });
}

import { router } from '@inertiajs/react';

/** The screens that save on the revision they opened with. */
const editors = ['admin/site', 'admin/site-part', 'admin/pages/edit'];

/** In the storage of the tab: the language of the panel in the last answer of the server. */
const answered = 'panel-language';

const isOld = (language: string) =>
    (sessionStorage.getItem(answered) ?? language) !== language;

/**
 * Inertia shows a screen again as it was: for 30 seconds after the pointer was on its link, and always when the Back
 * button brings it back. An editor would then save on an old revision, and be refused because of the user's own change.
 * And a screen from before a change of language would come back in the old one.
 */
export function keepDataFresh() {
    /** The language of the screen, which one of the public site does not have. */
    let shown: string | undefined;

    router.on('finish', ({ detail: { visit } }) => {
        if (visit.method !== 'get') {
            router.flushAll();
        }
    });

    router.on('navigate', ({ detail: { page, type } }) => {
        shown = page.props.panelLanguage;

        if (shown && type !== 'history') {
            sessionStorage.setItem(answered, shown);
        }

        if (shown && isOld(shown)) {
            // The whole document: the layout around the screen speaks too.
            window.location.reload();

            return;
        }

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

    // The browser can bring back a whole document, which Inertia does not notice. The renderer of the server has no window.
    if (typeof window !== 'undefined') {
        window.addEventListener('pageshow', ({ persisted }) => {
            if (persisted && shown && isOld(shown)) {
                window.location.reload();
            }
        });
    }
}

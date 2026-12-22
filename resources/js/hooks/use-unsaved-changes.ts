import { router } from '@inertiajs/react';
import { useEffect } from 'react';

/**
 * Asks before leaving a screen with changes that are not saved.
 *
 * shortcut: the Back button inside the panel does not ask, because Inertia has no event for it. Add it when it has one.
 */
export function useUnsavedChanges(dirty: boolean) {
    useEffect(() => {
        if (!dirty) {
            return;
        }

        const stop = router.on('before', (event) => {
            const { url, method, prefetch } = event.detail.visit;

            // Another page of a list on this screen keeps what is open, and what is sent is the user's own choice.
            if (
                !prefetch &&
                method === 'get' &&
                url.pathname !== window.location.pathname &&
                !window.confirm(
                    'Leave this screen? What you have not saved is lost.',
                )
            ) {
                event.preventDefault();
            }
        });
        const warn = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', warn);

        return () => {
            stop();
            window.removeEventListener('beforeunload', warn);
        };
    }, [dirty]);
}

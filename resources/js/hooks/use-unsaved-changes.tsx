import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { t } from '@/lib/t';
import { guardTravel } from '@/lib/travel';

let isReloading = false;

/** Reload without the question of the browser: whoever chose it was told that what is not saved is lost. */
export function reloadAnyway() {
    isReloading = true;
    window.location.reload();
    // What fails leaves the screen open, and it must ask again.
    setTimeout(() => {
        isReloading = false;
    }, 1000);
}

/**
 * Asks before leaving a screen with changes that are not saved. Render what it returns: it is the dialog that asks.
 *
 * Closing or reloading the tab still shows the browser's own question: a page cannot put its own there.
 *
 * Back and Forward ask too, in the browsers that allow it: see watchTravel().
 */
export function useUnsavedChanges(dirty: boolean): ReactNode {
    // A visit to an address, or so many steps in the history.
    const [target, setTarget] = useState<URL | number | null>(null);
    const leaving = useRef(false);

    useEffect(() => {
        if (!dirty) {
            return;
        }

        const stop = router.on('before', (event) => {
            const { url, method, prefetch } = event.detail.visit;

            // Another page of a list on this screen keeps what is open, and what is sent is the user's own choice.
            if (
                !leaving.current &&
                !prefetch &&
                method === 'get' &&
                url.pathname !== window.location.pathname
            ) {
                event.preventDefault();
                setTarget(url);
            }
        });
        const warn = (event: BeforeUnloadEvent) => {
            if (!leaving.current && !isReloading) {
                event.preventDefault();
            }
        };
        window.addEventListener('beforeunload', warn);

        const release = guardTravel((steps) => {
            if (!leaving.current) {
                setTarget(steps);
            }

            return !leaving.current;
        });

        return () => {
            stop();
            release();
            window.removeEventListener('beforeunload', warn);
        };
    }, [dirty]);

    return (
        <Dialog
            open={target !== null}
            onOpenChange={(open) => !open && setTarget(null)}
        >
            <DialogContent>
                <DialogTitle>{t('Leave this screen?')}</DialogTitle>
                <DialogDescription>
                    {t('What you have not saved is lost.')}
                </DialogDescription>
                <DialogFooter>
                    <Button variant="outline" onClick={() => setTarget(null)}>
                        {t('Stay')}
                    </Button>
                    <Button
                        variant="destructive"
                        onClick={() => {
                            if (target === null) {
                                return;
                            }

                            leaving.current = true;
                            // What fails leaves the screen open, and it must ask again.
                            const onFinish = () => {
                                leaving.current = false;
                            };

                            if (typeof target === 'number') {
                                window.history.go(target);
                                setTimeout(onFinish, 1000);
                            } else {
                                router.visit(target, { onFinish });
                            }

                            setTarget(null);
                        }}
                    >
                        {t('Leave')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

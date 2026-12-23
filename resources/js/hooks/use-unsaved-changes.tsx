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

/**
 * Asks before leaving a screen with changes that are not saved. Render what it returns: it is the dialog that asks.
 *
 * Closing or reloading the tab still shows the browser's own question: a page cannot put its own there.
 *
 * shortcut: the Back button inside the panel does not ask, because Inertia has no event for it. Add it when it has one.
 */
export function useUnsavedChanges(dirty: boolean): ReactNode {
    const [target, setTarget] = useState<URL | null>(null);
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
            if (!leaving.current) {
                event.preventDefault();
            }
        };
        window.addEventListener('beforeunload', warn);

        return () => {
            stop();
            window.removeEventListener('beforeunload', warn);
        };
    }, [dirty]);

    return (
        <Dialog
            open={target !== null}
            onOpenChange={(open) => !open && setTarget(null)}
        >
            <DialogContent>
                <DialogTitle>Leave this screen?</DialogTitle>
                <DialogDescription>
                    What you have not saved is lost.
                </DialogDescription>
                <DialogFooter>
                    <Button variant="outline" onClick={() => setTarget(null)}>
                        Stay
                    </Button>
                    <Button
                        variant="destructive"
                        onClick={() => {
                            if (target) {
                                leaving.current = true;
                                // A visit that fails leaves the screen open, and it must ask again.
                                router.visit(target, {
                                    onFinish: () => {
                                        leaving.current = false;
                                    },
                                });
                                setTarget(null);
                            }
                        }}
                    >
                        Leave
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

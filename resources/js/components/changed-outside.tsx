import { Link, useHttp } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { changedBy } from '@/components/history';
import type { HistoryEntry } from '@/components/history';
import { Appear } from '@/components/motion';
import { RelativeTime } from '@/components/relative-time';
import { ReloadButton, reloadHint } from '@/components/reload-button';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { t, tx } from '@/lib/t';
import { trash } from '@/routes/admin/pages';

type Latest = {
    /** Null when what was open is gone. */
    revision: number | null;
    /** What changed it last, when that was after the revision that was asked about. */
    change: HistoryEntry | null;
};

/** How often an open editor asks, in milliseconds. */
const EVERY = 15_000;

/**
 * Says that somebody else changed what an editor has open, soon after it happens and not only when a save is refused. It asks for
 * the revision now and then, and when the window is used again. It never reloads by itself.
 */
export function ChangedOutside({
    what,
    url,
    revision,
    isDirty,
    isQuiet,
    isPaused = false,
}: {
    what: 'page' | 'site';
    /** Who answers with the latest revision. */
    url: string;
    /** The one that the editor holds. */
    revision: number;
    /** A reload would lose something. */
    isDirty: boolean;
    /** While the editor saves, or says the same itself. */
    isQuiet: boolean;
    /** While nothing may come that moves what is around it, as in a drag. What is shown already stays. */
    isPaused?: boolean;
}) {
    const { submit } = useHttp<Record<string, never>, Latest>({});
    const [latest, setLatest] = useState<Latest | null>(null);
    const isGone = latest?.revision === null;
    // An answer from before the last save of this editor holds an older number.
    const isBehind = isGone || (latest?.revision ?? 0) > revision;
    const paused = useRef(isPaused);
    useLayoutEffect(() => {
        paused.current = isPaused;
    });

    useEffect(() => {
        if (isBehind) {
            return;
        }

        const ask = () => {
            if (!document.hidden) {
                submit(
                    { url, method: 'get' },
                    {
                        onSuccess: (found) => {
                            // It asks again soon.
                            if (!paused.current) {
                                setLatest(found);
                            }
                        },
                    },
                ).catch(() => {
                    // It asks again soon, and a save says what is wrong, such as a session that has ended.
                });
            }
        };
        const timer = setInterval(ask, EVERY);
        window.addEventListener('focus', ask);

        return () => {
            clearInterval(timer);
            window.removeEventListener('focus', ask);
        };
        // The functions of useHttp change on every render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [url, isBehind]);

    if (!latest || !isBehind || isQuiet) {
        return null;
    }

    const { change } = latest;
    const title =
        what === 'page'
            ? t(
                  isGone
                      ? 'This page was deleted after you opened it'
                      : 'This page was changed after you opened it',
              )
            : t(
                  isGone
                      ? 'This site was deleted after you opened it'
                      : 'This site was changed after you opened it',
              );

    return (
        <Appear from={{ y: 6 }}>
            <Alert variant="warning">
                <TriangleAlert aria-hidden="true" />
                <AlertTitle>{title}</AlertTitle>
                <AlertDescription>
                    {change && (
                        <p>
                            {changedBy(change)},{' '}
                            <RelativeTime date={change.replaced_at} />:{' '}
                            {change.summary}.
                        </p>
                    )}
                    {isGone ? (
                        <p>
                            {tx(
                                'What you have here cannot be saved. If the page is still in the <a>trash</a>, restore it first.',
                                {
                                    a: (words) => (
                                        <Link
                                            href={trash()}
                                            className="underline underline-offset-4"
                                        >
                                            {words}
                                        </Link>
                                    ),
                                },
                            )}
                        </p>
                    ) : (
                        <>
                            <p>
                                {isDirty
                                    ? `${t(
                                          what === 'page'
                                              ? 'From here you can no longer save the page.'
                                              : 'From here you can no longer save the site.',
                                      )} ${t(reloadHint)}`
                                    : t('Reload to see the current version.')}
                            </p>
                            <ReloadButton />
                        </>
                    )}
                </AlertDescription>
            </Alert>
        </Appear>
    );
}

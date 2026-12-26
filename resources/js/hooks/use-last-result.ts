import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/** What the last action of a screen came to, such as why it was refused. It is gone as soon as the next one starts: a search, a save, a delete. */
export function useLastResult<Result>() {
    const [result, setResult] = useState<Result | null>(null);

    useEffect(
        () =>
            // Not "start", which a link that is loaded already never has.
            router.on('before', ({ detail: { visit } }) => {
                // The pointer over a link is no action.
                if (!visit.prefetch) {
                    setResult(null);
                }
            }),
        [],
    );

    return [result, setResult] as const;
}

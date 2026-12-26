import { CircleAlert } from 'lucide-react';
import { Fragment } from 'react';
import { Appear } from '@/components/motion';
import { ReloadButton, reloadHint } from '@/components/reload-button';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { inWords } from '@/lib/error-words';
import { t, tn } from '@/lib/t';

/** Why the editor of a page or of the site did not save. */
export function SaveErrors({
    title = t('Not saved'),
    errors,
    fields,
}: {
    title?: string;
    errors: Record<string, string>;
    /** The labels of the fields of a form, by id: those with an error are named, and each leads to its field. */
    fields?: Record<string, string>;
}) {
    if (Object.keys(errors).length === 0) {
        return null;
    }

    const refused = Object.entries(fields ?? {}).filter(([id]) =>
        // Of a list, or of one of its lines.
        Object.keys(errors).some((key) => key.split('.')[0] === id),
    );

    const hasBlocks = Object.keys(errors).some((key) =>
        key.startsWith('blocks'),
    );

    return (
        <Appear from={{ y: 6 }}>
            <Alert variant="destructive">
                <CircleAlert aria-hidden="true" />
                <AlertTitle>{title}</AlertTitle>
                <AlertDescription>
                    {errors.revision ? (
                        <>
                            <p>
                                {errors.revision} {t(reloadHint)}
                            </p>
                            <ReloadButton />
                        </>
                    ) : (
                        <p>
                            {refused.length > 0
                                ? `${tn('Fix the marked field, then save again:|Fix the marked fields, then save again:', refused.length)} `
                                : t(
                                      hasBlocks
                                          ? 'Fix the fields and blocks marked below, then save again.'
                                          : 'Fix the fields marked below, then save again.',
                                  )}
                            {refused.map(([id, label], index) => (
                                <Fragment key={id}>
                                    {index > 0 && ', '}
                                    <button
                                        type="button"
                                        className="rounded-sm underline underline-offset-4 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                        onClick={() =>
                                            document.getElementById(id)?.focus()
                                        }
                                    >
                                        {label}
                                    </button>
                                </Fragment>
                            ))}
                            {refused.length > 0 && '.'}
                            {/* Of the page as a whole, and not of a block: that it is public, so it cannot be saved unfinished. */}
                            {errors.blocks &&
                                Object.keys(errors).length > 1 &&
                                ` ${inWords(errors.blocks)}`}
                        </p>
                    )}
                </AlertDescription>
            </Alert>
        </Appear>
    );
}

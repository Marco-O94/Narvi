import { CircleAlert } from 'lucide-react';
import { Fragment } from 'react';
import { Appear } from '@/components/motion';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';

/** Why the editor of a page or of the site did not save. */
export function SaveErrors({
    errors,
    fields,
}: {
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

    return (
        <Appear from={{ y: 6 }}>
            <Alert variant="destructive">
                <CircleAlert aria-hidden="true" />
                <AlertTitle>Not saved</AlertTitle>
                <AlertDescription>
                    {errors.revision ? (
                        <>
                            <p>
                                {errors.revision} Reload to see the current
                                version. That discards what you have not saved:
                                copy what you want to keep first.
                            </p>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                className="mt-1"
                                onClick={() => window.location.reload()}
                            >
                                Reload
                            </Button>
                        </>
                    ) : (
                        <p>
                            {refused.length > 0
                                ? `Fix the ${refused.length === 1 ? 'field' : 'fields'} marked below, then save again: `
                                : 'Fix the fields and blocks marked below, then save again.'}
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
                        </p>
                    )}
                </AlertDescription>
            </Alert>
        </Appear>
    );
}

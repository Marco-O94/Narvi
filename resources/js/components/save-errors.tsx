import { Button } from '@/components/ui/button';

/** Why the editor of a page or of the site did not save. */
export function SaveErrors({ errors }: { errors: Record<string, string> }) {
    if (Object.keys(errors).length === 0) {
        return null;
    }

    return (
        <div
            role="alert"
            className="space-y-2 text-sm text-red-600 dark:text-red-400"
        >
            {errors.revision ? (
                <>
                    <p>
                        {errors.revision} Reload to see the current version.
                        That discards what you have not saved: copy what you
                        want to keep first.
                    </p>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => window.location.reload()}
                    >
                        Reload
                    </Button>
                </>
            ) : (
                <p>
                    Not saved. Fix the fields and blocks marked below, then save
                    again.
                </p>
            )}
        </div>
    );
}

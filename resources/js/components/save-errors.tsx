import { CircleAlert } from 'lucide-react';
import { Appear } from '@/components/motion';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';

/** Why the editor of a page or of the site did not save. */
export function SaveErrors({ errors }: { errors: Record<string, string> }) {
    if (Object.keys(errors).length === 0) {
        return null;
    }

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
                            Fix the fields and blocks marked below, then save
                            again.
                        </p>
                    )}
                </AlertDescription>
            </Alert>
        </Appear>
    );
}

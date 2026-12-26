import { TriangleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

/** The check "rendering" of narvi:doctor when it did not pass. */
export type Rendering = { message: string; fix: string };

export function RenderingAlert({
    message,
    fix,
    action,
}: Rendering & {
    /** An icon button at the end of the title. */
    action?: ReactNode;
}) {
    return (
        <Alert variant="warning" className={action ? 'pr-14' : undefined}>
            <TriangleAlert aria-hidden="true" />
            <AlertTitle>Pages have no text without JavaScript</AlertTitle>
            <AlertDescription>
                <p>{message}</p>
                <p>{fix}</p>
            </AlertDescription>
            {action && <div className="absolute top-1 right-1.5">{action}</div>}
        </Alert>
    );
}

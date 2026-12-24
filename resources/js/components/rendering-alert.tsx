import { TriangleAlert } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

/** The check "rendering" of narvi:doctor when it did not pass. */
export type Rendering = { message: string; fix: string };

export function RenderingAlert({ message, fix }: Rendering) {
    return (
        <Alert variant="warning">
            <TriangleAlert aria-hidden="true" />
            <AlertTitle>Pages have no text without JavaScript</AlertTitle>
            <AlertDescription>
                <p>{message}</p>
                <p>{fix}</p>
            </AlertDescription>
        </Alert>
    );
}

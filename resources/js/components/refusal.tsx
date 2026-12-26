import { OctagonAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { Appear } from '@/components/motion';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { inWords } from '@/lib/error-words';

/** Why the server refused an action of a list or of a header, which has no field to show it at. */
export function Refusal({
    title,
    errors,
}: {
    title: string;
    errors: Record<string, ReactNode> | string[];
}) {
    const messages = Object.entries<ReactNode>(errors).map(
        ([place, message]) =>
            [
                place,
                typeof message === 'string' ? inWords(message) : message,
            ] as const,
    );

    if (messages.length === 0) {
        return null;
    }

    return (
        <Appear from={{ y: 6 }}>
            <Alert variant="destructive">
                <OctagonAlert aria-hidden="true" />
                <AlertTitle className="wrap-anywhere">{title}</AlertTitle>
                <AlertDescription className="wrap-anywhere">
                    {messages.length === 1 ? (
                        <p>{messages[0][1]}</p>
                    ) : (
                        <ul className="max-h-60 list-disc overflow-auto pl-5">
                            {messages.map(([place, message]) => (
                                <li key={place}>{message}</li>
                            ))}
                        </ul>
                    )}
                </AlertDescription>
            </Alert>
        </Appear>
    );
}

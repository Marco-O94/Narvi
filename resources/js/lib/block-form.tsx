import { Form } from '@inertiajs/react';
import { createContext, useContext, useId, useState } from 'react';
import type { ReactNode } from 'react';
import { measure } from '@/lib/measure';

/** What the server answered to a form that the browser sent by itself, without JavaScript. */
export type FormResult = {
    /** The action of the form that was accepted. */
    sent?: string;
    errors: Record<string, string>;
};

const noResult: FormResult = { errors: {} };

/** From the page around the blocks. A block shown alone, as in a fixture, has none. */
export const FormResultContext = createContext(noResult);

/**
 * The one way for a block to send data: a form that posts to a route of this site, chosen by the code of the block
 * and never by a prop. The route validates: what the browser checks can be skipped.
 */
export function BlockForm({
    action,
    className,
    children,
}: {
    action: `/${string}`;
    className?: string;
    children: (state: {
        processing: boolean;
        /** Whether the last submission was accepted. The fields are then empty again. */
        sent: boolean;
        /** The first message of the server for each field that it refused. */
        errors: Record<string, string>;
    }) => ReactNode;
}) {
    // Until this form sends something by itself. Not the later ones: they are of a form that JavaScript sent.
    // shortcut: without JavaScript two forms with a field of the same name both show its error. Send the action with the
    // errors when a page has two.
    const [result, setResult] = useState(useContext(FormResultContext));

    const id = useId();

    return (
        <Form
            id={id}
            // Without JavaScript the page that comes next opens here and not at its top: a redirect keeps the fragment.
            action={`${action}#${id}`}
            method="post"
            options={{ preserveScroll: true }}
            onStart={() => setResult(noResult)}
            onSuccess={({ flash }) =>
                measure(
                    'form_sent',
                    { form: action },
                    // The server says it too, with the same one.
                    flash?.sent_id as string | undefined,
                )
            }
            resetOnSuccess
            className={className}
        >
            {({ processing, wasSuccessful, errors }) =>
                children({
                    processing,
                    sent: wasSuccessful || result.sent === action,
                    errors: { ...result.errors, ...errors },
                })
            }
        </Form>
    );
}

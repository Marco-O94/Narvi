import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';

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
    return (
        <Form
            action={action}
            method="post"
            options={{ preserveScroll: true }}
            resetOnSuccess
            className={className}
        >
            {({ processing, wasSuccessful, errors }) =>
                children({ processing, sent: wasSuccessful, errors })
            }
        </Form>
    );
}

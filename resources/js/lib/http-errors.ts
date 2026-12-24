import { router } from '@inertiajs/react';
import { toast } from 'sonner';

type HttpError = { title: string; text: string };

const failure: HttpError = {
    title: 'Something went wrong',
    text: 'The server could not complete the request. The log of the application says why.',
};

const known: Record<number, HttpError> = {
    401: {
        title: 'Your session has ended',
        text: 'Nothing was saved, and what you typed is still here. Sign in again in another tab, then repeat it.',
    },
    403: {
        title: 'Not allowed',
        text: 'Your account cannot do this. An administrator can.',
    },
    404: {
        title: 'Not found',
        text: 'It does not exist, or someone deleted it.',
    },
    410: {
        title: 'Gone for good',
        text: 'What was at this address was removed on purpose.',
    },
    413: {
        title: 'The file is too large',
        text: 'The server accepts less than this in one upload. An administrator can raise the limits of PHP and of the web server.',
    },
    419: {
        title: 'This page has expired',
        text: 'It was open for too long. Reload it, then try again.',
    },
    429: {
        title: 'Too many attempts',
        text: 'Wait a minute, then try again.',
    },
    503: {
        title: 'Back soon',
        text: 'The site is being updated. Try again in a few minutes.',
    },
};

export const httpError = (status: number): HttpError =>
    known[status] ?? failure;

/**
 * Say in a message that a change failed, and leave the screen as it is: the window that Inertia opens instead shows the
 * page of the server.
 */
export function showHttpErrors() {
    router.on('httpException', (event) => {
        const { status, headers } = event.detail.response;

        // A page of the application, such as the one for 404, is shown like any other. In development the window holds
        // the details of the exception.
        if (import.meta.env.DEV || headers['x-inertia']) {
            return;
        }

        event.preventDefault();
        const { title, text } = httpError(status);
        toast.error(title, { description: text });
    });

    router.on('networkError', () => {
        toast.error('No connection', {
            description:
                'The server did not answer. Check your connection, then try again.',
        });
    });
}

import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { msg, t } from '@/lib/t';

type HttpError = { title: string; text: string };

const failure: HttpError = {
    title: msg('Something went wrong'),
    text: msg(
        'The server could not complete the request. Try again, or ask an administrator.',
    ),
};

const known: Record<number, HttpError> = {
    401: {
        title: msg('Your session has ended'),
        text: msg(
            'Nothing was saved, and what you typed is still here. Log in again in another tab, then repeat it.',
        ),
    },
    403: {
        title: msg('Not allowed'),
        text: msg('Your account cannot do this. An administrator can.'),
    },
    404: {
        title: msg('Not found'),
        text: msg('It does not exist, or someone deleted it.'),
    },
    410: {
        title: msg('Gone for good'),
        text: msg('What was at this address was removed on purpose.'),
    },
    413: {
        title: msg('The file is too large'),
        text: msg(
            'The server accepts less than this in one upload. An administrator can raise the limits of PHP and of the web server.',
        ),
    },
    419: {
        title: msg('This page has expired'),
        text: msg('It was open for too long. Reload it, then try again.'),
    },
    429: {
        title: msg('Too many attempts'),
        text: msg('Wait a minute, then try again.'),
    },
    503: {
        title: msg('Back soon'),
        text: msg('The site is being updated. Try again in a few minutes.'),
    },
};

export function httpError(status: number): HttpError {
    const { title, text } = known[status] ?? failure;

    return { title: t(title), text: t(text) };
}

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
        toast.error(t('No connection'), {
            description: t(
                'The server did not answer. Check your connection, then try again.',
            ),
        });
    });
}

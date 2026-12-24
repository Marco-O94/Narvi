import { Form } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { safeUrl } from '@/lib/safe-url';
import { fill, link, Sheet } from './parts';

/** What the link of a mail opens. Only the button uses it up. */
export default function Enter({
    email,
    action,
    account,
    words,
}: {
    /** Null when the link was used or is too old. */
    email: string | null;
    action: string;
    account: string;
    words: Record<'title' | 'text' | 'enter' | 'ended' | 'again', string>;
}) {
    return (
        <Sheet title={words.title}>
            {email ? (
                <Form action={action} method="post" className="mt-5 space-y-5">
                    {({ processing }) => (
                        <>
                            <p className="text-base/7">
                                {fill(words.text, { email })}
                            </p>
                            <Button
                                disabled={processing}
                                className="h-12 px-8 text-base font-semibold"
                            >
                                {words.enter}
                            </Button>
                        </>
                    )}
                </Form>
            ) : (
                <p className="mt-5 text-base/7">
                    {words.ended}{' '}
                    <a href={safeUrl(account)} className={link}>
                        {words.again}
                    </a>
                </p>
            )}
        </Sheet>
    );
}

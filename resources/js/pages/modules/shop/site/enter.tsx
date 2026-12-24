import { Form } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { safeUrl } from '@/lib/safe-url';
import { fill, link, main, Sheet } from './parts';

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
        <Sheet title={words.title} isNarrow>
            {email ? (
                <Form action={action} method="post" className="mt-5 space-y-5">
                    {({ processing }) => (
                        <>
                            <p className="text-base/7">
                                {fill(words.text, { email })}
                            </p>
                            <Button disabled={processing} className={main}>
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

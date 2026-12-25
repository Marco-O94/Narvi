import { useEffect } from 'react';
import { measureForm, measurePurchase } from '@/lib/measure-once';
import type { Sold } from '@/lib/measure-once';
import { safeUrl } from '@/lib/safe-url';
import { link, Sheet, Status } from '@/lib/site-parts';

/** Tools can measure this page, so it says neither who booked nor when they come. */
export default function Thanks({
    number,
    test,
    href,
    event,
    words,
}: {
    /** Null for a test, as the event. */
    number: string | null;
    test: string | null;
    href: string;
    event:
        | {
              name: 'purchase';
              fields: Sold & { order: string };
              id: string;
          }
        | { name: 'form_sent'; fields: { form: string }; id: string }
        | null;
    words: Record<'title' | 'text' | 'email' | 'see', string>;
}) {
    useEffect(() => {
        if (event?.name === 'purchase') {
            measurePurchase(event.fields);
        } else if (event) {
            measureForm(event.fields.form, event.id);
        }
    }, [event]);

    return (
        <Sheet title={words.title} isNarrow>
            {test && <p className="mt-3 font-medium">{test}</p>}
            <Status>
                {words.text} {number}
                <span className="block font-normal">{words.email}</span>
            </Status>
            <p className="mt-8">
                <a href={safeUrl(href)} className={link}>
                    {words.see}
                </a>
            </p>
        </Sheet>
    );
}

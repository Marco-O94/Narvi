import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import { BlockForm, FormResultContext } from '@/lib/block-form';
import type { FormResult } from '@/lib/block-form';

/** The HTML that the server sends, as a visitor without JavaScript gets it. */
const html = (result: FormResult) =>
    renderToStaticMarkup(
        <FormResultContext value={result}>
            <BlockForm action="/contact/messages">
                {({ sent, errors }) => (sent ? 'Sent' : (errors.email ?? '-'))}
            </BlockForm>
        </FormResultContext>,
    );
const text = (result: FormResult) => html(result).replace(/<[^>]*>/g, '');

test('without JavaScript the first render has the result of the form', () => {
    expect(text({ sent: '/contact/messages', errors: {} })).toBe('Sent');
    expect(text({ errors: { email: 'Not an address.' } })).toBe(
        'Not an address.',
    );
    // The result of another form of the page.
    expect(text({ sent: '/newsletter', errors: {} })).toBe('-');
});

test('without JavaScript the next page opens at the form', () => {
    const form = html({ errors: {} });
    const id = /id="([^"]+)"/.exec(form)?.[1];

    expect(form).toContain(`action="/contact/messages#${id}"`);
});

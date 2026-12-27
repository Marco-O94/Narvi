import { expect, test } from 'vite-plus/test';
import { passkeyError } from '@/lib/passkey-error';
import { speak } from '@/lib/t';

test('the errors of the package of the passkeys are in the language of the panel, also those with a value in them', async () => {
    const domain =
        "Passkeys can't be used on my.site.example. For local development, use localhost.";
    expect(passkeyError(domain)).toBe(domain);

    await speak('it');
    expect(passkeyError(domain)).toContain(
        'non si possono usare su my.site.example.',
    );
    expect(passkeyError('Request failed with status 502')).toBe(
        'La richiesta non è riuscita, con stato 502',
    );
    expect(passkeyError('The passkey operation was cancelled.')).toBe(
        "L'operazione con la passkey è stata annullata.",
    );
    // What the server said is in that language already.
    expect(passkeyError('Riprova.')).toBe('Riprova.');
    await speak();
});

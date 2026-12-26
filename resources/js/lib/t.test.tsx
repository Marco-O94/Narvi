import { renderToStaticMarkup } from 'react-dom/server';
import { afterEach, expect, test } from 'vite-plus/test';
import { actionIcon } from '@/components/action-icon';
import { relativeTime } from '@/components/relative-time';
import { dateOf, priced } from '@/lib/amounts';
import { askFor, inWords } from '@/lib/error-words';
import { languageName } from '@/lib/language';
import { english, language, speak, t, tn, tx } from '@/lib/t';

afterEach(() => speak());

test('in English a text is the one that is written, with its values', () => {
    expect(language()).toBe('en');
    expect(t('Delete ":title" at 09:30?', { title: 'A :count $& b' })).toBe(
        'Delete ":title" at 09:30?'.replace(':title', () => 'A :count $& b'),
    );
    expect(t('Of :one and :other', { one: 0 })).toBe('Of 0 and :other');
    // Not what every object inherits.
    expect(t('constructor')).toBe('constructor');
    expect(t('Published', {}, 'product')).toBe('Published');
});

test('a text counts in both languages', async () => {
    const pages = (count: number) => tn(':count page|:count pages', count);

    expect([0, 1, 3].map(pages)).toEqual(['0 pages', '1 page', '3 pages']);

    await speak('it');
    // The key is of no screen, so it stays in English, with the right form.
    expect([0, 1, 3].map(pages)).toEqual(['0 pages', '1 page', '3 pages']);
    expect(t(':count to look at', { count: 3 })).toBe('3 da vedere');
});

test('a text holds elements, in the order of its language', async () => {
    const waiting = () =>
        renderToStaticMarkup(
            tx(':count<rest> to look at</rest>', {
                count: <b>2</b>,
                rest: (words) => <i>{words}</i>,
            }),
        );

    expect(waiting()).toBe('<b>2</b><i> to look at</i>');
    expect(
        renderToStaticMarkup(
            tx('Ask <a>:name now</a>. 1 < 2 <b>stays</b>', {
                a: (words) => <a href="/">{words}</a>,
                name: 'Ada',
            }),
        ),
    ).toBe('Ask <a href="/">Ada now</a>. 1 &lt; 2 &lt;b&gt;stays&lt;/b&gt;');

    await speak('it');
    expect(waiting()).toBe('<b>2</b><i> da vedere</i>');
});

test('the panel in Italian has its words, dates, amounts and names of languages', async () => {
    await speak('it');

    expect(t('Save')).toBe('Salva');
    expect(english('Salva')).toBe('Save');
    expect(dateOf('2026-06-15T12:00:00Z')).toBe('15 giu 2026');
    expect(priced(12900, 'EUR')).toBe('129,00 EUR');
    expect(languageName('en')).toBe('Inglese');

    const now = new Date('2026-06-15T12:00:00Z');
    expect(relativeTime(new Date('2026-06-15T10:00:00Z'), now)).toBe(
        '2 ore fa',
    );
    expect(relativeTime(now, now)).toBe('adesso');
});

test('an error in Italian makes no sentence with the label of the field', async () => {
    await speak('it');

    expect(askFor('Title')).toBe('Questo campo non può essere vuoto.');
    // Of a JSON Schema, which only speaks English.
    expect(inWords('Maximum string length is 200, found 203')).toBe(
        'Accorcialo a 200 caratteri.',
    );
    // Of Laravel, from lang/it/validation.php.
    expect(inWords('Scrivi al massimo 255 caratteri.')).toBe(
        'Scrivi al massimo 255 caratteri.',
    );
});

test('a button keeps its icon in another language', async () => {
    const icon = actionIcon('Save', 'default');

    await speak('it');
    expect(actionIcon(t('Save'), 'default')).toBe(icon);
});

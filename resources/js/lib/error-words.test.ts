import { expect, test } from 'vite-plus/test';
import { askFor, inWords } from '@/lib/error-words';

test('an empty field asks for what it is, by its label', () => {
    expect(inWords('The title field is required.', askFor('Title'))).toBe(
        'Write a title.',
    );
    expect(inWords('The string must not be empty', askFor('Path'))).toBe(
        'Write a path.',
    );
    expect(askFor('Email address')).toBe('Write an email address.');
    expect(askFor('VAT number')).toBe('Write a VAT number.');
    expect(askFor('Official profiles')).toBe('Write the official profiles.');
    // Not a name of what goes in it.
    expect(askFor('When they pay')).toBe('This cannot be empty.');
    expect(askFor('VAT rate, %')).toBe('This cannot be empty.');
});

test.each([
    ['Country', 'Choose a country.'],
    ['Time zone', 'Choose a time zone.'],
    ['Share image', 'Choose a share image.'],
    ['First day', 'Choose the first day.'],
    ['Current password', 'Write the current password.'],
    ...[
        'Days to withdraw',
        'Years with the data of the buyer',
        'Places at the same time',
        'Mails about bookings go to',
        'Minutes free after',
        'Most people',
        'Opens',
        'Made by',
    ].map((label) => [label, 'This cannot be empty.']),
])('the empty field "%s" is asked for in English', (label, words) => {
    expect(askFor(label)).toBe(words);
});

test('without a label the field is the one that the server names', () => {
    expect(inWords('The seller.email field is required.')).toBe(
        'Write an email.',
    );
    expect(inWords('The string must not be empty')).toBe(
        'This cannot be empty.',
    );
});

test.each([
    [
        'The page is public, so visitors would see this at once. Fix the violations, or turn the page back into a draft first: a draft can be saved unfinished.',
        'The page is public: to save it unfinished, unpublish it first.',
    ],
    [
        'The license url field must be a valid URL.',
        'Start with https://, without spaces.',
    ],
    [
        'The text does not have the expected form. It must be a path of this site, such as "/contact", or an address that starts with "https://".',
        'Start with / for a page of this site, or with https://, without spaces.',
    ],
    [
        'The text does not have the expected form. It must be a path of this site, such as "/contact", or an address that starts with "https://". For an email or phone link use the "href" of core/styled-text.',
        'For a link to an email address or a phone number, use the block Styled text.',
    ],
    [
        'The email field must be a valid email address.',
        'Write a whole address, such as name@example.com.',
    ],
    [
        'Maximum string length is 200, found 203',
        'Shorten it to 200 characters.',
    ],
    [
        'The name field must not be greater than 255 characters.',
        'Shorten it to 255 characters.',
    ],
    ['The days field must not be greater than 90.', 'Write 90 or less.'],
    [
        'The password field must be at least 12 characters.',
        'Write at least 12 characters.',
    ],
    ['The keep years field must be at least 1.', 'Write 1 or more.'],
    [
        'The rate field must be between 0 and 100.',
        'Write a number from 0 to 100.',
    ],
    ['Array should have at least 1 items, 0 found', 'Add at least 1.'],
    [
        'The value must be one of "none", "sm", "md", "lg".',
        'Choose one from the list.',
    ],
    [
        'The language must be one of these language tags: en, it.',
        'Choose one from the list.',
    ],
    [
        'The taken on field must be a date before or equal to tomorrow.',
        'Choose tomorrow or an earlier day.',
    ],
    [
        'The to field must be a date after or equal to from.',
        'Choose the same day as the first or a later one.',
    ],
    [
        'The check by field must be a date before +10 years.',
        'Choose an earlier day.',
    ],
    [
        'The package field must not be greater than 2048 kilobytes.',
        'Choose a file of 2 MB at most.',
    ],
    [
        'The text does not have the expected form. The string should match pattern: ^#[0-9a-fA-F]{6}$',
        'Write a colour such as #1d4ed8.',
    ],
    [
        'The path has already been taken.',
        'It is already in use: write another.',
    ],
])('"%s" is said as "%s"', (message, words) => {
    expect(inWords(message)).toBe(words);
});

test('what is written for people stays as it is', () => {
    const message = 'The image must be square. This one is 1200 × 630 pixels.';
    expect(inWords(message, 'Write an icon.')).toBe(message);
});

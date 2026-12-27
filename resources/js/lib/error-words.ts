/** A label inside a sentence: in lower case, but not an acronym such as that of "VAT number". */
import { language, t } from '@/lib/t';
export const inside = (words: string) =>
    /^\p{Lu}(?!\p{Lu})/u.test(words)
        ? words[0].toLowerCase() + words.slice(1)
        : words;

/**
 * What a person writes and what they choose in a field, by the last word of a short label. The list is closed: before any other
 * label a verb says nothing, such as before "When they pay" or "Days to withdraw".
 */
const written =
    /^(\p{L}+ )?(address|brand|city|code|description|email|id|link|name|note|number|password|path|price|profile|secret|text|title)s?$/iu;
const chosen =
    /^(\p{L}+ )?(author|category|country|currency|date|day|file|icon|image|kind|language|package|page|photo|picture|zone)$/iu;

/** What to do in an empty field with this label: "Write a title." Another language would need the gender of each label, so there it is the same for all. */
export function askFor(label: string) {
    if (language() !== 'en') {
        return t('This cannot be empty.');
    }

    const verb = written.test(label)
        ? 'Write'
        : chosen.test(label)
          ? 'Choose'
          : null;

    if (verb === null) {
        return 'This cannot be empty.';
    }

    const article = /^(current|first|last) |[^s]s$/i.test(label)
        ? 'the'
        : /^[aeio]/i.test(label)
          ? 'an'
          : 'a';

    return `${verb} ${article} ${inside(label)}.`;
}

/** The field that a message of Laravel names: "The seller.email field is required." is of the email. */
const fieldOf = (message: string) =>
    /^The (.+?) (field|has already)\b/
        .exec(message)?.[1]
        .split('.')
        .findLast((name) => !/^\d+$/.test(name)) ?? '';

/**
 * The messages of the rules, those of Laravel and those of the JSON Schema of the blocks, and what a person does about each. In another language
 * those of Laravel come translated, from lang/<language>/validation.php, and only what the JSON Schema says goes through t().
 */
const rules: [RegExp, (found: string[], ask: string) => string][] = [
    [
        / field (is required|must have a value|must be a string)\b|^The string must not be empty$|^This field is required\.$|^The data \(null\) must match/,
        (_, ask) => ask,
    ],
    [
        / must be a valid URL\.$|^The data must match the 'uri' format$/,
        () => t('Start with https://, without spaces.'),
    ],
    [
        /^The text does not have the expected form\. It must be a path of this site.*?( For an email.*)?$/,
        ([, isMail]) =>
            isMail
                ? t(
                      'For a link to an email address or a phone number, use the block Styled text.',
                  )
                : t(
                      'Start with / for a page of this site, or with https://, without spaces.',
                  ),
    ],
    [
        / must be a valid email address\.$|^The data must match the 'email' format$/,
        () => t('Write a whole address, such as name@example.com.'),
    ],
    [
        /^Maximum string length is (\d+)| must not be greater than (\d+) characters\.$/,
        ([, max, most]) =>
            t('Shorten it to :max characters.', { max: max ?? most }),
    ],
    [
        /^Minimum string length is (\d+)| must be at least (\d+) characters\.$/,
        ([, min, least]) =>
            t('Write at least :min characters.', { min: min ?? least }),
    ],
    [
        / must be between (\S+) and (\S+) characters\.$/,
        ([, min, max]) => `Write from ${min} to ${max} characters.`,
    ],
    [
        /^Array should have at least (\d+) items| must have at least (\d+) items\.$/,
        ([, min, least]) => t('Add at least :min.', { min: min ?? least }),
    ],
    [
        /^Array should have at most (\d+) items| must not have more than (\d+) items\.$/,
        ([, max, most]) => t('Keep :max at most.', { max: max ?? most }),
    ],
    [
        /^Array must have unique items| has a duplicate value\.$/,
        () => t('It is there twice: keep one.'),
    ],
    [
        /^Number must be greater than or equal to (\S+)$| must be at least ([\d.]+)\.$/,
        ([, min, least]) => t('Write :min or more.', { min: min ?? least }),
    ],
    [
        /^Number must be lower than or equal to (\S+)$| must not be greater than ([\d.]+)\.$/,
        ([, max, most]) => t('Write :max or less.', { max: max ?? most }),
    ],
    [
        / must not be greater than (\d+) kilobytes\.$/,
        ([, most]) =>
            `Choose a file of ${Number((Number(most) / 1024).toFixed(1))} MB at most.`,
    ],
    [
        / must be between (\S+) and (\S+)\.$/,
        ([, min, max]) => `Write a number from ${min} to ${max}.`,
    ],
    [
        / must be an integer\.$|must match the type: integer$/,
        () => t('Write a whole number.'),
    ],
    [
        / must be a number\.$|must match the type: number$/,
        () => t('Write a number.'),
    ],
    [
        /^The selected .+ is invalid\.$|^The \S+ must be one of /,
        () => t('Choose one from the list.'),
    ],
    [
        / must be a valid timezone\.$/,
        () => t('Choose a time zone from the list.'),
    ],
    [
        / must be a valid date\.$| must match the format Y-m-d\.$|^The data must match the 'date' format$/,
        () => t('Choose a whole date.'),
    ],
    [
        / must be a date (after|before)( or equal to)? (today|tomorrow|[\d-]+)\.$/,
        ([, side, isIncluded, day]) =>
            isIncluded
                ? `Choose ${day} or ${side === 'after' ? 'a later' : 'an earlier'} day.`
                : `Choose a day ${side} ${day}.`,
    ],
    [
        // The message names the field of the first day.
        / must be a date after or equal to /,
        () => t('Choose the same day as the first or a later one.'),
    ],
    [/ must be a date before /, () => t('Choose an earlier day.')],
    [/ must match the format H:i\.$/, () => t('Write the time as 09:30.')],
    [
        / has already been taken\.$/,
        () => t('It is already in use: write another.'),
    ],
    [/ confirmation does not match\.$/, () => t('The two are not the same.')],
    [
        / must contain at least one (.+)\.$/,
        ([, what]) => `Use at least one ${what}.`,
    ],
    [
        / should match pattern: \^#\[0-9a-fA-F\]/,
        () => t('Write a colour such as #1d4ed8.'),
    ],
    [
        /^The page is public, so visitors would see this at once\./,
        () =>
            t('The page is public: to save it unfinished, unpublish it first.'),
    ],
    [
        /^A press does one thing:/,
        () =>
            t(
                'A press does one thing: keep the link or the action, and remove the other.',
            ),
    ],
    [
        /^Nothing happens on a press\./,
        () => t('Write where the press leads, or choose what it acts on.'),
    ],
    [
        /^The image is pressed as a button,/,
        () =>
            t(
                'Write what the press does: it is the name of the button for people who cannot see the image.',
            ),
    ],
    [
        /^No block here has the id /,
        () =>
            t('The block that the press acts on is gone: choose another one.'),
    ],
    [
        /, which cannot do "|^"show" needs an "index" |^Only "show" has /,
        () => t('The block cannot do this any more: choose from the list.'),
    ],
    [
        / field format is invalid\.$|^The text does not have the expected form\. The string should match pattern/,
        () => t('This does not have the expected form.'),
    ],
];

/**
 * An error as the panel says it to the person at its field. The server words it for the agents too, which read the rule, so only
 * the panel changes it. One that is written for people already stays as it is.
 */
export function inWords(message: string, ask = askFor(fieldOf(message))) {
    for (const [rule, say] of rules) {
        const found = rule.exec(message);

        if (found) {
            return say(found, ask);
        }
    }

    return message;
}

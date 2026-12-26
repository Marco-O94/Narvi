/** A label inside a sentence: in lower case, but not an acronym such as that of "VAT number". */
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

/** What to do in an empty field with this label: "Write a title." */
export function askFor(label: string) {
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

/** The messages of the rules, those of Laravel and those of the JSON Schema of the blocks, and what a person does about each. */
const rules: [RegExp, (found: string[], ask: string) => string][] = [
    [
        / field (is required|must have a value|must be a string)\b|^The string must not be empty$|^This field is required\.$|^The data \(null\) must match/,
        (_, ask) => ask,
    ],
    [
        / must be a valid URL\.$|^The data must match the 'uri' format$/,
        () => 'Start with https://, without spaces.',
    ],
    [
        /^The text does not have the expected form\. It must be a path of this site.*?( For an email.*)?$/,
        ([, isMail]) =>
            isMail
                ? 'For a link to an email address or a phone number, use the block Styled text.'
                : 'Start with / for a page of this site, or with https://, without spaces.',
    ],
    [
        / must be a valid email address\.$|^The data must match the 'email' format$/,
        () => 'Write a whole address, such as name@example.com.',
    ],
    [
        /^Maximum string length is (\d+)| must not be greater than (\d+) characters\.$/,
        ([, max, most]) => `Shorten it to ${max ?? most} characters.`,
    ],
    [
        /^Minimum string length is (\d+)| must be at least (\d+) characters\.$/,
        ([, min, least]) => `Write at least ${min ?? least} characters.`,
    ],
    [
        / must be between (\S+) and (\S+) characters\.$/,
        ([, min, max]) => `Write from ${min} to ${max} characters.`,
    ],
    [
        /^Array should have at least (\d+) items| must have at least (\d+) items\.$/,
        ([, min, least]) => `Add at least ${min ?? least}.`,
    ],
    [
        /^Array should have at most (\d+) items| must not have more than (\d+) items\.$/,
        ([, max, most]) => `Keep ${max ?? most} at most.`,
    ],
    [
        /^Array must have unique items| has a duplicate value\.$/,
        () => 'It is there twice: keep one.',
    ],
    [
        /^Number must be greater than or equal to (\S+)$| must be at least ([\d.]+)\.$/,
        ([, min, least]) => `Write ${min ?? least} or more.`,
    ],
    [
        /^Number must be lower than or equal to (\S+)$| must not be greater than ([\d.]+)\.$/,
        ([, max, most]) => `Write ${max ?? most} or less.`,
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
        () => 'Write a whole number.',
    ],
    [
        / must be a number\.$|must match the type: number$/,
        () => 'Write a number.',
    ],
    [
        /^The selected .+ is invalid\.$|^The data should match one item from enum$/,
        () => 'Choose one from the list.',
    ],
    [/ must be a valid timezone\.$/, () => 'Choose a time zone from the list.'],
    [
        / must be a valid date\.$| must match the format Y-m-d\.$|^The data must match the 'date' format$/,
        () => 'Choose a whole date.',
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
        () => 'Choose the same day as the first or a later one.',
    ],
    [/ must be a date before /, () => 'Choose an earlier day.'],
    [/ must match the format H:i\.$/, () => 'Write the time as 09:30.'],
    [
        / has already been taken\.$/,
        () => 'It is already in use: write another.',
    ],
    [/ confirmation does not match\.$/, () => 'The two are not the same.'],
    [
        / must contain at least one (.+)\.$/,
        ([, what]) => `Use at least one ${what}.`,
    ],
    [
        / should match pattern: \^#\[0-9a-fA-F\]/,
        () => 'Write a colour such as #1d4ed8.',
    ],
    [
        /^The page is public, so visitors would see this at once\./,
        () => 'The page is public: to save it unfinished, unpublish it first.',
    ],
    [
        / field format is invalid\.$|^The text does not have the expected form\. The string should match pattern/,
        () => 'This does not have the expected form.',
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

/**
 * The one way for a block to put an address from its props in a link: one that starts with "https://", or a path of
 * this site. Anything else, such as "javascript:", gives no address. The `pattern` of the prop says the same to whoever
 * writes the page: this holds for a block that forgets it.
 */
export function safeUrl(url: string | undefined): string | undefined {
    // An object could give one text to this check and another to the browser.
    return typeof url === 'string' &&
        /^(https:\/\/[^\s/\\]|\/(?![/\\]))[^\s\\]*$/.test(url)
        ? url
        : undefined;
}

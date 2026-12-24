const names = new Intl.DisplayNames('en', { type: 'language' });

/** "Italian" for "it", and the tag itself when the browser does not know it. */
export const languageName = (tag: string) => {
    try {
        return names.of(tag) ?? tag;
    } catch {
        return tag;
    }
};

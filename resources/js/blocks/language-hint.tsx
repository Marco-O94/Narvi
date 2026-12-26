import { X } from 'lucide-react';
import { useId, useState, useSyncExternalStore } from 'react';

/** Where the page is in the other languages of the site. */
export type AlsoIn = {
    words: { text: string; close: string };
    /** The language of the words, when it is not that of the page. */
    lang: string | null;
    /** Of the page. */
    language: string;
    versions: { language: string; name: string; href: string }[];
};

const CLOSED = 'narvi.language-hint';

const isClosed = () => {
    try {
        return sessionStorage.getItem(CLOSED) !== null;
    } catch {
        return false;
    }
};

const base = (tag: string) => tag.toLowerCase().split('-')[0];

/** The version that a browser with these languages, the first one preferred, would rather have. Undefined when that is the page itself. */
function preferred(
    { language, versions }: AlsoIn,
    languages: readonly string[],
) {
    const tags = [language, ...versions.map((version) => version.language)];

    for (const wanted of languages) {
        // "pt-PT" is first of all "pt-PT", and then any other Portuguese.
        const found =
            tags.find((tag) => tag.toLowerCase() === wanted.toLowerCase()) ??
            tags.find((tag) => base(tag) === base(wanted));

        if (found) {
            return versions.find((version) => version.language === found);
        }
    }

    return undefined;
}

const never = () => () => {};

/**
 * Tells visitors that the page is also in a language that their browser prefers. The server does not know: it gives everybody the same page.
 */
export function LanguageHint(props: AlsoIn) {
    const id = useId();
    const [closed, setClosed] = useState(false);
    const version = useSyncExternalStore(
        never,
        () =>
            isClosed()
                ? undefined
                : preferred(props, navigator.languages ?? []),
        () => undefined,
    );

    if (closed || !version) {
        return null;
    }

    const { words, lang } = props;
    const [before, after] = words.text.split(':language');

    return (
        <aside
            aria-labelledby={id}
            lang={lang ?? undefined}
            className="border-b px-5 text-sm/6 @2xl:px-8"
        >
            <div className="mx-auto flex max-w-6xl items-center gap-3">
                <p id={id} className="min-w-0 flex-1 wrap-break-word">
                    {before}
                    <a
                        href={version.href}
                        lang={version.language}
                        hrefLang={version.language}
                        className="inline-flex min-h-11 items-center rounded-sm font-medium underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-current"
                    >
                        {version.name}
                    </a>
                    {after}
                </p>
                <button
                    type="button"
                    aria-label={words.close}
                    className="-mr-3 inline-flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-sm focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-current"
                    onClick={({ currentTarget }) => {
                        // The button goes away with the focus, which goes on to what comes next: the header, or the content.
                        const next =
                            currentTarget.closest('aside')?.nextElementSibling;

                        if (next instanceof HTMLElement) {
                            next.tabIndex = -1;
                            next.focus({ preventScroll: true });
                        }

                        setClosed(true);

                        try {
                            sessionStorage.setItem(CLOSED, '1');
                        } catch {
                            // The browser keeps nothing: it is back on the next page.
                        }
                    }}
                >
                    <X aria-hidden="true" className="size-4" />
                </button>
            </div>
        </aside>
    );
}

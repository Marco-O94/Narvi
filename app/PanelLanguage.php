<?php

namespace App;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Inertia\Inertia;

/**
 * The language of the panel and of the sign-in pages, which each person chooses for their own account. Everything else that Narvi writes, such as the
 * public pages, the mails to visitors and the answers of the MCP server, has a language of its own: see docs/panel-language.md.
 */
final class PanelLanguage
{
    /** The tags of the languages that the panel has. English is in the code. Another one needs lang/<tag>.json, and lang/<tag>/ for the messages of Laravel. */
    public const array ALL = ['en', 'it'];

    /**
     * The one of the account, else the first that the browser asks for and the panel has, else English.
     */
    public static function of(Request $request): string
    {
        // The error page asks too, when the database may be what is down.
        $chosen = rescue(fn (): ?string => $request->user()?->language, report: false);

        return in_array($chosen, self::ALL, true) ? $chosen : (string) $request->getPreferredLanguage(self::ALL);
    }

    /**
     * Answer a request of the panel in its language. What runs after the answer, such as a deferred mail, is not of the panel any more.
     *
     * @template Answer
     *
     * @param  Closure(): Answer  $answer
     * @return Answer
     */
    public static function during(Request $request, Closure $answer): mixed
    {
        $before = App::getLocale();
        App::setLocale(self::of($request));
        // The renderer of the server draws the pages of everybody, and holds the words of one language. Asked at each page, because one application can answer many
        // requests, and with the setting, which any condition replaces.
        Inertia::disableSsr(fn (): bool => ! config('inertia.ssr.enabled', true) || App::getLocale() !== 'en');

        try {
            return $answer();
        } finally {
            App::setLocale($before);
        }
    }
}

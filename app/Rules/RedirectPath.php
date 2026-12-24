<?php

namespace App\Rules;

use App\Models\Redirect;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A path that a visitor of an old site may still ask for. Wider than PagePath, because another system chose it.
 */
class RedirectPath implements ValidationRule
{
    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $path = is_string($value) ? Redirect::form($value) : null;

        if ($path === null || preg_match('~^/(?!/)~', $value) !== 1 || mb_strlen($path) > 255
            // A browser resolves these before it asks, so nobody would ever reach the redirect.
            || preg_match('~/\.\.?(/|$)~', $path) === 1) {
            $fail('The :attribute must be a path of the old site that starts with one "/", such as "/chi_siamo.html", in UTF-8 and up to 255 characters.');

            return;
        }

        if (preg_match(Redirect::QUERY, $path) === 1) {
            return;
        }

        if (preg_match('/[?#]/', $value) === 1) {
            $fail('The :attribute may have no "#", and a "?" only as in "/?p=12", "/?page_id=12" or "/?cat=12". Any other query is kept and passed on by the redirect of its path.');

            return;
        }

        if ($path !== '/' && PagePath::isTaken($path)) {
            $fail('The :attribute is already used by the application.');
        }
    }
}

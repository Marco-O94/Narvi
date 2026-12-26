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
            $fail(__('rules.redirect_path'));

            return;
        }

        if (preg_match(Redirect::QUERY, $path) === 1) {
            return;
        }

        if (preg_match('/[?#]/', $value) === 1) {
            $fail(__('rules.redirect_query'));

            return;
        }

        if ($path !== '/' && PagePath::isTaken($path)) {
            $fail(__('rules.taken_path'));
        }
    }
}

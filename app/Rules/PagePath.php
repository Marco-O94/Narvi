<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Translation\PotentiallyTranslatedString;
use Narvi\Core\Modules\Modules;

/**
 * A path the public site can serve a page at.
 */
class PagePath implements ValidationRule
{
    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || strlen($value) > 255 || preg_match('~^/([a-z0-9-]+(/[a-z0-9-]+)*)?$~D', $value) !== 1) {
            $fail('The :attribute must be "/" or segments of lowercase letters, digits and hyphens, such as "/about/team", up to 255 characters.');

            return;
        }

        // The home route serves the page itself.
        if ($value !== '/' && self::isTaken($value)) {
            $fail('The :attribute is already used by the application.');
        }
    }

    /**
     * Whether a route or a file answers at this path, which is not percent-encoded. A route of a module can say that nothing is there: see Modules::sharedRoutes(). Other
     * addresses of a module have no route: see Modules::publicAddresses().
     */
    public static function isTaken(string $path): bool
    {
        // The web server answers for what is in public/, such as /build, before Laravel sees the request.
        // /storage appears there only after storage:link.
        if (file_exists(public_path($path)) || str_starts_with("$path/", '/storage/')) {
            return true;
        }

        $modules = app(Modules::class);

        if (array_any($modules->publicAddresses, fn (array $addresses): bool => $addresses['isTaken']($path))) {
            return true;
        }

        $request = Request::create(implode('/', array_map(rawurlencode(...), explode('/', $path))));
        $shared = array_merge([], ...array_values($modules->sharedRoutes));

        // Any method counts: a page at /logout would share its address with the form that signs people out.
        return array_any(
            Route::getRoutes()->getRoutes(),
            fn ($route): bool => ! $route->isFallback && $route->matches($request, includingMethod: false)
                && (array_find($shared, fn (Closure $isTaken, string $names): bool => str_starts_with((string) $route->getName(), $names)) ?? fn (): bool => true)($path),
        );
    }
}

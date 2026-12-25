<?php

namespace Narvi\Booking\Offers;

use App\Site;

/**
 * For a model whose column "texts" holds its texts by language.
 *
 * @property array<string, array<string, string|null>>|null $texts
 */
trait Texts
{
    /**
     * A text in a language, or else in that of the site, or in any.
     */
    public function text(string $name, string $language): ?string
    {
        $texts = array_filter(array_map(fn (array $texts): ?string => $texts[$name] ?? null, $this->texts ?? []), filled(...));

        return $texts[$language] ?? $texts[Site::current()->language] ?? array_values($texts)[0] ?? null;
    }
}

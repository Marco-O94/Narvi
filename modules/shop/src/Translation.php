<?php

namespace Narvi\Shop;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * The texts of a product in another language of the site. Only Product::write() changes one.
 *
 * @property int $product_id
 * @property string $language
 * @property string $slug
 * @property string $title
 * @property string|null $description
 * @property bool $title_by_ai
 * @property bool $description_by_ai
 * @property string|null $warnings
 * @property array<string, string> $words the names and the values of the options, and the texts in "details", by how the product says them
 */
#[Table('shop_translations')]
#[Fillable(['language', 'slug', 'title', 'description', 'title_by_ai', 'description_by_ai', 'warnings', 'words'])]
class Translation extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = ['description' => null, 'warnings' => null, 'words' => '[]', 'title_by_ai' => false, 'description_by_ai' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['words' => 'array', 'title_by_ai' => 'boolean', 'description_by_ai' => 'boolean'];
    }

    /**
     * @return array<string, mixed>
     */
    public function shown(): array
    {
        return [...$this->only(['slug', 'title', 'description', 'title_by_ai', 'description_by_ai', 'warnings']), 'words' => (object) $this->words];
    }
}

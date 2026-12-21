<?php

namespace App\Models;

use App\Rules\PagePath;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;
use stdClass;

/**
 * A page of the public site.
 *
 * Every writer checks "blocks" with Narvi\Core\Pages\PageValidator and "path" with App\Rules\PagePath.
 *
 * @property int $id
 * @property string $path
 * @property string $title
 * @property string|null $description
 * @property list<stdClass> $blocks
 * @property Carbon|null $published_at null means draft
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['path', 'title', 'description', 'blocks', 'published_at'])]
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Not "array": it would turn the empty props {} into [], which no block accepts.
            'blocks' => 'object',
            'published_at' => 'datetime',
        ];
    }

    /**
     * An id too large for the column is an unknown page, not a database error.
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return filter_var($value, FILTER_VALIDATE_INT) === false ? null : parent::resolveRouteBinding($value, $field);
    }

    /**
     * Why visitors could not see the page as it was saved: a block or a route of the application may have
     * changed since. An empty list means it can be published.
     *
     * @return list<Violation> with an empty path when the problem is the path of the page
     */
    public function publicationViolations(PageValidator $validator): array
    {
        $violations = [];

        foreach (Validator::make(['path' => $this->path], ['path' => new PagePath])->errors()->all() as $message) {
            $violations[] = new Violation('page', '', 'path', "$message Save the page at another path.", $this->path);
        }

        return [...$violations, ...$validator->check($this->blocks)];
    }
}

<?php

namespace Narvi\Articles;

use App\Http\Requests\Admin\PageRequest;
use Illuminate\Support\Arr;

/**
 * A new page, with the rules and the messages of any other, and the little that is asked about the article.
 */
class NewArticleRequest extends PageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...Arr::only(Article::rules(), ['author_id', 'categories', 'categories.*']),
            // A translation starts from its article, with the author and the categories of that one.
            'translation_of' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return Article::messages();
    }

    /**
     * What to store of the article, once validated.
     *
     * @return array<string, mixed>
     */
    public function article(): array
    {
        return $this->safe()->only(['author_id', 'categories']);
    }
}

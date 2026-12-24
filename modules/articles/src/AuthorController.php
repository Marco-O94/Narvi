<?php

namespace Narvi\Articles;

use App\Http\Controllers\Controller;
use App\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthorController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('modules/articles/authors', [
            'authors' => Listing::page($request, Author::withArticlesCount()->orderBy('name')->orderBy('id'), ['name', 'role'], fn (Author $author): array => [
                'id' => $author->id,
                'name' => $author->name,
                'role' => $author->role,
                'organization' => $author->kind === 'organization',
                'picture' => $author->picture,
                'articles' => $author->getAttribute('articles_count'),
                // An organization has no role to write.
                'missing' => array_keys(array_filter([
                    'picture' => $author->picture === null,
                    'role' => $author->kind === 'person' && $author->role === null,
                    'about' => $author->about === null,
                ])),
                'editUrl' => route('articles.authors.edit', $author, absolute: false),
            ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('modules/articles/author', ['author' => (new Author)->shown(), 'articles' => 0]);
    }

    public function edit(Author $author): Response
    {
        return Inertia::render('modules/articles/author', ['author' => $author->shown(), 'articles' => $author->articles()->count()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $author = (new Author)->write($this->values($request));
        $author->saveAt(null);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Author added.')]);

        return redirect()->route('articles.authors.index');
    }

    public function update(Request $request, Author $author): RedirectResponse
    {
        $revision = (int) $request->validate(['revision' => ['required', 'integer']])['revision'];
        $author->write($this->values($request))->saveAt($revision);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Author saved.')]);

        return redirect()->route('articles.authors.index');
    }

    public function destroy(Author $author): RedirectResponse
    {
        DB::transaction(function () use ($author): void {
            // An article cannot take them while the row is locked.
            Author::query()->lockForUpdate()->findOrFail($author->id);
            $articles = $author->articles()->count();

            if ($articles > 0) {
                throw ValidationException::withMessages(['author' => trans_choice('{1} One article names them. Choose another author there first.|[2,*] :count articles name them. Choose another author there first.', $articles)]);
            }

            // Those left are in the trash: a day without a person says nothing.
            Article::query()->where('reviewer_id', $author->id)->update(['reviewed_on' => null]);
            $author->delete();
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Author deleted.')]);

        return redirect()->route('articles.authors.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function values(Request $request): array
    {
        return $request->validate(Author::rules(), Author::messages(), [
            'qualifications.*' => __('qualification'), 'subjects.*' => __('subject'), 'profiles.*' => __('address'), 'about' => __('text'),
        ]);
    }
}

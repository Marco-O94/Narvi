<?php

namespace Narvi\Measurement;

use App\Mcp\Tools\NarviTool;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Revision;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Core\Blocks\Violation;

#[Name('measurement_changes')]
#[Description('When what visitors see changed, next to how the numbers moved. Each entry of "changes" is one page, or the whole site when "page_id" is null (header, footer, theme or a setting that visitors or search engines meet), on one day, with the "summaries" of its history, the newest day first. Changes of a draft are left out, a page that went to the trash is listed until it is removed for good, and the history keeps the last 50 of each page. "numbers" has one entry for each statistics tool, with its "events": "before" is the 7 days before that day and "count" the 7 days after it, the day itself left out, and "change" is "more", "less" or "no clear change". "events" is null while some of those days have no numbers: not read yet, or before the tool was on the site. They stand next to each other, and that proves nothing: two changes in the same week cannot be told apart, and "no clear change" is not a result. Use it to choose what to look at, say how small the numbers are, and never tell the user that a change caused a movement. Without a tool "sources" is empty and the changes are still there, to compare with numbers from elsewhere. Read the page with get_page before you change it. Answers with one page of the list: call again with "next_page" as "page" until it is null.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListChanges extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->description('The path of one page, such as "/about". Leave it out for all the changes, those of the whole site included.'),
            ...$this->pagingSchema($schema),
        ];
    }

    public function run(Request $request, Results $results): ResponseFactory
    {
        if (($violations = $this->check($request, ['path' => ['nullable', 'string', 'max:255', self::NO_NUL], ...self::PAGING])) !== []) {
            return $this->refuse($violations);
        }

        $path = $request->get('path');
        $page = $path === null ? null : Page::query()->firstWhere('path', Redirect::form($path));

        if ($path !== null && $page === null) {
            return $this->refuse([new Violation('arguments', '/path', 'exists', 'No page has this path. list_pages gives them.', $path)]);
        }

        $sources = $results->sources();
        $list = $this->paginate($request, Changes::query($page), 'changes', fn (Revision $row): array => ['row' => $row]);

        return Response::structured(['note' => Results::NOTE, 'sources' => $sources, ...$list, 'changes' => Changes::rows(array_column($list['changes'], 'row'), $sources, $results)]);
    }
}

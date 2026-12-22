<?php

namespace App;

use App\Mcp\Tools\SavePage;
use App\Mcp\Tools\SaveSite;
use App\Models\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Pages\PageValidator;
use RuntimeException;
use stdClass;

/**
 * The header, the footer and the draft pages a new site can start from, in resources/starter/.
 *
 * It saves them with the tools an agent uses, and never replaces what the site already has.
 */
final readonly class StarterSite
{
    public function __construct(
        private SavePage $savePage,
        private SaveSite $saveSite,
        private PageValidator $validator,
        private BlockRegistry $registry,
        private Modules $modules,
    ) {}

    /**
     * Create all that is missing, or nothing when a part is not valid.
     *
     * @return array{created: list<string>, kept: list<string>, violations: list<Violation>}
     */
    public function create(bool $dryRun = false): array
    {
        $site = Site::current();
        $settings = array_filter(
            ['header' => $this->blocks('header'), 'footer' => $this->blocks('footer')],
            fn (string $list): bool => $site->{$list} === [],
            ARRAY_FILTER_USE_KEY,
        );

        $starter = [
            '/' => ['title' => 'Home', 'blocks' => $this->blocks('home')],
            '/about' => ['title' => 'About us', 'blocks' => $this->blocks('about')],
            '/contact' => ['title' => 'Contact us', 'blocks' => $this->contact()],
        ];
        $pages = array_diff_key($starter, array_flip(Page::query()->pluck('path')->all()));

        $violations = $this->save($settings, $pages, $site->revision, dryRun: true);

        if ($violations === [] && ! $dryRun) {
            try {
                DB::transaction(function () use ($settings, $pages, $site): void {
                    if (($violations = $this->save($settings, $pages, $site->revision, dryRun: false)) !== []) {
                        throw ValidationException::withMessages(array_column($violations, 'message'));
                    }
                });
            } catch (ValidationException) {
                throw new RuntimeException('The site changed in the meantime. Nothing was created: run the command again.');
            }
        }

        return [
            'created' => $violations === [] ? [...array_keys($settings), ...array_keys($pages)] : [],
            'kept' => [...array_values(array_diff(Site::BLOCKS, array_keys($settings))), ...array_keys(array_diff_key($starter, $pages))],
            'violations' => $violations,
        ];
    }

    /**
     * @param  array<string, list<stdClass>>  $settings
     * @param  array<string, array{title: string, blocks: list<stdClass>}>  $pages  by path
     * @return list<Violation>
     */
    private function save(array $settings, array $pages, int $revision, bool $dryRun): array
    {
        $violations = $settings === [] ? [] : $this->call($this->saveSite, [...$settings, 'revision' => $revision, 'dry_run' => $dryRun]);

        foreach ($pages as $path => $page) {
            foreach ($this->call($this->savePage, ['path' => $path, ...$page, 'dry_run' => $dryRun]) as $violation) {
                $violations[] = new Violation("page $path", $violation->path, $violation->rule, $violation->message, $violation->found);
            }
        }

        return $violations;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<Violation>
     */
    private function call(SavePage|SaveSite $tool, array $arguments): array
    {
        return $tool->run(new Request($arguments), $this->validator)->getStructuredContent()['violations'] ?? [];
    }

    /**
     * The contact page, with the form only when its module is installed and its block is published.
     *
     * @return list<stdClass>
     */
    private function contact(): array
    {
        $hasForm = in_array('contact', $this->modules->names(), true) && isset($this->registry->blocks['contact/form']);

        $blocks = $this->blocks('contact');

        if (! $hasForm) {
            $row = $blocks[0]->children[0];
            $row->children = array_values(array_filter($row->children, fn (stdClass $block): bool => $block->id !== 'form'));
        }

        return $blocks;
    }

    /**
     * @return list<stdClass>
     */
    private function blocks(string $name): array
    {
        return json_decode(File::get(resource_path("starter/$name.json")), flags: JSON_THROW_ON_ERROR);
    }
}

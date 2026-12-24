<?php

namespace Narvi\Core\Modules;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;

/**
 * Copies into the repository what the build must see: the primitive blocks, the pages and the measurement scripts of the modules.
 */
final readonly class Publisher
{
    public function __construct(
        private string $project,
        private Modules $modules,
        private Filesystem $files = new Filesystem,
    ) {}

    /**
     * Compare the copies of each module with its package and, unless told otherwise, bring them up to date.
     *
     * A copy that the module no longer has is reported and never deleted: it may be somebody's work.
     *
     * @return array<string, array{created: list<string>, updated: list<string>, extra: list<string>}> by module, with paths relative to the project
     */
    public function publish(bool $write = true): array
    {
        $changes = [];
        $primitives = $this->modules->primitives();

        foreach ($this->modules->names() as $module) {
            $sources = [];

            foreach ($primitives[$module] as $block) {
                $sources += $this->sources($block, "blocks/$module/".basename($block));
            }

            if (isset($this->modules->pages[$module])) {
                $sources += $this->sources($this->modules->pages[$module], "resources/js/pages/modules/$module");
            }

            foreach ($this->modules->measurement[$module] ?? [] as $name => ['script' => $script]) {
                $sources["resources/js/measurement/$module/$name.ts"] = $script;
            }

            $created = [];
            $updated = [];

            foreach ($sources as $target => $source) {
                $content = $this->files->get($source);
                $exists = is_file("$this->project/$target");

                if ($exists && $this->files->get("$this->project/$target") === $content) {
                    continue;
                }

                if ($write) {
                    $this->files->ensureDirectoryExists(dirname("$this->project/$target"));

                    if ($this->files->put("$this->project/$target", $content) !== strlen($content)) {
                        throw new RuntimeException("Could not write $target.");
                    }
                }

                $exists ? $updated[] = $target : $created[] = $target;
            }

            $changes[$module] = [
                'created' => $created,
                'updated' => $updated,
                'extra' => array_keys(array_diff_key([
                    ...$this->sources("$this->project/blocks/$module", "blocks/$module"),
                    ...$this->sources("$this->project/resources/js/pages/modules/$module", "resources/js/pages/modules/$module"),
                    ...$this->sources("$this->project/resources/js/measurement/$module", "resources/js/measurement/$module"),
                ], $sources)),
            ];
        }

        return $changes;
    }

    /**
     * @return array<string, string> the files of a directory, by where their copy goes
     */
    private function sources(string $directory, string $target): array
    {
        $sources = [];

        foreach (is_dir($directory) ? $this->files->allFiles($directory) : [] as $file) {
            $sources["$target/{$file->getRelativePathname()}"] = $file->getPathname();
        }

        return $sources;
    }
}

<?php

namespace App\Console\Commands;

use App\MediaUses;
use App\MediaVariants;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Narvi\Core\Modules\Modules;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;

#[Signature('narvi:media:orphans
    {--delete : Delete for good those that nothing uses. Without it they are only listed}
    {--json : Print the result as JSON}')]
#[Description('List the files of the media library that belong to no image, and delete them when asked')]
class OrphanMedia extends Command
{
    public function handle(MediaUses $uses, Modules $modules): int
    {
        // One that is off keeps its data, and shows its images again when it is turned back on.
        $modules->loadAll($this->laravel);
        // "php artisan optimize" wrote the routes without those of such a module. Only the names of the uses are shown here.
        URL::resolveMissingNamedRoutesUsing(fn (): string => '');
        $disk = Storage::disk('public');
        $uses = $uses->all();
        $files = [];

        foreach (MediaVariants::orphans() as $path) {
            // A page can still show a file whose image is gone from the library.
            $usedBy = array_column($uses[pathinfo($path, PATHINFO_FILENAME)] ?? $uses[MediaVariants::original($path)] ?? [], 'name');
            $files[] = [
                'path' => $path,
                'bytes' => $disk->size($path),
                'used_by' => $usedBy,
                'deleted' => $this->option('delete') && $usedBy === [] && $disk->delete($path),
            ];
        }

        $failed = $this->option('delete') ? array_filter($files, fn (array $file): bool => ! $file['deleted'] && $file['used_by'] === []) : [];

        if ($this->option('json')) {
            $this->output->writeln((string) json_encode(['ok' => $failed === [], 'files' => $files], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), OutputInterface::OUTPUT_RAW);

            return $failed === [] ? self::SUCCESS : self::FAILURE;
        }

        foreach ($files as $file) {
            $this->line(match (true) {
                $file['deleted'] => 'deleted ',
                $file['used_by'] !== [] => 'kept ',
                $this->option('delete') => '<fg=red>failed</> ',
                default => '',
            }.OutputFormatter::escape($file['path'].', '.ceil($file['bytes'] / 1024).' KB'.($file['used_by'] === [] ? '' : ', used by the '.implode(', the ', $file['used_by']))));
        }

        $this->info('Files without an image: '.count($files).'. Deleted: '.count(array_filter(array_column($files, 'deleted'))).'.'
            .($files === [] || $this->option('delete') ? '' : ' Run it again with --delete to delete those that nothing uses.'));

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}

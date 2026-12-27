<?php

namespace App\Console\Commands;

use App\MediaVariants;
use App\Models\Media;
use App\Site;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[Signature('narvi:media:variants {--json : Print the result as JSON}')]
#[Description('Make the copies of the uploaded images that are missing')]
class GenerateMediaVariants extends Command
{
    public function handle(MediaVariants $variants): int
    {
        $generated = 0;
        $unchanged = 0;
        $failed = [];

        foreach (Media::query()->lazyById(100) as $media) {
            if ($media->variants !== null && $media->share !== null && ! MediaVariants::lacksTheLargest($media) && array_all(MediaVariants::recorded($media), Storage::disk('public')->exists(...))) {
                $unchanged++;

                continue;
            }

            try {
                $variants->generate($media);
                $generated++;
            } catch (Throwable $exception) {
                $failed[] = ['src' => $media->src(), 'error' => $exception->getMessage()];
            }
        }

        $icon = Media::findBySrc(Site::current()->icon);

        if ($icon !== null && ! array_all(MediaVariants::ICONS, fn (int $side): bool => Storage::disk('public')->exists(MediaVariants::iconPath($icon, $side)))) {
            try {
                $variants->generateIcons($icon);
            } catch (Throwable $exception) {
                $failed[] = ['src' => $icon->src(), 'error' => $exception->getMessage()];
            }
        }

        if ($this->option('json')) {
            $this->output->writeln((string) json_encode(['ok' => $failed === [], 'generated' => $generated, 'unchanged' => $unchanged, 'failed' => $failed], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), OutputInterface::OUTPUT_RAW);
        } else {
            foreach ($failed as ['src' => $src, 'error' => $error]) {
                $this->line("<fg=red>failed</> $src: ".OutputFormatter::escape($error));
            }

            $this->info("Images done now: $generated. Already done: $unchanged. Failed: ".count($failed).'.');
        }

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}

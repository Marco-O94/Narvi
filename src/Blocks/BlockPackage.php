<?php

namespace Narvi\Core\Blocks;

use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * A .zip of blocks: <namespace>/<name>/block.json and <namespace>/<name>/fixtures.json for each, with index.tsx for one with code, and nothing else.
 *
 * Reading one is a trust boundary. Entries are read into memory by index and never extracted, and what they hold
 * is checked by Installer.
 */
final class BlockPackage
{
    public const int MAX_BLOCKS = 50;

    /** Of all the entries together, uncompressed. */
    public const int MAX_BYTES = 5_242_880;

    /** JSON written by hand or by an agent shrinks 5 to 20 times. */
    private const int MAX_RATIO = 100;

    private const string ENTRY = '~^([a-z][a-z0-9-]*/[a-z][a-z0-9-]*)/(block\.json|fixtures\.json|index\.tsx)$~D';

    /**
     * @return non-empty-array<string, array<string, string>> by type, the content of each file by name
     *
     * @throws InvalidBlock
     */
    public static function read(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw self::refused([new Violation('package', '', 'zip', 'The file is not a .zip archive that can be read.')]);
        }

        try {
            // Everything the archive declares comes first: nothing is uncompressed before it passes.
            $entries = self::entries($zip);
            $blocks = [];

            foreach ($entries as $index => [$type, $file, $size]) {
                // The declared size may be a lie: one byte more shows it, and no more than that is uncompressed.
                $content = $zip->getFromIndex($index, $size + 1);

                if ($content === false || strlen($content) !== $size) {
                    throw self::refused([new Violation("$type/$file", '', 'zip', 'The entry is damaged, encrypted or not of the size it declares.')]);
                }

                $blocks[$type][$file] = $content;
            }

            return $blocks;
        } finally {
            $zip->close();
        }
    }

    /**
     * Write blocks as a package that read() accepts, as long as they are within the limits of one package.
     *
     * @param  array<BlockDefinition>  $blocks
     */
    public static function write(string $path, array $blocks): void
    {
        $zip = new ZipArchive;
        $written = $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true;

        foreach ($blocks as $block) {
            foreach ([BlockLoader::MANIFEST, BlockLoader::FIXTURES, ...$block->kind === 'primitive' ? [BlockLoader::COMPONENT] : []] as $file) {
                $content = (string) file_get_contents("$block->directory/$file");
                $written = $written && $zip->addFromString("$block->type/$file", $content);

                // Half the limit, because the archive may compress a little more than this does.
                if (strlen($content) > self::MAX_RATIO / 2 * strlen((string) gzdeflate($content, 9))) {
                    $written = $written && $zip->setCompressionName("$block->type/$file", ZipArchive::CM_STORE);
                }
            }
        }

        if (! $written || ! $zip->close()) {
            throw new RuntimeException("Could not write the package [$path].");
        }
    }

    /**
     * @return non-empty-array<int, array{string, string, int}> type, file and size by index
     *
     * @throws InvalidBlock
     */
    private static function entries(ZipArchive $zip): array
    {
        $wrongCount = new Violation('package', '', 'zip', sprintf('A package holds 1 to %d blocks, two files each, or three for one with code.', self::MAX_BLOCKS), $zip->numFiles);

        if ($zip->numFiles === 0 || $zip->numFiles > self::MAX_BLOCKS * 3) {
            throw self::refused([$wrongCount]);
        }

        $entries = [];
        $seen = [];
        $violations = [];
        $total = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index, ZipArchive::FL_ENC_RAW);
            $stat = $zip->statIndex($index);

            // The name is never used as a path, and one that is not exactly this is refused: "../", "/etc", "a\b", "site/".
            if ($stat === false || preg_match(self::ENTRY, $name, $match) !== 1) {
                $name = mb_scrub($name, 'UTF-8');
                $violations[] = new Violation('package', '', 'entry', 'Unexpected entry "'.Str::limit($name, 100).'". A package holds only <namespace>/<name>/block.json and <namespace>/<name>/fixtures.json, with <namespace>/<name>/index.tsx for a block with code, and no entries for directories.', $name);

                continue;
            }

            if (isset($seen[$name])) {
                $violations[] = new Violation($name, '', 'entry', 'The package holds this entry twice.');
            }

            $seen[$name] = true;

            if (! self::isRegularFile($zip, $index)) {
                $violations[] = new Violation($name, '', 'entry', 'The entry is a symbolic link or another special file.');
            }

            if ($stat['size'] > self::MAX_RATIO * max($stat['comp_size'], 1)) {
                $violations[] = new Violation($name, '', 'size', sprintf('The entry is compressed more than %d times.', self::MAX_RATIO), $stat['size']);
            }

            $total += $stat['size'];
            $entries[$index] = [$match[1], $match[2], $stat['size']];
        }

        if (count(array_unique(array_column($entries, 0))) > self::MAX_BLOCKS) {
            $violations[] = $wrongCount;
        }

        if ($total > self::MAX_BYTES) {
            $violations[] = new Violation('package', '', 'size', sprintf('The package holds more than %d bytes once uncompressed.', self::MAX_BYTES), $total);
        }

        if ($violations !== []) {
            throw self::refused($violations);
        }

        /** @var non-empty-array<int, array{string, string, int}> $entries */
        return $entries;
    }

    private static function isRegularFile(ZipArchive $zip, int $index): bool
    {
        if (! $zip->getExternalAttributesIndex($index, $system, $attributes)) {
            return false;
        }

        // The upper half holds the Unix mode. Archives made without one have no file type there.
        return in_array(($attributes >> 16) & 0o170000, [0, 0o100000], true);
    }

    /**
     * @param  non-empty-list<Violation>  $violations
     */
    private static function refused(array $violations): InvalidBlock
    {
        return new InvalidBlock('package', $violations);
    }
}

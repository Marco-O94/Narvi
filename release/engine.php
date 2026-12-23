<?php

/**
 * Runs an artisan command of a rehearsal site, with the official source replaced: php release/engine.php <world.json> <command...>
 *
 * Only for rehearse.php. A site has no way to get another source or another key: this script puts them in the container from
 * outside, as a test does. world.json holds the site, the keys, the files to answer with, and what should go wrong.
 */

namespace App\Updates {
    // Before the class that calls it is loaded, so that the disk can be full.
    function disk_free_space(string $directory): float|false
    {
        return $GLOBALS['world']['free'] ?? \disk_free_space($directory);
    }
}

namespace Narvi\Release {
    use App\Updates\ReleaseKeys;
    use Illuminate\Contracts\Console\Kernel;
    use Illuminate\Http\Client\Request;
    use Illuminate\Support\Facades\Http;
    use Symfony\Component\Console\Input\ArgvInput;
    use Symfony\Component\Console\Output\ConsoleOutput;

    $world = json_decode((string) file_get_contents($_SERVER['argv'][1]), true, flags: JSON_THROW_ON_ERROR);
    $release = "{$world['site']}/releases/".trim((string) file_get_contents("{$world['site']}/current"));

    require "$release/vendor/autoload.php";

    $app = require "$release/bootstrap/app.php";
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();

    $app->instance(ReleaseKeys::class, new ReleaseKeys($world['keys']));
    Http::fake(['https://github.com/*' => fn (Request $request) => isset($world['files'][$request->url()])
        ? Http::response((string) file_get_contents($world['files'][$request->url()]))
        : Http::response('', 404)]);

    // Ends itself as a power cut would, when it says that it begins this step.
    $output = new class($world['kill'] ?? null) extends ConsoleOutput
    {
        public function __construct(private readonly ?string $step)
        {
            parent::__construct();
        }

        protected function doWrite(string $message, bool $newline): void
        {
            parent::doWrite($message, $newline);

            if ($this->step !== null && trim($message) === ucfirst($this->step)) {
                posix_kill((int) getmypid(), SIGKILL);
            }
        }
    };

    exit($kernel->handle(new ArgvInput(['artisan', ...array_values(array_slice($_SERVER['argv'], 2))]), $output));
}

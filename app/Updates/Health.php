<?php

namespace App\Updates;

use App\Installation\Checks;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Blocks\Verifier;
use Narvi\Core\Modules\Modules;

/**
 * What is wrong with a site under the version of Narvi that runs this. An update compares the answer of the old version with that
 * of the new one: what was wrong before does not stop it.
 */
final readonly class Health
{
    public function __construct(private Checks $checks, private Modules $modules, private Installer $installer) {}

    /**
     * @return array<string, string> a message by a key that stays the same between versions
     */
    public function problems(): array
    {
        $problems = [];

        foreach ($this->checks->run() as $check) {
            // One that was skipped before may fail now, and nobody knows whether it would have passed.
            if (in_array($check->status, ['failed', 'skipped'], true)) {
                $problems["check $check->name"] = $check->message;
            }
        }

        $report = (new Verifier(base_path()))->verify(base_path('blocks'), execute: false, composites: array_merge([], ...array_values(array_filter($this->modules->composites()))));

        foreach ($report->violations as $violation) {
            $problems["$violation->file $violation->path [$violation->rule]"] = $violation->message;
        }

        return [...$problems, ...$this->installer->problems()];
    }
}

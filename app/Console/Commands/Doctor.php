<?php

namespace App\Console\Commands;

use App\Installation\Checks;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('narvi:doctor
    {--json : Print the report as JSON}')]
#[Description('Check that the site has all it needs, without changing anything')]
class Doctor extends Command
{
    use ReportsChecks;

    public function handle(Checks $checks): int
    {
        return $this->report($checks->run());
    }
}

<?php

namespace Tests\Feature\Modules;

use Illuminate\Support\Facades\Artisan;
use Narvi\Core\Modules\Modules;
use Tests\TestCase;

class InstalledModulesTest extends TestCase
{
    public function test_the_modules_of_this_repository_are_sound_and_their_copies_are_up_to_date(): void
    {
        $exit = Artisan::call('narvi:modules', ['--json' => true]);
        $report = json_decode(Artisan::output(), true);

        $this->assertSame([], $report['problems']);
        $this->assertSame(0, $exit);
        $this->assertEqualsCanonicalizing(array_keys(Modules::packages(base_path('vendor'))), array_column($report['modules'], 'name'));
    }
}

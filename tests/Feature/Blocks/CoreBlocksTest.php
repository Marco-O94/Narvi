<?php

namespace Tests\Feature\Blocks;

use Narvi\Core\Blocks\Verifier;
use Tests\TestCase;

class CoreBlocksTest extends TestCase
{
    public function test_the_core_blocks_pass_every_check(): void
    {
        $report = (new Verifier(base_path()))->verify(base_path('blocks'));

        $this->assertSame(
            ['button', 'columns', 'heading', 'image', 'nav', 'section', 'text'],
            array_map(basename(...), $report->blocks),
        );
        $this->assertSame([], $report->violations);
        $this->assertSame([], $report->skipped);
    }
}

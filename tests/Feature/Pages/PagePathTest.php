<?php

namespace Tests\Feature\Pages;

use App\Rules\PagePath;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PagePathTest extends TestCase
{
    #[DataProvider('free')]
    public function test_a_free_path_is_accepted(string $path): void
    {
        $this->assertTrue($this->passes($path));
    }

    /**
     * @return list<array{string}>
     */
    public static function free(): array
    {
        return [['/'], ['/about'], ['/about/team-2'], ['/login/help'], ['/'.str_repeat('a', 254)]];
    }

    #[DataProvider('refused')]
    public function test_a_malformed_path_is_refused(mixed $path): void
    {
        $this->assertFalse($this->passes($path));
    }

    /**
     * @return list<array{mixed}>
     */
    public static function refused(): array
    {
        return [
            ['about'], ['/About'], ['/about/'], ['//about'], ['/a//b'], ['/a b'], ['/a.b'], ['/../a'],
            ['/a?b'], ['/caffè'], ["/about\n"], [['/about']], ['/'.str_repeat('a', 255)],
        ];
    }

    #[DataProvider('taken')]
    public function test_a_path_the_application_answers_is_refused(string $path): void
    {
        $this->assertFalse($this->passes($path));
    }

    /**
     * @return list<array{string}>
     */
    public static function taken(): array
    {
        // In order: plain, POST only, with a parameter, any method, health check, a directory in public/.
        return [['/login'], ['/logout'], ['/reset-password/abc'], ['/settings'], ['/up'], ['/images']];
    }

    public function test_the_storage_link_is_taken_before_it_exists(): void
    {
        $this->app->usePublicPath(sys_get_temp_dir().'/narvi-no-public');

        $this->assertFalse($this->passes('/storage'));
        $this->assertFalse($this->passes('/storage/photos'));
        $this->assertTrue($this->passes('/storage-tips'));
    }

    public function test_the_router_decides_which_paths_are_taken(): void
    {
        $this->assertTrue($this->passes('/shop/cart'));

        Route::get('shop/{section}', fn () => '');

        $this->assertFalse($this->passes('/shop/cart'));
    }

    private function passes(mixed $path): bool
    {
        return Validator::make(['path' => $path], ['path' => new PagePath])->passes();
    }
}

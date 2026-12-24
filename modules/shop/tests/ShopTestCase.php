<?php

namespace Narvi\Shop\Tests;

use App\Mcp\Servers\NarviServer;
use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\Testing\TestResponse;
use Laravel\Mcp\Server\Tool;
use Narvi\Shop\Price;
use Narvi\Shop\Product;
use Tests\TestCase;

abstract class ShopTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadModule('shop');
        $this->travelTo('2027-03-01 10:00:00');
    }

    /**
     * A coat with the sizes M and L, which can be published once it has prices.
     *
     * @param  array<string, mixed>  $values
     */
    protected static function coat(array $values = []): Product
    {
        return (new Product)->write([
            'title' => 'Wool coat', 'description' => 'Warm.', 'vat_rate' => 2200, 'pictures' => [['src' => self::picture('picture1'), 'alt' => 'A coat']],
            'options' => [['name' => 'Size', 'kind' => 'size']],
            'variants' => [['sku' => 'COAT-M', 'options' => ['M'], 'stock' => 3], ['sku' => 'COAT-L', 'options' => ['L']]],
            ...$values,
        ], null, false);
    }

    /**
     * The same coat, public since now at 100.00 EUR.
     *
     * @param  array<string, mixed>  $values
     */
    protected static function publicCoat(array $values = []): Product
    {
        $coat = self::coat($values);
        self::price($coat, ['price' => 10000]);

        return $coat->refresh()->write(['status' => 'published'], $coat->revision, false);
    }

    /**
     * @param  array{price?: int, sale_price?: int|null, sale_from?: string|null, sale_until?: string|null}  $values  for every variant
     */
    protected static function price(Product $product, array $values): void
    {
        $product->refresh();
        Price::change(array_map(fn (string $sku): array => ['sku' => $sku, 'revision' => $product->revision, ...$values], array_values($product->variants->pluck('sku')->all())), byAgent: false);
        $product->refresh();
    }

    protected static function picture(string $name): string
    {
        return Media::query()->firstOrCreate(['path' => "media/$name.jpg"], ['name' => "$name.jpg", 'mime_type' => 'image/jpeg', 'size' => 1, 'width' => 800, 'height' => 800])->src();
    }

    protected function signIn(bool $isAdministrator = true): void
    {
        $this->actingAs($isAdministrator ? User::factory()->admin()->create() : User::factory()->create());
    }

    /**
     * @param  class-string<Tool>  $tool
     * @param  array<string, mixed>  $arguments
     */
    protected function tool(string $tool, array $arguments = []): TestResponse
    {
        return NarviServer::tool($tool, $arguments);
    }
}

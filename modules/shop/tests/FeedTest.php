<?php

namespace Narvi\Shop\Tests;

use App\Models\Integration;
use App\Models\Media;
use App\Models\User;
use App\ModuleSwitch;
use App\Site;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Mcp\Server\Testing\TestResponse;
use Narvi\Shop\Category;
use Narvi\Shop\Channel;
use Narvi\Shop\ChannelChoice;
use Narvi\Shop\CheckFeeds;
use Narvi\Shop\Feed;
use Narvi\Shop\Price;
use Narvi\Shop\Product;
use Narvi\Shop\SaveChannel;
use Narvi\Shop\SaveProduct;
use PHPUnit\Framework\Attributes\DataProvider;
use SplFileObject;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

require_once __DIR__.'/ShopTestCase.php';

class FeedTest extends ShopTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        config(['app.url' => 'https://example.com']);
        Site::current()->save(['name' => 'Rossi', 'language' => 'en']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function channels(): array
    {
        return array_map(fn (string $class): array => [$class], array_combine(array_keys(Channel::ALL), array_keys(Channel::ALL)));
    }

    #[DataProvider('channels')]
    public function test_the_file_of_each_channel_is_what_it_asks_for(string $channel): void
    {
        self::catalogue();
        self::connect($channel);
        self::choose($channel, 'coats');
        $feed = Feed::of($channel);
        $feed->make();

        $this->assertSame(4, $feed->rows);
        $this->assertStringEqualsFile(__DIR__."/feeds/$channel.".Channel::ALL[$channel]::EXTENSION, (string) file_get_contents((string) $feed->file()));
    }

    public function test_the_page_and_each_file_say_the_same_price_and_stock_and_the_structured_data_the_same_price(): void
    {
        self::catalogue();
        $available = ['in_stock' => 'In stock', 'in stock' => 'In stock', 'out_of_stock' => 'Out of stock', 'out of stock' => 'Out of stock', 'pre_order' => 'Not out yet', 'preorder' => 'Not out yet'];

        foreach (['google' => ['id', 'link'], 'meta' => ['id', 'link'], 'chatgpt' => ['item_id', 'url'], 'tiktok' => ['sku_id', 'link']] as $channel => [$code, $link]) {
            self::connect($channel);
            self::choose($channel, 'coats');
            Feed::of($channel)->make();

            foreach (self::rows($channel) as $row) {
                $response = $this->get(substr($row[$link], strlen('https://example.com')))->assertOk();
                $shown = json_decode((string) json_encode($response->viewData('page')['props']['blocks'][0]), true)['children'][0]['data'];
                [$amount, $currency] = explode(' ', $row['sale_price'] ?: $row['price']);
                $this->assertSame([$row[$code], (int) round((float) $amount * 100), $currency], [$shown['event']['sku'], $shown['event']['value'], $shown['event']['currency']]);
                $this->assertSame($row['sale_price'] !== '', isset($shown['before']));

                $script = Str::after((string) $response->getContent(), '<script type="application/ld+json"');
                $nodes = json_decode(Str::betweenFirst($script, '>', '</script>'), true)['@graph'];
                $group = array_find($nodes, fn (array $node): bool => in_array($node['@type'], ['Product', 'ProductGroup'], true));
                $offer = array_find($group['hasVariant'] ?? [$group], fn (array $variant): bool => $variant['sku'] === $row[$code])['offers'];
                // Meta has no preorder without an agreement.
                $expected = $channel === 'meta' && str_starts_with($shown['availability'], 'Not out yet') ? 'Out of stock' : Str::before($shown['availability'], '.');
                $this->assertSame([$amount, $currency, $expected], [$offer['price'], $offer['priceCurrency'], $available[$row['availability']]]);
            }
        }
    }

    public function test_only_who_knows_the_address_gets_the_file_and_nothing_is_made_for_them(): void
    {
        self::catalogue();
        self::choose('google', 'coats');
        $feed = Feed::of('google');
        $path = fn (): string => substr($feed->url(), strlen('https://example.com'));
        $this->get($path())->assertNotFound();

        self::connect('google');
        $this->get($path())->assertNotFound();
        Feed::makeAll();
        $feed->refresh();
        $response = $this->get($path())->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->assertHeader('Content-Type', 'text/tab-separated-values; charset=UTF-8')->assertHeader('Cache-Control', 'no-cache, private')->assertHeaderMissing('Set-Cookie');
        $served = $response->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $served);
        $this->assertStringContainsString('00123', $served->getFile()->getContent());
        $this->assertNotNull($feed->refresh()->read_at);

        // That the old file was read does not hide that no new one could be made.
        $this->travel(5)->minutes();
        Integration::connected('shop/google')->failed('No space.');
        $this->travel(5)->minutes();
        $this->get($path())->assertOk();
        $connection = Integration::connected('shop/google');
        $this->assertTrue($connection->failed_at > $connection->worked_at);
        $this->signIn();
        $this->travel(4)->hours();
        $this->get('/admin/shop/channels/google')->assertInertia(fn (Assert $page) => $page->where('channel.error', 'No space.')->where('channel.is_late', true));

        // The file is the one of before, whatever changed since.
        ChannelChoice::query()->delete();
        $this->get($path())->assertOk();
        $this->assertSame(4, $feed->refresh()->rows);

        $this->get('/feeds/google-'.str_repeat('a', 40).'.tsv')->assertNotFound();
        $this->get(str_replace('.tsv', '.csv', $path()))->assertNotFound();
        $this->get(str_replace('google', 'nothing', $path()))->assertNotFound();
        $this->get(str_replace('google', 'meta', $path()))->assertNotFound();

        $old = $path();
        $this->signIn();
        $this->post('/admin/shop/channels/google/secret')->assertSessionHasNoErrors();
        $feed->refresh();
        $this->get($old)->assertNotFound();
        $this->get($path())->assertOk();

        // A channel that is connected again waits for a new file.
        Integration::query()->update(['connected_at' => now()->addMinute()]);
        $this->get($path())->assertNotFound();
        Integration::query()->update(['connected_at' => null]);
        $this->get($path())->assertNotFound();
        Feed::makeAll();
        Storage::disk('local')->assertMissing('shop/feeds/google.tsv');
    }

    public function test_a_much_smaller_file_waits_for_a_person(): void
    {
        self::catalogue();
        self::connect('meta');
        self::choose('meta', 'coats');
        Feed::makeAll();
        $content = Storage::disk('local')->get('shop/feeds/meta.csv');

        foreach (Product::query()->get() as $product) {
            $product->write(['status' => 'draft'], $product->revision, false);
        }

        Feed::makeAll();
        $feed = Feed::of('meta');
        $this->assertSame([4, 0], [$feed->rows, $feed->held_rows]);
        $this->assertSame($content, Storage::disk('local')->get('shop/feeds/meta.csv'));
        $this->assertStringContainsString('has 0 variants and the last one 4', (string) Integration::connected('shop/meta')->error);
        $this->assertCount(1, Storage::disk('local')->allFiles());

        $this->signIn(false);
        $this->post('/admin/shop/channels/meta/file', ['accepted' => 0])->assertForbidden();
        $this->signIn();
        $this->post('/admin/shop/channels/meta/file')->assertSessionHasNoErrors();
        $this->assertSame(0, $feed->refresh()->held_rows);
        $this->post('/admin/shop/channels/meta/file', ['accepted' => 0])->assertSessionHasNoErrors();
        $this->assertSame([0, null], [$feed->refresh()->rows, $feed->held_rows]);
        // The names of the columns are still there, and the next hour changes nothing.
        Feed::makeAll();
        $this->assertStringStartsWith('id,title,description,', (string) Storage::disk('local')->get('shop/feeds/meta.csv'));
        $this->assertNull(Integration::connected('shop/meta')->error);
    }

    #[DataProvider('channels')]
    public function test_goods_that_are_taken_out_leave_the_file_at_once(string $channel): void
    {
        self::catalogue();
        $coat = Product::query()->where('code', 'COAT')->sole();
        self::connect($channel);
        self::choose($channel, 'coats');
        $coat->write(['description' => "Warm, \"soft\"\nand long."], $coat->refresh()->revision, false);
        Feed::makeAll();
        $whole = self::rows($channel);
        $codes = $coat->refresh()->variants->pluck('sku')->all();
        $others = array_values(array_filter($whole, fn (array $row): bool => ! in_array(reset($row), $codes, true)));
        $this->assertGreaterThan(count($others), count($whole) - count($others));

        // More than half of the file: a mistake would wait, and this is what an administrator chose.
        $this->signIn();
        $this->post("/admin/shop/channels/$channel/choices", ['product' => $coat->id, 'choice' => 'out', 'reason' => 'Not allowed there.'])->assertSessionHasNoErrors();
        $feed = Feed::of($channel);
        $this->assertSame([$others, count($others), null], [self::rows($channel), $feed->rows, $feed->held_rows]);
        Feed::makeAll();
        $this->assertSame([$others, null], [self::rows($channel), $feed->refresh()->held_rows]);

        // What is put in comes with the next file.
        $this->post("/admin/shop/channels/$channel/choices", ['product' => $coat->id, 'choice' => 'category', 'reason' => 'Allowed.'])->assertSessionHasNoErrors();
        $this->assertSame($others, self::rows($channel));
        Feed::makeAll();
        $this->assertSame($whole, self::rows($channel));
    }

    public function test_once_the_shop_was_off_no_old_file_is_served(): void
    {
        self::catalogue();
        self::connect('google');
        self::choose('google', 'coats');
        Feed::makeAll();
        $path = substr(Feed::of('google')->url(), strlen('https://example.com'));
        $this->get($path)->assertOk();

        // The routes stay in this process, as they are again once the shop is turned on.
        app(ModuleSwitch::class)->turn('shop', false);
        $this->get($path)->assertNotFound();
        $this->assertSame([], Storage::disk('local')->allFiles());
        // The address stays, and the next run makes a new file, however large.
        Feed::makeAll();
        $this->get($path)->assertOk();
    }

    public function test_a_file_that_cannot_be_made_leaves_the_last_one(): void
    {
        self::catalogue();
        self::connect('meta');
        self::choose('meta', 'coats');
        Feed::makeAll();
        $content = Storage::disk('local')->get('shop/feeds/meta.csv');
        // Nothing but write() keeps a row right.
        Product::query()->where('code', 'COAT')->update(['pictures' => '[{"src": null, "alt": null}]']);
        Feed::makeAll();

        $this->assertSame($content, Storage::disk('local')->get('shop/feeds/meta.csv'));
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->assertStringContainsString('could not be made', (string) Integration::connected('shop/meta')->error);
    }

    public function test_one_product_with_a_mistake_is_left_out_and_the_report_says_why(): void
    {
        self::catalogue();
        $bad = Product::query()->firstWhere('code', 'HAT');
        $bad->write(['title' => 'WINTER HAT, FREE SHIPPING', 'brand' => null, 'translations' => []], $bad->revision, false);
        self::connect('tiktok');
        self::connect('google');
        self::choose('tiktok', 'coats');
        self::choose('google', 'coats');
        Feed::makeAll();

        $rules = fn (string $channel): array => array_map(fn (array $problem): string => "{$problem['severity']} {$problem['rule']}", Feed::of($channel)->problems($bad->refresh()));
        $this->assertSame(['error missing', 'warning capitals', 'warning promotion'], $rules('tiktok'));
        // Google asks for a brand, and takes a product without one.
        $this->assertSame(['warning missing', 'warning capitals', 'warning promotion'], $rules('google'));
        // The list of the products says each once, as the channel that is stricter.
        $this->signIn();
        $this->get('/admin/shop/products?search=HAT')->assertInertia(fn (Assert $inertia) => $inertia->where('products.total', 1)->where('products.data.0.problems', [
            ['field' => 'brand', 'severity' => 'error'], ['field' => 'title', 'severity' => 'warning'], ['field' => 'title', 'severity' => 'warning'],
        ]));
        $this->assertSame([3, 4], [Feed::of('tiktok')->rows, Feed::of('google')->rows]);
        $this->assertStringNotContainsString('HAT', (string) Storage::disk('local')->get('shop/feeds/tiktok.csv'));

        $answer = self::answer($this->tool(CheckFeeds::class, ['channel' => 'tiktok'])->assertOk());
        $this->assertSame([2, 1, 1, false], [$answer['channels'][0]['chosen'], $answer['channels'][0]['sent'], $answer['channels'][0]['left_out'], $answer['can_buy_on_site']]);
        $this->assertSame([['HAT', false]], array_map(fn (array $row): array => [$row['product']['code'], $row['sent']], $answer['problems']));
        $this->assertSame(['slug' => 'coats', 'name' => 'Coats', 'channels' => ['tiktok' => 'in']], $answer['categories'][0]);
        // Nobody learns the address of a file from a tool.
        $this->assertStringNotContainsString(Feed::of('tiktok')->secret, (string) json_encode($answer));

        $answer = self::answer($this->tool(CheckFeeds::class, ['per_page' => 1])->assertOk());
        $this->assertSame([2, 2, 1], [$answer['total'], $answer['next_page'], count($answer['problems'])]);
        $this->assertSame('tiktok', self::answer($this->tool(CheckFeeds::class, ['per_page' => 1, 'page' => 2]))['problems'][0]['channel']);
        $this->tool(CheckFeeds::class, ['product' => 999])->assertHasErrors()->assertSee('exists');
    }

    public function test_the_check_finds_what_a_channel_would_refuse(): void
    {
        $picture = function (string $name, array $values): array {
            self::picture($name);
            Storage::disk('public')->put("media/$name.jpg", 'x');
            Media::query()->where('path', "media/$name.jpg")->update($values);

            return [['src' => "/storage/media/$name.jpg"]];
        };
        $rules = fn (Product $product, string $channel): array => array_values(array_unique(array_map(fn (array $problem): string => "{$problem['severity']} {$problem['rule']}", Feed::of($channel)->problems($product))));
        $coat = self::coat(['brand' => 'Rossi']);
        // A draft, a picture without its file, and no price.
        $this->assertSame(['error draft', 'error missing', 'error picture'], $rules($coat, 'google'));

        self::price($coat, ['price' => 100]);
        $coat->write(['status' => 'published', 'pictures' => $picture('small', ['width' => 400])], $coat->revision, false);
        $this->assertSame(['warning dimensions'], $rules($coat, 'google'));

        $coat->write(['pictures' => $picture('animated', ['mime_type' => 'image/webp', 'size' => 9_000_000])], $coat->revision, false);
        $this->assertSame([[], ['error picture', 'warning bytes'], ['error picture']], [$rules($coat, 'google'), $rules($coat, 'meta'), $rules($coat, 'tiktok')]);

        $coat->write(['pictures' => $picture('good', []), 'title' => str_repeat('Coat ', 29).'warm'], $coat->revision, false);
        $this->assertSame([['warning length'], []], [$rules($coat, 'google'), $rules($coat, 'meta')]);

        $variants = [['sku' => 'COAT-M', 'options' => ['M'], 'stock' => 0, 'when_sold_out' => 'preorder', 'available_on' => '2028-06-01']];
        $coat->write(['title' => 'Coat', 'variants' => $variants], $coat->revision, false);
        $this->assertSame([['warning channel'], ['warning channel'], []], [$rules($coat, 'google'), $rules($coat, 'meta'), $rules($coat, 'tiktok')]);

        // The language of a file that the product does not have.
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
        self::connect('tiktok', ['language' => 'it']);
        $this->assertSame(['error language'], $rules($coat, 'tiktok'));

        // A picture says its name, or two of them would be the same line.
        $coat->write(['pictures' => [...$picture('one', ['width' => 300]), ...$picture('two', ['width' => 300])]], $coat->revision, false);
        $this->assertSame(['one.jpg: Channels', 'two.jpg: Channels'], array_map(fn (array $problem): string => Str::before($problem['message'], ' get'), array_values(array_filter(Feed::of('google')->problems($coat), fn (array $problem): bool => $problem['rule'] === 'dimensions'))));
        self::connect('google');
        ChannelChoice::decide('google', [['product' => $coat->id, 'choice' => 'in', 'reason' => 'x']], User::factory()->create()->id);
        // The number at the product is that of the rows of its page.
        $this->assertSame(['pictures.0', 'pictures.1'], array_column(array_filter(Feed::warnings([$coat->id])[$coat->id], fn (array $problem): bool => $problem['rule'] === 'dimensions'), 'field'));

        config(['app.url' => 'http://localhost:8000']);
        $this->assertContains('error address', $rules($coat, 'google'));
    }

    public function test_a_file_in_a_language_that_the_site_lost_is_empty(): void
    {
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
        self::catalogue();
        $hat = Product::query()->firstWhere('code', 'HAT');
        $hat->write(['translations' => ['it' => ['title' => 'Cappello', 'description' => 'Un cappello.']]], $hat->revision, false);
        self::connect('meta', ['language' => 'it']);
        self::choose('meta', 'coats');
        Feed::makeAll();
        $this->assertSame(1, Feed::of('meta')->rows);

        Site::current()->save(['languages' => (object) []]);
        $this->assertSame(['link language'], array_map(fn (array $problem): string => "{$problem['field']} {$problem['rule']}", array_filter(Feed::of('meta')->problems($hat), fn (array $problem): bool => $problem['severity'] === 'error')));
        Feed::makeAll();
        // It waits for a person, who reads why.
        $this->assertSame(0, Feed::of('meta')->held_rows);
    }

    public function test_the_options_that_no_channel_has_a_column_for(): void
    {
        self::catalogue();
        $code = str_repeat('A', 50);
        $case = self::publicCoat(['code' => $code, 'title' => 'Glasses', 'brand' => 'Rossi', 'category' => 'coats', 'options' => [['name' => 'Case, hard', 'kind' => null]], 'pictures' => [['src' => self::picture('front')]],
            'variants' => [['sku' => $code, 'options' => ['+1:50']], ['sku' => 'GLASSES-2', 'options' => ['no']], ['sku' => 'GLASSES-3', 'options' => ['later']]]]);
        // The third has no price yet, so nobody hears of it.
        $case->variants[2]->update(['price' => null]);
        $case->refresh();
        $this->assertSame([['missing'], ['kind', 'missing'], ['kind', 'missing'], ['missing']], array_map(fn (string $channel): array => array_column(Feed::of($channel)->problems($case), 'rule'), ['google', 'meta', 'tiktok', 'chatgpt']));

        self::connect('google');
        self::choose('google', 'coats');
        Feed::of('google')->make();
        $rows = array_values(array_filter(self::rows('google'), fn (array $row): bool => str_starts_with($row['title'], 'Glasses')));
        $this->assertSame([['Glasses', 'Case\\, hard:+1\\:50'], ['Glasses', 'Case\\, hard:no']], array_map(fn (array $row): array => [$row['item_group_title'], $row['variant_option']], $rows));
        $this->assertSame([1, 50], [count(array_unique(array_column($rows, 'item_group_id'))), strlen($rows[0]['item_group_id'])]);
        $this->assertNotSame($code, $rows[0]['item_group_id']);
    }

    public function test_an_agent_that_moves_or_publishes_a_product_changes_no_channel(): void
    {
        self::catalogue();
        Category::query()->create(['name' => 'Other', 'slug' => 'other']);
        self::connect('google');
        self::choose('google', 'coats');
        $codes = fn (): array => array_map(fn (array $row): string => $row['product']->code, iterator_to_array(Feed::of('google')->products(), false));
        $hat = Product::query()->firstWhere('code', 'HAT');
        $send = function (Product $product, array $values): array {
            return self::answer($this->tool(SaveProduct::class, ['id' => $product->id, 'revision' => $product->refresh()->revision, ...$values])->assertOk())['waiting_channels'];
        };

        // Out of a category that is in, and in again.
        $this->assertSame([], $send($hat, ['title' => 'Hat']));
        $this->assertSame(['google'], $send($hat, ['category' => 'other', 'dry_run' => true]));
        $this->assertDatabaseMissing('shop_channel_choices', ['product_id' => $hat->id]);
        $this->assertSame(['google'], $send($hat, ['category' => 'other']));
        $this->assertSame(['COAT', 'HAT'], $codes());
        $waiting = ChannelChoice::query()->where('waits', true)->sole();
        $this->assertSame(['category', $hat->id, true], [$waiting->choice, $waiting->product_id, $waiting->by_agent]);
        $waiting->accept((int) User::query()->value('id'));
        $this->assertSame(['COAT'], $codes());
        $this->assertSame(['google'], $send($hat, ['category' => 'coats']));
        $this->assertSame(['COAT'], $codes());

        // Published in one that is in.
        $draft = self::coat(['title' => 'Cape', 'category' => 'coats', 'brand' => 'Rossi', 'variants' => [['sku' => 'CAPE', 'options' => ['M']]]]);
        self::price($draft, ['price' => 100]);
        $this->assertSame(['google'], $send($draft, ['status' => 'published']));
        $this->assertSame(['COAT'], $codes());

        // A person who does the same sends it there.
        $scarf = self::publicCoat(['title' => 'Scarf', 'category' => 'coats', 'pictures' => [['src' => self::picture('front')]], 'variants' => [['sku' => 'SCARF', 'options' => ['M']]]]);
        $this->assertContains($scarf->code, $codes());
    }

    public function test_nothing_goes_to_a_channel_until_somebody_chooses_it(): void
    {
        $this->signIn();
        self::catalogue();
        self::connect('google');
        $hat = Product::query()->firstWhere('code', 'HAT');
        $codes = fn (): array => array_map(fn (array $row): string => $row['product']->code, iterator_to_array(Feed::of('google')->products(), false));
        $choose = fn (array $row) => $this->post('/admin/shop/channels/google/choices', ['reason' => 'Because.', ...$row]);
        $this->assertSame([], $codes());

        $choose(['category' => 'coats', 'choice' => 'in'])->assertSessionHasNoErrors();
        $this->assertSame(['COAT', 'HAT'], $codes());
        $choose(['product' => $hat->id, 'choice' => 'out'])->assertSessionHasNoErrors();
        $this->assertSame(['COAT'], $codes());
        $choose(['category' => 'coats', 'choice' => 'out'])->assertSessionHasNoErrors();
        $choose(['product' => $hat->id, 'choice' => 'in'])->assertSessionHasNoErrors();
        $this->assertSame(['HAT'], $codes());
        $choose(['product' => $hat->id, 'choice' => 'category'])->assertSessionHasNoErrors();
        $this->assertSame([], $codes());

        // Every choice stays, with who, when and why.
        $this->assertSame(['category', 'in', 'out'], ChannelChoice::query()->where('product_id', $hat->id)->orderByDesc('id')->pluck('choice')->all());
        $this->get("/admin/shop/products/$hat->id/channels")->assertInertia(fn (Assert $page) => $page->component('modules/shop/product-channels', false)
            ->where('channels.0.choice', 'category')->where('channels.0.category', 'out')->where('channels.1.choice', null)->has('channels.0.history', 3)->where('channels.0.history.0.reason', 'Because.')->where('mayChange', true));

        foreach ([['category' => 'coats', 'choice' => 'category'], ['category' => 'none', 'choice' => 'in'], ['product' => 999, 'choice' => 'in'], ['category' => 'coats', 'choice' => 'in', 'reason' => ''], ['category' => 'coats', 'product' => $hat->id, 'choice' => 'in'], ['choice' => 'in'], ['category' => 'coats', 'choice' => 'in', 'policy' => 'javascript:alert(1)']] as $row) {
            $choose($row)->assertSessionHasErrors();
        }

        $this->post('/admin/shop/channels/nothing/choices', ['category' => 'coats', 'choice' => 'in', 'reason' => 'x'])->assertNotFound();
        $this->signIn(false);
        $choose(['category' => 'coats', 'choice' => 'in'])->assertForbidden();
        // Everybody may read, and only administrators get the address.
        $this->get('/admin/shop/channels')->assertInertia(fn (Assert $page) => $page->component('modules/shop/channels', false)->where('channel.url', null)->where('mayChange', false)->where('categories.data.0.choice', 'out')->has('products.data', 1)
            ->where('channels.0.connected', true)->where('channels.1.connected', false)->where('products.data.0.picture', $hat->pictures[0]['src']));
        $this->signIn();
        $this->get('/admin/shop/channels/google')->assertInertia(fn (Assert $page) => $page->where('channel.url', Feed::of('google')->url()));
        $this->get('/admin/shop/channels/meta')->assertInertia(fn (Assert $page) => $page->where('channel.url', null)->where('categories.data.0.choice', null));
    }

    public function test_what_waits_is_shown_wherever_it_is_in_the_lists(): void
    {
        self::catalogue();

        foreach (range(1, 60) as $number) {
            Category::query()->create(['name' => "Belts $number", 'slug' => "belts-$number"]);
        }

        $ask = fn (string $channel, array $row) => $this->tool(SaveChannel::class, ['channel' => $channel, 'choices' => [['choice' => 'in', 'reason' => 'Allowed.', ...$row]]])->assertOk();
        $ask('google', ['category' => 'coats']);
        $hat = Product::query()->firstWhere('code', 'HAT');
        $ask('meta', ['product' => $hat->id]);
        $this->signIn();
        $waiting = fn ($channels): bool => $channels->pluck('waiting', 'name')->filter()->all() === ['google' => 1, 'meta' => 1];

        $this->get('/admin/shop/channels?search=belts')->assertInertia(fn (Assert $page) => $page->where('channels', $waiting)
            ->where('asked.total', 1)->where('asked.choices.0.name', 'Coats')->where('asked.choices.0.choice', null)->where('asked.choices.0.waiting.reason', 'Allowed.'));
        $this->get('/admin/shop/channels')->assertInertia(fn (Assert $page) => $page
            ->where('categories.data', fn ($rows): bool => $rows->where('slug', 'coats')->isEmpty())->where('asked.choices.0.name', 'Coats'));
        $this->get('/admin/shop/channels/meta')->assertInertia(fn (Assert $page) => $page->where('channels', $waiting)->where('asked.choices.0.name', $hat->title)->where('asked.choices.0.choice', 'category'));
        $this->get('/admin/shop/channels/tiktok')->assertInertia(fn (Assert $page) => $page->where('asked', ['total' => 0, 'choices' => []]));
    }

    public function test_what_an_agent_asks_for_waits_for_an_administrator(): void
    {
        self::catalogue();
        $sent = ['channel' => 'meta', 'choices' => [['category' => 'coats', 'choice' => 'in', 'reason' => 'Clothes are allowed.', 'policy' => 'https://example.org/policy']]];

        foreach ([false, true] as $personPublishes) {
            Site::current()->save(['person_publishes' => $personPublishes]);
            $this->tool(SaveChannel::class, [...$sent, 'dry_run' => true])->assertOk();
            $this->tool(SaveChannel::class, $sent)->assertOk()->assertSee('"waits":true');
            $this->assertSame([], ChannelChoice::current('meta')['category']);
        }

        // The second took the place of the first.
        $waiting = ChannelChoice::query()->sole();
        $this->signIn(false);
        $this->post("/admin/shop/choices/$waiting->id")->assertForbidden();
        $this->signIn();
        $this->post("/admin/shop/choices/$waiting->id")->assertSessionHasNoErrors();
        $chosen = ChannelChoice::query()->sole();
        $this->assertSame(['in', false, true, auth()->id(), 'https://example.org/policy'], [$chosen->choice, $chosen->waits, $chosen->by_agent, $chosen->user_id, $chosen->policy]);
        $this->post("/admin/shop/choices/$waiting->id")->assertNotFound();
        $this->post("/admin/shop/choices/$chosen->id")->assertSessionHasErrors('choice');
        $this->delete("/admin/shop/choices/$chosen->id")->assertNotFound();
        $this->tool(SaveChannel::class, $sent)->assertOk()->assertSee('"waits":false');

        $out = ['channel' => 'meta', 'choices' => [['category' => 'coats', 'choice' => 'out', 'reason' => 'x']]];
        $this->tool(SaveChannel::class, $out)->assertOk();
        $this->delete('/admin/shop/choices/'.ChannelChoice::query()->where('waits', true)->sole()->id)->assertSessionHasNoErrors();
        $this->assertSame(1, ChannelChoice::query()->count());

        // A person who chooses takes the place of the agent.
        $this->tool(SaveChannel::class, $out)->assertOk();
        ChannelChoice::decide('meta', [['category' => 'coats', 'choice' => 'in', 'reason' => 'y']], (int) User::query()->value('id'));
        $this->assertSame(0, ChannelChoice::query()->where('waits', true)->count());

        $this->tool(SaveChannel::class, ['channel' => 'meta', 'choices' => [['category' => 'none', 'choice' => 'in', 'reason' => 'x']]])->assertHasErrors()->assertSee('/choices.0.category');
        $this->tool(SaveChannel::class, ['channel' => 'ebay', 'choices' => $sent['choices']])->assertHasErrors();
        $this->tool(SaveChannel::class, ['channel' => 'meta', 'choices' => [['choice' => 'in', 'reason' => 'x']]])->assertHasErrors();
    }

    public function test_the_schedule_makes_the_files(): void
    {
        $event = collect(app(Schedule::class)->events())->firstWhere('description', 'shop-feeds');
        $this->assertSame('0 * * * *', $event->expression);
    }

    /**
     * A coat with a code that begins with zeros, quotes, line breaks, accents and something that a spreadsheet would run, on sale in one size, sold out in another and
     * not out yet in the third, and a hat whose texts an AI wrote. All of them are public, in the category "coats".
     */
    private static function catalogue(): void
    {
        Category::query()->create(['name' => 'Coats', 'slug' => 'coats', 'google_category' => '5598']);

        foreach (['front', 'back', 'large'] as $name) {
            self::picture($name);
            Storage::disk('public')->put("media/$name.jpg", 'x');
        }

        $coat = self::publicCoat([
            'code' => 'COAT', 'title' => '=Loden "Città", warm', 'description' => "Wool, 80%.\n\nMade in \"Val d'Aosta\":\ta coat.", 'brand' => '@Rossi & Figli', 'category' => 'coats',
            'pictures' => [['src' => self::picture('front')], ['src' => self::picture('back')]], 'details' => ['material' => 'Wool', 'gender' => 'female', 'age_group' => 'adult'],
            'variants' => [
                ['sku' => '00123', 'options' => ['S'], 'gtin' => '0012345678905', 'mpn' => 'R-S', 'stock' => 2],
                ['sku' => 'COAT-M', 'options' => ['M']],
                ['sku' => 'COAT-L', 'options' => ['L'], 'picture' => self::picture('large'), 'when_sold_out' => 'preorder', 'available_on' => '2027-06-01'],
            ],
        ]);
        (new Product)->write([
            'code' => 'HAT', 'title' => 'Felt hat: "warm"', 'description' => 'A hat.', 'brand' => 'Rossi', 'category' => 'coats', 'vat_rate' => 2200, 'pictures' => [['src' => self::picture('back')]],
            'variants' => [['sku' => 'HAT', 'stock' => 1, 'measure' => 250, 'measure_unit' => 'g']],
        ], null, true);
        $hat = Product::query()->firstWhere('code', 'HAT');
        self::price($hat, ['price' => 2500]);
        $hat->write(['status' => 'published'], $hat->revision, false);

        // Two days later the size S gets cheaper.
        Date::setTestNow('2027-03-03 10:00:00');
        Price::change([['sku' => '00123', 'revision' => $coat->refresh()->revision, 'sale_price' => 7950, 'sale_until' => '2027-04-01T00:00:00Z']], byAgent: false);
    }

    /**
     * @param  array<string, string>  $settings
     */
    private static function connect(string $channel, array $settings = []): void
    {
        Integration::query()->create(['name' => "shop/$channel", 'settings' => (object) [...$channel === 'chatgpt' ? ['countries' => 'US,CA'] : [], ...$settings], 'connected_at' => now()]);
    }

    private static function choose(string $channel, string $category): void
    {
        ChannelChoice::decide($channel, [['category' => $category, 'choice' => 'in', 'reason' => 'Allowed.']], (int) User::factory()->create()->id);
    }

    /**
     * @return list<array<string, string>>
     */
    private static function rows(string $channel): array
    {
        $rows = [];
        $columns = null;
        $file = new SplFileObject((string) Feed::of($channel)->file());

        while (is_array($cells = $file->fgetcsv($channel === 'google' ? "\t" : ',', escape: '')) && $cells !== [null]) {
            if ($columns === null) {
                $columns = array_map(strval(...), $cells);
            } else {
                $rows[] = array_combine($columns, array_map(strval(...), $cells));
            }
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private static function answer(TestResponse $response): array
    {
        $answer = [];
        $response->assertStructuredContent(function ($json) use (&$answer): void {
            $answer = $json->etc()->toArray();
        });

        return $answer;
    }
}

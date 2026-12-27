<?php

namespace Narvi\Seo\Tests;

use App\Mcp\Servers\NarviServer;
use App\Models\Page;
use App\Models\User;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Seo\Business;
use Narvi\Seo\GetBusiness;
use Narvi\Seo\SaveBusiness;
use Narvi\Seo\StructuredData;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Tests\TestCase;

class BusinessTest extends TestCase
{
    use RefreshDatabase;

    private const array HOURS = ['days' => ['monday', 'tuesday'], 'opens' => '09:00', 'closes' => '18:00'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadModule('seo');
        config(['app.url' => 'https://oak.example']);
    }

    public function test_search_engines_get_only_the_facts_that_are_filled_in(): void
    {
        Site::current()->save(['name' => 'Oak']);
        Page::factory()->create(['path' => '/']);
        Page::factory()->create(['path' => '/about']);
        Page::factory()->create(['path' => '/other']);
        $this->assertNull($this->node('/', 'Organization'));

        Business::save(['telephone' => '+39 06 1234567', 'about_page' => '/about'], 0);

        $organization = ['@type' => 'Organization', '@id' => 'https://oak.example/#organization', 'name' => 'Oak', 'url' => 'https://oak.example/', 'telephone' => '+39 06 1234567'];
        $this->assertSame($organization, $this->node('/', 'Organization'));
        $this->assertSame($organization, $this->node('/about', 'Organization'));
        $this->assertSame(['@id' => 'https://oak.example/#organization'], $this->node('/about', 'AboutPage')['about'] ?? null);
        $this->assertNull($this->node('/other', 'Organization'));
    }

    public function test_a_change_of_the_hours_is_there_at_the_next_request(): void
    {
        Page::factory()->create(['path' => '/']);
        Page::factory()->create(['path' => '/rules']);
        Page::factory()->draft()->create(['path' => '/contact']);
        Business::save(['kind' => 'local_business', 'name' => 'Oak & Sons', 'city' => 'Rome', 'latitude' => 41, 'longitude' => 12.5, 'hours' => [self::HOURS], 'exceptions' => [['from' => '2027-08-10', 'to' => '2027-08-20']], 'profiles' => ['https://social.example/oak'], 'policies_page' => '/rules', 'contact_page' => '/contact'], 0);

        $place = $this->node('/', 'LocalBusiness');
        $this->assertSame(['name' => 'Oak & Sons', 'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'Rome'], 'sameAs' => ['https://social.example/oak'], 'publishingPrinciples' => 'https://oak.example/rules'], array_intersect_key($place, array_flip(['name', 'address', 'sameAs', 'publishingPrinciples'])));
        $this->assertSame(['@type' => 'OpeningHoursSpecification', 'validFrom' => '2027-08-10', 'validThrough' => '2027-08-20', 'opens' => '00:00', 'closes' => '00:00'], $place['specialOpeningHoursSpecification'][0]);
        $this->assertSame('18:00', $place['openingHoursSpecification'][0]['closes']);
        $this->assertSame(['https://schema.org/Monday', 'https://schema.org/Tuesday'], $place['openingHoursSpecification'][0]['dayOfWeek']);
        $this->assertEquals(['@type' => 'GeoCoordinates', 'latitude' => 41, 'longitude' => 12.5], $place['geo']);

        Business::save(['hours' => [[...self::HOURS, 'closes' => '20:00']]], 1);
        $this->assertSame('20:00', $this->node('/', 'LocalBusiness')['openingHoursSpecification'][0]['closes']);
    }

    public function test_an_administrator_changes_the_facts_in_the_panel(): void
    {
        $page = Page::factory()->create(['path' => '/about']);
        $this->actingAs(User::factory()->create())->get('/admin/seo/business')->assertForbidden();
        $this->put('/admin/seo/business', ['revision' => 0])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->put('/admin/seo/business', ['revision' => 0, 'name' => 'Oak', 'city' => '', 'hours' => [self::HOURS], 'about_page' => '/about'])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/seo/business');

        // The fact is the page, and not its path.
        $page->update(['path' => '/who']);
        $this->get('/admin/seo/business')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('modules/seo/business')
            ->where('revision', 1)
            ->where('facts.name', 'Oak')
            ->where('facts.city', null)
            ->where('facts.hours', [self::HOURS])
            ->where('facts.about_page', '/who'));

        $this->put('/admin/seo/business', ['revision' => 0, 'name' => 'Elm'])->assertSessionHasErrors('revision');
        $this->assertSame('Oak', Business::current()->facts['name']);
    }

    public function test_the_panel_offers_the_published_pages_and_still_shows_one_that_is_gone(): void
    {
        Page::factory()->create(['title' => 'Reach us', 'path' => '/contact']);
        Page::factory()->create(['title' => 'About', 'path' => '/about']);
        Page::factory()->draft()->create(['path' => '/draft']);
        $old = Page::factory()->create(['path' => '/old']);
        Business::save(['about_page' => '/old', 'contact_page' => '/draft'], 0);
        $old->delete();

        $this->actingAs(User::factory()->admin()->create())->get('/admin/seo/business')->assertInertia(fn (Assert $page) => $page
            ->where('pages', [['title' => 'About', 'path' => '/about'], ['title' => 'Reach us', 'path' => '/contact']])
            ->where('facts.about_page', '/old')
            ->where('facts.contact_page', '/draft'));
        NarviServer::tool(GetBusiness::class)->assertStructuredContentPaths(['facts.about_page' => null, 'facts.contact_page' => '/draft']);

        // The screen leaves out a page that is gone and that nobody changed.
        $this->put('/admin/seo/business', ['revision' => 1, 'name' => 'Oak', 'contact_page' => ''])->assertSessionHasNoErrors();
        $this->assertSame([$old->id, null], [Business::current()->facts['about_page'], Business::current()->facts['contact_page']]);

        // Another page at its path is not the one that was chosen.
        Page::factory()->create(['path' => '/old']);
        $this->get('/admin/seo/business')->assertInertia(fn (Assert $page) => $page->where('facts.about_page', null));
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    #[DataProvider('invalidFacts')]
    public function test_a_fact_that_is_not_valid_is_refused(array $facts, string $error): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->put('/admin/seo/business', ['revision' => 0, ...$facts])->assertSessionHasErrors($error);
        NarviServer::tool(SaveBusiness::class, ['revision' => 0, ...$facts])->assertHasErrors([$error]);

        $this->assertTrue(Business::current()->isEmpty());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidFacts(): iterable
    {
        yield 'markup in place of a number' => [['telephone' => '<b>06</b>'], 'telephone'];
        yield 'NUL' => [['name' => "a\0b"], 'name'];
        yield 'a country by its name' => [['country' => 'Italy'], 'country'];
        yield 'half a position' => [['latitude' => 41.9], 'longitude'];
        yield 'a page that is not there' => [['about_page' => '/nowhere'], 'about_page'];
        yield 'a profile that is not an address' => [['profiles' => ['javascript:alert(1)']], 'profiles.0'];
        yield 'an unknown day' => [['hours' => [[...self::HOURS, 'days' => ['someday']]]], 'hours.0.days.0'];
        yield 'hours without an end' => [['hours' => [['days' => ['monday'], 'opens' => '09:00']]], 'hours.0.closes'];
        yield 'a field that is not one of hours' => [['hours' => [[...self::HOURS, 'note' => 'x']]], 'hours.0'];
        yield 'days that end before they start' => [['exceptions' => [['from' => '2027-08-10', 'to' => '2027-08-09']]], 'exceptions.0.to'];
        yield 'only one of two times' => [['exceptions' => [['from' => '2027-08-10', 'to' => '2027-08-10', 'opens' => '10:00']]], 'exceptions.0.closes'];
    }

    public function test_an_agent_reads_and_saves_the_facts(): void
    {
        NarviServer::tool(GetBusiness::class)->assertOk()->assertStructuredContentPaths(['revision' => 0, 'facts.name' => null, 'facts.hours' => []]);

        NarviServer::tool(SaveBusiness::class, ['revision' => 0, 'name' => 'Oak', 'dry_run' => true])->assertOk();
        $this->assertTrue(Business::current()->isEmpty());

        NarviServer::tool(SaveBusiness::class, ['revision' => 0, 'name' => ' Oak ', 'latitude' => 41, 'longitude' => 12])->assertOk()->assertStructuredContentPaths(['revision' => 1]);
        NarviServer::tool(SaveBusiness::class, ['revision' => 1, 'city' => 'Rome'])->assertOk()->assertStructuredContentPaths(['revision' => 2]);
        NarviServer::tool(SaveBusiness::class, ['revision' => 2, 'city' => 'Rome', 'latitude' => 41, 'longitude' => 12])->assertOk()->assertStructuredContentPaths(['revision' => 2]);
        NarviServer::tool(SaveBusiness::class, ['revision' => 1, 'name' => 'Elm'])->assertHasErrors(['conflict']);
        NarviServer::tool(SaveBusiness::class, ['revision' => 2])->assertHasErrors(['at least one fact']);
        NarviServer::tool(GetBusiness::class)->assertStructuredContentPaths(['facts.name' => 'Oak', 'facts.city' => 'Rome']);

        Site::current()->save(['person_publishes' => true]);
        NarviServer::tool(SaveBusiness::class, ['revision' => 2, 'name' => 'Elm'])->assertHasErrors(['person']);
    }

    public function test_a_zero_or_a_plus_that_is_added_is_a_change(): void
    {
        $facts = ['postal_code' => '100', 'telephone' => '390612345678', 'street' => '1', 'latitude' => 41, 'longitude' => 12, 'hours' => [self::HOURS]];
        Business::save($facts, 0);

        foreach (['postal_code' => '00100', 'telephone' => '+390612345678', 'street' => '1.0'] as $name => $value) {
            $revision = Business::current()->revision;
            $this->assertSame($revision + 1, Business::save([$name => $value], $revision));
            $this->assertSame($value, Business::current()->facts[$name]);
        }

        // As the form sends them.
        $this->assertSame(4, Business::save([...Business::current()->facts, 'about_page' => null, 'contact_page' => null, 'policies_page' => null, 'latitude' => '41', 'hours' => [array_reverse(self::HOURS)]], 4));
    }

    public function test_only_a_token_of_an_administrator_saves_the_facts(): void
    {
        $call = function (User $user, array $abilities): array {
            $this->app['auth']->forgetGuards();

            return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'seo_save_business', 'arguments' => ['revision' => 0, 'name' => 'Oak']]], ['Authorization' => 'Bearer '.$user->createToken('Agent', $abilities)->plainTextToken])->json('result.structuredContent');
        };

        $this->assertSame('forbidden', $call(User::factory()->admin()->create(), ['read', 'write'])['violations'][0]['rule']);
        $this->assertSame('forbidden', $call(User::factory()->create(), ['read', 'write', 'admin'])['violations'][0]['rule']);
        $this->assertTrue($call(User::factory()->admin()->create(), ['read', 'write', 'admin'])['ok']);
    }

    public function test_the_questions_of_a_page_are_read_also_inside_other_blocks(): void
    {
        $faq = fn (string $question, string $answer) => self::block('core/faq', ['items' => [['question' => $question, 'answer' => $answer]]]);
        Page::factory()->create(['path' => '/help', 'blocks' => [
            self::block('core/section', [], [self::block('core/box', [], [$faq('Are you open?', "Yes, **every** day.\nSee [the *hours*](/hours).")])]),
            self::block('core/section', [], [$faq('</script>?', 'No.')]),
        ]]);
        Page::factory()->create(['path' => '/about']);

        $this->assertSame([
            ['@type' => 'Question', 'name' => 'Are you open?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Yes, every day. See the hours.']],
            ['@type' => 'Question', 'name' => '</script>?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'No.']],
        ], $this->node('/help', 'FAQPage')['mainEntity'] ?? null);
        $this->assertNull($this->node('/about', 'FAQPage'));
    }

    public function test_the_words_of_a_text_are_those_that_a_visitor_reads(): void
    {
        foreach (['***both***' => 'both', '**a *b* c**' => 'a b c', 'un**believ**able' => 'unbelievable', '3 * 4 = 12' => '3 * 4 = 12', '\\*as is\\* \\[x\\](y)' => '*as is* [x](y)', '[a **b**](/x)' => 'a b', '5*' => '5*'] as $text => $plain) {
            $this->assertSame($plain, StructuredData::plain($text));
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function node(string $path, string $type): ?array
    {
        $html = (string) $this->get($path)->assertOk()->getContent();
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $match);

        return array_find(json_decode($match[1] ?? '', true, flags: JSON_THROW_ON_ERROR)['@graph'], fn (array $node): bool => $node['@type'] === $type);
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  list<stdClass>  $children
     */
    private static function block(string $type, array $props = [], array $children = []): stdClass
    {
        return (object) ['id' => uniqid('b'), 'type' => $type, 'version' => 1, 'props' => json_decode((string) json_encode((object) $props)), 'children' => $children];
    }
}

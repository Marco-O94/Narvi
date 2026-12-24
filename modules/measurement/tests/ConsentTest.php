<?php

namespace Narvi\Measurement\Tests;

use App\Mcp\Servers\NarviServer;
use App\Measurement;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Modules\MeasurementAdapter;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Modules\Purpose;
use Narvi\Measurement\Consent;
use Narvi\Measurement\ListEvents;
use RuntimeException;
use Tests\TestCase;
use UnexpectedValueException;

class ConsentTest extends TestCase
{
    use RefreshDatabase;

    private const string PANEL = '/admin/measurement/consent';

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadModule('measurement');
        Visits::$settings = ['property' => 'A-1'];
        Visits::$purpose = Purpose::Statistics;
    }

    public function test_every_event_has_an_example_that_its_own_schema_accepts(): void
    {
        foreach (get_object_vars(Measurement::events()) as $name => $event) {
            $this->assertSame([], (new SchemaValidator)->check($event->example, $event->fields, 'example'), $name);
            $this->assertFalse($event->fields->additionalProperties, $name);
        }
    }

    public function test_the_owner_exempts_a_tool_as_it_is_set_up_and_can_withdraw_it(): void
    {
        $this->connect();
        Page::factory()->create(['path' => '/']);
        $this->assertSame('statistics', $this->purposeOnThePage());

        $this->owner();
        $this->put(self::PANEL.'/exempt/demo/visits')->assertSessionHasErrors('stated');
        $this->put(self::PANEL.'/exempt/demo/other', ['stated' => '1'])->assertNotFound();
        $this->assertSame('statistics', $this->purposeOnThePage());

        $this->travelTo('2026-05-04 10:00:00');
        $this->put(self::PANEL.'/exempt/demo/visits', ['stated' => '1'])->assertSessionHasNoErrors()->assertRedirect(self::PANEL);
        $this->assertSame('necessary', $this->purposeOnThePage());
        $this->get(self::PANEL)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('tools.0.signed', ['by' => 'Marta', 'at' => '2026-05-04T10:00:00+00:00', 'counts' => true]));

        // What the owner judged is no longer what runs.
        Visits::$settings = ['property' => 'B-2'];
        $this->assertSame('statistics', $this->purposeOnThePage());
        $this->get(self::PANEL)->assertInertia(fn (Assert $page) => $page->where('tools.0.signed.counts', false));

        Visits::$settings = ['property' => 'A-1'];
        $this->delete(self::PANEL.'/exempt/demo/visits')->assertRedirect(self::PANEL);
        $this->assertSame('statistics', $this->purposeOnThePage());
    }

    public function test_advertising_is_never_exempt_and_an_adapter_cannot_exempt_itself(): void
    {
        $this->connect();
        Page::factory()->create(['path' => '/']);
        Consent::sign('demo/visits', (object) Visits::$settings, User::factory()->create());

        Visits::$purpose = Purpose::Marketing;
        $this->assertSame('marketing', $this->purposeOnThePage());
        $this->owner();
        $this->put(self::PANEL.'/exempt/demo/visits', ['stated' => '1'])->assertNotFound();

        Exceptions::fake();
        Visits::$purpose = Purpose::Necessary;
        $this->get('/')->assertInertia(fn (Assert $page) => $page->missing('measurement'));
        Exceptions::assertReported(UnexpectedValueException::class);
    }

    public function test_a_yes_names_the_tool_with_the_settings_that_a_visitor_gets(): void
    {
        $this->connect();
        Page::factory()->create(['path' => '/']);
        $version = fn (): ?string => $this->get('/')->inertiaProps('measurement.tools.0.version');
        Visits::$settings = ['property' => 'A-1', 'cookies' => 'no'];
        $before = $version();

        // PostgreSQL gives the names in its own order.
        Visits::$settings = ['cookies' => 'no', 'property' => 'A-1'];
        $this->assertSame($before, $version());
        Visits::$settings = ['cookies' => 'yes', 'property' => 'A-1'];
        $this->assertNotSame($before, $version());
    }

    public function test_nothing_measures_the_page_when_the_policy_cannot_be_read(): void
    {
        Exceptions::fake();
        $this->connect();
        Page::factory()->create(['path' => '/']);
        $this->app->bind(Consent::class, fn () => throw new RuntimeException('Broken.'));

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->missing('measurement'));
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_a_change_of_the_words_is_another_question(): void
    {
        $this->owner();
        Site::current()->save(['language' => 'it', 'languages' => (object) ['fr' => (object) []]]);
        Page::factory()->create(['path' => '/privacy']);
        $change = ['version' => 1, 'policy_page' => '/privacy', 'words' => ['it' => ['title' => 'Va bene?', 'accept' => '']]];

        $this->put(self::PANEL, $change)->assertSessionHasNoErrors()->assertRedirect(self::PANEL);
        $consent = new Consent;
        $this->assertSame('2', $consent->version());
        $this->assertSame('Va bene?', $consent->question('it')['title']);
        $this->assertSame('Accetta', $consent->question('it')['accept']);
        $this->assertSame('/privacy', $consent->question('it')['policy']['href']);
        // Narvi has no French words.
        $this->assertSame('Refuse', $consent->question('fr')['refuse']);

        // Nothing new is not another question, and a form that was open during the change does not undo it.
        $this->put(self::PANEL, [...$change, 'version' => 2])->assertSessionHasNoErrors();
        $this->assertSame(2, new Consent()->version);
        $this->put(self::PANEL, $change)->assertSessionHasErrors('revision');

        // The other languages keep theirs, and a page that visitors cannot open is not linked.
        $this->put(self::PANEL, ['version' => 2, 'policy_page' => '/privacy', 'words' => ['fr' => ['title' => 'D’accord ?']]])->assertSessionHasNoErrors();
        Page::query()->update(['published_at' => null]);
        $this->assertSame('Va bene?', new Consent()->question('it')['title']);
        $this->assertArrayNotHasKey('policy', new Consent()->question('it'));
    }

    public function test_wrong_words_change_nothing(): void
    {
        $this->owner();

        foreach ([
            'words.en.refuse' => ['words' => ['en' => ['refuse' => str_repeat('a', 41)]]],
            'words.en.title' => ['words' => ['en' => ['title' => "a\0b"]]],
            'words' => ['words' => ['xx' => ['title' => 'a']]],
            'words.en' => ['words' => ['en' => ['script' => 'a']]],
            'policy_page' => ['words' => ['en' => []], 'policy_page' => '/missing'],
        ] as $field => $sent) {
            $this->put(self::PANEL, ['version' => 1, ...$sent])->assertSessionHasErrors($field);
        }

        $this->assertSame(1, new Consent()->version);
    }

    public function test_only_an_administrator_who_confirmed_the_password_gets_there(): void
    {
        $this->connect();

        foreach ([['get', self::PANEL], ['put', self::PANEL], ['put', self::PANEL.'/exempt/demo/visits'], ['delete', self::PANEL.'/exempt/demo/visits']] as [$method, $address]) {
            $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()])->{$method}($address)->assertForbidden();
            $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => 0])->{$method}($address)->assertRedirect(route('password.confirm'));
        }

        $this->assertSame(0, Setting::query()->whereLike('key', 'measurement.%')->count());
    }

    public function test_the_blocks_get_the_words_in_the_language_of_the_page(): void
    {
        Site::current()->save(['language' => 'it']);
        Page::factory()->create(['path' => '/', 'blocks' => [
            (object) ['id' => 'a', 'type' => 'measurement/consent', 'version' => 1, 'props' => (object) [], 'children' => []],
            (object) ['id' => 'b', 'type' => 'measurement/choices', 'version' => 1, 'props' => (object) [], 'children' => []],
        ]]);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('blocks.0.data.refuse', 'Rifiuta')
            ->where('blocks.0.data.statisticsText', 'Per capire quali pagine sono utili.')
            ->missing('blocks.0.data.policy')
            ->where('blocks.1.data', ['label' => 'Scelte sulla privacy']));
        $this->assertSame([], Consent::missingBlocks());
    }

    public function test_an_agent_reads_the_events_and_the_tools(): void
    {
        $this->connect();

        NarviServer::tool(ListEvents::class)->assertOk()->assertStructuredContent(function ($json): void {
            $json->where('events.0.name', 'page_view')->where('events.0.example.path', '/about')->has('events.0.fields.properties.path')
                ->where('tools', [['name' => 'demo/visits', 'title' => 'Visits', 'purpose' => 'statistics', 'names' => ['page_view' => 'seen']]])->etc();
        });
    }

    private function connect(): void
    {
        app(Modules::class)->measurement('demo', Visits::class, base_path('tests/fixtures/modules/demo/measurement/visits.ts'));
    }

    private function owner(): void
    {
        $this->actingAs(User::factory()->admin()->create(['name' => 'Marta']))->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function purposeOnThePage(): ?string
    {
        return $this->get('/')->inertiaProps('measurement.tools.0.purpose');
    }
}

class Visits implements MeasurementAdapter
{
    /** @var array<string, string> */
    public static array $settings = [];

    public static Purpose $purpose = Purpose::Statistics;

    public function title(): string
    {
        return 'Visits';
    }

    public function purpose(): Purpose
    {
        return self::$purpose;
    }

    public function schema(): array
    {
        return ['type' => 'object'];
    }

    public function settings(): array
    {
        return self::$settings;
    }

    public function names(): array
    {
        return ['page_view' => 'seen'];
    }

    public function hosts(): array
    {
        return [];
    }

    public function leaves(): array
    {
        return ['_visits_'];
    }
}

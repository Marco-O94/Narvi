<?php

namespace Tests\Feature\Pages;

use App\Models\Page;
use App\PageWarnings;
use App\Site;
use App\SiteFrame;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Narvi\Core\Blocks\Actions;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Tests\InstallsBlocks;
use Tests\TestCase;

class ActionsTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    /**
     * @param  array<string, mixed>  $pressed  the props of the last block
     * @param  list<string>  $expected  the paths, and what each message says to do
     */
    #[DataProvider('presses')]
    public function test_a_press_acts_only_on_a_block_that_is_there_and_can_do_it(string $type, array $pressed, array $expected): void
    {
        $text = self::block('core/text', ['text' => 'x']);
        $violations = $this->check([
            self::block('core/section', children: [
                self::block('core/dialog', ['title' => 'Sizes'], [$text], 'window'),
                self::block('core/tabs', ['label' => 'Prices', 'labels' => ['a', 'b']], [$text], 'tabs'),
            ]),
            self::block('core/carousel', ['label' => 'Works'], [$text, $text, $text], 'slides'),
            self::block('core/text', ['text' => 'x'], id: 'text'),
            self::block($type, $pressed),
        ]);

        $this->assertSame(array_fill(0, count($violations), 'action'), array_column($violations, 'rule'));
        $this->assertCount(count($expected), $violations);

        foreach ($expected as $index => $message) {
            $this->assertStringStartsWith($message, "{$violations[$index]->path} {$violations[$index]->message}");
        }
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, list<string>}>
     */
    public static function presses(): iterable
    {
        $button = fn (string $do, string $target, mixed ...$more): array => ['core/button', ['label' => 'Go', 'action' => ['do' => $do, 'target' => $target, ...$more]]];

        yield 'a window opens' => [...$button('open', 'window'), []];
        yield 'a tab, by a text' => ['core/styled-text', ['text' => 'Go', 'action' => ['do' => 'show', 'target' => 'tabs', 'index' => 2]], []];
        yield 'the last slide, by an image' => ['core/image', ['src' => '/a.png', 'alt' => 'Go', 'action' => ['do' => 'show', 'target' => 'slides', 'index' => 3]], []];
        yield 'a window closes and a slide shows' => [...$button('close', 'window', next: [['do' => 'show', 'target' => 'slides', 'index' => 2]]), []];
        yield 'the second thing cannot be done' => [...$button('close', 'window', next: [['do' => 'open', 'target' => 'window'], ['do' => 'open', 'target' => 'gone']]), ['/3/props/action/next/1/target No block here has the id "gone"']];
        yield 'the next slide' => [...$button('next', 'slides'), []];
        yield 'no such block' => [...$button('open', 'nowhere'), ['/3/props/action/target No block here has the id "nowhere". Send the id of one of these: "window" (core/dialog), "tabs" (core/tabs), "slides" (core/carousel), or give this id to the block that the press acts on.']];
        yield 'a block that does nothing' => [...$button('open', 'text'), ['/3/props/action/do The block "text" is a core/text, which cannot do "open". Nothing']];
        yield 'what another kind does' => [...$button('next', 'window'), ['/3/props/action/do The block "window" is a core/dialog, which cannot do "next". It can do: open, close, toggle.']];
        yield 'a tab without a label' => [...$button('show', 'tabs', index: 3), ['/3/props/action/index "show" needs an "index" from 1 to 2']];
        yield 'which slide is not said' => [...$button('show', 'slides'), ['/3/props/action/index "show" needs an "index" from 1 to 3']];
        yield 'an index for nothing' => [...$button('next', 'slides', index: 1), ['/3/props/action/index Only "show"']];
        yield 'a link and an action' => ['core/button', ['label' => 'Go', 'href' => '/', 'action' => ['do' => 'open', 'target' => 'window']], ['/3/props/action A press does one thing']];
        yield 'neither, in a button' => ['core/button', ['label' => 'Go'], ['/3/props/href Nothing happens on a press']];
        yield 'neither, in a text' => ['core/styled-text', ['text' => 'Go'], []];
        yield 'an image without a name' => ['core/image', ['src' => '/a.png', 'alt' => '', 'action' => ['do' => 'open', 'target' => 'window']], ['/3/props/alt The image is pressed as a button']];
    }

    public function test_the_shape_of_an_action_is_closed(): void
    {
        foreach ([
            '/do enum' => ['do' => 'scroll', 'target' => 'a'],
            '/target pattern' => ['do' => 'next', 'target' => '#a'],
            ' required' => ['do' => 'next'],
            ' additionalProperties' => ['do' => 'next', 'target' => 'a', 'run' => 'alert(1)'],
            '/index minimum' => ['do' => 'show', 'target' => 'a', 'index' => 0],
        ] as $expected => $action) {
            $violations = $this->check([self::block('core/tabs', ['label' => 'A', 'labels' => ['a', 'b']], id: 'a'), self::block('core/button', ['label' => 'Go', 'action' => $action])]);

            $this->assertSame(["/1/props/action$expected"], array_map(fn (Violation $violation): string => "$violation->path $violation->rule", $violations));
        }
    }

    public function test_a_composite_can_give_a_link_to_one_block_and_an_action_to_another(): void
    {
        $button = fn (string $prop, string $bound): array => ['type' => 'core/button', 'version' => 1, 'props' => ['label' => 'Go', $prop => ['$bind' => $bound]], 'children' => []];
        ['href' => $href, 'action' => $action] = (array) app(BlockRegistry::class)->blocks['core/button']->props->properties;
        $props = ['href' => '/prices', 'press' => ['do' => 'open', 'target' => 'window']];

        $this->assertSame([], app(Installer::class)->install($this->composite('site/two', ['href' => $href, 'press' => $action], ['type' => 'core/box', 'version' => 1, 'props' => [], 'children' => [$button('href', 'href'), $button('action', 'press')]], $props)));
        $this->assertSame([], $this->check([self::block('core/dialog', ['title' => 'A'], id: 'window'), self::block('site/two', $props)]));
    }

    public function test_a_draft_that_was_not_valid_does_not_stop_a_new_version_of_a_composite(): void
    {
        $window = fn (string $type): array => $this->composite('site/window', [], ['type' => $type, 'version' => 1, 'props' => $type === 'core/box' ? [] : ['title' => 'A'], 'children' => []]);
        $title = function (bool $isRequired): array {
            $files = $this->composite('site/other', ['name' => ['type' => 'string', 'default' => 'A', 'description' => 'The name.']], ['type' => 'core/text', 'version' => 1, 'props' => ['text' => ['$bind' => 'name']], 'children' => []], ['name' => 'A']);

            return $isRequired ? $files : ['site/other' => str_replace('"required":["name"]', '"required":[]', $files['site/other'])];
        };
        $this->assertSame([], app(Installer::class)->install([...$window('core/dialog'), ...$title(true)]));

        // One whose other mistake goes away, and one where the message lists other blocks than before.
        foreach (['/a' => 'site/other', '/b' => 'site/window'] as $path => $type) {
            Page::factory()->draft()->create(['path' => $path, 'blocks' => [self::block($type), self::block('core/button', ['label' => 'Go', 'action' => ['do' => 'open', 'target' => 'gone']])]]);
        }

        $this->assertSame([], app(Installer::class)->install($title(false), dryRun: true));
        $this->assertSame([], app(Installer::class)->install($window('core/box'), dryRun: true));

        Page::factory()->create(['path' => '/c', 'blocks' => [self::block('site/window', id: 'here'), self::block('core/button', ['label' => 'Go', 'action' => ['do' => 'open', 'target' => 'here']])]]);
        $this->assertSame(['page /c'], array_column(app(Installer::class)->install($window('core/box'), dryRun: true), 'file'));
    }

    public function test_the_actions_of_a_composite_hold_in_each_use_of_it_alone(): void
    {
        $this->assertSame([], app(Installer::class)->install($this->person()));
        $people = [self::block('site/person', ['name' => 'Ada'], id: 'ada'), self::block('site/person', ['name' => 'Bob'], id: 'bob')];
        $registry = app(BlockRegistry::class);

        $this->assertSame([], $this->check($people));
        $this->assertSame([], PageWarnings::for($people, $registry));

        [$image, $window] = $registry->expand($people[1])->children;
        $this->assertSame(['bob/more', 'bob/more'], [$image->props->action->target, $window->id]);
        $this->assertSame('bob/more', $window->children[0]->props->action->target);
        $this->assertObjectNotHasProperty('id', $image);
    }

    public function test_a_composite_whose_own_action_leads_nowhere_is_refused(): void
    {
        $violations = app(Installer::class)->install($this->person('none'), dryRun: true);

        $this->assertSame([['/tree', 'action']], array_map(fn (Violation $violation): array => [$violation->path, $violation->rule], $violations));
        $this->assertStringContainsString('"none"', $violations[0]->message);

        $twice = $this->person();
        $twice['site/person']['block.json'] = str_replace('"id":"photo"', '"id":"more"', $twice['site/person']['block.json']);
        $this->assertSame(['unique'], array_column(app(Installer::class)->install($twice, dryRun: true), 'rule'));
    }

    public function test_a_composite_binds_an_action_and_can_be_a_target(): void
    {
        $action = app(BlockRegistry::class)->blocks['core/button']->props->properties->action;
        $this->assertSame([], app(Installer::class)->install([
            ...$this->composite('site/more', ['press' => $action], ['type' => 'core/button', 'version' => 1, 'props' => ['label' => 'More', 'action' => ['$bind' => 'press']], 'children' => []], ['press' => ['do' => 'open', 'target' => 'any']]),
            ...$this->composite('site/window', [], ['type' => 'core/dialog', 'version' => 1, 'props' => ['title' => 'Terms'], 'children' => []]),
        ]));
        $press = fn (string $target): array => array_map(fn (Violation $violation): string => "$violation->path $violation->rule", $this->check([
            self::block('site/window', id: 'terms'),
            self::block('site/more', ['press' => ['do' => 'open', 'target' => $target]]),
        ]));

        $this->assertSame([], $press('terms'));
        $this->assertSame(['/1 action'], $press('nowhere'));
    }

    public function test_a_composite_that_becomes_its_blocks_keeps_its_actions(): void
    {
        $this->assertSame([], app(Installer::class)->install($this->person()));
        Site::current()->save(['header' => [self::block('site/person', ['name' => 'Ada'], id: 'ada')], 'languages' => (object) ['fr' => new stdClass], 'texts' => (object) ['fr' => (object) ['Close' => 'Fermer']]]);

        [$box] = app(SiteFrame::class)->start(Site::current()->in('fr'), 'header');

        $this->assertSame('core/box', $box->type);
        $this->assertSame($box->children[1]->id, $box->children[0]->props->action->target);
        $this->assertSame('Fermer', $box->children[1]->children[0]->props->label);
        $this->assertSame([], $this->check([$box]));
    }

    public function test_a_role_for_an_action_takes_only_what_the_browser_can_run(): void
    {
        $action = json_decode((string) json_encode(app(BlockRegistry::class)->blocks['core/button']->props->properties->action));
        $this->assertTrue(Actions::isSchema($action));

        foreach (['run', new stdClass, ['open'], null] as $unknown) {
            $action->properties->do->enum[] = $unknown;
            $this->assertFalse(Actions::isSchema($action));
            array_pop($action->properties->do->enum);
        }

        unset($action->properties->target->pattern);
        $this->assertFalse(Actions::isSchema($action));
    }

    /**
     * A photo that opens a window with a button that closes it.
     *
     * @return array<string, array<string, string>>
     */
    private function person(string $target = 'more'): array
    {
        $block = fn (string $type, array $props, array $children = [], array $id = []): array => [...$id, 'type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => $children];

        return $this->composite('site/person', ['name' => ['type' => 'string', 'description' => 'The name.']], $block('core/box', [], [
            $block('core/image', ['src' => '/a.png', 'alt' => ['$bind' => 'name'], 'action' => ['do' => 'open', 'target' => $target]], id: ['id' => 'photo']),
            $block('core/dialog', ['title' => ['$bind' => 'name']], [
                $block('core/button', ['label' => 'Close', 'action' => ['do' => 'close', 'target' => $target]]),
            ], ['id' => 'more']),
        ]), ['name' => 'Ada'], ['name']);
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  array<string, mixed>  $tree
     * @param  array<string, mixed>  $example
     * @param  list<string>  $required
     * @return array<string, array<string, string>>
     */
    private function composite(string $type, array $props, array $tree, array $example = [], array $required = []): array
    {
        return [$type => [
            'block.json' => (string) json_encode([
                'contract' => 1, 'type' => $type, 'version' => 1, 'kind' => 'composite', 'title' => 'Demo', 'description' => 'A block for these tests.',
                'props' => ['type' => 'object', 'additionalProperties' => false, 'required' => $required ?: array_keys($props), 'properties' => (object) $props],
                'children' => [], 'tree' => [...$tree, 'props' => (object) $tree['props']],
            ]),
            'fixtures.json' => (string) json_encode([['name' => 'default', 'props' => (object) $example]]),
        ]];
    }

    /**
     * @param  list<stdClass>  $blocks
     * @return list<Violation>
     */
    private function check(array $blocks): array
    {
        return app(PageValidator::class)->check($blocks);
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  list<stdClass>  $children
     */
    private static function block(string $type, array $props = [], array $children = [], ?string $id = null): stdClass
    {
        static $count = 0;

        return (object) ['id' => $id ?? 'b'.$count++, 'type' => $type, 'version' => 1, 'props' => json_decode((string) json_encode((object) $props)), 'children' => array_map(function (stdClass $child) use (&$count): stdClass {
            $copy = clone $child;
            $copy->id = $child->id[0] === 'b' ? 'b'.$count++ : $child->id;

            return $copy;
        }, $children)];
    }
}

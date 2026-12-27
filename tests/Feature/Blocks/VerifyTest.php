<?php

namespace Tests\Feature\Blocks;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Narvi\Core\Blocks\BlockLoader;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Verifier;
use Tests\TestCase;

class VerifyTest extends TestCase
{
    private const string HEADING = <<<'TSX'
        type Props = { text: string; level?: 1 | 2 | 3 };

        export default function Heading({ text, level = 2 }: Props) {
            const Tag = `h${level}` as const;

            return <Tag>{text}</Tag>;
        }
        TSX;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        // Inside the project, so the components resolve the project's node_modules.
        $this->directory = storage_path('framework/testing/blocks-'.bin2hex(random_bytes(4)));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    public function test_no_blocks_is_not_a_failure(): void
    {
        $this->assertSame([], $this->verify()['violations']);
        $this->artisan('narvi:verify', ['directory' => $this->directory])->assertExitCode(0);
    }

    public function test_valid_blocks_pass_every_check(): void
    {
        $this->heading();
        $this->section();
        $this->pageTitle();

        // As on GitHub, where laravel-vite-plugin refuses to start a server.
        $ci = getenv('CI');
        putenv('CI=true');
        // Symfony passes on only what is here too.
        $_SERVER['CI'] = 'true';

        try {
            $report = $this->verify(execute: true);
        } finally {
            if ($ci === false) {
                putenv('CI');
                unset($_SERVER['CI']);
            }
        }

        $this->assertSame([], $report['violations']);
        $this->assertSame([], $report['skipped']);
        $this->assertCount(3, $report['blocks']);
        $this->assertTrue($report['ok']);
    }

    public function test_components_are_checked_against_schema_render_and_accessibility(): void
    {
        // Wants a subtitle the schema does not have, so it would never receive one.
        $this->heading('export default function Heading({ text, subtitle }: { text: string; subtitle: string }) { return <h2>{text}{subtitle}</h2>; }');
        $this->block('core/broken', [], 'export default function Broken(): never { throw new Error("boom"); }');
        $this->block('core/unnamed', [], 'export default function Unnamed() { return <button />; }');
        $this->block('core/extra', [], 'export default function Extra({ label = "x" }: { label?: string }) { return <p>{label}</p>; }');
        $this->block('core/childless', ['children' => ['*']], 'export default function Childless() { return <p>x</p>; }');
        $this->block('core/named', [], 'export function Named() { return <p>x</p>; }');
        $this->block('core/unloadable', [], 'const value: { a: string } = JSON.parse("null"); const a = value.a; export default function Unloadable() { return <p>{a}</p>; }');
        // Right on its own: a list item has no list around it in its own fixture.
        $this->block('core/item', [], 'export default function Item() { return <li>x</li>; }');

        $report = $this->verify(execute: true);
        $found = $this->summary($report);

        $this->assertEqualsCanonicalizing([
            $this->path('core/heading/index.tsx').'  [types]',
            $this->path('core/extra/index.tsx').'  [types]',
            $this->path('core/childless/index.tsx').'  [types]',
            $this->path('core/named/index.tsx').'  [types]',
            $this->path('core/named/index.tsx').'  [render]',
            $this->path('core/unloadable/index.tsx').'  [render]',
            $this->path('core/broken/fixtures.json').' /0 [render]',
            $this->path('core/unnamed/fixtures.json').' /0 [a11y]',
        ], array_values(array_unique($found)), implode("\n", $found));
        $this->assertFalse($report['ok']);
    }

    public function test_a_component_that_never_returns_is_stopped_with_everything_it_started(): void
    {
        $this->block('core/spin', [], 'export default function Spin() { let i = 0; while (i >= 0) { i = (i + 1) % 10; } return <p>{i}</p>; }');
        File::ensureDirectoryExists($this->directory);

        $report = (new Verifier(base_path(), timeout: 12))->verify($this->directory);

        $this->assertSame('render', $report->violations[0]->rule);
        $this->assertStringContainsString('did not finish', $report->violations[0]->message);

        usleep(500_000);
        // "exec", or on Linux pgrep finds the shell that runs it.
        $this->assertSame('', trim((string) shell_exec('exec pgrep -f '.escapeshellarg('NARVI_VERIFY_DIR|'.basename($this->directory)))), 'A process survived.');
        $this->assertSame('', trim((string) shell_exec('exec pgrep -f verify.test.tsx')), 'The test runner survived.');
    }

    public function test_the_command_fails_and_reports_as_json(): void
    {
        $this->pageTitle();

        $exit = Artisan::call('narvi:verify', ['directory' => $this->directory, '--json' => true]);
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(1, $exit);
        $this->assertFalse($report['ok']);
        $this->assertSame('reference', $report['violations'][0]['rule']);
        $this->assertSame('core/heading', $report['violations'][0]['found']);
        $this->assertNotSame([], $report['skipped']);
    }

    public function test_an_absolute_windows_path_is_not_looked_up_in_the_project(): void
    {
        Artisan::call('narvi:verify', ['directory' => 'C:\\blocks', '--json' => true]);

        $this->assertSame('C:\\blocks', json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['violations'][0]['file']);
    }

    public function test_a_block_must_live_in_the_directory_of_its_type(): void
    {
        $this->heading();
        File::moveDirectory($this->directory.'/core/heading', $this->directory.'/core/title');

        $this->assertSame([$this->path('core/title/block.json').' /type [directory]'], $this->summary($this->verify()));
    }

    public function test_a_block_cannot_claim_another_namespace(): void
    {
        $this->heading();
        File::moveDirectory($this->directory.'/core', $this->directory.'/acme');

        $this->assertSame([$this->path('acme/heading/block.json').' /type [namespace]'], $this->summary($this->verify()));
    }

    public function test_a_composite_tree_is_checked_against_the_blocks_it_uses(): void
    {
        $this->heading();
        $this->pageTitle(['props' => ['text' => ['$bind' => 'title'], 'level' => 9]]);

        $this->assertSame([$this->path('site/page-title/block.json').' /tree/props/level [enum]'], $this->summary($this->verify()));
    }

    public function test_fixture_children_are_checked_in_depth(): void
    {
        $this->heading();
        $this->section([['name' => 'default', 'props' => (object) [], 'children' => [
            ['id' => 'a', 'type' => 'core/section', 'version' => 1, 'props' => (object) [], 'children' => [
                ['id' => 'b', 'type' => 'core/heading', 'version' => 2, 'props' => (object) [], 'children' => [
                    ['id' => 'c', 'type' => 'core/missing', 'version' => 1, 'props' => (object) [], 'children' => []],
                ]],
            ]],
        ]]]);

        $base = $this->path('core/section/fixtures.json').' /0/children/0/children/0';

        $this->assertEqualsCanonicalizing([
            "$base/props [required]",
            "$base/version [version]",
            "$base/children/0/type [children]",
            "$base/children/0/type [reference]",
        ], $this->summary($this->verify()));
    }

    public function test_composites_cannot_contain_themselves(): void
    {
        $composite = fn (string $uses): array => [
            'kind' => 'composite',
            'tree' => ['type' => $uses, 'version' => 1, 'props' => (object) [], 'children' => []],
        ];

        $this->block('site/a', $composite('site/b'));
        $this->block('site/b', $composite('site/a'));

        // Uses a composite that contains itself, but does not contain itself.
        $this->block('site/user', $composite('site/a'));

        $found = $this->summary($this->verify());

        $this->assertContains($this->path('site/a/block.json').' /tree [cycle]', $found);
        $this->assertContains($this->path('site/b/block.json').' /tree [cycle]', $found);
        $this->assertNotContains($this->path('site/user/block.json').' /tree [cycle]', $found);
    }

    public function test_component_source_rules(): void
    {
        $this->heading(<<<'TSX'
            import axios from 'axios';
            import { motion } from 'motion/react';
            import { AnimatedList } from '@/components/motion';
            import './style.css';
            import { cn } from '@/lib/utils';

            export function Heading({ text }: { text: string }) {
                fetch('/api');

                return <h2 className={cn()} dangerouslySetInnerHTML={{ __html: text }} />;
            }
            TSX);

        $report = $this->verify();
        $file = $this->path('core/heading/index.tsx');

        $this->assertEqualsCanonicalizing(
            ["$file 1:1 [import]", "$file 2:1 [import]", "$file 3:1 [import]", "$file 4:1 [import]", "$file 8:5 [global]", "$file 10:33 [member]"],
            $this->summary($report),
        );
        $this->assertEqualsCanonicalizing(["import axios from 'axios';", "import { motion } from 'motion/react';", "import { AnimatedList } from '@/components/motion';", "import './style.css';"], array_column(array_filter($report['violations'], fn (array $v): bool => $v['rule'] === 'import'), 'found'));
    }

    public function test_the_actions_of_a_component_are_those_of_its_manifest(): void
    {
        $action = json_decode((string) file_get_contents(base_path('blocks/core/button/block.json')))->props->properties->action;
        $props = fn (array $properties): array => ['type' => 'object', 'additionalProperties' => false, 'properties' => (object) $properties];
        $link = ['type' => 'string', 'role' => 'link', 'pattern' => '^/', 'description' => 'The link.'];
        $press = ['do' => 'open', 'target' => 'a'];
        $button = "import { ActionButton } from '@/blocks/actions';\nimport type { Action } from '@/blocks/actions';\nexport default function Press({ action }: { action?: Action }) { return action ? <ActionButton does={action}>x</ActionButton> : <p>x</p>; }";
        $target = "import { useTarget } from '@/blocks/actions';\nexport default function Target() { useTarget(() => {}); return <p>x</p>; }";
        $plain = 'export default function Plain() { return <p>x</p>; }';

        $this->block('core/press', ['props' => $props(['action' => $action])], $button, [['name' => 'default', 'props' => ['action' => $press]]]);
        $this->block('core/target', ['actions' => ['open']], $target);
        $this->block('core/through', ['actions' => ['next']], "import { Tabs } from '@/components/ui/tabs';\nexport default function Through() { return <Tabs label=\"x\" tabs={['x']} />; }");
        $this->assertSame([], $this->summary($this->verify()));

        $this->block('core/press', ['props' => $props(['action' => (object) array_diff_key((array) $action, ['role' => null])])], $button);
        $this->block('core/target', [], $target);
        $this->block('core/through', ['actions' => ['next']], $plain);
        $this->block('core/twice', ['props' => $props(['href' => $link, 'action' => $action])], $plain, [['name' => 'default', 'props' => ['href' => '/', 'action' => $press]]]);
        $this->assertEqualsCanonicalizing([
            $this->path('core/press/index.tsx').' 1:1 [role]',
            $this->path('core/target/index.tsx').' 1:1 [action]',
            $this->path('core/through/index.tsx').' 1:1 [action]',
            $this->path('core/twice/fixtures.json').' /0/props/action [action]',
        ], $this->summary($this->verify()));
    }

    public function test_what_a_target_does_is_one_function(): void
    {
        $component = fn (string $call): string => "import { useState } from 'react';\nimport { useTarget } from '@/blocks/actions';\nexport default function Target() { const [open, setOpen] = useState(false); const act = (what: string) => setOpen(what === 'open'); {$call}; return <p>{open ? 'a' : 'b'}</p>; }";

        foreach (['useTarget(act)', "useTarget((what) => setOpen(what === 'open'), { isOpen: open })"] as $index => $call) {
            $this->block("core/right-$index", ['actions' => ['open']], $component($call));
        }

        $this->assertSame([], $this->summary($this->verify()));
        $wrong = ['useTarget()', "useTarget('open')", 'useTarget({ open: act })', "useTarget('open', act)", 'useTarget(act, open)', 'const target = useTarget; target(act)'];

        foreach ($wrong as $index => $call) {
            $this->block("core/wrong-$index", ['actions' => ['open']], $component($call));
        }

        $this->assertCount(count($wrong), array_filter($this->summary($this->verify()), fn (string $line): bool => str_ends_with($line, '[action]')));
    }

    public function test_a_block_shows_an_image_only_with_the_helper(): void
    {
        $component = fn (string $image): string => <<<TSX
            import { BlockImage } from '@/lib/block-image';

            type Props = { text: string; level?: 1 | 2 | 3 };

            export default function Heading({ text }: Props) {
                return $image;
            }
            TSX;

        $this->heading($component('<BlockImage src="/images/a.jpg" alt={text} />'));
        $this->assertSame([], $this->verify(execute: true)['violations']);

        $this->heading($component('<img src="/images/a.jpg" alt={text} />'));
        $this->assertSame([$this->path('core/heading/index.tsx').' 6:13 [element]'], $this->summary($this->verify()));
    }

    public function test_a_block_sends_data_only_with_the_helper(): void
    {
        $component = fn (string $form): string => <<<TSX
            import { BlockForm } from '@/lib/block-form';

            type Props = { text: string; level?: 1 | 2 | 3 };

            export default function Heading({ text }: Props) {
                return $form;
            }
            TSX;

        $this->heading($component('<BlockForm action="/contact/messages">{() => <button>{text}</button>}</BlockForm>'));
        $this->assertSame([], $this->verify(execute: true)['violations']);

        $this->heading($component('<BlockForm action="/contact/messages" className={["a", `b ${text}`].join(" ")}>{() => <button>{text}</button>}</BlockForm>'));
        $this->assertSame([], $this->verify()['violations']);

        $file = $this->path('core/heading/index.tsx');

        foreach ([
            'action="//example.com/collect"',
            'action="/\\example.com/collect"',
            'action="https://example.com"',
            'action={`/${text}`}',
            'action={text}',
            'action="/contact/messages" {...{ action: text }}',
            '{...{ action: text }}',
        ] as $attributes) {
            $this->heading($component("<BlockForm $attributes>{() => <button>{text}</button>}</BlockForm>"));
            $this->assertSame([], array_diff($this->summary($report = $this->verify()), ["$file 6:13 [prop]", "$file 6:23 [prop]", "$file 6:50 [prop]"]), $attributes);
            $this->assertNotSame([], $report['violations'], $attributes);
        }

        $this->heading(str_replace('{ BlockForm }', '{ BlockForm as Send }', $component('<Send action={`/${text}`}>{() => <button>{text}</button>}</Send>')));
        $this->assertSame(["$file 6:18 [prop]"], $this->summary($this->verify()));

        $this->heading($component('<form><button>{text}</button></form>'));
        $this->assertSame(["$file 6:13 [element]"], $this->summary($this->verify()));

        $this->heading($component('<button formAction="https://example.com">{text}</button>'));
        $this->assertSame(["$file 6:20 [prop]"], $this->summary($this->verify()));
    }

    public function test_the_source_rules_cannot_be_evaded(): void
    {
        $props = ['type' => 'object', 'additionalProperties' => false, 'required' => ['text'], 'properties' => ['text' => ['type' => 'string', 'description' => 'A text.']]];
        $expected = [];

        foreach (require base_path('tests/fixtures/blocks/evasions.php') as $name => $evasion) {
            [$found, $jsx, $body, $head] = $evasion + ['', '', '', ''];
            [$rule, $line] = explode(':', $found);
            $type = 'site/evasion-'.count($expected);

            $this->block($type, ['props' => $props], "$head\nexport default function Evasion({ text }: { text: string }) {\n    $body\n    return $jsx;\n}\n", [['name' => 'default', 'props' => ['text' => 'x']]]);
            $expected[$name] = '~^'.preg_quote($this->path("$type/index.tsx"), '~')." $line:\\d+ \\[$rule\\]$~";
        }

        $found = $this->summary($this->verify());

        foreach ($expected as $name => $pattern) {
            $this->assertNotSame([], preg_grep($pattern, $found), $name);
        }
    }

    public function test_the_source_rules_leave_room_for_an_interactive_block(): void
    {
        $this->heading(<<<'TSX'
            import { Check, X } from 'lucide-react';
            import { useState } from 'react';
            import type { ChangeEvent } from 'react';
            import { Button } from '@/components/ui/button';
            import { Dialog } from '@/components/ui/dialog';
            import { own } from '@/lib/own';
            import { safeUrl } from '@/lib/safe-url';
            import { cn } from '@/lib/utils';

            const icons = { 1: Check, 2: X, 3: X };
            const lists = { 1: 'ul', 2: 'ol', 3: 'ol' } as const;

            type Props = { text: string; level?: 1 | 2 | 3 };

            export default function Heading({ text, level = 2 }: Props) {
                const [value, setValue] = useState('');
                const [open, setOpen] = useState(false);
                const Icon = own(icons, level) ?? Check;
                const List = own(lists, level) ?? 'ul';
                const change = (event: ChangeEvent<HTMLInputElement>) => {
                    setValue(event.currentTarget.value);
                };

                return (
                    <Dialog open={open} onOpenChange={setOpen}>
                        <input aria-label={text} value={value} onChange={change} ref={(input) => input?.focus()} />
                        <List className={cn('p-4', open && 'font-bold')}>
                            {Object.entries(lists).map(([key, tag]) => (
                                <li key={key}>{tag}</li>
                            ))}
                        </List>
                        <Button asChild>
                            <a href={safeUrl(text) ?? `/search?q=${encodeURIComponent(text)}`}>
                                <Icon aria-hidden="true" /> {text}
                            </a>
                        </Button>
                    </Dialog>
                );
            }
            TSX);

        $this->assertSame([], $this->summary($this->verify(execute: true)));
    }

    public function test_without_node_the_source_rules_are_reported_as_missing(): void
    {
        $this->heading('export default function Heading() { return <script />; }');

        // A project without the Node dependencies.
        $verifier = new Verifier($this->directory);
        $report = $verifier->verify($this->directory, execute: false);

        $this->assertSame([], $report->violations);
        $this->assertStringContainsString('Component source', implode($report->skipped));
        $this->assertSame('tooling', $verifier->verify($this->directory)->violations[0]->rule);
    }

    public function test_source_rules_ignore_prose(): void
    {
        $this->heading(<<<'TSX'
            // We never fetch (or cache) anything here, and never eval() either.
            /* import x from 'axios'; */
            import type { ReactNode } from 'react';
            import {
                type LucideIcon,
            } from 'lucide-react';

            function Heading({ text }: { text: string; level?: 1 | 2 | 3; icon?: LucideIcon; children?: ReactNode }) {
                return <h2>{text} A quote from "Bob", for users who require (extra) help.</h2>;
            }

            export { Heading as default };
            TSX);

        // "icon" is not in the schema: that is for the type check, not for the source rules.
        $this->assertSame([], $this->summary($this->verify()));
    }

    public function test_a_composite_is_checked_again_wherever_it_is_used(): void
    {
        $this->heading();
        $this->pageTitle();
        // "site/page-title" passes on its own fixtures, and is given a title its heading cannot take.
        $this->block('site/hero', [
            'kind' => 'composite',
            'tree' => ['type' => 'site/page-title', 'version' => 1, 'props' => ['title' => ''], 'children' => []],
        ]);
        $this->section([['name' => 'default', 'props' => (object) [], 'children' => [
            ['id' => 'a', 'type' => 'site/page-title', 'version' => 1, 'props' => ['title' => ''], 'children' => []],
        ]]], ['core/heading', 'core/section', 'site/page-title']);

        $this->assertEqualsCanonicalizing([
            $this->path('site/hero/block.json').' /tree [minLength]',
            $this->path('core/section/fixtures.json').' /0/children/0 [minLength]',
        ], $this->summary($this->verify()));
    }

    public function test_an_optional_prop_cannot_feed_a_required_one(): void
    {
        $this->heading();
        $this->pageTitle(required: []);

        $report = $this->verify();

        $this->assertSame([$this->path('site/page-title/block.json').' /tree/props [required]'], $this->summary($report));
        $this->assertStringContainsString('no optional props', $report['violations'][0]['message']);
    }

    public function test_composites_that_grow_without_end_are_stopped(): void
    {
        $this->heading();

        foreach (range(0, 30) as $level) {
            $next = ['type' => $level === 30 ? 'core/heading' : 'site/level-'.($level + 1), 'version' => 1, 'props' => $level === 30 ? ['text' => 'Hi'] : (object) [], 'children' => []];

            $this->block("site/level-$level", [
                'kind' => 'composite',
                'tree' => ['type' => 'core/section', 'version' => 1, 'props' => (object) [], 'children' => [$next, $next]],
            ]);
        }

        $this->section(accepts: ['*']);

        $started = microtime(true);
        $report = $this->verify();

        $this->assertContains($this->path('site/level-0/block.json').' /tree/children/0 [size]', $this->summary($report));
        $this->assertLessThan(20, microtime(true) - $started);
    }

    public function test_names_react_keeps_cannot_be_props(): void
    {
        foreach (['key', 'ref', 'children'] as $name) {
            File::deleteDirectory($this->directory);
            $this->block('core/thing', ['props' => ['type' => 'object', 'additionalProperties' => false, 'properties' => [$name => ['type' => 'string', 'description' => 'A name React keeps.']]]], 'export default function Thing() { return <p>x</p>; }');

            $this->assertSame([$this->path('core/thing/block.json').' /props/properties [not]'], $this->summary($this->verify()), $name);
        }
    }

    public function test_the_directory_must_be_the_one_holding_the_namespaces(): void
    {
        $this->heading();

        $missing = json_decode((string) json_encode((new Verifier(base_path()))->verify($this->directory.'/nope')), true);
        $namespace = json_decode((string) json_encode((new Verifier(base_path()))->verify($this->directory.'/core')), true);
        $block = json_decode((string) json_encode((new Verifier(base_path()))->verify($this->directory.'/core/heading')), true);

        $this->assertSame('directory', $missing['violations'][0]['rule']);
        $this->assertSame('directory', $namespace['violations'][0]['rule']);
        $this->assertSame('directory', $block['violations'][0]['rule']);
    }

    public function test_a_binding_to_an_omitted_optional_prop_leaves_the_key_out(): void
    {
        $this->heading();
        $this->pageTitle(
            ['props' => ['text' => ['$bind' => 'title'], 'level' => ['$bind' => 'level']]],
            ['title' => ['type' => 'string', 'description' => 'The title.'], 'level' => ['type' => 'integer', 'enum' => [1, 2, 3], 'description' => 'The level.']],
        );

        $loader = new BlockLoader;
        $registry = new BlockRegistry([
            'core/heading' => $loader->load($this->directory.'/core/heading'),
            'site/page-title' => $loader->load($this->directory.'/site/page-title'),
        ]);

        $instance = fn (array $props): object => (object) ['type' => 'site/page-title', 'version' => 1, 'props' => (object) $props, 'children' => []];

        $this->assertEquals(
            (object) ['type' => 'core/heading', 'props' => (object) ['text' => 'Hi'], 'children' => []],
            $registry->expand($instance(['title' => 'Hi'])),
        );
        $this->assertEquals(
            (object) ['type' => 'core/heading', 'props' => (object) ['text' => 'Hi', 'level' => 3], 'children' => []],
            $registry->expand($instance(['title' => 'Hi', 'level' => 3])),
        );
    }

    /**
     * @return array{ok: bool, blocks: list<string>, violations: list<array<string, mixed>>, skipped: list<string>}
     */
    private function verify(bool $execute = false): array
    {
        File::ensureDirectoryExists($this->directory);

        return json_decode((string) json_encode((new Verifier(base_path()))->verify($this->directory, $execute)), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array{violations: list<array<string, mixed>>}  $report
     * @return list<string>
     */
    private function summary(array $report): array
    {
        return array_map(fn (array $v): string => "{$v['file']} {$v['path']} [{$v['rule']}]", $report['violations']);
    }

    private function path(string $file): string
    {
        return substr($this->directory, strlen(base_path()) + 1).'/'.$file;
    }

    private function heading(string $component = self::HEADING): void
    {
        $this->block('core/heading', [
            'props' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['text'],
                'properties' => [
                    'text' => ['type' => 'string', 'minLength' => 1, 'description' => 'The text.'],
                    'level' => ['type' => 'integer', 'enum' => [1, 2, 3], 'description' => 'The heading level.'],
                ],
            ],
        ], $component, [['name' => 'default', 'props' => ['text' => 'Hello', 'level' => 1]], ['name' => 'no-level', 'props' => ['text' => 'Hello']]]);
    }

    /**
     * @param  list<array<string, mixed>>|null  $fixtures
     * @param  list<string>  $accepts
     */
    private function section(?array $fixtures = null, array $accepts = ['core/heading', 'core/section']): void
    {
        $this->block(
            'core/section',
            ['children' => $accepts],
            "import type { ReactNode } from 'react';\n\nexport default function Section({ children }: { children?: ReactNode }) {\n    return <section aria-label=\"Section\">{children}</section>;\n}\n",
            $fixtures ?? [['name' => 'default', 'props' => (object) [], 'children' => [
                ['id' => 'a', 'type' => 'core/heading', 'version' => 1, 'props' => ['text' => 'Inside'], 'children' => []],
            ]]],
        );
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, mixed>|null  $properties
     * @param  list<string>  $required
     */
    private function pageTitle(array $node = ['props' => ['text' => ['$bind' => 'title']]], ?array $properties = null, array $required = ['title']): void
    {
        $this->block('site/page-title', [
            'kind' => 'composite',
            'props' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => $required,
                'properties' => $properties ?? ['title' => ['type' => 'string', 'description' => 'The title.']],
            ],
            'tree' => ['type' => 'core/heading', 'version' => 1, 'children' => [], ...$node],
        ], null, [['name' => 'default', 'props' => ['title' => 'Welcome']]]);
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @param  list<array<string, mixed>>|null  $fixtures
     */
    private function block(string $type, array $manifest, ?string $component = null, ?array $fixtures = null): void
    {
        $directory = $this->directory.'/'.$type;
        File::ensureDirectoryExists($directory);

        File::put($directory.'/block.json', (string) json_encode($manifest + [
            'contract' => 1,
            'type' => $type,
            'version' => 1,
            'kind' => 'primitive',
            'title' => 'A block',
            'description' => 'A block used by the verify tests, nothing more.',
            'props' => ['type' => 'object', 'additionalProperties' => false, 'properties' => (object) []],
            'children' => [],
        ]));
        File::put($directory.'/fixtures.json', (string) json_encode($fixtures ?? [['name' => 'default', 'props' => (object) []]]));

        if ($component !== null) {
            File::put($directory.'/index.tsx', $component);
        }
    }
}

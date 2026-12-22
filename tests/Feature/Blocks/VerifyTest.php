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

        $report = $this->verify(execute: true);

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
        $this->assertSame('', trim((string) shell_exec('pgrep -f '.escapeshellarg('NARVI_VERIFY_DIR|'.basename($this->directory)))), 'A process survived.');
        $this->assertSame('', trim((string) shell_exec('pgrep -f verify.test.tsx')), 'The test runner survived.');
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
            [...array_fill(0, 4, "$file  [import]"), "$file  [forbidden]", "$file  [forbidden]"],
            $this->summary($report),
        );
        $this->assertEqualsCanonicalizing(['axios', 'motion/react', '@/components/motion', './style.css'], array_column(array_filter($report['violations'], fn (array $v): bool => $v['rule'] === 'import'), 'found'));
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
        $this->assertSame([$this->path('core/heading/index.tsx').'  [forbidden]'], $this->summary($this->verify()));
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
            $this->assertSame(["$file  [forbidden]"], $this->summary($this->verify()), $attributes);
        }

        $this->heading(str_replace('{ BlockForm }', '{ BlockForm as Send }', $component('<Send action={`/${text}`}>{() => <button>{text}</button>}</Send>')));
        $this->assertSame(["$file  [forbidden]"], $this->summary($this->verify()));

        foreach (['<form action="https://example.com"><button>{text}</button></form>', '<button formAction="https://example.com">{text}</button>'] as $form) {
            $this->heading($component($form));
            $this->assertSame(["$file  [forbidden]"], $this->summary($this->verify()));
        }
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

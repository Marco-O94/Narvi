<?php

namespace Tests\Unit\Blocks;

use Illuminate\Filesystem\Filesystem;
use Narvi\Core\Blocks\BlockLoader;
use Narvi\Core\Blocks\InvalidBlock;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Blocks\Violation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BlockLoaderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/narvi-block-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->directory);
    }

    public function test_a_valid_primitive_loads(): void
    {
        $this->write();

        $block = (new BlockLoader)->load($this->directory);

        $this->assertSame('core/heading', $block->type);
        $this->assertSame(1, $block->version);
        $this->assertSame('primitive', $block->kind);
        $this->assertSame([], $block->children);
        $this->assertNull($block->tree);
        $this->assertCount(1, $block->fixtures);
        $this->assertSame('integer', $block->props->properties->level->type);
    }

    public function test_a_valid_markup_block_loads(): void
    {
        $this->write(self::markup(), component: false);

        $block = (new BlockLoader)->load($this->directory);

        $this->assertSame('markup', $block->kind);
        $this->assertSame('<h2>{{text}} {{level}}</h2>', $block->written->markup);
        $this->assertSame('h2', $block->drawing->nodes[0]->tag);
        $this->assertSame('', $block->drawing->style);
    }

    public function test_a_valid_composite_loads(): void
    {
        $this->write($this->composite(), component: false);

        $block = (new BlockLoader)->load($this->directory);

        $this->assertSame('composite', $block->kind);
        $this->assertSame('core/heading', $block->tree->type);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    #[DataProvider('wrongRoles')]
    public function test_a_role_that_cannot_work_is_refused(array $properties, string $path): void
    {
        $props = self::props(['type' => 'string', 'role' => 'text']);
        $fixtures = [['name' => 'default', 'props' => ['text' => 'Hello']]];
        $this->write(['props' => $props], $fixtures);
        $this->assertSame('text', (new BlockLoader)->load($this->directory)->props->properties->text->role);

        foreach ($properties as $name => $schema) {
            $props['properties'][$name] = ['description' => 'A prop.', ...$schema];
        }

        $this->write(['props' => $props], $fixtures);

        try {
            (new BlockLoader)->load($this->directory);
            $this->fail('The block must be refused.');
        } catch (InvalidBlock $exception) {
            $this->assertSame([[$path, 'role']], array_map(fn (Violation $violation): array => [$violation->path, $violation->rule], $exception->violations));
        }
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function wrongRoles(): array
    {
        $text = ['type' => 'string'];
        $action = fn (string $what): array => ['type' => 'object', 'role' => 'action', 'additionalProperties' => false, 'required' => ['do', 'target'], 'properties' => ['do' => [...$text, 'enum' => ['open', $what]], 'target' => [...$text, 'pattern' => '^[A-Za-z0-9_-]{1,64}$']]];

        return [
            'a type that does not suit it' => [['on' => ['type' => 'boolean', 'role' => 'text']], '/props/properties/on/role'],
            'a level without a title' => [['size' => ['type' => 'integer', 'role' => 'level']], '/props/properties/size/role'],
            'a label without a link' => [['items' => ['type' => 'array', 'maxItems' => 2, 'items' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['name' => [...$text, 'role' => 'label']]]]], '/props/properties/items/items/properties/name/role'],
            'two links' => [['a' => [...$text, 'role' => 'link'], 'b' => [...$text, 'role' => 'link']], '/props/properties/b/role'],
            'a role on the items of a list' => [['a' => ['type' => 'array', 'maxItems' => 2, 'items' => [...$text, 'role' => 'text']]], '/props/properties/a/items/role'],
            'the titles of the child blocks inside an object' => [['a' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['b' => ['type' => 'array', 'maxItems' => 2, 'items' => $text, 'role' => 'heading']]]], '/props/properties/a/properties/b/role'],
            'titles that are not texts' => [['a' => ['type' => 'array', 'maxItems' => 2, 'items' => ['type' => 'integer'], 'role' => 'heading']], '/props/properties/a/role'],
            'an action that nothing runs' => [['a' => $action('run')], '/props/properties/a/role'],
            'an action in an item of a list' => [['a' => ['type' => 'array', 'maxItems' => 2, 'items' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['b' => $action('close')]]]], '/props/properties/a/items/properties/b/role'],
        ];
    }

    public function test_a_prop_can_be_marked_as_an_image(): void
    {
        $this->write(
            ['props' => self::props(['type' => 'string', 'format' => 'image', 'pattern' => '^/'])],
            [['name' => 'default', 'props' => ['text' => '/storage/media/a.jpg']]],
        );

        $this->assertSame('image', (new BlockLoader)->load($this->directory)->props->properties->text->format);

        // The format only marks the prop: the pattern is what checks the value.
        $this->write(fixtures: [['name' => 'default', 'props' => ['text' => 'a.jpg']]], manifest: ['props' => self::props(['type' => 'string', 'format' => 'image', 'pattern' => '^/'])]);
        $this->assertViolation('fixtures.json', '/0/props/text', 'pattern');
    }

    public function test_children_in_fixtures_are_accepted_when_the_block_allows_them(): void
    {
        $this->write(
            ['children' => ['core/heading']],
            [['name' => 'default', 'props' => ['text' => 'Hi', 'level' => 2], 'children' => [$this->instance('core/heading')]]],
        );

        $this->assertCount(1, (new BlockLoader)->load($this->directory)->fixtures[0]->children);
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @param  list<array<string, mixed>>|null  $fixtures
     */
    #[DataProvider('invalidBlocks')]
    public function test_contract_violations_are_reported(
        string $file,
        string $path,
        string $rule,
        array $manifest = [],
        ?array $fixtures = null,
        bool $component = true,
    ): void {
        $this->write($manifest, $fixtures, $component);

        $this->assertViolation($file, $path, $rule);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function invalidBlocks(): array
    {
        $composite = self::composite();

        return [
            'type without namespace' => ['block.json', '/type', 'pattern', ['type' => 'heading']],
            'version zero' => ['block.json', '/version', 'minimum', ['version' => 0]],
            'unknown manifest field' => ['block.json', '', 'additionalProperties', ['styles' => 'p-4']],
            'description too short to guide an agent' => ['block.json', '/description', 'minLength', ['description' => 'Title']],
            'open props schema' => ['block.json', '/props/additionalProperties', 'const', ['props' => ['type' => 'object', 'properties' => [], 'additionalProperties' => true]]],
            'prop without description' => ['block.json', '/props/properties/text', 'required', ['props' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['text' => ['type' => 'string']]]]],
            'unknown prop type' => ['block.json', '/props/properties/text/type', 'enum', ['props' => self::props(['type' => 'nope'])]],
            'unknown format' => ['block.json', '/props/properties/text/format', 'enum', ['props' => self::props(['type' => 'string', 'format' => 'picture'])]],
            'missing contract version' => ['block.json', '', 'required', ['contract' => null]],
            'unknown contract version' => ['block.json', '/contract', 'const', ['contract' => 2]],
            'version too large for an integer' => ['block.json', '/version', 'maximum', ['version' => 1e100]],
            'reference in props' => ['block.json', '/props/properties/text', 'additionalProperties', ['props' => self::props(['type' => 'string', '$ref' => '#/properties/text'])]],
            'schema id in props' => ['block.json', '/props', 'additionalProperties', ['props' => ['$id' => 'narvi://schemas/node.json'] + self::props(['type' => 'string'])]],
            'pattern properties in props' => ['block.json', '/props', 'additionalProperties', ['props' => ['patternProperties' => ['.*' => (object) []]] + self::props(['type' => 'string'])]],
            'vendor keyword in props' => ['block.json', '/props/properties/text', 'additionalProperties', ['props' => self::props(['type' => 'string', '$pragma' => ['cast' => 'integer']])]],
            'open nested object' => ['block.json', '/props/properties/text', 'required', ['props' => self::props(['type' => 'object'])]],
            'unbounded array' => ['block.json', '/props/properties/text', 'required', ['props' => self::props(['type' => 'array', 'items' => ['type' => 'string']])]],
            'pattern that does not compile' => ['block.json', '/props/properties/text/pattern', 'pattern', ['props' => self::props(['type' => 'string', 'pattern' => '('])]],
            'default of the wrong type' => ['block.json', '/props/properties/text/default', 'type', ['props' => self::props(['type' => 'string', 'default' => 7])]],
            'type outside the expected namespace' => ['block.json', '/type', 'namespace', ['type' => 'evil/heading']],
            'composite binding the whole props object' => ['block.json', '/tree/props/$bind', 'bind', [...$composite, 'tree' => ['type' => 'core/heading', 'version' => 1, 'props' => ['$bind' => 'text'], 'children' => []]], null, false],
            'composite with a misspelt binding' => ['block.json', '/tree/props/text', 'bind', [...$composite, 'tree' => ['type' => 'core/heading', 'version' => 1, 'props' => ['text' => ['$Bind' => 'text']], 'children' => []]], null, false],
            'primitive with a tree' => ['block.json', '', 'properties', ['tree' => $composite['tree']]],
            'primitive without component' => ['index.tsx', '', 'file', [], null, false],
            'composite without a tree' => ['block.json', '', 'required', ['kind' => 'composite'], null, false],
            'composite with children' => ['block.json', '/children', 'maxItems', [...$composite, 'children' => ['*']], null, false],
            'composite with a component' => ['index.tsx', '', 'file', $composite, null, true],
            'too many fixtures' => ['fixtures.json', '', 'maxItems', [], array_map(fn (int $i): array => ['name' => "f$i", 'props' => ['text' => 'Hi', 'level' => 1]], range(1, 51))],
            'composite binding an undeclared prop' => ['block.json', '/tree/props/text', 'bind', [...$composite, 'tree' => ['type' => 'core/heading', 'version' => 1, 'props' => ['text' => ['$bind' => 'missing']], 'children' => []]], null, false],
            'composite binding with extra keys' => ['block.json', '/tree/children/0/props/text', 'bind', [...$composite, 'tree' => ['type' => 'core/stack', 'version' => 1, 'props' => (object) [], 'children' => [['type' => 'core/heading', 'version' => 1, 'props' => ['text' => ['$bind' => 'text', 'x' => 1]], 'children' => []]]]], null, false],
            'markup without any' => ['block.json', '', 'required', ['kind' => 'markup'], null, false],
            'markup in a primitive' => ['block.json', '', 'properties', ['markup' => '<p>{{text}}</p>']],
            'a style in a composite' => ['block.json', '', 'properties', [...$composite, 'style' => 'p { top: 0 }'], null, false],
            'markup with a tree' => ['block.json', '', 'properties', [...self::markup(), 'tree' => $composite['tree']], null, false],
            'markup with a source' => ['block.json', '', 'properties', [...self::markup(), 'data' => ['source' => 'demo/products', 'schema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => (object) []]]], null, false],
            'markup with actions' => ['block.json', '', 'properties', [...self::markup(), 'actions' => ['open']], null, false],
            'markup with a component' => ['index.tsx', '', 'file', self::markup()],
            'markup that is too long' => ['block.json', '/markup', 'maxLength', self::markup(str_repeat(' ', 65537)), null, false],
            'markup that the filter refuses' => ['block.json', '/markup', 'element', self::markup('<script></script>'), null, false],
            'no fixtures' => ['fixtures.json', '', 'minItems', [], []],
            'fixture breaking the props schema' => ['fixtures.json', '/0/props/level', 'maximum', [], [['name' => 'default', 'props' => ['text' => 'Hi', 'level' => 9]]]],
            'fixture with an unknown prop' => ['fixtures.json', '/0/props', 'additionalProperties', [], [['name' => 'default', 'props' => ['text' => 'Hi', 'level' => 1, 'color' => 'red']]]],
            'duplicate fixture names' => ['fixtures.json', '/1/name', 'unique', [], [['name' => 'a', 'props' => ['text' => 'Hi', 'level' => 1]], ['name' => 'a', 'props' => ['text' => 'Yo', 'level' => 2]]]],
            'fixture child the block does not accept' => ['fixtures.json', '/0/children/0/type', 'children', [], [['name' => 'default', 'props' => ['text' => 'Hi', 'level' => 1], 'children' => [self::instance('core/text')]]]],
            'fixture child that is not a full instance' => ['fixtures.json', '/0/children/0', 'required', ['children' => ['*']], [['name' => 'default', 'props' => ['text' => 'Hi', 'level' => 1], 'children' => [['type' => 'core/text']]]]],
        ];
    }

    public function test_a_block_with_a_source_describes_its_answer_and_gives_examples_of_it(): void
    {
        $data = fn (array $schema = []): array => ['data' => [
            'source' => 'demo/products',
            'schema' => $schema + ['type' => 'object', 'additionalProperties' => false, 'required' => ['total'], 'properties' => ['total' => ['type' => 'integer', 'description' => 'How many.']]],
        ]];
        $fixture = ['name' => 'default', 'props' => ['text' => 'Hello', 'level' => 1]];

        $this->write($data(), [[...$fixture, 'data' => ['total' => 3]]]);
        $this->assertSame('demo/products', (new BlockLoader)->load($this->directory)->data->source);

        $this->write($data(), [$fixture]);
        $this->assertViolation('fixtures.json', '/0/data', 'data');

        $this->write($data(), [[...$fixture, 'data' => ['total' => 'x']]]);
        $this->assertViolation('fixtures.json', '/0/data/total', 'type');

        $this->write([], [[...$fixture, 'data' => ['total' => 3]]]);
        $this->assertViolation('fixtures.json', '/0/data', 'data');

        $this->write($data(['type' => 'string', 'properties' => null]));
        $this->assertNotSame([], $this->violations());

        $this->write([...$data(), 'props' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['data' => ['type' => 'string', 'description' => 'Taken.']]]], [['name' => 'default', 'props' => (object) [], 'data' => ['total' => 3]]]);
        $this->assertViolation('block.json', '/props/properties/data', 'data');

        // What is installed at runtime cannot ask for data by itself: only the primitives it is made of do.
        $this->write([...$this->composite(), ...$data()], [[...$fixture, 'data' => ['total' => 3]]], component: false);
        $this->assertNotSame([], $this->violations());
    }

    public function test_every_violation_is_reported_at_once(): void
    {
        $this->write(['type' => 'heading', 'version' => 0], []);

        $violations = $this->violations();

        $this->assertEqualsCanonicalizing(
            ['block.json/type', 'block.json/version', 'fixtures.json'],
            array_map(fn (Violation $violation): string => $violation->file.$violation->path, $violations),
        );
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @param  list<string>  $expected
     * @param  list<array<string, mixed>>|null  $fixtures
     */
    #[DataProvider('mistakesOutsideTheMarkup')]
    public function test_the_mistakes_of_the_markup_come_with_those_of_the_rest(array $manifest, array $expected, ?array $fixtures = null): void
    {
        $this->write([...self::markup('<h2>{{text}}</h2><script></script>'), 'style' => 'h2 { position: fixed }', ...$manifest], $fixtures, component: false);

        $this->assertEqualsCanonicalizing($expected, array_map(fn (Violation $violation): string => "$violation->file$violation->path $violation->rule", $this->violations()));
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: list<string>, 2?: list<array<string, mixed>>}>
     */
    public static function mistakesOutsideTheMarkup(): array
    {
        $props = fn (array $text): array => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['text' => $text]];
        $drawn = ['block.json/markup element', 'block.json/style style'];

        return [
            'a prop without a description' => [['props' => $props(['type' => 'string'])], ['block.json/props/properties/text required', ...$drawn]],
            'a word that a schema does not have' => [['props' => self::props(['type' => 'string', 'label' => 'Text'])], ['block.json/props/properties/text additionalProperties', ...$drawn]],
            'a title that is missing' => [['title' => null], ['block.json required', ...$drawn]],
            'no fixtures' => [['props' => self::props(['type' => 'string'])], ['fixtures.json minItems', ...$drawn], []],
            // What the markup shows cannot be judged by a prop that says nothing of itself.
            'a prop without a type' => [['props' => self::props([])], ['block.json/props/properties/text required']],
            'props that are no object' => [['props' => 'text'], ['block.json/props type']],
        ];
    }

    public function test_the_default_of_an_image_that_is_no_text_is_refused(): void
    {
        $image = ['type' => 'string', 'format' => 'image', 'pattern' => SchemaValidator::ADDRESS, 'default' => []];
        $this->write([...self::markup('<img src="{{text}}" alt="">'), 'props' => self::props($image)], [['name' => 'default', 'props' => ['text' => '/a.png']]], component: false);

        $this->assertViolation('block.json', '/props/properties/text/default', 'type');
    }

    public function test_a_violation_tells_an_agent_what_to_fix(): void
    {
        $this->write(fixtures: [['name' => 'default', 'props' => ['text' => 'Hi', 'level' => 9]]]);

        $this->assertSame(
            ['file' => 'fixtures.json', 'path' => '/0/props/level', 'rule' => 'maximum', 'message' => 'Number must be lower than or equal to 6', 'found' => 9],
            $this->violations()[0]->jsonSerialize(),
        );
    }

    public function test_missing_and_malformed_files_are_reported(): void
    {
        file_put_contents($this->directory.'/block.json', '{ not json');

        $this->assertViolation('block.json', '', 'json');
        $this->assertViolation('fixtures.json', '', 'file');
    }

    public function test_a_default_is_not_written_into_the_fixture(): void
    {
        $this->write(
            ['props' => self::props(['type' => 'string', 'default' => 'Fallback'])],
            [['name' => 'default', 'props' => (object) []]],
        );

        $this->assertEquals((object) [], (new BlockLoader)->load($this->directory)->fixtures[0]->props);
    }

    public function test_a_directory_holds_only_the_block_files(): void
    {
        $this->write();
        file_put_contents($this->directory.'/evil.php', '<?php');
        mkdir($this->directory.'/nested');
        symlink('/etc/hosts', $this->directory.'/secret.ts');

        foreach (['evil.php', 'nested', 'secret.ts'] as $entry) {
            $this->assertViolation($entry, '', 'file');
        }
    }

    public function test_an_oversized_component_is_refused(): void
    {
        $this->write();
        file_put_contents($this->directory.'/index.tsx', str_repeat('a', 300_000));

        $this->assertViolation('index.tsx', '', 'file');
    }

    public function test_symlinked_files_are_refused(): void
    {
        $this->write();
        $outside = $this->directory.'-outside.json';
        rename($this->directory.'/block.json', $outside);
        symlink($outside, $this->directory.'/block.json');

        try {
            $this->assertViolation('block.json', '', 'file');
        } finally {
            unlink($outside);
        }
    }

    public function test_oversized_files_are_refused(): void
    {
        $this->write(['description' => str_repeat('a', 300_000)]);

        $this->assertViolation('block.json', '', 'file');
    }

    /**
     * @return array<string, mixed>
     */
    private static function composite(): array
    {
        return [
            'type' => 'site/title',
            'kind' => 'composite',
            'tree' => ['type' => 'core/heading', 'version' => 1, 'props' => ['text' => ['$bind' => 'text'], 'level' => 1], 'children' => []],
        ];
    }

    /**
     * A props schema with one prop, "text", described by the given schema.
     *
     * @param  array<string, mixed>  $text
     * @return array<string, mixed>
     */
    private static function props(array $text): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => ['text' => ['description' => 'The text.', ...$text]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function markup(string $markup = '<h2>{{text}} {{level}}</h2>'): array
    {
        return ['kind' => 'markup', 'markup' => $markup];
    }

    /**
     * @return array<string, mixed>
     */
    private static function instance(string $type): array
    {
        return ['id' => 'b1', 'type' => $type, 'version' => 1, 'props' => (object) [], 'children' => []];
    }

    /**
     * Write a valid heading block, with the given manifest fields overridden.
     *
     * @param  array<string, mixed>  $manifest
     * @param  list<array<string, mixed>>|null  $fixtures
     */
    private function write(array $manifest = [], ?array $fixtures = null, bool $component = true): void
    {
        $manifest += [
            'contract' => 1,
            'type' => 'core/heading',
            'version' => 1,
            'kind' => 'primitive',
            'title' => 'Heading',
            'description' => 'A section title, from level 1 (page title) to level 6.',
            'props' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['text', 'level'],
                'properties' => [
                    'text' => ['type' => 'string', 'minLength' => 1, 'description' => 'The title text.'],
                    'level' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 6, 'description' => 'Heading level.'],
                ],
            ],
            'children' => [],
        ];

        $manifest = array_filter($manifest, fn (mixed $value): bool => $value !== null);
        $fixtures ??= [['name' => 'default', 'props' => ['text' => 'Hello', 'level' => 1]]];

        file_put_contents($this->directory.'/block.json', json_encode($manifest));
        file_put_contents($this->directory.'/fixtures.json', json_encode($fixtures));

        if ($component) {
            file_put_contents($this->directory.'/index.tsx', 'export default function Block() { return null; }');
        }
    }

    /**
     * @return list<Violation>
     */
    private function violations(): array
    {
        try {
            (new BlockLoader)->load($this->directory, 'core');
        } catch (InvalidBlock $exception) {
            return $exception->violations;
        }

        $this->fail('The block loaded, but it should have been rejected.');
    }

    private function assertViolation(string $file, string $path, string $rule): void
    {
        $found = array_map(fn (Violation $violation): string => "$violation->file $violation->path [$violation->rule]", $this->violations());

        $this->assertContains("$file $path [$rule]", $found, 'Reported instead: '.implode(' | ', $found));
    }
}

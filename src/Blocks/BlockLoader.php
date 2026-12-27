<?php

namespace Narvi\Core\Blocks;

use JsonException;
use stdClass;

/**
 * Reads a block directory and enforces the block contract.
 *
 * This is the trust boundary for blocks: local ones and uploaded ones go through it.
 */
final class BlockLoader
{
    public const string MANIFEST = 'block.json';

    public const string FIXTURES = 'fixtures.json';

    public const string COMPONENT = 'index.tsx';

    private const int MAX_BYTES = 262_144;

    /** The types that a prop with a role can have. The roles are those of schemas/props.json. */
    private const array ROLES = [
        'heading' => ['string', 'array'],
        'level' => ['integer'],
        'text' => ['string', 'integer', 'number'],
        'quote' => ['string'],
        'list' => ['array'],
        'link' => ['string'],
        'label' => ['string'],
        'image' => ['string'],
        'alt' => ['string'],
        'action' => ['object'],
    ];

    /** What MarkupFilter reads of a block.json. Whatever else is wrong with the file, its markup and its style can be checked. */
    private const string READABLE_MARKUP = <<<'JSON'
        {
            "type": "object",
            "required": ["type", "kind", "props", "children", "markup"],
            "properties": {
                "type": { "type": "string" },
                "kind": { "const": "markup" },
                "props": { "allOf": [{ "$ref": "#/$defs/schema" }, { "required": ["properties"] }] },
                "children": { "type": "array" },
                "markup": { "$ref": "narvi://schemas/block.json#/properties/markup" },
                "style": { "$ref": "narvi://schemas/block.json#/properties/style" }
            },
            "$defs": {
                "schema": {
                    "type": "object",
                    "required": ["type"],
                    "properties": {
                        "enum": { "type": "array", "items": { "type": ["string", "number", "boolean", "null"] } },
                        "pattern": { "type": "string" },
                        "required": { "type": "array", "items": { "type": "string" } },
                        "properties": { "type": "object", "additionalProperties": { "$ref": "#/$defs/schema" } },
                        "items": { "$ref": "#/$defs/schema" }
                    }
                }
            }
        }
        JSON;

    /**
     * @param  list<string>  $reserved  the namespaces, next to "core", in which no block can be installed at runtime
     */
    public function __construct(
        private readonly SchemaValidator $schemas = new SchemaValidator,
        private readonly array $reserved = [],
    ) {}

    /**
     * @param  string|null  $namespace  when given, the block's type must be in it ("core" for "core/heading")
     * @param  bool  $installed  the block is installed at runtime, which narrows what it may be
     *
     * @throws InvalidBlock
     */
    public function load(string $directory, ?string $namespace = null, bool $installed = false): BlockDefinition
    {
        [$manifest, $violations] = $this->read($directory, self::MANIFEST, 'block.json');

        // Whoever sends only the JSON of a primitive took a way in that is not for code. Alone, because to fix whatever else is wrong with it would lead nowhere.
        if ($installed && ($manifest->kind ?? null) === 'primitive' && ! file_exists($directory.'/'.self::COMPONENT)) {
            throw new InvalidBlock($directory, [new Violation(self::MANIFEST, '/kind', 'kind', 'Only a composite or a markup block can be installed in this way. A primitive is code, and its index.tsx is missing: an agent sends the three files together with submit_block, and a package holds all three.', $manifest->kind)]);
        }

        [$fixtures, $fixtureViolations] = $this->read($directory, self::FIXTURES, 'fixtures.json');

        $violations = [...$violations, ...$fixtureViolations];
        $drawing = null;
        $code = null;

        // The checks below read fields the schemas guarantee, so they need both files valid.
        if ($violations === [] && $installed) {
            /** @var stdClass $manifest */
            $violations = $this->checkInstallable($manifest);
        }

        if ($violations === []) {
            /** @var stdClass $manifest */
            /** @var list<stdClass> $fixtures */
            [$drawing, $refused] = $manifest->kind === 'markup' ? MarkupFilter::read($manifest) : [null, []];
            $violations = [
                ...$this->checkNamespace($manifest, $namespace),
                ...$this->checkPropsSchema($manifest->props, '/props'),
                ...$this->checkData($manifest),
                ...$this->checkBindings($manifest),
                ...$refused,
                ...$this->checkFiles($manifest, $directory),
            ];

            // Fixtures are only worth validating against a props schema known to be sound.
            if ($violations === []) {
                $violations = $this->checkFixtures($manifest, $fixtures, $drawing);
            }

            if ($violations === [] && $installed && $manifest->kind === 'primitive') {
                $code = (string) file_get_contents($directory.'/'.self::COMPONENT);
                $violations = mb_check_encoding($code, 'UTF-8') ? [] : [new Violation(self::COMPONENT, '', 'file', 'The file is not text in UTF-8.')];
            }
        } elseif ($manifest instanceof stdClass && $this->schemas->check($manifest, json_decode(self::READABLE_MARKUP, flags: JSON_THROW_ON_ERROR), self::MANIFEST) === []) {
            // The block is refused already: this says the rest too, so that one correction is enough.
            array_push($violations, ...MarkupFilter::read($manifest)[1]);
        }

        if ($violations !== []) {
            throw new InvalidBlock($directory, $violations);
        }

        /** @var stdClass $manifest */
        /** @var list<stdClass> $fixtures */
        return new BlockDefinition(
            type: $manifest->type,
            version: $manifest->version,
            kind: $manifest->kind,
            title: $manifest->title,
            description: $manifest->description,
            props: $manifest->props,
            children: $manifest->children,
            fixtures: $fixtures,
            tree: $manifest->tree ?? null,
            directory: $directory,
            installed: $installed,
            data: $manifest->data ?? null,
            actions: $manifest->actions ?? [],
            written: match (true) {
                $drawing !== null => (object) ['markup' => $manifest->markup, 'style' => $manifest->style ?? ''],
                $code !== null => (object) ['code' => $code],
                default => null,
            },
            drawing: $drawing,
            // Of what was read here, and not of the files again: another process may replace them.
            hash: $drawing === null && $code === null ? null : hash('sha256', json_encode([$manifest, $fixtures, ...$code === null ? [] : [$code]], JSON_THROW_ON_ERROR)),
            review: $installed && ($drawing !== null || $code !== null) ? 'waiting' : null,
            fallback: $manifest->fallback ?? null,
        );
    }

    /**
     * @return array{mixed, list<Violation>}
     */
    private function read(string $directory, string $file, string $schema): array
    {
        $path = $directory.'/'.$file;

        if (is_link($path) || ! is_file($path)) {
            return [null, [new Violation($file, '', 'file', 'The file is missing or is not a regular file.')]];
        }

        if (filesize($path) > self::MAX_BYTES) {
            return [null, [new Violation($file, '', 'file', sprintf('The file is larger than %d bytes.', self::MAX_BYTES))]];
        }

        try {
            $data = json_decode((string) file_get_contents($path), flags: JSON_THROW_ON_ERROR, depth: 64);
        } catch (JsonException $exception) {
            return [null, [new Violation($file, '', 'json', 'The file is not valid JSON: '.$exception->getMessage())]];
        }

        // JSON such as 1e999 decodes to infinity, and nothing that shows the block could encode it again.
        if (json_encode($data) === false) {
            return [null, [new Violation($file, '', 'json', 'The file cannot be written as JSON again: '.json_last_error_msg().'.')]];
        }

        return [$data, $this->schemas->check($data, SchemaValidator::SCHEMA_PREFIX.$schema, $file)];
    }

    /**
     * Stops a package from claiming a type it does not own, such as an upload replacing "core/heading".
     *
     * @return list<Violation>
     */
    private function checkNamespace(stdClass $manifest, ?string $namespace): array
    {
        if ($namespace === null || str_starts_with($manifest->type, $namespace.'/')) {
            return [];
        }

        return [new Violation(self::MANIFEST, '/type', 'namespace', "The type must be in the \"$namespace\" namespace.", $manifest->type)];
    }

    /**
     * A block installed at runtime takes no namespace of those that come with the code.
     *
     * @return list<Violation>
     */
    private function checkInstallable(stdClass $manifest): array
    {
        $namespace = strstr($manifest->type, '/', before_needle: true);

        return match (true) {
            $namespace === 'core' => [new Violation(self::MANIFEST, '/type', 'namespace', 'The "core" namespace is for the blocks shipped with Narvi. Use "site".', $manifest->type)],
            in_array($namespace, $this->reserved, true) => [new Violation(self::MANIFEST, '/type', 'namespace', "The \"$namespace\" namespace is for the blocks of the module \"$namespace\".", $manifest->type)],
            $manifest->kind === 'primitive' && $namespace !== 'site' => [new Violation(self::MANIFEST, '/type', 'namespace', 'A block with code that comes in at runtime is in the namespace "site".', $manifest->type)],
            default => [],
        };
    }

    /**
     * What props.json cannot express: every pattern compiles, every default is itself valid, and the roles can work.
     *
     * @param  bool  $isProp  the schema is that of a prop, and not of the props together or of the items of a list
     * @return list<Violation>
     */
    private function checkPropsSchema(stdClass $schema, string $path, bool $isProp = false): array
    {
        $violations = [];

        if (isset($schema->pattern) && @preg_match('~'.str_replace('~', '\~', $schema->pattern).'~u', '') === false) {
            $violations[] = new Violation(self::MANIFEST, $path.'/pattern', 'pattern', 'The pattern is not a valid regular expression.', $schema->pattern);
        }

        if (property_exists($schema, 'default')) {
            $withoutDefault = clone $schema;
            unset($withoutDefault->default);

            array_push($violations, ...$this->schemas->check($schema->default, $withoutDefault, self::MANIFEST, $path.'/default'));
        }

        if (! $isProp && ($schema->role ?? 'none') !== 'none') {
            $violations[] = new Violation(self::MANIFEST, $path.'/role', 'role', 'Only a prop has a role. For a list give it to the prop with the list, or to the props of its items.', $schema->role);
        }

        array_push($violations, ...$this->checkRoles($schema, $path));

        foreach (get_object_vars($schema->properties ?? new stdClass) as $name => $property) {
            array_push($violations, ...$this->checkPropsSchema($property, $path.'/properties'.SchemaValidator::pointer($name), isProp: true));
        }

        if (isset($schema->items)) {
            array_push($violations, ...$this->checkPropsSchema($schema->items, $path.'/items'));
        }

        return $violations;
    }

    /**
     * The roles of the props of one object, from which Narvi\Core\Pages\Markdown writes: a role that cannot work is a mistake.
     *
     * @return list<Violation>
     */
    private function checkRoles(stdClass $schema, string $path): array
    {
        $violations = [];
        $seen = [];

        foreach (get_object_vars($schema->properties ?? new stdClass) as $name => $property) {
            $role = $property->role ?? null;
            $at = $path.'/properties'.SchemaValidator::pointer($name).'/role';

            if ($role === null || $role === 'none') {
                continue;
            }

            if (array_diff((array) $property->type, [...self::ROLES[$role], 'null']) !== []) {
                $violations[] = new Violation(self::MANIFEST, $at, 'role', "The role \"$role\" is for a prop of the type ".implode(' or ', self::ROLES[$role]).'.', $role);
            } elseif ($role === 'heading' && isset($property->items) && ($property->items->type !== 'string' || $path !== '/props')) {
                $violations[] = new Violation(self::MANIFEST, $at, 'role', 'A list with the role "heading" holds the titles of the child blocks, so its items are texts and it is a prop of the block itself.', $role);
            } elseif ($role === 'action' && ($path !== '/props' || ! Actions::isSchema($property))) {
                $violations[] = new Violation(self::MANIFEST, $at, 'role', 'A prop with the role "action" is a prop of the block itself, with "do", an enum of some of '.implode(', ', Actions::ALL).', "target", a string with the pattern of an id, and when it can show one of several "index", an integer. Copy the one of core/button.', $role);
            } elseif (isset($seen[$role]) && ! in_array($role, ['heading', 'text', 'quote', 'list', 'action'], true)) {
                $violations[] = new Violation(self::MANIFEST, $at, 'role', "Another prop of this object has the role \"$role\", and only one can.", $role);
            }

            $seen[$role] = $at;
        }

        foreach (['level' => 'heading', 'alt' => 'image', 'label' => 'link'] as $role => $needed) {
            if (isset($seen[$role]) && ! isset($seen[$needed])) {
                $violations[] = new Violation(self::MANIFEST, $seen[$role], 'role', "The role \"$role\" needs a prop with the role \"$needed\" in the same object.", $role);
            }
        }

        return $violations;
    }

    /**
     * @return list<Violation>
     */
    private function checkData(stdClass $manifest): array
    {
        if (! isset($manifest->data)) {
            return [];
        }

        return [
            ...property_exists($manifest->props->properties, 'data')
                ? [new Violation(self::MANIFEST, '/props/properties/data', 'data', 'The component receives the answer of the source as "data", so no prop can have that name.')]
                : [],
            ...$this->checkPropsSchema($manifest->data->schema, '/data/schema'),
        ];
    }

    /**
     * @param  list<stdClass>  $fixtures
     * @return list<Violation>
     */
    private function checkFixtures(stdClass $manifest, array $fixtures, ?stdClass $drawing): array
    {
        $violations = [];
        $names = [];

        foreach ($fixtures as $index => $fixture) {
            if (in_array($fixture->name, $names, true)) {
                $violations[] = new Violation(self::FIXTURES, "/$index/name", 'unique', 'Fixture names must be unique.', $fixture->name);
            }

            $names[] = $fixture->name;

            array_push($violations, ...$this->schemas->check($fixture->props, $manifest->props, self::FIXTURES, "/$index/props"));

            if (isset($manifest->data, $fixture->data)) {
                array_push($violations, ...$this->schemas->check($fixture->data, $manifest->data->schema, self::FIXTURES, "/$index/data"));
            } elseif (isset($manifest->data) || isset($fixture->data)) {
                $violations[] = new Violation(self::FIXTURES, "/$index/data", 'data', isset($manifest->data)
                    ? 'The block has a source, so each example needs "data": what the source could answer to these props.'
                    : 'Only a block whose block.json has "data" gets some.');
            }

            foreach ($fixture->children ?? [] as $childIndex => $child) {
                array_push($violations, ...BlockRegistry::checkPlace($child, $drawing, self::FIXTURES, "/$index/children/$childIndex/slot"));

                if (! in_array('*', $manifest->children, true) && ! in_array($child->type, $manifest->children, true)) {
                    $violations[] = new Violation(
                        self::FIXTURES,
                        "/$index/children/$childIndex/type",
                        'children',
                        'This block does not accept that child type. Accepted: '.json_encode($manifest->children).'.',
                        $child->type,
                    );
                }
            }
        }

        return $violations;
    }

    /**
     * In the tree of a composite and in a fallback, a prop value of {"$bind": "name"} takes the block's own prop "name".
     * Among the children of a fallback {"$bind": "children"} is the place of the blocks inside, which BlockRegistry::filled() puts there.
     * Every other key starting with "$" is reserved, so a typo cannot pass as literal data.
     *
     * @return list<Violation>
     */
    private function checkBindings(stdClass $manifest): array
    {
        $tree = $manifest->tree ?? $manifest->fallback ?? null;

        if ($tree === null) {
            return [];
        }

        $path = isset($manifest->tree) ? '/tree' : '/fallback';
        $declared = array_keys(get_object_vars($manifest->props->properties));

        $ids = self::ids($tree);
        $places = array_keys(BlockRegistry::places($tree));

        return [
            ...array_map(
                fn (string $place): Violation => new Violation(self::MANIFEST, $path.$place, 'unique', 'The blocks inside this one have a place in the fallback already, and they cannot be there twice. Keep one {"$bind": "children"}.'),
                array_slice($places, 1),
            ),
            ...$this->checkNodeBindings($tree, $path, $declared, isset($manifest->tree) || $manifest->children === []),
            ...array_map(
                fn (string $id): Violation => new Violation(self::MANIFEST, $path, 'unique', 'Two blocks of the tree have this id.', $id),
                array_values(array_unique(array_diff_key($ids, array_unique($ids)))),
            ),
        ];
    }

    /**
     * @return list<string>
     */
    private static function ids(stdClass $node): array
    {
        return array_merge(isset($node->id) ? [$node->id] : [], ...array_map(self::ids(...), array_values(BlockRegistry::blocksIn($node))));
    }

    /**
     * @param  list<string>  $declared
     * @param  bool  $isClosed  a page puts no block inside this one, so there is none to give a place to
     * @return list<Violation>
     */
    private function checkNodeBindings(stdClass $node, string $path, array $declared, bool $isClosed): array
    {
        $violations = [];

        foreach (get_object_vars($node->props) as $name => $value) {
            $propPath = $path.'/props'.SchemaValidator::pointer($name);

            if (str_starts_with((string) $name, '$')) {
                // {"props": {"$bind": "x"}} would replace the whole props object with one value.
                $violations[] = new Violation(self::MANIFEST, $propPath, 'bind', 'A prop name cannot start with "$". Bind a prop value, not the props object.', $name);

                continue;
            }

            array_push($violations, ...$this->checkValueBindings($value, $propPath, $declared));
        }

        foreach ($node->children as $index => $child) {
            if (BlockRegistry::isPlace($child)) {
                array_push($violations, ...match (true) {
                    $child->{'$bind'} !== 'children' => [new Violation(self::MANIFEST, "$path/children/$index", 'bind', 'Among the children only {"$bind": "children"} can stand for blocks: the place of those that a page puts inside this one. A block that holds blocks in one place has no other. For a place of the markup block around it add its name as "slot".', $child->{'$bind'})],
                    $isClosed => [new Violation(self::MANIFEST, "$path/children/$index", 'bind', 'A page puts no blocks inside this one, so they have no place here. Remove {"$bind": "children"}, or, in a block with code, say in "children" of block.json which blocks go inside.', $child->{'$bind'})],
                    default => [],
                });

                continue;
            }

            array_push($violations, ...$this->checkNodeBindings($child, "$path/children/$index", $declared, $isClosed));
        }

        return $violations;
    }

    /**
     * @param  list<string>  $declared
     * @return list<Violation>
     */
    private function checkValueBindings(mixed $value, string $path, array $declared): array
    {
        if (is_array($value)) {
            return array_merge([], ...array_map(
                fn (mixed $item, int $index): array => $this->checkValueBindings($item, "$path/$index", $declared),
                $value,
                array_keys($value),
            ));
        }

        if (! $value instanceof stdClass) {
            return [];
        }

        $keys = array_map(strval(...), array_keys(get_object_vars($value)));

        if (array_filter($keys, fn (string $key): bool => str_starts_with($key, '$')) === []) {
            return array_merge([], ...array_map(
                fn (string $key): array => $this->checkValueBindings($value->{$key}, $path.SchemaValidator::pointer($key), $declared),
                $keys,
            ));
        }

        if ($keys === ['$bind'] && in_array($value->{'$bind'}, $declared, true)) {
            return [];
        }

        return [new Violation(
            self::MANIFEST,
            $path,
            'bind',
            'Keys starting with "$" are reserved. A binding must be exactly {"$bind": "<prop>"} naming a declared prop. Declared: '.json_encode($declared).'.',
            $value,
        )];
    }

    /**
     * A block directory holds its known files and nothing else, so nothing unchecked can ride along.
     *
     * @return list<Violation>
     */
    private function checkFiles(stdClass $manifest, string $directory): array
    {
        $expected = [self::MANIFEST, self::FIXTURES, ...($manifest->kind === 'primitive' ? [self::COMPONENT] : [])];
        $violations = [];

        foreach (array_diff(scandir($directory) ?: [], ['.', '..']) as $entry) {
            $path = $directory.'/'.$entry;

            if (! in_array($entry, $expected, true)) {
                $violations[] = new Violation($entry, '', 'file', $entry === self::COMPONENT
                    ? 'Only a primitive block has code: remove index.tsx.'
                    : 'Unexpected entry. A block directory holds only: '.implode(', ', $expected).'.');
            } elseif (is_link($path) || ! is_file($path)) {
                $violations[] = new Violation($entry, '', 'file', 'The file is missing or is not a regular file.');
            } elseif (filesize($path) > self::MAX_BYTES) {
                $violations[] = new Violation($entry, '', 'file', sprintf('The file is larger than %d bytes.', self::MAX_BYTES));
            }
        }

        if ($manifest->kind === 'primitive' && ! file_exists($directory.'/'.self::COMPONENT)) {
            $violations[] = new Violation(self::COMPONENT, '', 'file', 'A primitive block needs an index.tsx component.');
        }

        return $violations;
    }
}

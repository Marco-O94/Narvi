<?php

namespace Narvi\Core\Blocks;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Parsers\SchemaParser;
use Opis\JsonSchema\Resolvers\SchemaResolver;
use Opis\JsonSchema\SchemaLoader;
use Opis\JsonSchema\Validator;
use stdClass;
use Throwable;

final class SchemaValidator
{
    public const string SCHEMA_PREFIX = 'narvi://schemas/';

    /** The pattern of an address in the core blocks, which other blocks copy. */
    public const string ADDRESS = "^(https://[^\\s\\p{Z}\u{FEFF}/\\\\]|/(?![/\\\\]))[^\\s\\p{Z}\u{FEFF}\\\\]*$";

    private Validator $validator;

    private ErrorFormatter $formatter;

    public function __construct(?string $schemaDirectory = null)
    {
        // Plain JSON Schema only. The library's extensions would let a schema rewrite the data it
        // validates (defaults, casts, filters) and would not mean the same thing in JavaScript.
        $resolver = (new SchemaResolver)->registerPrefix(
            self::SCHEMA_PREFIX,
            $schemaDirectory ?? dirname(__DIR__, 2).'/schemas',
        );

        $this->validator = new Validator(new SchemaLoader(new SchemaParser(options: [
            'allowDefaults' => false,
            'allowPragmas' => false,
            'allowFilters' => false,
            'allowMappers' => false,
            'allowTemplates' => false,
            'allowGlobals' => false,
            'allowSlots' => false,
            'allowDataKeyword' => false,
        ]), $resolver));
        $this->validator->setMaxErrors(50);
        $this->validator->parser()->getFormatResolver()?->registerCallable('string', 'inline', [InlineText::class, 'isValid']);

        $this->formatter = new ErrorFormatter;
    }

    /**
     * Whether PostgreSQL takes it as JSON. Valid JSON can hold what it, or json_encode, refuses: "\u0000", and numbers that
     * overflow, such as 1e999.
     */
    public static function isStorable(mixed $data): bool
    {
        $json = json_encode($data);

        // Without the escaped backslashes, "\u0000" can only be a NUL and not the text of one.
        return $json !== false && ! str_contains(str_replace('\\\\', '', $json), '\u0000');
    }

    /**
     * Validate decoded JSON (objects as stdClass) against a schema.
     *
     * @param  string|stdClass  $schema  a narvi://schemas/ id, or an inline schema
     * @param  string  $file  the file the data came from, reported in each violation
     * @param  string  $pathPrefix  JSON pointer of the data inside that file
     * @return list<Violation>
     */
    public function check(mixed $data, string|stdClass $schema, string $file, string $pathPrefix = ''): array
    {
        try {
            $error = $this->validator->validate($data, $schema)->error();
        } catch (Throwable $exception) {
            // The schema itself is broken. Untrusted schemas reach this point, so nothing may escape.
            return [new Violation($file, $pathPrefix, 'schema', $exception->getMessage())];
        }

        return $error === null ? [] : $this->leaves($error, $file, $pathPrefix);
    }

    /**
     * Whether a prop holds words. A pattern for all of the value, such as that of an address or of a name for code, is not for them: the fields of
     * the panel decide by it too, in resources/js/components/blocks/field.tsx.
     */
    public static function isText(stdClass $schema): bool
    {
        return ! isset($schema->enum)
            && ! property_exists($schema, 'const')
            && ($schema->format ?? 'inline') === 'inline'
            && ! in_array($schema->role ?? null, ['link', 'image'], true)
            && preg_match('/^\^.*\$$/Ds', $schema->pattern ?? '') !== 1;
    }

    /**
     * One JSON Pointer segment, escaped.
     */
    public static function pointer(int|string $segment): string
    {
        return '/'.str_replace(['~', '/'], ['~0', '~1'], (string) $segment);
    }

    /**
     * @return list<Violation>
     */
    private function leaves(ValidationError $error, string $file, string $pathPrefix): array
    {
        if ($error->subErrors() !== []) {
            return array_merge(...array_map(
                fn (ValidationError $sub): array => $this->leaves($sub, $file, $pathPrefix),
                array_values($error->subErrors()),
            ));
        }

        $path = implode('', array_map(self::pointer(...), $error->data()->fullPath()));

        return [new Violation(
            $file,
            $pathPrefix.$path,
            $error->keyword(),
            // The pattern alone says little to a person who filled in a field, and "one item from enum" nothing of which.
            match (true) {
                $error->keyword() === 'enum' => 'The value must be one of '.implode(', ', array_map(fn (mixed $value): string => (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $error->schema()->info()->data()->enum)).'.',
                $error->keyword() === 'format' && $error->args()['format'] === 'inline' => (string) InlineText::violation((string) $error->data()->value()),
                $error->keyword() !== 'pattern' => $this->formatter->formatErrorMessage($error),
                trim((string) $error->data()->value()) === '' => 'The string must not be empty',
                ($error->args()['pattern'] ?? null) === self::ADDRESS => 'The text does not have the expected form. It must be a path of this site, such as "/contact", or an address that starts with "https://".'
                    .(preg_match('/^(mailto|tel):/i', (string) $error->data()->value()) === 1 ? ' For an email or phone link use the "href" of core/styled-text.' : '')
                    .(str_starts_with((string) $error->data()->value(), '#') ? ' For a part of a page write the path of the page before the "#", such as "/about#team".' : ''),
                default => 'The text does not have the expected form. '.$this->formatter->formatErrorMessage($error),
            },
            $error->data()->value(),
        )];
    }
}
